<?php

namespace App\Models;

use App\Enums\RequestStatus;
use App\Filament\GapNavigation;
use App\Filament\Resources\FeatureRequests\FeatureRequestResource;
use App\Jobs\NotifyFeatureRequest;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * Demande de fonctionnalité pour GAP (0.8.11). Déposée par Gérald (écran Demandes, bouton « Idée » de la barre du
 * haut) ou par Claude (outil « creer_demande »). Les dates d'étape suivent le statut (stampSteps(), à chaque
 * enregistrement qui change le statut) ; « demande n° X » dans une version de CHANGELOG.md la marque livrée
 * (App\Support\ChangelogDeliveries, commande demandes:livrer).
 */
class FeatureRequest extends Model
{
    /** Priorités (1 = la plus haute). */
    public const PRIORITIES = [1 => 'Haute', 2 => 'Normale', 3 => 'Basse'];

    /** Rubriques hors barre de navigation. */
    private const EXTRA_SECTIONS = [
        'mobile' => 'Mobile et notifications',
        'extension' => 'Extension Chrome',
        'connector' => 'Connecteur Claude',
        'general' => 'Général',
    ];

    protected $fillable = [
        'title', 'description', 'section', 'status', 'priority', 'author', 'source', 'target_version',
        'delivered_version', 'rejection_reason', 'accepted_at', 'started_at', 'delivered_at', 'rejected_at',
    ];

    protected function casts(): array
    {
        return [
            'status' => RequestStatus::class,
            'priority' => 'integer',
            'accepted_at' => 'immutable_datetime',
            'started_at' => 'immutable_datetime',
            'delivered_at' => 'immutable_datetime',
            'rejected_at' => 'immutable_datetime',
            'created_at' => 'immutable_datetime',
        ];
    }

    protected static function booted(): void
    {
        static::saving(function (FeatureRequest $request): void {
            $request->status ??= RequestStatus::Requested;
            if (! $request->exists || $request->isDirty('status')) {
                $request->stampSteps();
            }
        });
        // Idée déposée par Claude : notification sur les appareils abonnés (0.8.12).
        static::created(function (FeatureRequest $request): void {
            if ($request->source === 'claude') {
                NotifyFeatureRequest::dispatch($request->id);
            }
        });
    }

    /** Rubriques possibles : celles de la barre de GAP, Réglages, puis les rubriques hors barre. */
    public static function sections(): array
    {
        $sections = [];
        foreach ([...GapNavigation::sections(), GapNavigation::administration()] as $section) {
            $sections[$section['key']] = $section['label'];
        }

        return $sections + self::EXTRA_SECTIONS;
    }

    public function sectionLabel(): string
    {
        return self::sections()[$this->section] ?? 'Général';
    }

    public function priorityLabel(): ?string
    {
        return self::PRIORITIES[$this->priority] ?? null;
    }

    /** Dates d'étape selon le statut : une étape franchie garde sa date ; rouvrir efface tout. */
    public function stampSteps(): void
    {
        $now = now();
        $status = $this->status;

        if ($status === RequestStatus::Requested) {
            $this->fill(['accepted_at' => null, 'started_at' => null, 'delivered_at' => null, 'rejected_at' => null,
                'rejection_reason' => null, 'delivered_version' => null]);

            return;
        }

        if ($status !== RequestStatus::Rejected) {
            $this->rejected_at = null;
            $this->rejection_reason = null;
            $this->accepted_at ??= $now;
        }
        if (in_array($status, [RequestStatus::InProgress, RequestStatus::Delivered], true)) {
            $this->started_at ??= $now;
        }
        if ($status === RequestStatus::Delivered) {
            $this->delivered_at ??= $now;
        } else {
            $this->delivered_at = null;
            $this->delivered_version = null;
        }
        if ($status === RequestStatus::Rejected) {
            $this->rejected_at ??= $now;
        }
    }

    /**
     * Étapes franchies, pour la fiche.
     *
     * @return list<array{label: string, at: CarbonImmutable}>
     */
    public function timeline(): array
    {
        return array_values(array_filter([
            ['label' => 'Déposée', 'at' => $this->created_at],
            ['label' => 'Acceptée', 'at' => $this->accepted_at],
            ['label' => 'Commencée', 'at' => $this->started_at],
            ['label' => 'Livrée'.($this->delivered_version ? ' en '.$this->delivered_version : ''), 'at' => $this->delivered_at],
            ['label' => 'Refusée', 'at' => $this->rejected_at],
        ], fn (array $step) => $step['at'] !== null));
    }

    /** Ancre d'une version sur la page Nouveautés (« v0-8-11 »). */
    public static function versionAnchor(string $version): string
    {
        return 'v'.str_replace('.', '-', $version);
    }

    public function url(): string
    {
        return FeatureRequestResource::getUrl('index').'?tableAction=view&tableActionRecord='.$this->id;
    }

    public function scopeOpen(Builder $query): Builder
    {
        return $query->whereIn('status', array_map(fn (RequestStatus $s) => $s->value, RequestStatus::open()));
    }

    /** Ordre de travail : priorité (vide en dernier), puis la plus ancienne. */
    public function scopeOrdered(Builder $query): Builder
    {
        return $query->orderByRaw('priority IS NULL')->orderBy('priority')->orderBy('id');
    }
}
