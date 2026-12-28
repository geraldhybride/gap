<?php

namespace App\Services\Stats;

use App\Services\Time\TimeStats;
use Carbon\CarbonImmutable;

/**
 * Période commune à tous les onglets de Statistiques (0.17.0) : semaine, mois ou année [from, to[, et la période
 * précédente [previousFrom, previousTo[. Une période en cours se compare à la précédente ARRÊTÉE À LA MÊME DATE
 * (mercredi à 15 h : du lundi au mercredi 15 h de la semaine d'avant), jamais à la précédente entière.
 */
final class Period
{
    public const UNITS = ['semaine' => 'Semaine', 'mois' => 'Mois', 'annee' => 'Année'];

    private function __construct(
        public readonly string $unit,
        public readonly CarbonImmutable $from,
        public readonly CarbonImmutable $to,
        public readonly CarbonImmutable $previousFrom,
        public readonly CarbonImmutable $previousTo,
    ) {}

    public static function make(?string $unit = null, ?CarbonImmutable $day = null): self
    {
        $unit = array_key_exists((string) $unit, self::UNITS) ? (string) $unit : 'mois';
        [$from, $to] = TimeStats::period($unit, $day ?? CarbonImmutable::today());
        $previousFrom = TimeStats::period($unit, $from->subDay())[0];
        $now = CarbonImmutable::now();

        $previousTo = $from;
        if ($now->greaterThanOrEqualTo($from) && $now->lessThan($to)) {
            $same = $previousFrom->addDays((int) $from->diffInDays($now->startOfDay()))->setTimeFrom($now);
            $previousTo = $same->lessThan($from) ? $same : $from;
        }

        return new self($unit, $from, $to, $previousFrom, $previousTo);
    }

    public function isCurrent(): bool
    {
        return CarbonImmutable::now()->betweenIncluded($this->from, $this->to->subSecond());
    }

    /** La même période, décalée ; jamais après la période en cours. */
    public function shifted(int $steps): self
    {
        $day = match ($this->unit) {
            'annee' => $this->from->addYears($steps),
            'mois' => $this->from->addMonths($steps),
            default => $this->from->addWeeks($steps),
        };

        return self::make($this->unit, $day->min(CarbonImmutable::today()));
    }

    public function label(): string
    {
        return match ($this->unit) {
            'annee' => 'Année '.$this->from->year,
            'mois' => ucfirst($this->from->translatedFormat('F Y')),
            default => 'Semaine du '.$this->from->translatedFormat('j F').' au '.$this->to->subDay()->translatedFormat('j F Y'),
        };
    }

    /** « le mois précédent à la même date ». */
    public function comparison(): string
    {
        return match ($this->unit) {
            'annee' => 'l\'année précédente',
            'mois' => 'le mois précédent',
            default => 'la semaine précédente',
        }.($this->isCurrent() ? ' à la même date' : '');
    }

    /** « Par jour », « Par semaine », « Par mois ». */
    public function bucketTitle(): string
    {
        return ['annee' => 'par mois', 'mois' => 'par semaine'][$this->unit] ?? 'par jour';
    }

    /** @return list<array{label: string, from: CarbonImmutable, to: CarbonImmutable}> */
    public function buckets(): array
    {
        return TimeStats::buckets($this->unit, $this->from, $this->to);
    }

    /** Fin utile de la période : maintenant si elle est en cours, sinon sa fin. */
    public function elapsedTo(): CarbonImmutable
    {
        return $this->to->min(CarbonImmutable::tomorrow());
    }
}
