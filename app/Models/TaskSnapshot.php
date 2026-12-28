<?php

namespace App\Models;

use App\Enums\TaskTrack;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;

/**
 * Relevé du stock de tâches (0.17.0), un par jour, écrit chaque soir par « stats:releve » : GAP ne garde pas l'ancien
 * état des tâches, ces nombres ne peuvent donc pas être recalculés après coup. day = « AAAA-MM-JJ » (sans cast : la
 * même écriture sous MySQL et SQLite).
 */
class TaskSnapshot extends Model
{
    public const FIGURES = ['open', 'late', 'inbox', 'to_plan', 'promised'];

    protected $fillable = ['day', ...self::FIGURES];

    protected function casts(): array
    {
        return array_fill_keys(self::FIGURES, 'integer');
    }

    /** @return array{open: int, late: int, inbox: int, to_plan: int, promised: int} situation du moment */
    public static function figures(): array
    {
        $open = fn () => Task::query()->open();

        return [
            'open' => $open()->count(),
            'late' => $open()->whereDate('due_on', '<', CarbonImmutable::today())->count(),
            'inbox' => $open()->where('track', TaskTrack::Inbox)->count(),
            'to_plan' => $open()->where('track', TaskTrack::ToPlan)->count(),
            'promised' => $open()->whereNotNull('promised_on')->count(),
        ];
    }

    /** Relevé du jour, remplacé s'il existe déjà. */
    public static function take(): self
    {
        return self::updateOrCreate(['day' => CarbonImmutable::today()->toDateString()], self::figures());
    }
}
