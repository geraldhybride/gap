<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;

/**
 * Réglage de GAP (clé => valeur JSON). Ex. « security.bypass » : empreinte du lien de secours.
 */
class AppSetting extends Model
{
    protected $primaryKey = 'key';

    public $incrementing = false;

    protected $keyType = 'string';

    protected $fillable = ['key', 'value'];

    private const CACHE_KEY = 'app_settings';

    public static function get(string $key, mixed $default = null): mixed
    {
        // memo() (0.21.2) : lu une fois par requête, au lieu d'une requête au cache (en base) à chaque appel.
        $all = Cache::memo()->rememberForever(self::CACHE_KEY, fn () => self::query()->pluck('value', 'key')->all());

        return array_key_exists($key, $all) ? json_decode((string) $all[$key], true) : $default;
    }

    public static function put(string $key, mixed $value): void
    {
        self::query()->updateOrCreate(['key' => $key], ['value' => json_encode($value)]);
        Cache::memo()->forget(self::CACHE_KEY);
    }
}
