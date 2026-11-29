<?php
namespace App\Http\Middleware;

use App\Services\AuditService;
use Closure;
use Illuminate\Http\Request;

class AdminMiddleware
{
    public function handle(Request $request, Closure $next)
    {
        if (!auth()->check()) {
            return redirect()->guest(route('login'))
                ->with('warning', 'يرجى تسجيل الدخول بحساب مسؤول للوصول إلى لوحة الإدارة.');
        }

        if (!auth()->user()->is_active) {
            $user = auth()->user();
            AuditService::log('security_inactive_session_terminated', $user, null, [
                'user_id' => $user->id,
                'role' => $user->role,
                'ip' => $request->ip(),
            ]);
            auth()->logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return redirect()->route('login')
                ->withErrors(['email' => 'تم تعطيل هذا الحساب. يرجى التواصل مع الإدارة.']);
        }

        if (!auth()->user()->isAdmin()) {
            AuditService::log('security_unauthorized_admin_access', auth()->user(), null, [
                'user_id' => auth()->id(),
                'role' => auth()->user()->role,
                'email' => auth()->user()->email,
                'attempted_url' => $request->fullUrl(),
                'ip' => $request->ip(),
                'user_agent' => $request->userAgent(),
            ]);

            abort(403, 'غير مصرح لك بالوصول إلى لوحة الإدارة المحمية.');
        }

        $response = $next($request);
        $response->headers->set('X-Robots-Tag', 'noindex, nofollow');
        $response->headers->set('Cache-Control', 'no-store, no-cache, must-revalidate, max-age=0, private');

        return $response;
    }
}
