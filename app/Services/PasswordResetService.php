<?php

namespace App\Services;

use App\Mail\PasswordResetLinkMail;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

class PasswordResetService
{
    /**
     * Strict short expiration window (15 minutes max).
     */
    public const TOKEN_TTL_MINUTES = 15;

    /**
     * Unified generic response returned regardless of whether email exists (prevents enumeration).
     */
    public const UNIFIED_RESPONSE_MESSAGE = 'إذا كان هذا البريد الإلكتروني مسجلاً لدينا، فقد تم إرسال رابط آمن لإعادة تعيين كلمة المرور إليه (صالح لمدة 15 دقيقة فقط). يرجى مراجعة صندوق الوارد أو الرسائل غير المرغوب فيها.';

    /**
     * Generate a cryptographically secure 32-byte (256-bit / 64 hex chars) token using CSPRNG.
     */
    public static function generateRawToken(): string
    {
        return bin2hex(random_bytes(32));
    }

    /**
     * One-way cryptographic SHA-256 hash stored in DB (never store plaintext token).
     */
    public static function hashToken(string $rawToken): string
    {
        return hash('sha256', strtolower(trim($rawToken)));
    }

    /**
     * Issue a hashed 256-bit reset token and deliver the raw link via email.
     *
     * @param  bool  $throwOnMailFailure  Set true inside async queue workers to trigger automatic retries.
     */
    public static function issueAndDeliver(string $normalizedEmail, ?string $ip = null, bool $throwOnMailFailure = false): bool
    {
        $emailLower = Str::lower(trim($normalizedEmail));
        $user = User::whereRaw('LOWER(email) = ?', [$emailLower])->first();

        if (!$user || !$user->is_active) {
            return false;
        }

        $rawToken = self::generateRawToken();
        $tokenHash = self::hashToken($rawToken);
        $now = now();
        $expiresAt = $now->copy()->addMinutes(self::TOKEN_TTL_MINUTES);

        $payload = [
            'token' => $tokenHash,
            'created_at' => $now,
        ];
        if (Schema::hasColumn('password_reset_tokens', 'expires_at')) {
            $payload['expires_at'] = $expiresAt;
        }

        DB::table('password_reset_tokens')->updateOrInsert(
            ['email' => $user->email],
            $payload
        );

        $resetUrl = route('password.reset.form', [
            'token' => $rawToken,
            'email' => $user->email,
        ]);

        MailConfigService::apply();

        $canSend = app()->environment('testing')
            || config('mail.default') === 'array'
            || MailConfigService::isRealDeliveryConfigured();

        if (!$canSend) {
            Log::warning("Password reset requested for {$user->email} while SMTP is not configured (MAIL_MAILER=" . config('mail.default') . ").");
            return false;
        }

        try {
            Mail::to($user->email)->send(new PasswordResetLinkMail($resetUrl, $rawToken, $user->name, self::TOKEN_TTL_MINUTES));

            AuditService::log('password_reset_link_issued', $user, null, [
                'email' => $user->email,
                'ip' => $ip,
                'expires_at' => $expiresAt->toIso8601String(),
            ]);

            return true;
        } catch (\Throwable $e) {
            Log::error("Password reset email delivery failed for {$user->email}: " . $e->getMessage());
            AuditService::log('password_reset_mail_failed', $user, null, [
                'email' => $user->email,
                'ip' => $ip,
                'error' => mb_substr($e->getMessage(), 0, 300),
            ]);

            if ($throwOnMailFailure) {
                throw $e;
            }

            return false;
        }
    }

    /**
     * Atomically verify SHA-256 token hash, enforce TTL & single-use, hash new password with Argon2id,
     * rotate remember_token, and revoke ALL existing active sessions across all devices.
     */
    public static function verifyAndConsumeToken(
        string $normalizedEmail,
        string $rawToken,
        string $newPassword,
        ?string $ip = null
    ): ?User {
        $emailLower = Str::lower(trim($normalizedEmail));
        $trimmedToken = strtolower(trim($rawToken));

        // Strict format check: must be exactly 64 hex characters (32-byte CSPRNG)
        if (!preg_match('/^[a-f0-9]{64}$/', $trimmedToken)) {
            return null;
        }

        $incomingHash = self::hashToken($trimmedToken);

        return DB::transaction(function () use ($emailLower, $incomingHash, $newPassword, $ip): ?User {
            $record = DB::table('password_reset_tokens')
                ->whereRaw('LOWER(email) = ?', [$emailLower])
                ->lockForUpdate()
                ->first();

            if (!$record) {
                return null;
            }

            // Enforce strict 15-minute expiration (expires_at preferred, fallback to created_at + 15m)
            $expiresAt = !empty($record->expires_at)
                ? Carbon::parse($record->expires_at)
                : Carbon::parse($record->created_at)->addMinutes(self::TOKEN_TTL_MINUTES);

            if ($expiresAt->isPast()) {
                DB::table('password_reset_tokens')->whereRaw('LOWER(email) = ?', [$emailLower])->delete();
                return null;
            }

            // Constant-time comparison against stored SHA-256 hash
            if (!hash_equals((string) $record->token, $incomingHash)) {
                return null;
            }

            $user = User::whereRaw('LOWER(email) = ?', [$emailLower])->lockForUpdate()->first();
            if (!$user || !$user->is_active) {
                DB::table('password_reset_tokens')->whereRaw('LOWER(email) = ?', [$emailLower])->delete();
                return null;
            }

            // Strict single-use: immediately delete token inside same atomic transaction
            DB::table('password_reset_tokens')->whereRaw('LOWER(email) = ?', [$emailLower])->delete();

            // Hash new password strictly with Argon2id and rotate remember_token (refresh token equivalent)
            $user->forceFill([
                'password' => Hash::driver('argon2id')->make($newPassword),
                'remember_token' => Str::random(60),
            ])->save();

            // Global revocation: immediately kick out ALL active sessions across every device
            try {
                if (Schema::hasTable('sessions')) {
                    DB::table('sessions')->where('user_id', $user->id)->delete();
                }
            } catch (\Throwable) {
                // Safe fallback if sessions table is unavailable
            }

            AuditService::log('password_reset_completed_argon2id', $user, null, [
                'email' => $user->email,
                'ip' => $ip,
                'sessions_revoked' => true,
            ]);

            return $user;
        });
    }

    /**
     * Purge all expired password reset tokens (invoked by scheduled Cron command).
     */
    public static function purgeExpiredTokens(): int
    {
        $cutoff = now()->subMinutes(self::TOKEN_TTL_MINUTES);

        return DB::table('password_reset_tokens')
            ->where(function ($q) use ($cutoff) {
                if (Schema::hasColumn('password_reset_tokens', 'expires_at')) {
                    $q->where('expires_at', '<=', now())
                      ->orWhere(function ($sub) use ($cutoff) {
                          $sub->whereNull('expires_at')
                              ->where('created_at', '<=', $cutoff);
                      });
                } else {
                    $q->where('created_at', '<=', $cutoff);
                }
            })
            ->delete();
    }
}
