<?php

namespace App\Services\Notion;

use App\Enums\TaskOptionField;
use App\Enums\TaskState;
use App\Enums\TaskTrack;
use App\Models\Client;
use App\Models\HmClient;
use App\Models\Task;
use App\Models\TaskOption;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Reprise unique des tâches de Notion (base « Tâches », tâches non terminées), en trois temps validés par Gérald :
 * 1. propose() : tableau des correspondances de clients (nom Notion → client de HM, client interne HC, nouveau
 *    client de GAP ou aucun), écrit dans un fichier JSON relu et corrigé avant la suite ;
 * 2. plan() : tâches telles qu'elles seront créées (essai sur quelques-unes, sans rien écrire) ;
 * 3. import() : écriture. Une tâche déjà reprise (même notion_id) est sautée : l'import peut être relancé.
 * Gardés : date de création Notion, lien vers la page, LD tel quel (notion_lead_time) ; TT vide.
 */
class NotionImport
{
    /** Mots ignorés pour comparer les noms de clients. */
    private const STOPWORDS = ['de', 'du', 'des', 'la', 'le', 'les', 'l', 'd', 'et', 'en', 'a', 'mairie', 'ville', 'commune',
        'sarl', 'sas', 'sa', 'eurl', 'sasu', 'association', 'asso', 'office', 'tourisme', 'ot', 'st', 'saint', 'sainte'];

    private const STATES = ['Urgent' => TaskState::Urgent, 'Pas commencé' => TaskState::NotStarted, 'En attente' => TaskState::Waiting,
        'En cours' => TaskState::InProgress, 'Terminé' => TaskState::Done, 'Archivé' => TaskState::Archived];

    private const TRACKS = ['Inbox' => TaskTrack::Inbox, 'À planifier' => TaskTrack::ToPlan, 'En attente' => TaskTrack::Waiting,
        'En production' => TaskTrack::InProduction];

    /** @return list<array<string, mixed>> lignes du fichier, clés = colonnes */
    public static function load(string $path): array
    {
        if (! is_file($path)) {
            throw new RuntimeException("Fichier introuvable : {$path}");
        }
        $data = json_decode((string) file_get_contents($path), true);
        if (! is_array($data['colonnes'] ?? null) || ! is_array($data['taches'] ?? null)) {
            throw new RuntimeException('Fichier illisible : colonnes et taches attendues.');
        }

        return array_map(fn (array $row) => array_combine($data['colonnes'], $row), $data['taches']);
    }

    /**
     * Correspondances proposées pour chaque client Notion.
     *
     * @return array<string, array<string, mixed>> nom Notion => {choix: hm|interne|nouveau, hm_id, hm_nom, confiance, autre, nom, taches}
     */
    public function propose(array $rows): array
    {
        $counts = [];
        foreach ($rows as $row) {
            $counts[$row['client'] ?? ''] = ($counts[$row['client'] ?? ''] ?? 0) + 1;
        }
        unset($counts['']);
        ksort($counts);

        $hm = HmClient::query()->whereNull('missing_since')->get();
        $internal = Client::query()->where('is_internal', true)->pluck('name')->all();
        $mapping = [];

        foreach ($counts as $name => $count) {
            $internalMatch = collect($internal)->first(fn (string $n) => self::compact($n) === self::compact($name));
            if ($internalMatch) {
                $mapping[$name] = ['choix' => 'interne', 'client' => $internalMatch, 'taches' => $count];

                continue;
            }

            $scored = $hm->map(fn (HmClient $c) => ['client' => $c, 'score' => self::score($name, $c)])
                ->filter(fn ($s) => $s['score'] >= 0.5)->sortByDesc('score')->values();
            $best = $scored->first();

            $mapping[$name] = $best
                ? ['choix' => 'hm', 'hm_id' => $best['client']->id, 'hm_nom' => $best['client']->name,
                    'confiance' => $best['score'] >= 0.99 ? 'sûr' : 'à vérifier',
                    'autre' => $scored->get(1) ? $scored->get(1)['client']->name.' (n° '.$scored->get(1)['client']->id.')' : null,
                    'taches' => $count]
                : ['choix' => 'nouveau', 'nom' => self::niceName($name), 'taches' => $count];
        }

        return $mapping;
    }

