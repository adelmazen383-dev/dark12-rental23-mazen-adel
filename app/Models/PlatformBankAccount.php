<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;

class PlatformBankAccount extends Model
{
    public const ACTIVE_CACHE_KEY = 'darak:bank_accounts:active';

    protected $fillable = ['bank_name', 'account_name', 'iban', 'is_active'];
    protected $casts = ['is_active' => 'boolean'];

    protected static function booted(): void
    {
        static::saved(fn () => Cache::forget(self::ACTIVE_CACHE_KEY));
        static::deleted(fn () => Cache::forget(self::ACTIVE_CACHE_KEY));
    }

    public function scopeActive($query)
    {
        return $query->where('is_active', true);
    }

    public static function activeCached()
    {
        return Cache::remember(self::ACTIVE_CACHE_KEY, 1800, fn () => static::active()->get());
    }
}
