<?php

namespace App\Models;

use App\Jobs\NotifyAgentReport;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Compte rendu déposé par un agent (tâche planifiée de claude.ai) ou par Claude, avec l'outil « deposer_compte_rendu »
 * du connecteur. Texte en Markdown, affiché comme du texte (jamais exécuté). read_at = lu dans GAP.
 */
class AgentReport extends Model
{
    protected $fillable = ['agent', 'agent_id', 'agent_run_id', 'title', 'body', 'client_id', 'task_id', 'read_at'];

    protected function casts(): array
    {
        return ['read_at' => 'immutable_datetime'];
    }

    protected static function booted(): void
    {
        // Notification sur les appareils abonnés (0.7.0).
        static::created(fn (AgentReport $report) => NotifyAgentReport::dispatch($report->id));
    }

    public function registeredAgent(): BelongsTo
    {
        return $this->belongsTo(Agent::class, 'agent_id');
    }

    public function run(): BelongsTo
    {
        return $this->belongsTo(AgentRun::class, 'agent_run_id');
    }

    public function client(): BelongsTo
    {
        return $this->belongsTo(Client::class);
    }

    public function task(): BelongsTo
    {
        return $this->belongsTo(Task::class);
    }
}