    /** Ressemblance entre un nom Notion et un client de HM (nom et domaines de ses sites), de 0 à 1. */
    public static function score(string $notion, HmClient $client): float
    {
        $compact = self::compact($notion);
        $targets = [self::compact($client->name)];
        foreach ($client->sites ?? [] as $site) {
            $host = parse_url((string) ($site['adresse'] ?? ''), PHP_URL_HOST);
            if ($host) {
                $targets[] = self::compact(preg_replace('/^www\./', '', explode('.', preg_replace('/^www\./', '', $host))[0]));
            }
            $targets[] = self::compact((string) ($site['nom'] ?? ''));
        }
        $targets = array_filter($targets, fn ($t) => strlen($t) >= 3);

        // Nom identique (hors mots ignorés) : 1 ; l'un contient l'autre : 0,99 (un nom identique passe devant,
        // « THEZA » choisit Theza et non Thezan-lès-Béziers).
        if ($compact !== '' && in_array($compact, $targets, true)) {
            return 1.0;
        }
        foreach ($targets as $target) {
            if ($compact !== '' && ((strlen($compact) >= 5 && str_contains($target, $compact))
                || (strlen($target) >= 5 && str_contains($compact, $target)))) {
                return 0.99;
            }
        }

        $words = self::words($notion);
        if ($words === []) {
            return 0.0;
        }
        $theirs = self::words($client->name.' '.implode(' ', array_map(fn ($s) => (string) ($s['nom'] ?? ''), $client->sites ?? [])));
        $found = 0;
        foreach ($words as $word) {
            foreach ($theirs as $other) {
                if ($word === $other || (strlen($word) >= 4 && strlen($other) >= 4 && (str_starts_with($other, $word) || str_starts_with($word, $other)))) {
                    $found++;

                    break;
                }
            }
        }

        return round($found / count($words) * 0.95, 2);
    }

    /** Tâches à créer, dans l'ordre du fichier (déjà reprises exclues). */
    public function plan(array $rows, array $mapping): array
    {
        $done = Task::query()->whereNotNull('notion_id')->pluck('notion_id')->flip();
        $plan = [];

        foreach ($rows as $row) {
            $id = self::notionId($row['url']);
            if ($done->has($id)) {
                continue;
            }
            $client = $row['client'] ?? null;
            if ($client !== null && ! isset($mapping[$client])) {
                throw new RuntimeException("Client Notion sans correspondance : {$client}");
            }

            $plan[] = [
                'notion_id' => $id,
                'notion_url' => $row['url'],
                'created_at' => CarbonImmutable::parse($row['cree_le']),
                'name' => filled($row['nom'] ?? null) ? trim($row['nom']) : '(sans titre)',
                'client' => $client,
                'target' => $client === null ? null : $mapping[$client],
                'state' => self::STATES[$row['etat']] ?? TaskState::NotStarted,
                'track' => self::TRACKS[$row['suivi'] ?? ''] ?? TaskTrack::Inbox,
                'due_on' => $row['echeance'] ? substr($row['echeance'], 0, 10) : null,
                'type' => $row['type'] ?? null,
                'action' => isset($row['action']) ? trim(preg_replace('/[^\p{L}\p{N} ]/u', '', $row['action'])) : null,
                'channel' => $row['canal'] ?? null,
                'notion_lead_time' => $row['ld'] ?? null,
            ];
        }

        return $plan;
    }

