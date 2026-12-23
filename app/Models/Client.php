<?php

namespace App\Models;

use App\Enums\TaskState;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Client de GAP : relié à un client de Hybride Manager (hm_client_id) ou propre à GAP. Clients internes : HC et
 * Nematis (is_internal).
 */
class Client extends Model
{
    protected $fillable = ['name', 'is_internal', 'hm_client_id', 'notes'];

    protected function casts(): array
    {
        return ['is_internal' => 'boolean'];
    }

    protected static function booted(): void
    {
        // Un par un : les documents des projets effacent leurs fichiers (0.14.0).
        static::deleting(fn (Client $client) => $client->projects->each->delete());
    }

    public function hmClient(): BelongsTo
    {
        return $this->belongsTo(HmClient::class);
    }

    public function tasks(): HasMany
    {
        return $this->hasMany(Task::class);
    }

    public function openTasks(): HasMany
    {
        return $this->tasks()->whereIn('state', TaskState::open());
    }

    public function projects(): HasMany
    {
        return $this->hasMany(Project::class);
    }

    public function clientNotes(): HasMany
    {
        return $this->hasMany(ClientNote::class);
    }

    public function timeEntries(): HasMany
    {
        return $this->hasMany(TimeEntry::class);
    }

    public function scopeOrdered(Builder $query): Builder
    {
        return $query->orderByDesc('is_internal')->orderBy('name');
    }

    public function hmUrl(): ?string
    {
        return $this->hmClient?->url;
    }
}
