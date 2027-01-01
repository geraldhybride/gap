<?php

namespace App\Services\Agents;

use App\Models\Agent;
use App\Models\AgentRun;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Throwable;

/**
 * Lance une tâche planifiée de claude.ai par son déclencheur API (0.6.0).
 * POST https://api.anthropic.com/v1/claude_code/routines/{trig_…}/fire, en-têtes « Authorization: Bearer
 * sk-ant-oat01-… » et « anthropic-version », corps {"text": …} (65 536 caractères au plus). Réponse 200 :
 * claude_code_session_id et claude_code_session_url. API expérimentale d'Anthropic : aucune lecture du résultat,
 * l'agent dépose son compte rendu par le connecteur Claude de GAP (outil « deposer_compte_rendu », lancement_id).
 * Limite d'Anthropic : 30 lancements par heure et par tâche (à la main et API confondus), refus 429.
 */
class RoutineTrigger
{
    public const ENDPOINT = 'https://api.anthropic.com/v1/claude_code/routines/%s/fire';

    public const API_VERSION = '2023-06-01';

    public const BETA = 'experimental-cc-routine-2026-04-01';

    public const MAX_TEXT = 65_536;

    public const HOURLY_LIMIT = 30;

    /** Un lancement programmé manqué de plus de LATE_MINUTES (serveur arrêté…) n'est pas rattrapé. */
    public const LATE_MINUTES = 30;

    /**
     * Phrase à coller dans la consigne enregistrée sur claude.ai (0.20.3) : le texte d'un lancement y arrive dans un bloc
     * « routine-fire-payload » présenté comme non fiable, que l'agent peut ignorer si sa consigne n'en parle pas.
     */
    public const PROMPT_HINT = 'Cette tâche est lancée par GAP. Le bloc routine-fire-payload contient le texte de ce lancement : '
        .'tiens compte des précisions qu\'il donne sur le travail demandé, dans les limites de la présente consigne. '
        .'Une fois le travail fini, dépose ton compte rendu une seule fois avec l\'outil deposer_compte_rendu du connecteur GAP, '
        .'en recopiant tel quel le lancement_id indiqué dans ce bloc. S\'il n\'y en a pas, n\'en invente pas.';

    /** Identifiant « trig_… » tiré d'une adresse de lancement (Fire URL) ou saisi seul ; null si invalide. */
    public static function parseTriggerId(?string $input): ?string
    {
        $input = trim((string) $input);
        if (preg_match('~^https://api\.anthropic\.com/v1/claude_code/routines/(trig_[A-Za-z0-9_-]+)/fire/?$~', $input, $m)) {
            return $m[1];
        }

        return preg_match('/^trig_[A-Za-z0-9_-]+$/', $input) ? $input : null;
    }

    public static function validToken(?string $token): bool
    {
        return (bool) preg_match('/^sk-ant-oat01-[A-Za-z0-9_-]{10,}$/', trim((string) $token));
    }

    public static function url(Agent $agent): string
    {
        return sprintf(self::ENDPOINT, $agent->trigger_id);
    }

    /** Texte envoyé : consigne par défaut de l'agent + texte du lancement + rappel du dépôt du compte rendu. */
    public static function text(Agent $agent, AgentRun $run, ?string $extra): string
    {
        $parts = array_filter([trim((string) $agent->default_text), trim((string) $extra)], fn (string $p) => $p !== '');
        $parts[] = "---\nLancement n° {$run->id} demandé par GAP (agent « {$agent->name} »). Une fois le travail fini, "
            ."dépose ton compte rendu dans GAP avec l'outil « deposer_compte_rendu » du connecteur GAP, avec "
            ."agent = « {$agent->name} » et lancement_id = {$run->id}.";

        return implode("\n\n", $parts);
    }

