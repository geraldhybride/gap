<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphTo;

/**
 * Journal de GAP : chaque écriture faite par le connecteur Claude (Claude sur claude.ai, ou un agent qui se nomme),
 * avec l'outil, l'élément touché et les paramètres. Écrit par App\Mcp\Tools\GapTool::record().
 */
class ActivityLog extends Model
{
    public const UPDATED_AT = null;

    /** Libellés des actions (outils d'écriture). */
    public const ACTIONS = [
        'task_created' => 'Tâche créée',
        'task_updated' => 'Tâche modifiée',
        'time_logged' => 'Temps saisi',
        'report_filed' => 'Compte rendu déposé',
        'request_created' => 'Demande déposée',
    ];

    protected $fillable = ['agent', 'action', 'subject_type', 'subject_id', 'summary', 'details', 'oauth_client'];

    protected function casts(): array
    {
        return ['details' => 'array', 'created_at' => 'immutable_datetime'];
    }

    public function subject(): MorphTo
    {
        return $this->morphTo();
    }

    public function actionLabel(): string
    {
        return self::ACTIONS[$this->action] ?? $this->action;
    }
}
