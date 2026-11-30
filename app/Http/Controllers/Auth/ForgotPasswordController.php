<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Jobs\ProcessPasswordResetRequestJob;
use App\Services\AuditService;
use App\Services\PasswordResetService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;

class ForgotPasswordController extends Controller
{
    /**
     * Show initial form to request a secure password reset link.
     */
    public function showResetForm()
    {
        return view('auth.forgot-password');
    }

    /**
     * Request a password reset link with:
     * - Dual distributed Redis rate limiting (3/hr per email, 10/hr per IP)
     * - Zero Email Enumeration (no exists:users check, unified 200 OK & identical message)
     * - Zero Timing Attack (async Queue Job dispatch; zero DB lookup or SMTP in HTTP thread)
     */
    public function sendOtp(Request $request)
    {
        if ($request->has('email')) {
            $request->merge(['email' => Str::lower(trim((string) $request->input('email')))]);
        }

        // Strict format validation ONLY — NEVER validate `exists:users,email` (prevents enumeration)
        $validated = $request->validate([
            'email' => 'required|email|max:255',
        ], [
            'email.required' => 'يرجى إدخال البريد الإلكتروني.',
            'email.email' => 'صيغة البريد الإلكتروني غير صحيحة.',
            'email.max' => 'البريد الإلكتروني طويل جداً.',
        ]);

        $emailLower = Str::lower(trim($validated['email']));
        $ip = (string) $request->ip();

        // Dual distributed Redis-backed rate limiting:
        // 1) Max 10 requests / hour per IP
        // 2) Max 3 requests / hour per email (hashed key to avoid PII in cache keys)
        $ipKey = 'pwd-reset:ip:' . $ip;
        $emailKey = 'pwd-reset:email:' . hash('sha256', $emailLower);

        if (RateLimiter::tooManyAttempts($ipKey, 10) || RateLimiter::tooManyAttempts($emailKey, 3)) {
            $seconds = max(RateLimiter::availableIn($ipKey), RateLimiter::availableIn($emailKey));

            AuditService::log('security_pwd_reset_rate_limited', null, null, [
                'email_hash' => hash('sha256', $emailLower),
                'ip' => $ip,
                'lockout_seconds' => $seconds,
            ]);

            $limitMsg = "تم تجاوز الحد الأقصى لطلبات استعادة كلمة المرور. يرجى الانتظار {$seconds} ثانية قبل المحاولة مرة أخرى.";

            if ($request->expectsJson() || $request->wantsJson()) {
                return response()->json([
                    'status' => 'rate_limited',
                    'message' => $limitMsg,
                    'retry_after' => $seconds,
                ], 429);
            }

            return response()
                ->view('auth.forgot-password', ['rateLimitError' => $limitMsg], 429);
        }

        RateLimiter::hit($ipKey, 3600);
        RateLimiter::hit($emailKey, 3600);

        // Offload user lookup, 32-byte CSPRNG token generation/hashing, and SMTP delivery
        // completely to the background Queue Worker for constant-time HTTP response (~30ms).
        ProcessPasswordResetRequestJob::dispatch($emailLower, $ip);

        // Unified HTTP 200 OK + exact same generic message for existing & non-existing emails
        if ($request->expectsJson() || $request->wantsJson()) {
            return response()->json([
                'status' => 'ok',
                'message' => PasswordResetService::UNIFIED_RESPONSE_MESSAGE,
            ], 200);
        }

        return response()->view('auth.forgot-password', [
            'unifiedSuccess' => PasswordResetService::UNIFIED_RESPONSE_MESSAGE,
        ], 200);
    }

    /**
     * Show secure password reset form opened from the emailed 256-bit reset link.
     */
    public function showVerifyForm(Request $request)
    {
        $email = Str::lower(trim((string) $request->query('email', '')));
        $token = strtolower(trim((string) $request->query('token', '')));
        $hasValidLink = $email !== '' && preg_match('/^[a-f0-9]{64}$/', $token) === 1;

        return view('auth.verify-otp', compact('email', 'token', 'hasValidLink'));
    }

