<?php

namespace App\Support;

use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * Statistiques de la page Nouveautés, lues dans CHANGELOG.md (0.7.7) : mises à jour par jour et par type de version,
 * modifications par jour et par rubrique. Titres reconnus : « ## 0.7.6 — 13 décembre 2026 à 20 h 11 » (heure facultative,
 * « 1er » accepté) ; rubriques : « ### Ajouts », « ### Modifications », « ### Corrections », « ### Technique ».
 * Adapté de App\Support\ChangelogStats de Hybride Manager (copié, pas partagé).
 */
final class ChangelogStats
{
    /** Jours montrés au plus dans les histogrammes (les plus récents). */
    public const MAX_DAYS = 60;

    /** Types de version, du plus important au moins important (ordre d'empilement, de bas en haut). */
    public const KINDS = [
        'major' => ['label' => 'Majeure', 'plural' => 'majeures', 'hint' => 'versions x.0.0'],
        'minor' => ['label' => 'Évolution', 'plural' => 'évolutions', 'hint' => 'versions x.y.0 : une étape ou une nouveauté'],
        'patch' => ['label' => 'Retouche', 'plural' => 'retouches', 'hint' => 'versions x.y.z : retouches et corrections'],
    ];

    /** Rubriques du journal (ordre d'empilement, de bas en haut) ; une puce hors de ces rubriques compte dans « Autres ». */
    public const SECTIONS = [
        'added' => ['label' => 'Ajouts', 'title' => 'ajouts'],
        'changed' => ['label' => 'Modifications', 'title' => 'modifications'],
        'fixed' => ['label' => 'Corrections', 'title' => 'corrections'],
        'technical' => ['label' => 'Technique', 'title' => 'technique'],
        'other' => ['label' => 'Autres', 'title' => null],
    ];

    private const MONTHS = [
        'janvier' => 1, 'février' => 2, 'mars' => 3, 'avril' => 4, 'mai' => 5, 'juin' => 6, 'juillet' => 7,
        'août' => 8, 'septembre' => 9, 'octobre' => 10, 'novembre' => 11, 'décembre' => 12,
    ];

    private const HEADING = '/^##\s+(\d+)\.(\d+)\.(\d+)\s+[—-]\s+(\d{1,2})(?:er)?\s+(\p{L}+)\s+(\d{4})(?:\s+à\s+(\d{1,2})\s*h\s*(\d{2}))?[^\n]*$/mu';

    /**
     * Versions du journal, de la plus ancienne à la plus récente, avec le nombre de puces de chaque rubrique.
     *
     * @return Collection<int, array{version: string, at: CarbonImmutable, kind: string, changes: array<string, int>}>
     */
    public static function versions(string $markdown): Collection
    {
        preg_match_all(self::HEADING, $markdown, $matches, PREG_SET_ORDER | PREG_OFFSET_CAPTURE);

        $versions = [];

        foreach ($matches as $i => $m) {
            $month = self::MONTHS[mb_strtolower($m[5][0])] ?? null;

            if ($month === null) {
                continue;
            }

            // Texte de la version : de la fin de son titre au titre suivant.
            $start = $m[0][1] + strlen($m[0][0]);
            $end = isset($matches[$i + 1]) ? $matches[$i + 1][0][1] : strlen($markdown);

            [$major, $minor, $patch] = [$m[1][0], $m[2][0], $m[3][0]];

            $versions[] = [
                'version' => "{$major}.{$minor}.{$patch}",
                'at' => CarbonImmutable::create((int) $m[6][0], $month, (int) $m[4][0], (int) ($m[7][0] ?? 0), (int) ($m[8][0] ?? 0)),
                'kind' => match (true) {
                    $major !== '0' && $minor === '0' && $patch === '0' => 'major',
                    $patch === '0' => 'minor',
                    default => 'patch',
                },
                'changes' => self::changes(substr($markdown, $start, $end - $start)),
            ];
        }

        return collect($versions)->sortBy(fn (array $v) => $v['at']->getTimestamp())->values();
    }

    /**
     * Puces d'une version, comptées par rubrique (une puce = une ligne « - … », ses lignes de suite comprises).
     *
     * @return array<string, int>
     */
    public static function changes(string $block): array
    {
        $counts = array_fill_keys(array_keys(self::SECTIONS), 0);
        $section = 'other';

        foreach (preg_split('/\R/', $block) as $line) {
            if (preg_match('/^###\s+(.+?)\s*$/u', $line, $m)) {
                $title = mb_strtolower($m[1]);
                $section = collect(self::SECTIONS)->search(fn (array $s) => $s['title'] === $title) ?: 'other';
            } elseif (preg_match('/^- \S/', $line)) {
                $counts[$section]++;
            }
        }

        return $counts;
    }

