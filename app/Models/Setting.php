<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schema;

class Setting extends Model
{
    public const CACHE_KEY = 'darak:settings:all';

    protected $fillable = ['key', 'value', 'description'];

    protected static function booted(): void
    {
        static::saved(fn () => self::clearCache());
        static::deleted(fn () => self::clearCache());
    }

    /**
     * Load all settings from distributed cache (Redis on production) instead of hitting DB on every request.
     *
     * @return array<string, mixed>
     */
    public static function allCached(): array
    {
        try {
            return Cache::remember(self::CACHE_KEY, 3600, function (): array {
                if (!Schema::hasTable('settings')) {
                    return [];
                }
                return static::query()->pluck('value', 'key')->all();
            });
        } catch (\Throwable) {
            return static::query()->pluck('value', 'key')->all();
        }
    }

    public static function getValue(string $key, $default = null)
    {
        $all = self::allCached();
        return array_key_exists($key, $all) ? $all[$key] : $default;
    }

    public static function setValue(string $key, $value, ?string $description = null): void
    {
        static::updateOrCreate(['key' => $key], ['value' => $value, 'description' => $description ?? '']);
        self::clearCache();
    }

    public static function clearCache(): void
    {
        try {
            Cache::forget(self::CACHE_KEY);
        } catch (\Throwable) {
            // Ignore cache clearing errors during boot/migrations
        }
    }
}
