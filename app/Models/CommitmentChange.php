<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Changement de la date promise d'une tâche (0.12.0) : engagement pris, reporté ou retiré, avec son motif. Écrit par
 * le modèle Task ; jamais modifié.
 */
class CommitmentChange extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = ['task_id', 'old_promised_on', 'new_promised_on', 'reason'];

    protected function casts(): array
    {
        return ['old_promised_on' => 'immutable_date', 'new_promised_on' => 'immutable_date'];
    }

    public function task(): BelongsTo
    {
        return $this->belongsTo(Task::class);
    }

    /** « Engagement pris », « Reporté de 3 j », « Avancé de 2 j », « Engagement retiré ». */
    public function label(): string
    {
        return match (true) {
            $this->old_promised_on === null => 'Engagement pris',
            $this->new_promised_on === null => 'Engagement retiré',
            $this->new_promised_on->greaterThan($this->old_promised_on) => 'Reporté de '.(int) $this->old_promised_on->diffInDays($this->new_promised_on).' j',
            default => 'Avancé de '.(int) $this->new_promised_on->diffInDays($this->old_promised_on).' j',
        };
    }
}
