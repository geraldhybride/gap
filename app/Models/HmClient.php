<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * Client de Hybride Manager, copie de l'API en lecture de HM (App\Services\Hm\HmSyncer, chaque nuit). Jamais modifié
 * à la main ; un client disparu de HM garde sa ligne, avec missing_since.
 */
class HmClient extends Model
{
    public $incrementing = false;

    protected $fillable = ['id', 'name', 'frontiva_id', 'url', 'sites', 'missing_since'];

    protected function casts(): array
    {
        return ['sites' => 'array', 'missing_since' => 'datetime'];
    }

    public function client(): HasOne
    {
        return $this->hasOne(Client::class);
    }

    /** Bons de commande du client (0.11.0), actifs ou plus actifs (missing_since). */
    public function orders(): HasMany
    {
        return $this->hasMany(HmOrder::class);
    }

    /** « Nom (n° 12, 2 sites) » pour les listes de choix. */
    public function choiceLabel(): string
    {
        $sites = count($this->sites ?? []);

        return $this->name.' (n° '.$this->id.($sites ? ', '.$sites.' site'.($sites > 1 ? 's' : '') : '').')';
    }
}
