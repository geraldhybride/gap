<?php

namespace App\Mcp\Tools;

use App\Enums\TaskState;
use App\Enums\TaskTrack;
use App\Models\ActivityLog;
use App\Models\Client;
use App\Models\Task;
use App\Models\User;
use App\Services\Commitments\CommitmentPlanner;
use App\Support\Duration;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Tool;
use Throwable;

/**
 * Base des outils du connecteur Claude de GAP (0.5.0). Compte autorisé seulement (EnsureClaudeAccess le vérifie
 * déjà ; shouldRegister() le redit). Réponses JSON aux clés en français, dates JJ/MM/AAAA, liens vers GAP.
 * Toute écriture passe par record() : une ligne au journal (ActivityLog) avec l'agent qui l'a faite (paramètre
 * « agent », sinon le nom du client OAuth, sinon « Claude »).
 */
abstract class GapTool extends Tool
{
    public function shouldRegister(): bool
    {
        return (bool) $this->user()?->canUseConnector();
    }

    protected function user(): ?User
    {
        $user = auth()->user();

        return $user instanceof User ? $user : null;
    }

    protected static function json(array $data): Response
    {
        return Response::json($data);
    }

    protected static function date(?CarbonInterface $date, bool $time = false): ?string
    {
        return $date?->setTimezone(config('app.timezone'))->format($time ? 'd/m/Y H:i' : 'd/m/Y');
    }

    protected static function taskUrl(Task $task): string
    {
        return url('/taches/liste').'?tableAction=edit&tableActionRecord='.$task->id;
    }

    protected static function clientUrl(Client $client): string
    {
        return url('/clients/'.$client->id);
    }

    /** Résumé d'une tâche pour les réponses. */
    protected static function task(Task $task, bool $full = false): array
    {
        $data = [
            'tache_id' => $task->id,
            'nom' => $task->name,
            'client' => $task->client?->name,
            'client_id' => $task->client_id,
            'projet' => $task->project?->name,
            'projet_id' => $task->project_id,
            'objectif' => $task->effectiveObjective()?->name,
            'objectif_id' => $task->effectiveObjective()?->id,
            'etat' => $task->state->getLabel(),
            'suivi' => $task->track->getLabel(),
            'echeance' => self::date($task->due_on),
            'promis_au_client_le' => self::date($task->promised_on),
            'engagement' => ($c = $task->commitment()) ? $c['level']->getLabel().', '.CommitmentPlanner::countdown($c['days_left']) : null,
            'heure' => $task->due_time ? substr((string) $task->due_time, 0, 5) : null,
            'en_retard' => $task->isLate() ?: null,
            'temps_passe' => ($tt = $task->touchMinutes()) ? Duration::format($tt) : null,
            'creneau_agenda' => $task->calendar_event_id ? Duration::format($task->calendar_minutes ?: 60) : null,
            'lien' => self::taskUrl($task),
        ];

        if ($full) {
            $data += [
                'type' => $task->type?->label,
                'bon_de_commande' => $task->hmOrder?->choiceLabel(),
                'resume' => $task->summary,
                'creee_le' => self::date($task->created_at),
                'terminee_le' => self::date($task->closed_at),
                'lead_time' => Duration::long($task->leadMinutes(), ''),
            ];
        }

        return array_filter($data, fn ($v) => $v !== null && $v !== '');
    }

    /** Valeurs permises des paramètres « suivi » et « etat » (identifiants des énumérations). */
    protected static function tracks(): array
    {
        return array_map(fn (TaskTrack $t) => $t->value, TaskTrack::cases());
    }

    protected static function states(): array
    {
        return array_map(fn (TaskState $s) => $s->value, TaskState::cases());
    }

    protected static function enumHelp(): string
    {
        return 'suivi : '.collect(TaskTrack::cases())->map(fn (TaskTrack $t) => $t->value.' = '.$t->getLabel())->join(', ')
            .' ; état : '.collect(TaskState::cases())->map(fn (TaskState $s) => $s->value.' = '.$s->getLabel())->join(', ');
    }

