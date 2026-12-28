<?php

namespace App\Services\Stats;

use App\Services\Commitments\Track;
use App\Support\Duration;
use Carbon\CarbonImmutable;

/**
 * Un onglet de Statistiques (0.17.0) : des chiffres clés (kpis) et des blocs (barres ou tableau), décrits sans mise en
 * forme. Affichés par la vue filament.pages.stats, et lisibles tels quels par le connecteur Claude. Règles communes :
 * - l'écart avec la période précédente n'apparaît que si les données couvrent toute cette période (since()) ;
 * - un taux ne s'écrit en % qu'à partir de Track::MIN_TASKS éléments (rate()), sinon « 2 sur 3 ».
 *
 * Bloc « barres » : legend [[ton, libellé]], rows [label, bars => [[[ton, valeur], …], …], text] ; un ton = une donnée
 * (couleurs .gs-tone-* de theme.css, vérifiées pour le daltonisme, en clair et en sombre).
 * Bloc « tableau » : columns [libellé, nombre ?], rows de cellules (texte, ou [text, url, bad]).
 */
abstract class Report
{
    /** Faux : onglet sans écart avec la période précédente (la mention n'est pas affichée). */
    public const COMPARES = true;

    public function __construct(public readonly Period $period) {}

    /** @return list<array<string, mixed>> */
    abstract public function kpis(): array;

    /** @return list<array<string, mixed>> */
    abstract public function blocks(): array;

    /** Premier jour où GAP a enregistré ce genre de données (null : aucune). */
    abstract public function since(): ?CarbonImmutable;

    /** Avertissement si la période affichée commence avant les données. */
    public function notice(): ?string
    {
        $since = $this->firstDay();

        return match (true) {
            $since === null => 'Aucune donnée pour l\'instant.',
            $this->period->to->lessThanOrEqualTo($since) => 'Aucune donnée sur cette période : elles commencent le '.$since->format('d/m/Y').'.',
            $this->period->from->lessThan($since) => 'Période incomplète : les données commencent le '.$since->format('d/m/Y').'.',
            default => null,
        };
    }

    /** Vrai si la période précédente est entièrement couverte par les données. */
    public function comparable(): bool
    {
        $since = $this->firstDay();

        return $since !== null && $this->period->previousFrom->greaterThanOrEqualTo($since);
    }

    private function firstDay(): ?CarbonImmutable
    {
        return once(fn () => $this->since()?->startOfDay());
    }

    protected static function day(mixed ...$dates): ?CarbonImmutable
    {
        return collect($dates)->filter()->map(fn ($d) => CarbonImmutable::parse($d))->min();
    }

    /** @param  array{text: string, tone: string}|null  $delta */
    protected static function kpi(string $label, string $value, ?string $sub = null, ?array $delta = null, ?string $url = null, ?string $help = null, bool $alert = false): array
    {
        return compact('label', 'value', 'sub', 'delta', 'url', 'help', 'alert');
    }

    /**
     * Écart avec la période précédente (null : pas comparable). $better : true = plus est mieux, false = moins est
     * mieux, null = ni l'un ni l'autre.
     *
     * @param  callable(int|float): string  $format
     * @return array{text: string, tone: string}|null
     */
    protected function delta(int|float|null $now, int|float|null $before, ?callable $format = null, ?bool $better = null): ?array
    {
        if ($now === null || $before === null || ! $this->comparable()) {
            return null;
        }
        $gap = $now - $before;
        $text = ($format ?? fn ($n) => (string) $n)(abs($gap));
        if ($gap == 0) {
            return ['text' => 'Stable', 'tone' => 'flat'];
        }

        return ['text' => ($gap > 0 ? '+' : '−').$text, 'tone' => $better === null ? 'flat' : (($gap > 0) === $better ? 'good' : 'bad')];
    }

    protected static function minutes(int|float $minutes): string
    {
        return Duration::format((int) round($minutes), '0 min');
    }

    protected static function percent(?float $share): string
    {
        return $share === null ? '—' : round($share * 100).' %';
    }

    /** Points de pourcentage, pour un écart entre deux parts. */
    protected static function points(int|float $share): string
    {
        return round($share * 100).' pt'.(round($share * 100) > 1 ? 's' : '');
    }

    /** « 80 % » avec assez d'éléments, sinon « 2 sur 3 » ; « — » sans rien. */
    protected static function rate(int $part, int $total): string
    {
        return match (true) {
            $total === 0 => '—',
            $total < Track::MIN_TASKS => $part.' sur '.$total,
            default => round($part / $total * 100).' %',
        };
    }

    protected static function bars(string $title, array $legend, array $rows, ?string $description = null, string $empty = 'Rien sur cette période.'): array
    {
        $max = 0;
        foreach ($rows as $row) {
            foreach ($row['bars'] as $bar) {
                $max = max($max, array_sum(array_column($bar, 1)));
            }
        }

        return ['type' => 'bars', 'title' => $title, 'description' => $description, 'legend' => $legend, 'rows' => $max > 0 ? $rows : [], 'max' => $max, 'empty' => $empty];
    }

    /** @param  list<array{0: string, 1?: bool}>  $columns */
    protected static function table(string $title, array $columns, array $rows, ?string $description = null, string $empty = 'Rien sur cette période.', bool $full = false): array
    {
        return ['type' => 'table', 'title' => $title, 'description' => $description, 'columns' => $columns, 'rows' => $rows, 'empty' => $empty, 'full' => $full];
    }

    protected static function plural(int $count, string $one, ?string $many = null): string
    {
        return $count.' '.($count > 1 ? ($many ?? $one.'s') : $one);
    }
}