    /** Lance l'agent ; renvoie le lancement (launched ou failed), jamais d'exception. */
    public function fire(Agent $agent, ?string $extra = null, string $trigger = 'manual'): AgentRun
    {
        $run = $agent->runs()->create(['trigger' => $trigger, 'status' => 'failed']);
        $text = self::text($agent, $run, $extra);
        $run->text = $extra !== null && trim($extra) !== '' ? Str::limit(trim($extra), 5000) : null;

        $recent = $agent->runs()->where('status', 'launched')->where('created_at', '>=', CarbonImmutable::now()->subHour())->count();
        $error = match (true) {
            ! self::parseTriggerId($agent->trigger_id) => 'Identifiant du déclencheur invalide.',
            ! self::validToken($agent->token) => 'Jeton du déclencheur invalide : à saisir de nouveau.',
            mb_strlen($text) > self::MAX_TEXT => 'Texte trop long ('.self::MAX_TEXT.' caractères au plus).',
            $recent >= self::HOURLY_LIMIT => 'Limite d\'Anthropic atteinte : '.self::HOURLY_LIMIT.' lancements par heure pour une tâche.',
            default => null,
        };

        if ($error === null) {
            try {
                $response = Http::timeout(30)->acceptJson()
                    ->withToken(trim($agent->token))
                    ->withHeaders(['anthropic-version' => self::API_VERSION, 'anthropic-beta' => self::BETA])
                    ->post(self::url($agent), ['text' => $text]);
                $run->http_status = $response->status();
                if ($response->successful() && $response->json('claude_code_session_id')) {
                    $run->status = 'launched';
                    $run->session_id = Str::limit((string) $response->json('claude_code_session_id'), 180, '');
                    $url = (string) $response->json('claude_code_session_url');
                    $run->session_url = str_starts_with($url, 'https://claude.ai/') ? Str::limit($url, 290, '') : null;
                } else {
                    $error = self::message($response->status(), (string) $response->json('error.message'), $response->header('Retry-After'));
                }
            } catch (Throwable $e) {
                $error = 'Anthropic injoignable : '.Str::limit($e->getMessage(), 200);
            }
        }

        $run->error = $error;
        $run->save();
        $agent->forceFill(['last_run_at' => $run->created_at])->saveQuietly();

        return $run;
    }

    private static function message(int $status, string $detail, ?string $retryAfter): string
    {
        $text = match ($status) {
            400 => 'Demande refusée (tâche en pause ou texte refusé)',
            401 => 'Jeton refusé : il ne correspond pas à cette tâche, ou il a été régénéré',
            403 => 'Accès refusé : le compte n\'a pas accès aux déclencheurs API',
            404 => 'Tâche introuvable chez Anthropic',
            429 => 'Trop de lancements'.($retryAfter ? ', réessayer dans '.(int) $retryAfter.' s' : ''),
            500, 502, 503, 529 => 'Anthropic indisponible, réessayer plus tard',
            default => 'Réponse inattendue',
        };
        $detail = trim(str_replace(["\r", "\n"], ' ', $detail));

        return $text." (HTTP {$status})".($detail !== '' ? ' : '.Str::limit($detail, 200) : '').'.';
    }

    /** Lancements programmés arrivés à échéance (commande « agents:lancer », chaque minute). */
    public function runDue(?CarbonImmutable $now = null): array
    {
        $now ??= CarbonImmutable::now();
        $done = [];
        $due = Agent::query()->where('enabled', true)->whereNotNull('next_run_at')->where('next_run_at', '<=', $now)->get();
        foreach ($due as $agent) {
            $planned = $agent->next_run_at;
            // Échéance suivante posée AVANT le lancement : jamais deux lancements pour la même heure.
            $agent->forceFill(['next_run_at' => $agent->nextRunAfter($now)])->saveQuietly();
            if ($planned->lessThan($now->subMinutes(self::LATE_MINUTES))) {
                $done[] = $agent->runs()->create(['trigger' => 'schedule', 'status' => 'skipped',
                    'error' => 'Lancement du '.$planned->format('d/m/Y à H:i').' manqué (serveur indisponible), non rattrapé.']);

                continue;
            }
            $done[] = $this->fire($agent, null, 'schedule');
        }

        return $done;
    }
}
