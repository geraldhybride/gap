<?php

namespace App\Models;

use App\Enums\TaskState;
use App\Enums\TaskTrack;
use App\Jobs\PushTaskToCalendar;
use App\Services\Calendar\CalendarSettings;
use App\Services\Calendar\CalendarSync;
use App\Services\Commitments\CommitmentPlanner;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Tâche (champs repris de la base Notion « Tâches »). Passer à « Terminé » pose closed_at (fin du lead time) ; en
 * sortir l'efface. created_at peut être une date ancienne (reprise Notion : le lead time part du bon jour).
 * Créneau (0.4.0) : calendar_wanted + échéance avec heure = événement dans Google Agenda (calendar_event_id,
 * durée calendar_minutes), tenu à jour par le job PushTaskToCalendar ; les changements venus de Google passent par
 * CalendarSync (drapeau $applying : ils ne repartent pas vers Google).
 * Engagement (0.12.0) : promised_on = date promise au client, distincte du jour prévu (due_on) ; il exige un temps prévu
 * (refusé sinon), chaque changement est noté dans commitment_changes avec son motif (promise_reason du formulaire).
 */
class Task extends Model
{
    protected $fillable = [
        'name', 'client_id', 'project_id', 'objective_id', 'hm_order_id', 'state', 'track', 'due_on', 'due_time', 'promised_on', 'promise_reason', 'planned_minutes', 'note_ids',
        'when_id', 'type_id', 'action_id', 'channel_id', 'summary', 'calendar_wanted', 'calendar_minutes',
    ];

    /** Numéro de l'objectif qui compte pour la tâche, en SQL (tri, groupe et filtre de la Liste). */
    public const OBJECTIVE_SQL = 'COALESCE((SELECT projects.objective_id FROM projects WHERE projects.id = tasks.project_id), tasks.objective_id)';

    /** Champs dont le changement met à jour le créneau dans Google Agenda. */
    public const CALENDAR_FIELDS = ['calendar_wanted', 'calendar_minutes', 'due_on', 'due_time', 'name', 'client_id'];

    protected $attributes = [
        'state' => 'not_started',
        'track' => 'inbox',
    ];

    protected function casts(): array
    {
        return [
            'state' => TaskState::class,
            'track' => TaskTrack::class,
            'due_on' => 'immutable_date',
            'promised_on' => 'immutable_date',
            'to_qualify' => 'boolean',
            'closed_at' => 'immutable_datetime',
            'calendar_wanted' => 'boolean',
            'calendar_minutes' => 'integer',
            'planned_minutes' => 'integer',
        ];
    }

