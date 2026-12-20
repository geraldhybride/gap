<?php

namespace Tests\Feature;

use App\Support\ChangelogStats;
use Carbon\CarbonImmutable;
use Tests\TestCase;

class ChangelogStatsTest extends TestCase
{
    private const JOURNAL = <<<'MD'
# Journal des modifications

## 0.2.1 — 3 décembre 2026 à 9 h 05

### Corrections
- Une correction
  sur deux lignes.

## 0.2.0 — 1er décembre 2026 à 18 h 30

Étape 2.

### Ajouts
- Premier ajout
- Second ajout

### Modifications
- Une modification

### Technique
- Un détail technique

## 0.1.0 — 1er décembre 2026

- Puce hors rubrique
MD;

    public function test_versions_are_read_with_their_kind_and_changes_by_section(): void
    {
        $versions = ChangelogStats::versions(self::JOURNAL);

        $this->assertSame(['0.1.0', '0.2.0', '0.2.1'], $versions->pluck('version')->all());
        $this->assertSame(['minor', 'minor', 'patch'], $versions->pluck('kind')->all());
        $this->assertSame('2026-12-01 18:30', $versions[1]['at']->format('Y-m-d H:i'));
        $this->assertSame(['added' => 2, 'changed' => 1, 'fixed' => 0, 'technical' => 1, 'other' => 0], $versions[1]['changes']);
        $this->assertSame(1, $versions[2]['changes']['fixed']);
        $this->assertSame(1, $versions[0]['changes']['other']);
    }

    public function test_summary_gives_one_bar_per_day_up_to_today(): void
    {
        $stats = ChangelogStats::summary(self::JOURNAL, CarbonImmutable::create(2026, 12, 4, 10));

        // Un seul histogramme : modifications empilées par rubrique, mises à jour dans l'en-tête et les infobulles.
        $chart = $stats['chart'];
        $this->assertSame([5, 0, 1, 0], array_column($chart['days'], 'count'));
        $this->assertSame([2, 0, 1, 0], array_column($chart['days'], 'updates'));
        $this->assertSame(6, $chart['total']);
        $this->assertSame(3, $chart['updates']);
        $this->assertSame('6 modifications en 3 mises à jour (2 évolutions, 1 retouche)', $chart['totalLabel']);
        $this->assertSame(['added' => 2, 'changed' => 1, 'technical' => 1, 'other' => 1], array_column($chart['days'][0]['parts'], 'count', 'key'));
        $this->assertSame(100, $chart['days'][0]['height']);
        $this->assertSame(['1 décembre 2026', 5], [$chart['busiest']['date'], $chart['busiest']['count']]);
        $this->assertStringContainsString('2 mises à jour (2 évolutions) : 0.1.0, 0.2.0', $chart['days'][0]['tip']);
        $this->assertStringContainsString('1 mise à jour (1 retouche) : 0.2.1', $chart['days'][2]['tip']);
        $this->assertStringContainsString('aucune mise à jour', $chart['days'][1]['tip']);
        $this->assertSame(['added', 'changed', 'fixed', 'technical', 'other'], array_column($chart['legend'], 'key'));
    }

    public function test_summary_keeps_the_last_days_only(): void
    {
        $stats = ChangelogStats::summary(self::JOURNAL, CarbonImmutable::create(2027, 3, 1));

        $this->assertCount(ChangelogStats::MAX_DAYS, $stats['chart']['days']);
        $this->assertSame(0, $stats['chart']['total']);
        $this->assertNull($stats['chart']['busiest']);
    }

    public function test_no_version_no_chart(): void
    {
        $this->assertNull(ChangelogStats::summary("# Journal\n\nRien encore."));
    }
}