    /** Écrit les tâches du plan ; renvoie [tâches créées, clients créés]. */
    public function import(array $plan): array
    {
        $clientsBefore = Client::query()->count();

        $created = DB::transaction(function () use ($plan) {
            $created = 0;
            foreach ($plan as $item) {
                $task = new Task([
                    'name' => $item['name'],
                    'client_id' => $this->clientFor($item['target'])?->id,
                    'state' => $item['state'],
                    'track' => $item['track'],
                    'due_on' => $item['due_on'],
                    'type_id' => $this->option(TaskOptionField::Type, $item['type']),
                    'action_id' => $this->option(TaskOptionField::Action, $item['action']),
                    'channel_id' => $this->option(TaskOptionField::Channel, $item['channel']),
                ]);
                $task->notion_id = $item['notion_id'];
                $task->notion_url = $item['notion_url'];
                $task->notion_lead_time = $item['notion_lead_time'];
                $task->created_at = $item['created_at'];
                $task->save();
                $created++;
            }

            return $created;
        });

        return [$created, Client::query()->count() - $clientsBefore];
    }

    private function clientFor(?array $target): ?Client
    {
        return match ($target['choix'] ?? null) {
            'hm' => Client::query()->where('hm_client_id', $target['hm_id'])->first()
                ?? Client::create(['name' => HmClient::findOrFail($target['hm_id'])->name, 'hm_client_id' => $target['hm_id']]),
            'interne' => Client::query()->where('is_internal', true)->where('name', $target['client'])->firstOrFail(),
            'nouveau' => Client::query()->whereNull('hm_client_id')->where('name', $target['nom'])->first()
                ?? Client::create(['name' => $target['nom']]),
            default => null,
        };
    }

    private function option(TaskOptionField $field, ?string $label): ?int
    {
        if (blank($label)) {
            return null;
        }

        return TaskOption::query()->firstOrCreate(
            ['field' => $field->value, 'label' => $label],
            ['sort' => (int) TaskOption::query()->where('field', $field->value)->max('sort') + 1],
        )->id;
    }

    /** Identifiant de page Notion (32 caractères) tiré de son adresse. */
    public static function notionId(string $url): string
    {
        return preg_match('/([0-9a-f]{32})/i', str_replace('-', '', $url), $m) ? strtolower($m[1]) : $url;
    }

    /** « CANET EN ROUSSILLON » → « Canet en Roussillon », sigles gardés (« FFP », « SDIS 66 ») : nom d'un nouveau client de GAP. */
    public static function niceName(string $name): string
    {
        $small = ['de', 'du', 'des', 'la', 'le', 'les', 'en', 'et', 'd', 'l', 'à'];
        $words = explode(' ', mb_strtolower(trim($name)));

        return implode(' ', array_map(fn ($w, $i) => $i > 0 && in_array($w, $small, true) ? $w : (preg_match('/\d/', $w) || self::isAcronym($w) ? mb_strtoupper($w) : mb_convert_case($w, MB_CASE_TITLE)), $words, array_keys($words)));
    }

    /** Mot court avec au plus une voyelle : sigle (ALMB, FFP, CDG, SDIS). */
    private static function isAcronym(string $word): bool
    {
        return ! in_array($word, ['st', 'ste', 'mas'], true) && mb_strlen($word) <= 4 && preg_match_all('/[aeiouyéèàù]/u', $word) <= 1 && mb_strlen($word) >= 2;
    }

    private static function compact(string $text): string
    {
        return implode('', self::words($text));
    }

    /** @return list<string> */
    private static function words(string $text, bool $skipStopwords = true): array
    {
        $ascii = Str::of($text)->ascii()->lower()->replaceMatches('/[^a-z0-9]+/', ' ')->trim()->value();
        $words = array_values(array_filter(explode(' ', $ascii), fn ($w) => $w !== ''));

        return $skipStopwords ? array_values(array_filter($words, fn ($w) => ! in_array($w, self::STOPWORDS, true))) : $words;
    }
}
