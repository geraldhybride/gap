<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Bon de commande actif d'un client de HM (0.11.0) : un projet Frontiva au statut 2 « En commande », 3 « En
 * production » ou 4 « À facturer », copié chaque nuit par App\Services\Hm\HmSyncer. Jamais modifié à la main ; un bon
 * qui n'est plus actif garde sa ligne avec missing_since (des tâches peuvent y être liées).
 */
class HmOrder extends Model
{
    public $incrementing = false;

    protected $fillable = ['id', 'hm_client_id', 'number', 'title', 'status', 'category', 'start_on', 'deadline_on',
        'project_manager', 'missing_since'];

    protected function casts(): array
    {
        return [
            'start_on' => 'immutable_date',
            'deadline_on' => 'immutable_date',
            'missing_since' => 'datetime',
        ];
    }

    public function hmClient(): BelongsTo
    {
        return $this->belongsTo(HmClient::class);
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->whereNull('missing_since');
    }

    /** « P-1234 · Refonte du site » */
    public function shortLabel(): string
    {
        return collect([$this->number, $this->title])->filter()->implode(' · ') ?: 'Bon de commande '.$this->id;
    }

    /** « P-1234 · Refonte du site (3 - En production) », ou « (plus actif) » s'il a quitté la liste de HM. */
    public function choiceLabel(): string
    {
        return $this->shortLabel().' ('.($this->missing_since ? 'plus actif' : ($this->status ?: 'statut inconnu')).')';
    }
}