    /** Client désigné par « client_id » ou « client » (nom, sans tenir compte des accents ni des majuscules). */
    protected function findClient(Request $request, bool $required = true): Client|Response|null
    {
        $id = $request->get('client_id');
        if (is_numeric($id)) {
            return Client::find((int) $id) ?? Response::error('Aucun client n° '.$id.'.');
        }

        $search = trim((string) $request->get('client', ''));
        if ($search === '') {
            return $required ? Response::error('Indiquez le client (« client_id » ou « client » : son nom).') : null;
        }

        $needle = self::normalize($search);
        $clients = Client::query()->ordered()->get();
        $exact = $clients->first(fn (Client $c) => self::normalize($c->name) === $needle);
        if ($exact) {
            return $exact;
        }

        $found = $clients->filter(fn (Client $c) => str_contains(self::normalize($c->name), $needle))->values();

        return match ($found->count()) {
            1 => $found->first(),
            0 => Response::error('Aucun client ne correspond à « '.$search.' ». Utilisez « lister_clients » pour les voir.'),
            default => Response::error('Plusieurs clients correspondent à « '.$search.' » : précisez avec « client_id ». '
                .json_encode($found->take(10)->map(fn (Client $c) => ['client_id' => $c->id, 'nom' => $c->name])->all(), JSON_UNESCAPED_UNICODE)),
        };
    }

    protected function findTask(Request $request): Task|Response
    {
        $id = $request->get('tache_id');

        return is_numeric($id) ? (Task::find((int) $id) ?? Response::error('Aucune tâche n° '.$id.'.'))
            : Response::error('Indiquez « tache_id » (numéro de la tâche, donné par « lister_taches »).');
    }

    /** Date « AAAA-MM-JJ », « JJ/MM/AAAA », « aujourd'hui » ou « demain » ; null = vide ; false = illisible. */
    protected static function parseDate(?string $text): CarbonImmutable|false|null
    {
        $text = mb_strtolower(trim((string) $text));
        if ($text === '') {
            return null;
        }
        $today = CarbonImmutable::today();
        if (in_array($text, ['aujourd\'hui', 'aujourdhui', 'aujourd’hui'], true)) {
            return $today;
        }
        if ($text === 'demain') {
            return $today->addDay();
        }
        try {
            if (preg_match('#^(\d{1,2})/(\d{1,2})/(\d{4})$#', $text, $m)) {
                return CarbonImmutable::createStrict((int) $m[3], (int) $m[2], (int) $m[1])->startOfDay();
            }
            if (preg_match('#^\d{4}-\d{2}-\d{2}$#', $text)) {
                return CarbonImmutable::createFromFormat('!Y-m-d', $text) ?: false;
            }
        } catch (Throwable) {
            return false;
        }

        return false;
    }

    /** Heure « 14:30 », « 14h30 », « 14h » ; null = vide ; false = illisible. */
    protected static function parseTime(?string $text): string|false|null
    {
        $text = mb_strtolower(trim((string) $text));
        if ($text === '') {
            return null;
        }
        if (preg_match('#^(\d{1,2})\s*[:h]\s*(\d{2})?$#', $text, $m) && (int) $m[1] < 24 && (int) ($m[2] ?? 0) < 60) {
            return sprintf('%02d:%02d', (int) $m[1], (int) ($m[2] ?? 0));
        }

        return false;
    }

    /** Nom de l'agent qui écrit : paramètre « agent », sinon le client OAuth (ex. « Claude »), sinon « Claude ». */
    protected function agent(Request $request): string
    {
        $agent = trim((string) $request->get('agent', ''));
        $client = request()->attributes->get('gap.oauth_client');

        return Str::limit($agent !== '' ? $agent : ($client ?: 'Claude'), 180, '');
    }

    /** Inscrit une écriture au journal de GAP. */
    protected function record(Request $request, string $action, ?Model $subject, string $summary, array $details = []): void
    {
        ActivityLog::create([
            'agent' => $this->agent($request),
            'action' => $action,
            'subject_type' => $subject?->getMorphClass(),
            'subject_id' => $subject?->getKey(),
            'summary' => Str::limit($summary, 490),
            'details' => $details ?: null,
            'oauth_client' => request()->attributes->get('gap.oauth_client'),
        ]);
    }

    protected static function normalize(string $text): string
    {
        return trim(preg_replace('/\s+/', ' ', mb_strtolower(Str::ascii($text))));
    }
}