    /** @return array<string, mixed>|null */
    public static function summary(string $markdown, ?CarbonImmutable $today = null): ?array
    {
        $versions = self::versions($markdown);

        if ($versions->isEmpty()) {
            return null;
        }

        $today = ($today ?? CarbonImmutable::now())->startOfDay();
        $last = $versions->last()['at']->startOfDay();
        $end = $today->greaterThan($last) ? $today : $last;
        $start = $versions->first()['at']->startOfDay();
        if ($start->diffInDays($end) >= self::MAX_DAYS) {
            $start = $end->subDays(self::MAX_DAYS - 1);
        }

        // Un jour par barre, du premier jour à aujourd'hui (jours sans mise à jour compris).
        $byDay = $versions->groupBy(fn (array $v) => $v['at']->toDateString());
        $days = [];
        for ($day = $start; $day <= $end; $day = $day->addDay()) {
            $list = $byDay->get($day->toDateString(), collect());
            $days[] = [
                'date' => $day,
                'kinds' => array_map(fn (string $kind) => $list->where('kind', $kind)->count(), array_combine(array_keys(self::KINDS), array_keys(self::KINDS))),
                'sections' => array_map(fn (string $key) => $list->sum(fn (array $v) => $v['changes'][$key]), array_combine(array_keys(self::SECTIONS), array_keys(self::SECTIONS))),
                'versions' => $list->pluck('version')->all(),
            ];
        }

        $shown = $versions->filter(fn (array $v) => $v['at']->startOfDay() >= $start);
        $kindTotals = array_map(fn (string $kind) => $shown->where('kind', $kind)->count(), array_combine(array_keys(self::KINDS), array_keys(self::KINDS)));
        $sectionTotals = array_map(fn (string $key) => $shown->sum(fn (array $v) => $v['changes'][$key]), array_combine(array_keys(self::SECTIONS), array_keys(self::SECTIONS)));

        return [
            'since' => self::date($start),
            'updates' => self::chart($days, 'kinds', $kindTotals, self::KINDS, ['mise à jour', 'mises à jour']),
            'changes' => self::chart($days, 'sections', $sectionTotals, self::SECTIONS, ['modification', 'modifications']),
        ];
    }

    /**
     * Données d'un histogramme empilé : une barre par jour, un segment par série non vide.
     *
     * @param  list<array<string, mixed>>  $days
     * @param  array<string, int>  $totals
     * @param  array<string, array<string, ?string>>  $series
     * @param  array{0: string, 1: string}  $noun
     * @return array<string, mixed>
     */
    private static function chart(array $days, string $field, array $totals, array $series, array $noun): array
    {
        $max = max(1, ...array_map(fn (array $d) => array_sum($d[$field]), $days));
        $busiest = collect($days)->sortByDesc(fn (array $d) => array_sum($d[$field]))->first();
        $step = max(1, (int) ceil(count($days) / 31));
        $count = fn (int $n) => $n.' '.($n > 1 ? $noun[1] : $noun[0]);

        // Légende : seulement les séries présentes sur la période.
        $legend = [];
        foreach ($series as $key => $s) {
            if ($totals[$key] > 0) {
                $legend[] = ['key' => $key, 'label' => $s['label'], 'count' => $totals[$key], 'hint' => $s['hint'] ?? null];
            }
        }

        return [
            'total' => array_sum($totals),
            'totalLabel' => $count(array_sum($totals)),
            'legend' => $legend,
            'busiest' => array_sum($busiest[$field]) > 0
                ? ['date' => self::date($busiest['date']), 'count' => array_sum($busiest[$field])]
                : null,
            'days' => array_map(function (array $d, int $i) use ($field, $series, $max, $step, $days, $count) {
                $total = array_sum($d[$field]);
                $parts = [];
                foreach ($series as $key => $s) {
                    if ($d[$field][$key] > 0) {
                        $parts[] = ['key' => $key, 'count' => $d[$field][$key], 'label' => $s['label']];
                    }
                }
                $label = $d['date']->locale('fr')->translatedFormat('j M');
                $detail = implode(', ', array_map(fn (array $p) => $p['count'].' '.mb_strtolower($p['label']).($p['count'] > 1 ? 's' : ''), $parts));

                return [
                    'label' => $label,
                    'day' => $d['date']->format('j'),
                    'month' => $d['date']->locale('fr')->translatedFormat('M'),
                    'tick' => $i % $step === 0 || $i === count($days) - 1,
                    'count' => $total,
                    'height' => $total === 0 ? 0 : max(6, (int) round($total / $max * 100)),
                    'parts' => $parts,
                    'tip' => $label.' : '.($total === 0 ? 'aucune' : $count($total).' ('.$detail.')')
                        .match (count($d['versions'])) {
                            0 => '',
                            1, 2, 3 => ' · '.implode(', ', $d['versions']),
                            default => ' · '.$d['versions'][0].' → '.end($d['versions']),
                        },
                ];
            }, $days, array_keys($days)),
        ];
    }

    private static function date(CarbonImmutable $date): string
    {
        return $date->locale('fr')->translatedFormat('j F Y');
    }
}
