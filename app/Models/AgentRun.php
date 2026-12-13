<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Lancement d'un agent par GAP (0.6.0) : à la main (« manual ») ou par la programmation (« schedule »).
 * status : launched (session créée chez Anthropic), failed (refus ou erreur), skipped (programmation manquée de
 * plus de RoutineTrigger::LATE_MINUTES, non lancée). Le texte envoyé est gardé ; jamais le jeton.
 */
class AgentRun extends Model
{
    public const UPDATED_AT = null;

    public const TRIGGERS = ['manual' => 'À la main', 'schedule' => 'Programmé'];

    public const STATUSES = ['launched' => 'Lancé', 'failed' => 'Échec', 'skipped' => 'Manqué'];

    protected $fillable = ['agent_id', 'trigger', 'status', 'text', 'http_status', 'session_id', 'session_url', 'error'];

    protected function casts(): array
    {
        return ['created_at' => 'immutable_datetime'];
    }

    public function agent(): BelongsTo
    {
        return $this->belongsTo(Agent::class);
    }

    public function reports(): HasMany
    {
        return $this->hasMany(AgentReport::class);
    }

    public function statusLabel(): string
    {
        return self::STATUSES[$this->status] ?? $this->status;
    }

    public function triggerLabel(): string
    {
        return self::TRIGGERS[$this->trigger] ?? $this->trigger;
    }
}