    /**
     * Verify 32-byte SHA-256 hashed reset token, enforce 15m TTL & single-use,
     * hash new password with Argon2id, and revoke ALL active sessions & remember tokens.
     */
    public function verifyOtpAndReset(Request $request)
    {
        if ($request->has('email')) {
            $request->merge(['email' => Str::lower(trim((string) $request->input('email')))]);
        }

        $validated = $request->validate([
            'email' => 'required|email|max:255',
            'token' => ['required', 'string', 'size:64', 'regex:/^[a-f0-9]{64}$/i'],
            'password' => 'required|string|min:8|max:128|confirmed',
        ], [
            'email.required' => 'البريد الإلكتروني مطلوب.',
            'email.email' => 'صيغة البريد الإلكتروني غير صحيحة.',
            'token.required' => 'رابط إعادة التعيين غير صالح أو ناقص.',
            'token.size' => 'رابط إعادة التعيين غير صالح.',
            'token.regex' => 'رابط إعادة التعيين غير صالح.',
            'password.required' => 'كلمة المرور الجديدة مطلوبة.',
            'password.min' => 'كلمة المرور يجب ألا تقل عن 8 خانات.',
            'password.max' => 'كلمة المرور طويلة جداً.',
            'password.confirmed' => 'تأكيد كلمة المرور غير متطابق.',
        ]);

        $emailLower = Str::lower(trim($validated['email']));
        $ip = (string) $request->ip();

        $ipSubmitKey = 'pwd-reset-submit:ip:' . $ip;
        $emailSubmitKey = 'pwd-reset-submit:email:' . hash('sha256', $emailLower);

        if (RateLimiter::tooManyAttempts($ipSubmitKey, 10) || RateLimiter::tooManyAttempts($emailSubmitKey, 5)) {
            $seconds = max(RateLimiter::availableIn($ipSubmitKey), RateLimiter::availableIn($emailSubmitKey));

            AuditService::log('security_brute_force_blocked', null, null, [
                'type' => 'password_reset_submit_lockout',
                'email_hash' => hash('sha256', $emailLower),
                'ip' => $ip,
                'lockout_seconds' => $seconds,
            ]);

            $msg = "تم حظر محاولات إعادة التعيين مؤقتاً لتكرار الأخطاء. يرجى الانتظار {$seconds} ثانية.";
            if ($request->expectsJson() || $request->wantsJson()) {
                return response()->json(['status' => 'rate_limited', 'message' => $msg], 429);
            }

            return back()
                ->withInput($request->except(['password', 'password_confirmation']))
                ->withErrors(['token' => $msg]);
        }

        $user = PasswordResetService::verifyAndConsumeToken(
            $emailLower,
            $validated['token'],
            $validated['password'],
            $ip
        );

        if (!$user) {
            RateLimiter::hit($ipSubmitKey, 900);
            RateLimiter::hit($emailSubmitKey, 900);

            AuditService::log('security_invalid_reset_token', null, null, [
                'email_hash' => hash('sha256', $emailLower),
                'ip' => $ip,
            ]);

            $genericError = 'رابط إعادة تعيين كلمة المرور غير صالح أو منتهي الصلاحية (صالح لمدة 15 دقيقة ولمرة واحدة فقط). يرجى طلب رابط جديد.';
            if ($request->expectsJson() || $request->wantsJson()) {
                return response()->json(['status' => 'invalid_token', 'message' => $genericError], 422);
            }

            return back()
                ->withInput($request->except(['password', 'password_confirmation']))
                ->withErrors(['token' => $genericError]);
        }

        RateLimiter::clear($ipSubmitKey);
        RateLimiter::clear($emailSubmitKey);

        if ($request->hasSession()) {
            $request->session()->invalidate();
            $request->session()->regenerateToken();
        }

        $successMsg = 'تم تغيير كلمة المرور بنجاح وتسجيل الخروج من جميع الأجهزة الأخرى للأمان. يمكنك الآن تسجيل الدخول بكلمة المرور الجديدة.';

        if ($request->expectsJson() || $request->wantsJson()) {
            return response()->json(['status' => 'ok', 'message' => $successMsg], 200);
        }

        return redirect()->route('login')->with('success', $successMsg);
    }
}
