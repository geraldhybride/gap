<?php

namespace App\Mcp\Tools;

use App\Services\Stats\AgendaStats;
use App\Services\Stats\AgentStats;
use App\Services\Stats\ClientStats;
use App\Services\Stats\CommitmentStats;
use App\Services\Stats\NoteStats;
use App\Services\Stats\OverviewStats;
use App\Services\Stats\Period;
use App\Services\Stats\ProjectStats;
use App\Services\Stats\TaskStats;
use App\Services\Stats\WorkTimeStats;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Title;
use Laravel\Mcp\Server\Tools\Annotations\IsIdempotent;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[Title('Statistiques')]
#[Description('Statistiques de GAP, comme dans sa rubrique Statistiques : chiffres clés d\'une semaine, d\'un mois ou d\'une année, écart avec la période précédente arrêtée à la même date, évolution et tableaux. Rubriques : ensemble (par défaut), taches, temps, engagements, projets (et objectifs), clients, agenda, notes, agents. Lire « avertissement » : les données de GAP commencent en décembre 2026.')]
#[IsReadOnly]
#[IsIdempotent]
class StatistiquesTool extends GapTool
{
    public const REPORTS = [
        'ensemble' => OverviewStats::class,
        'taches' => TaskStats::class,
        'temps' => WorkTimeStats::class,
        'engagements' => CommitmentStats::class,
        'projets' => ProjectStats::class,
        'clients' => ClientStats::class,
        'agenda' => AgendaStats::class,
        'notes' => NoteStats::class,
        'agents' => AgentStats::class,
    ];

    protected string $name = 'statistiques';

    public function schema(JsonSchema $schema): array
    {
        return [
            'rubrique' => $schema->string()->enum(array_keys(self::REPORTS))->description('ensemble par défaut.'),
            'periode' => $schema->string()->enum(array_keys(Period::UNITS))->description('semaine, mois (par défaut) ou annee.'),
            'date' => $schema->string()->description('Un jour de la période voulue, AAAA-MM-JJ ou JJ/MM/AAAA (aujourd\'hui par défaut).'),
        ];
    }

    public function handle(Request $request): Response
    {
        $day = self::parseDate($request->get('date'));
        if ($day === false) {
            return Response::error('Date illisible : utilisez AAAA-MM-JJ ou JJ/MM/AAAA.');
        }
        $section = array_key_exists((string) $request->get('rubrique'), self::REPORTS) ? $request->get('rubrique') : 'ensemble';
        $period = Period::make($request->get('periode'), $day);
        $report = new (self::REPORTS[$section])($period);
        $text = fn (mixed $cell) => is_array($cell) ? $cell['text'] : $cell;

        return self::json(array_filter([
            'rubrique' => $section,
            'periode' => $period->label(),
            'du' => self::date($period->from),
            'au' => self::date($period->to->subDay()),
            'en_cours' => $period->isCurrent(),
            'ecarts_avec' => $report::COMPARES && $report->comparable() ? $period->comparison() : null,
            'avertissement' => $report->notice(),
            'chiffres' => array_map(fn (array $k) => array_filter([
                'nom' => $k['label'], 'valeur' => $k['value'], 'detail' => $k['sub'], 'ecart' => $k['delta']['text'] ?? null,
            ], fn ($v) => $v !== null), $report->kpis()),
            'details' => array_map(fn (array $b) => array_filter([
                'titre' => $b['title'],
                'note' => $b['description'],
                'series' => $b['type'] === 'bars' ? array_column($b['legend'], 1) : null,
                'lignes' => $b['type'] === 'bars'
                    ? array_values(array_map(fn (array $r) => ['etape' => $r['label'], 'valeur' => $r['text']], array_filter($b['rows'], fn (array $r) => $r['text'] !== '')))
                    : array_map(fn (array $r) => array_combine(array_column($b['columns'], 0), array_map($text, $r)), $b['rows']),
            ], fn ($v) => $v !== null), $report->blocks()),
        ], fn ($v) => $v !== null));
    }
}
