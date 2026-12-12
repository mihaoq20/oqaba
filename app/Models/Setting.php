<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;

class Setting extends Model
{
    use HasFactory;

    protected $fillable = ['key', 'value'];

    /**
     * Cache key for the full settings map.
     */
    public const CACHE_KEY = 'oqaba.settings.map';

    /**
     * Get all settings as a key => value map, backed by cache
     * (TTL 1 hour; explicitly flushed on every write).
     */
    public static function allCached(): array
    {
        return Cache::remember(self::CACHE_KEY, 3600, function () {
            return static::query()->pluck('value', 'key')->all();
        });
    }

    /**
     * Get a setting value by key (cached).
     */
    public static function get(string $key, $default = null)
    {
        return static::allCached()[$key] ?? $default;
    }

    /**
     * Set a setting value and invalidate the cache.
     */
    public static function set(string $key, $value): void
    {
        static::updateOrCreate(['key' => $key], ['value' => $value]);
        Cache::forget(self::CACHE_KEY);
    }
}
