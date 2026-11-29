<?php

namespace App\Http\Middleware;

use App\Services\AuditService;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;
use Symfony\Component\HttpFoundation\Response;

class SecurityHeadersMiddleware
{
    /**
     * Suspicious attack/probe signatures in request path or query string (WAF layer).
     */
    private const SUSPICIOUS_PATTERNS = [
        'path_traversal' => '/(\.\.[\/\\\\]|%2e%2e|%252e%252e|\x00)/i',
        'sensitive_probe' => '/(^|\/)(\.env|\.git|\.htaccess|\.htpasswd|composer\.(json|lock)|phpunit\.xml|wp-login\.php|wp-admin|xmlrpc\.php|phpmyadmin|artisan|server\.php)(\/|$|\?)/i',
        'sqli_probe' => '/(union\s+(all\s+)?select|information_schema|sleep\s*\(|benchmark\s*\(|waitfor\s+delay|into\s+outfile|load_file\s*\()/i',
        'xss_probe' => '/(<script\b|%3cscript\b|javascript:|on(error|load|mouseover|click)\s*=|<iframe\b)/i',
    ];

    /**
     * Handle an incoming request and apply WAF checks, HTTPS/canonical redirection, and security headers.
     */
    public function handle(Request $request, Closure $next): Response
    {
        // 0. Lightweight WAF & Suspicious Activity Detection on URI + Query String
        $rawUri = (string) $request->getRequestUri();
        $rawTarget = urldecode(rawurldecode($rawUri));
        foreach (self::SUSPICIOUS_PATTERNS as $rule => $pattern) {
            if (preg_match($pattern, $rawTarget) || preg_match($pattern, $rawUri)) {
                $ip = (string) $request->ip();
                $alertKey = 'waf-offense:' . $ip;
                RateLimiter::hit($alertKey, 600);
                $offenseCount = RateLimiter::attempts($alertKey);

                try {
                    $actor = auth()->check() ? auth()->user() : null;
                    AuditService::log('security_suspicious_request_blocked', $actor, null, [
                        'rule' => $rule,
                        'uri' => mb_substr($rawTarget, 0, 300),
                        'method' => $request->method(),
                        'ip' => $ip,
                        'user_agent' => mb_substr((string) $request->userAgent(), 0, 200),
                        'offense_count_10m' => $offenseCount,
                    ]);
                } catch (\Throwable) {
                    // Never fail blocking even if DB is unavailable
                }

                Log::warning("WAF blocked suspicious request [{$rule}] from {$ip}: " . mb_substr($rawTarget, 0, 200));

                abort(403, 'تم حظر الطلب تلقائياً لاحتوائه على نمط غير آمن.');
            }
        }

        // 1. Force HTTPS redirect in production or when configured, unless running in local test environment
        if (!app()->environment('testing')) {
            $isSecure = $request->secure() || $request->header('X-Forwarded-Proto') === 'https';
            $forceHttps = config('app.env') === 'production' || env('FORCE_HTTPS', false);

            if ($forceHttps && !$isSecure) {
                return redirect()->secure($request->getRequestUri(), 301);
            }

            // 1b. Canonical host 301 redirect (consolidate thiqa.me/app -> https://darak.thiqa.me)
            // so Google Search indexes ONLY darak.thiqa.me (never thiqa.me/app or Vercel).
            $canonicalUrl = rtrim((string) config('app.url', ''), '/');
            $canonicalHost = strtolower((string) parse_url($canonicalUrl, PHP_URL_HOST));
            $requestHost = strtolower((string) $request->getHost());

            if (
                $canonicalHost !== ''
                && str_starts_with($canonicalUrl, 'https://')
                && !in_array($requestHost, [$canonicalHost, 'localhost', '127.0.0.1'], true)
            ) {
                $isNonRedirectPath = $request->is(
                    'sw.js',
                    'manifest.json',
                    'manifest-client.json',
                    'csrf-token',
                    'api/*',
                    'client/api/*',
                    'investor/api/*',
                    'storage/*',
                    'google*.html'
                );

                if (in_array($request->method(), ['GET', 'HEAD'], true) && !$isNonRedirectPath) {
                    $pathInfo = $request->getPathInfo();
                    $target = $canonicalUrl . ($pathInfo === '/' ? '' : $pathInfo);
                    if ($qs = $request->getQueryString()) {
                        $target .= '?' . $qs;
                    }
                    return redirect()->away($target, 301);
                }
            }
        }

        $response = $next($request);

        // Prevent search engines from indexing any non-canonical host responses (e.g. thiqa.me/app)
        if (!app()->environment('testing')) {
            $canonicalHost = strtolower((string) parse_url((string) config('app.url', ''), PHP_URL_HOST));
            $requestHost = strtolower((string) $request->getHost());
            if ($canonicalHost !== '' && !in_array($requestHost, [$canonicalHost, 'localhost', '127.0.0.1'], true)) {
                $response->headers->set('X-Robots-Tag', 'noindex, nofollow');
            }
        }

        // 2. Set industry-standard HTTP security headers
        @header_remove('X-Powered-By');
        $response->headers->remove('X-Powered-By');
        $response->headers->set('X-Content-Type-Options', 'nosniff');
        $response->headers->set('X-Frame-Options', 'SAMEORIGIN');
        $response->headers->set('X-XSS-Protection', '1; mode=block');
        $response->headers->set('Referrer-Policy', 'strict-origin-when-cross-origin');
        $response->headers->set('Permissions-Policy', 'camera=(), microphone=(), geolocation=(self), payment=()');
        $response->headers->set('Cross-Origin-Opener-Policy', 'same-origin');

        // Content Security Policy (strict object/base/frame-ancestors/form-action while supporting Tailwind CDN, Fonts & PWA)
        $csp = implode('; ', [
            "default-src 'self'",
            "script-src 'self' 'unsafe-inline' 'unsafe-eval' https://cdn.tailwindcss.com https://cdnjs.cloudflare.com",
            "style-src 'self' 'unsafe-inline' https://fonts.googleapis.com https://cdnjs.cloudflare.com",
            "font-src 'self' https://fonts.gstatic.com https://cdnjs.cloudflare.com data:",
            "img-src 'self' data: blob: https:",
            "media-src 'self' blob: https:",
            "connect-src 'self' https:",
            "worker-src 'self'",
            "manifest-src 'self'",
            "object-src 'none'",
            "base-uri 'self'",
            "form-action 'self'",
            "frame-ancestors 'self'",
        ]);
        $response->headers->set('Content-Security-Policy', $csp);

        // Only enforce HSTS when on HTTPS
        if ($request->secure() || $request->header('X-Forwarded-Proto') === 'https' || config('app.env') === 'production') {
            $response->headers->set('Strict-Transport-Security', 'max-age=31536000; includeSubDomains; preload');
        }

        // Clean up any legacy 'dark_rental_session' cookies on older paths (/app, /app/, /)
        // when the application has rotated to a clean session cookie name.
        $activeCookie = (string) config('session.cookie', 'dark_rental_session');
        if ($activeCookie !== 'dark_rental_session' && $request->cookies->has('dark_rental_session')) {
            $isHttps = $request->secure() || $request->header('X-Forwarded-Proto') === 'https' || config('app.env') === 'production';
            foreach (['/app', '/app/', '/'] as $legacyPath) {
                $response->headers->setCookie(
                    cookie('dark_rental_session', '', -2628000, $legacyPath, null, $isHttps, true, false, 'lax')
                );
            }
        }

        return $response;
    }
}
