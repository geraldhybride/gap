<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Notification envoyée par GAP (0.7.0) : clé unique (jamais deux fois la même), type, texte, appareils touchés. */
class SentNotification extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = ['key', 'type', 'title', 'body', 'url', 'delivered'];

    protected function casts(): array
    {
        return ['created_at' => 'immutable_datetime'];
    }
}
