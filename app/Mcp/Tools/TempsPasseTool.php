<?php

namespace App\Mcp\Tools;

use App\Models\Client;
use App\Models\TimeEntry;
use App\Services\Time\TimeStats;
use App\Support\Duration;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Title;
use Laravel\Mcp\Server\Tools\Annotations\IsIdempotent;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[Title('Temps passé')]
#[Description('Temps passé (touch time) sur une semaine, un mois ou une année : total, part facturable, détail par client, tâches terminées avec le ratio touch time / lead time. Avec un client : son temps sur la période et ses dernières saisies.')]
#[IsReadOnly]
#[IsIdempotent]
class TempsPasseTool extends GapTool
{
    protected string $name = 'temps_passe';

    public function schema(JsonSchema $schema): array
    {
        return [
            'periode' => $schema->string()->enum(['semaine', 'mois', 'annee'])->description('semaine (par défaut), mois ou annee.'),
            'date' => $schema->string()->description('Un jour de la période voulue, AAAA-MM-JJ ou JJ/MM/AAAA (aujourd\'hui par défaut).'),
            'client' => $schema->string()->description('Nom du client (facultatif).'),
            'client_id' => $schema->integer()->description('Numéro du client (facultatif).'),
        ];
    }

    public function handle(Request $request): Response
    {
        $unit = in_array($request->get('periode'), ['semaine', 'mois', 'annee'], true) ? $request->get('periode') : 'semaine';
        $day = self::parseDate($request->get('date'));
        if ($day === false) {
            return Response::error('Date illisible : utilisez AAAA-MM-JJ ou JJ/MM/AAAA.');
        }
        [$from, $to] = TimeStats::period($unit, $day ?? today()->toImmutable());
        $stats = new TimeStats($from, $to);

        $client = $this->findClient($request, required: false);
        if ($client instanceof Response) {
            return $client;
        }

        $format = fn (array $t) => [
            'total' => Duration::format($t['minutes'], '0 min'),
            'facturable' => Duration::format($t['billable'], '0 min'),
            'part_facturable' => $t['share'] !== null ? round($t['share'] * 100).' %' : null,
            'minutes' => $t['minutes'],
        ];
        $period = ['periode' => $unit, 'du' => self::date($from), 'au' => self::date($to->subDay())];

        if ($client instanceof Client) {
            $row = collect($stats->byClient())->firstWhere('id', $client->id) ?? ['minutes' => 0, 'billable' => 0, 'share' => null];
            $entries = $client->timeEntries()->finished()->between($from, $to)->with('task')->latest('started_at')->limit(20)->get();

            return self::json($period + ['client' => $client->name] + $format($row) + [
                'saisies' => $entries->map(fn (TimeEntry $e) => array_filter([
                    'le' => self::date($e->started_at),
                    'duree' => Duration::format($e->minutes),
                    'tache' => $e->task?->name,
                    'facturable' => $e->billable,
                    'note' => $e->note,
                ], fn ($v) => $v !== null))->all(),
            ]);
        }

        $flow = $stats->flow();

        return self::json($period + $format($stats->totals()) + [
            'par_client' => collect($stats->byClient())->map(fn (array $r) => ['client' => $r['client']?->name ?? 'Sans client'] + $format($r))->all(),
            'taches_terminees' => array_filter([
                'nombre' => $flow['tasks'],
                'touch_time' => Duration::format($flow['touch'], '0 min'),
                'lead_time_moyen' => Duration::long($flow['avg_lead'], ''),
                'ratio_tt_ld' => $flow['ratio'] !== null ? round($flow['ratio'] * 100, 1).' %' : null,
            ], fn ($v) => $v !== null && $v !== ''),
        ]);
    }
}