    protected static function booted(): void
    {
        static::saving(function (Task $task) {
            if ($task->isDirty('state')) {
                // Archiver une tâche terminée garde sa date de fin (0.21.2) ; archivée sans être terminée, elle n'en a pas.
                $task->closed_at = match ($task->state) {
                    TaskState::Done => $task->closed_at ?? now(),
                    TaskState::Archived => $task->closed_at,
                    default => null,
                };
            }
            $task->creatingNow = ! $task->exists;
            // Engagement (0.12.0) : jamais sans temps prévu ; une date promise qualifie la tâche.
            if ($task->promised_on !== null && $task->isDirty(['promised_on', 'planned_minutes']) && ! $task->planned_minutes) {
                throw ValidationException::withMessages(['planned_minutes' => 'Un engagement demande un temps prévu.']);
            }
            if ($task->promised_on !== null && $task->isDirty('promised_on')) {
                $task->to_qualify = false;
            }
            // Bon de commande (0.11.0) : seulement un de ceux du client de la tâche.
            if ($task->hm_order_id && $task->isDirty(['client_id', 'hm_order_id'])) {
                $hmClientId = $task->client_id ? Client::query()->whereKey($task->client_id)->value('hm_client_id') : null;
                if (! $hmClientId || HmOrder::query()->whereKey($task->hm_order_id)->value('hm_client_id') !== (int) $hmClientId) {
                    $task->hm_order_id = null;
                }
            }
            // Projet (0.13.0) : seulement un projet du client de la tâche ; sans client, la tâche prend celui du projet.
            if ($task->project_id && $task->isDirty(['client_id', 'project_id'])) {
                if (! $task->client_id && $task->isDirty('project_id')) {
                    $task->client_id = Project::query()->whereKey($task->project_id)->value('client_id');
                }
                if (! Project::belongsToClient($task->project_id, $task->client_id)) {
                    $task->project_id = null;
                }
            }
            // Kanban (0.10.2) : une carte qui change de colonne perd son rang dans l'ancienne ; le glisser-déposer
            // pose ensuite le nouveau rang (TaskBoard::move).
            foreach (['track' => 'board_order_track', 'state' => 'board_order_state'] as $field => $order) {
                if ($task->exists && $task->isDirty($field) && ! $task->isDirty($order)) {
                    $task->{$order} = null;
                }
            }
            // Semaine (0.10.3) : même règle pour le rang dans le jour (ou dans « À planifier »).
            if ($task->exists && $task->isDirty(['due_on', 'track']) && ! $task->isDirty('week_order')) {
                $task->week_order = null;
            }
        });

        static::saved(function (Task $task) {
            if ($task->pendingNoteIds !== null) {
                $task->notes()->sync($task->pendingNoteIds);
                $task->pendingNoteIds = null;
            }
            if ($task->creatingNow ? $task->promised_on !== null : $task->wasChanged('promised_on')) {
                $task->commitmentChanges()->create([
                    'old_promised_on' => $task->creatingNow ? null : $task->getOriginal('promised_on'),
                    'new_promised_on' => $task->promised_on,
                    'reason' => $task->pendingPromiseReason,
                ]);
            }
            $task->pendingPromiseReason = null;
            CommitmentPlanner::forget();
            if (CalendarSync::$applying || ! ($task->calendar_wanted || $task->calendar_event_id)) {
                return;
            }
            if (($task->wasRecentlyCreated || $task->wasChanged(self::CALENDAR_FIELDS)) && CalendarSettings::connected()) {
                PushTaskToCalendar::dispatch($task->id)->afterCommit();
            }
        });

        static::deleted(function (Task $task) {
            CommitmentPlanner::forget();
            if ($task->calendar_event_id && CalendarSettings::connected()) {
                PushTaskToCalendar::dispatch($task->id, $task->calendar_event_id)->afterCommit();
            }
        });
    }

    /** Valeurs pour le formulaire (dates en AAAA-MM-JJ, sans décalage horaire). */
    public function formData(): array
    {
        return [
            ...$this->only(['name', 'client_id', 'project_id', 'objective_id', 'hm_order_id', 'due_time', 'planned_minutes', 'when_id', 'type_id', 'action_id', 'channel_id', 'summary', 'calendar_wanted', 'calendar_minutes']),
            'state' => $this->state->value,
            'track' => $this->track->value,
            'due_on' => $this->due_on?->toDateString(),
            'promised_on' => $this->promised_on?->toDateString(),
            'id' => $this->id,
            'note_ids' => $this->notes()->pluck('client_notes.id')->all(),
        ];
    }

    /**
     * Copie de la tâche (0.10.1) : mêmes champs et notes liées, sans temps passé ni créneau déjà créé (un nouveau
     * créneau est demandé si l'original en voulait un). Urgente reste urgente, sinon « Pas commencé ».
     * $changes remplace des champs (ex. due_on et track quand la copie est déposée sur un autre jour).
     */
    public function duplicate(array $changes = []): self
    {
        $copy = new self([
            ...$this->only(['name', 'client_id', 'project_id', 'objective_id', 'hm_order_id', 'track', 'due_time', 'planned_minutes', 'when_id', 'type_id', 'action_id', 'channel_id', 'summary', 'calendar_wanted', 'calendar_minutes']),
            'state' => $this->state === TaskState::Urgent ? TaskState::Urgent : TaskState::NotStarted,
            'due_on' => $this->due_on?->toDateString(),
            'note_ids' => $this->notes()->pluck('client_notes.id')->all(),
            ...$changes,
        ]);
        $copy->save();

        return $copy;
    }

