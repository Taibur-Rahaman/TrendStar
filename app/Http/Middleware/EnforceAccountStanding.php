<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Brief 8a: applies admin moderation on every web request.
 *   banned / suspended — signed out at once, back to the login page
 *   held               — may read (GET/HEAD), may not change anything
 *                        except signing out, switching mode, settings
 *                        and replying on a support issue
 */
class EnforceAccountStanding
{
    /** Route names a held account may still POST/PATCH to. */
    private const HELD_ALLOWED = [
        'logout',
        'mode.update',
        'settings.*',
        'crm.comments.store',
        'brand.crm.store',
    ];

    public function handle(Request $request, Closure $next): Response
    {
        $user = Auth::guard('web')->user();

        if ($user === null || $request->is('admin', 'admin/*')) {
            return $next($request);
        }

        if ($user->isLoginBlocked()) {
            Auth::guard('web')->logout();
            // Shared session: do not sign out a concurrent admin session.
            if (Auth::guard('admin')->check()) {
                $request->session()->regenerate();
            } else {
                $request->session()->invalidate();
            }
            $request->session()->regenerateToken();

            return redirect()->route('login')->withErrors([
                'login' => self::blockedMessage($user),
            ]);
        }

        if ($user->isHeld() && ! $request->isMethodSafe() && ! $request->routeIs(...self::HELD_ALLOWED)) {
            return back()->with('status', 'Your account is on hold. You can look around, but posting, applying and hiring are paused. Contact support if you think this is a mistake.');
        }

        return $next($request);
    }

    public static function blockedMessage($user): string
    {
        if ($user->standing() === 'suspended') {
            return 'This account is suspended until '.$user->moderation_until->format('d M Y, H:i').'.';
        }

        return 'This account has been closed by TrendStar. Contact support if you think this is a mistake.';
    }
}
