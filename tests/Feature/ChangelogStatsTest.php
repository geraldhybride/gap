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

        $updates = $stats['updates'];
        $this->assertSame([2, 0, 1, 0], array_column($updates['days'], 'count'));
        $this->assertSame(3, $updates['total']);
        $this->assertSame(['minor' => 2], array_column($updates['days'][0]['parts'], 'count', 'key'));
        $this->assertSame(['patch' => 1], array_column($updates['days'][2]['parts'], 'count', 'key'));
        $this->assertSame(['1 décembre 2026', 2], [$updates['busiest']['date'], $updates['busiest']['count']]);
        $this->assertStringContainsString('2 évolutions', $updates['days'][0]['tip']);
        $this->assertSame(['minor', 'patch'], array_column($updates['legend'], 'key'));

        $changes = $stats['changes'];
        $this->assertSame([5, 0, 1, 0], array_column($changes['days'], 'count'));
        $this->assertSame(['added' => 2, 'changed' => 1, 'technical' => 1, 'other' => 1], array_column($changes['days'][0]['parts'], 'count', 'key'));
        $this->assertSame(100, $changes['days'][0]['height']);
    }

    public function test_summary_keeps_the_last_days_only(): void
    {
        $stats = ChangelogStats::summary(self::JOURNAL, CarbonImmutable::create(2027, 3, 1));

        $this->assertCount(ChangelogStats::MAX_DAYS, $stats['updates']['days']);
        $this->assertSame(0, $stats['updates']['total']);
        $this->assertNull($stats['updates']['busiest']);
    }

    public function test_no_version_no_chart(): void
    {
        $this->assertNull(ChangelogStats::summary("# Journal\n\nRien encore."));
    }
}