    /**
     * Range des cartes (glisser-déposer, 0.10.2) : $ids dans l'ordre voulu ; seules celles de la liste visée ($inList
     * restreint la requête) prennent un rang 1, 2, 3… dans $column. Mise à jour directe : aucun événement du modèle,
     * donc rien ne part vers Google Agenda.
     */
    public static function applyOrder(array $ids, string $column, \Closure $inList): void
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $ids))));
        $kept = self::query()->whereIn('id', $ids)->where($inList)->pluck('id')->all();
        foreach (array_values(array_intersect($ids, $kept)) as $rank => $id) {
            self::query()->whereKey($id)->update([$column => $rank + 1]);
        }
    }

    /** Notes d'intervention liées (0.8.9 : plusieurs, et une note peut concerner plusieurs tâches). */
    public function notes(): BelongsToMany
    {
        return $this->belongsToMany(ClientNote::class, 'client_note_task')->orderByDesc('occurred_on')->orderByDesc('client_notes.id');
    }

    /** « note_ids » du formulaire : liens enregistrés avec la tâche (événement saved). */
    private ?array $pendingNoteIds = null;

    public function setNoteIdsAttribute(mixed $ids): void
    {
        $this->pendingNoteIds = array_values(array_unique(array_map('intval', array_filter((array) $ids))));
    }

    public function timeEntries(): HasMany
    {
        return $this->hasMany(TimeEntry::class);
    }

    /** Enregistrement en cours = création (posé par l'événement saving ; wasRecentlyCreated reste vrai ensuite). */
    private bool $creatingNow = false;

    /** Motif du changement de date promise (champ du formulaire), noté avec le changement (événement saved). */
    private ?string $pendingPromiseReason = null;

    public function setPromiseReasonAttribute(mixed $reason): void
    {
        $this->pendingPromiseReason = filled($reason) ? mb_substr(trim((string) $reason), 0, 500) : null;
    }

    /** Historique de la date promise (0.12.0), le plus récent d'abord. */
    public function commitmentChanges(): HasMany
    {
        return $this->hasMany(CommitmentChange::class)->latest('created_at')->latest('id');
    }

    /** Ligne du calcul de charge pour cette tâche (null : pas d'engagement ouvert). */
    public function commitment(): ?array
    {
        return $this->promised_on && $this->state->isOpen() ? CommitmentPlanner::current()->item($this) : null;
    }

    /** Chrono ouvert (en marche ou en pause) de la tâche, affiché sur sa carte (0.10.2). Un seul par tâche (TimeTracker::start). */
    public function openTimer(): HasOne
    {
        return $this->hasOne(TimeEntry::class)->whereNull('ended_at')->where('source', 'chrono')->latest('started_at');
    }

    /** Touch time : somme des saisies terminées (time_entries_sum_minutes si chargé par withSum). */
    public function touchMinutes(): int
    {
        return (int) ($this->time_entries_sum_minutes ?? $this->timeEntries()->sum('minutes'));
    }

    /** Lead time : de la création à la clôture (ou à maintenant pour une tâche ouverte), en minutes. */
    public function leadMinutes(): ?int
    {
        if (! $this->created_at) {
            return null;
        }

        return (int) $this->created_at->diffInMinutes($this->closed_at ?? now(), true);
    }

    public function client(): BelongsTo
    {
        return $this->belongsTo(Client::class);
    }

    /** Projet du client (0.13.0), facultatif. */
    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    /** Objectif propre à la tâche (0.16.0), sans effet si son projet en a un. */
    public function objective(): BelongsTo
    {
        return $this->belongsTo(Objective::class);
    }

    /** Objectif qui compte pour la tâche : celui de son projet, sinon le sien (même règle que OBJECTIVE_SQL). */
    public function effectiveObjective(): ?Objective
    {
        return $this->project?->objective ?? $this->objective;
    }

    /** Tâches d'un objectif : celles de ses projets, et celles qui le portent sans qu'un projet en impose un autre. */
    public function scopeForObjective(Builder $query, int $objectiveId): Builder
    {
        return $query->where(fn (Builder $q) => $q
            ->whereHas('project', fn (Builder $p) => $p->where('objective_id', $objectiveId))
            ->orWhere(fn (Builder $own) => $own->where('objective_id', $objectiveId)
                ->whereDoesntHave('project', fn (Builder $p) => $p->whereNotNull('objective_id'))));
    }

    /** Bon de commande du client (0.11.0), copie de HM. */
    public function hmOrder(): BelongsTo
    {
        return $this->belongsTo(HmOrder::class);
    }

    public function when(): BelongsTo
    {
        return $this->belongsTo(TaskOption::class, 'when_id');
    }

    public function type(): BelongsTo
    {
        return $this->belongsTo(TaskOption::class, 'type_id');
    }

    public function action(): BelongsTo
    {
        return $this->belongsTo(TaskOption::class, 'action_id');
    }

    public function channel(): BelongsTo
    {
        return $this->belongsTo(TaskOption::class, 'channel_id');
    }

    /** Chemin de la fiche, hors du panneau (agenda, notifications, connecteur Claude) : la seule adresse écrite en dur. */
    public function path(): string
    {
        return '/taches/liste?tableAction=edit&tableActionRecord='.$this->id;
    }

    /** Tout ce qu'une carte de tâche affiche (Kanban, Semaine, Terminées, fiches) : évite une requête par carte. */
    public function scopeForCards(Builder $query): Builder
    {
        return $query->with(['client', 'type', 'openTimer', 'hmOrder', 'project', 'notes:id,title'])->withSum('timeEntries', 'minutes');
    }

    /** Terminées, même archivées ensuite : la seule définition pour les listes, les statistiques et les engagements. */
    public function scopeFinished(Builder $query): Builder
    {
        return $query->whereNotNull('closed_at');
    }

    /** En attente d'un retour, par l'état ou par le suivi. */
    public function scopeWaiting(Builder $query): Builder
    {
        return $query->where(fn (Builder $q) => $q->where('state', TaskState::Waiting)->orWhere('track', TaskTrack::Waiting));
    }

    public function scopeOpen(Builder $query): Builder
    {
        return $query->whereIn('state', TaskState::open());
    }

    /**
     * Nom affiché sur les cartes (0.12.8) : le préfixe « Client > » est retiré quand il répète le client de la tâche
     * (« HC > mises à jour » du client HC, « FNTR > … » du client « FNTR 66 - … »). Le nom enregistré ne change pas.
     */
    public function cardName(): string
    {
        $client = $this->client?->name;
        if ($client === null || ! preg_match('/^\s*(.+?)\s*>\s*(.+)$/u', $this->name, $m)) {
            return $this->name;
        }
        $fold = fn (string $t): string => mb_strtolower(Str::ascii(trim($t)));

        return str_starts_with($fold($client), $fold($m[1])) ? $m[2] : $this->name;
    }

    /** Échéance passée (avant aujourd'hui) d'une tâche encore à faire. */
    public function isLate(): bool
    {
        return $this->state->isOpen() && $this->due_on !== null && $this->due_on->lt(CarbonImmutable::today());
    }

    /** « lun. 15/12 à 9 h 30 », « aujourd'hui », etc. */
    /** Heure de l'échéance seule (« 14 h 30 »), pour les cartes rangées sous leur jour (Semaine, 0.10.8). */
    public function dueTimeLabel(): ?string
    {
        return $this->due_time ? self::hour($this->due_time) : null;
    }

    public function dueLabel(): ?string
    {
        if ($this->due_on === null) {
            return null;
        }

        $today = CarbonImmutable::today();
        $day = match (true) {
            $this->due_on->equalTo($today) => 'aujourd\'hui',
            $this->due_on->equalTo($today->addDay()) => 'demain',
            $this->due_on->equalTo($today->subDay()) => 'hier',
            default => $this->due_on->translatedFormat('D j/m'.($this->due_on->year !== $today->year ? '/Y' : '')),
        };

        return $day.($this->due_time ? ' à '.self::hour($this->due_time) : '');
    }

    /** « 09:30:00 » → « 9 h 30 ». */
    public static function hour(?string $time): ?string
    {
        if (blank($time)) {
            return null;
        }
        [$h, $m] = array_map('intval', explode(':', $time));

        return $h.' h'.($m ? ' '.str_pad((string) $m, 2, '0', STR_PAD_LEFT) : '');
    }
}
