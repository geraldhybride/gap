<?php

namespace App\Mcp\Tools;

use App\Enums\CommitmentLevel;
use App\Services\Commitments\Capacity;
use App\Services\Commitments\CommitmentPlanner;
use App\Services\Commitments\Track;
use App\Support\Duration;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Title;
use Laravel\Mcp\Server\Tools\Annotations\IsIdempotent;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

/**
 * Point des engagements clients (0.12.1) : le même calcul que l'onglet Tâches › Engagements. Avec un temps prévu,
 * conseille une date à promettre (première date tenable, et effet d'une date demandée).
 */
#[Title('Charge des engagements')]
#[Description('Engagements clients (dates promises) : situation d\'ensemble (intenables, dépassés, heures de trop), capacité par jour, charge des semaines à venir, chaque engagement avec son niveau, son reste à faire et sa date de début au plus tard, et le bilan des engagements tenus. Avec « temps_prevu » (et éventuellement « date ») : première date tenable à promettre et effet de la date demandée sur les autres engagements.')]
#[IsReadOnly]
#[IsIdempotent]
class ChargeEngagementsTool extends GapTool
{
    protected string $name = 'charge_engagements';

    public function schema(JsonSchema $schema): array
    {
        return [
            'temps_prevu' => $schema->string()->description('Facultatif : temps prévu d\'un nouvel engagement (« 1h30 », « 45 min ») pour savoir quelle date promettre.'),
            'date' => $schema->string()->description('Facultatif, avec temps_prevu : date que le client demande, AAAA-MM-JJ ou JJ/MM/AAAA.'),
        ];
    }

    public function handle(Request $request): Response
    {
        $plan = CommitmentPlanner::current();
        $format = fn (int $minutes) => Duration::format($minutes, '0 min');

        $data = [
            'capacite_par_jour_ouvre' => $format(Capacity::dailyMinutes()),
            'correction_des_estimations' => Track::factor() > 1 ? '×'.str_replace('.', ',', (string) Track::factor()) : null,
            'engagements' => $plan->count(),
            'reste_a_faire' => $format($plan->remainingTotal()),
            'intenables' => $plan->count(CommitmentLevel::Impossible),
            'depasses' => $plan->count(CommitmentLevel::Overdue),
            'heures_de_trop' => $plan->overloadMinutes > 0 ? $format($plan->overloadMinutes) : null,
            'a_qualifier' => CommitmentPlanner::toQualify(),
            'liste' => $plan->sorted()->map(fn (array $i) => array_filter([
                'tache_id' => $i['task']->id,
                'tache' => $i['task']->name,
                'client' => $i['task']->client?->name,
                'promis_le' => self::date($i['task']->promised_on),
                'echeance' => CommitmentPlanner::countdown($i['days_left']),
                'niveau' => $i['level']->getLabel(),
                'reste_a_faire' => $format($i['remaining']),
                'marge' => $i['slack'] < 0 ? '− '.$format(-$i['slack']) : $format($i['slack']),
                'commencer_au_plus_tard' => $i['start_late'] ? 'aurait déjà dû commencer' : self::date($i['latest_start']),
            ], fn ($v) => $v !== null))->all(),
            'semaines' => collect($plan->weeks(6))->map(fn (array $w) => [
                'semaine_du' => self::date($w['monday']),
                'du_cumule' => $format($w['due_total']),
                'capacite_cumulee' => $format($w['capacity_total']),
            ])->all(),
            'bilan_180_jours' => self::commitmentRecord(),
        ];

        $planned = $request->get('temps_prevu');
        if (filled($planned)) {
            $minutes = Duration::parse((string) $planned);
            if (! $minutes) {
                return Response::error('Temps prévu illisible : écrivez par exemple 1h30, 45 min ou 2h.');
            }
            $date = self::parseDate($request->get('date'));
            if ($date === false) {
                return Response::error('Date illisible : utilisez AAAA-MM-JJ ou JJ/MM/AAAA.');
            }
            $advice = CommitmentPlanner::advise($minutes, $date);
            $data['conseil'] = array_filter([
                'temps_prevu' => $format($minutes),
                'premiere_date_tenable' => $advice['earliest'] ? self::date($advice['earliest']).($advice['earliest_level'] === CommitmentLevel::Tight ? ' (serré)' : '') : 'aucune dans les 6 mois',
                'date_demandee' => $date ? self::date($date) : null,
                'niveau_a_cette_date' => $advice['level']?->getLabel(),
                'capacite_manquante' => $advice['missing'] > 0 ? $format($advice['missing']) : null,
                'rendrait_intenables' => $advice['breaks'] ? collect($advice['breaks'])->pluck('name')->all() : null,
                'aggraverait' => $advice['worsens'] ? collect($advice['worsens'])->pluck('name')->all() : null,
            ], fn ($v) => $v !== null);
        }

        return self::json(array_filter($data, fn ($v) => $v !== null));
    }

    private static function commitmentRecord(): array
    {
        $r = Track::record();
        $e = Track::estimates();

        return array_filter([
            'engagements_termines' => $r['total'],
            'tenus' => $r['kept'],
            'tenus_sans_report' => $r['kept_first'],
            'en_retard' => $r['late'],
            'retard_moyen_jours' => $r['average_delay'],
            'reports' => $r['postponements'],
            'temps_reel_sur_prevu' => $e['ratio'] !== null ? round($e['ratio'] * 100).' %' : null,
        ], fn ($v) => $v !== null);
    }
}
