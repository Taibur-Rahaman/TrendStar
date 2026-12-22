<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Admin;
use App\Services\Admin\AdminAudit;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Throwable;
use Illuminate\View\View;

/** Separate admin sign-in on its own guard. Marketplace accounts cannot sign in here. */
class AuthController extends Controller
{
    public function create(): View
    {
        return view('admin.login');
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'email' => ['required', 'email'],
            'password' => ['required', 'string'],
        ]);

        $key = 'admin-login:'.Str::lower(trim($data['email'])).'|'.$request->ip();
        if (RateLimiter::tooManyAttempts($key, 5)) {
            throw ValidationException::withMessages(['email' => 'Too many attempts. Try again later.']);
        }

        if (! Auth::guard('admin')->attempt(['email' => Str::lower(trim($data['email'])), 'password' => $data['password']])) {
            RateLimiter::hit($key, 300);
            $this->auditFailedLogin(Str::lower(trim($data['email'])), $request->ip());
            throw ValidationException::withMessages(['email' => 'These details do not match an admin account.']);
        }

        RateLimiter::clear($key);
        $request->session()->regenerate();
        $admin = Auth::guard('admin')->user();
        $admin->forceFill(['last_login_at' => now()])->save();
        AdminAudit::log($admin, 'admin.login', Admin::class, $admin->id, null, $request->ip());

        return redirect()->intended(route('admin.dashboard'));
    }

    public function destroy(Request $request): RedirectResponse
    {
        $admin = Auth::guard('admin')->user();
        if ($admin !== null) {
            AdminAudit::log($admin, 'admin.logout', Admin::class, $admin->id, null, $request->ip());
        }
        Auth::guard('admin')->logout();
        // Rotate the session id on the way out (the pre-logout id was an
        // authenticated admin session id), but keep the session data:
        // both guards share one session, and full invalidation would
        // also sign out a concurrent marketplace session.
        $request->session()->regenerate();
        $request->session()->regenerateToken();

        return redirect()->route('admin.login');
    }

    /**
     * Audit a failed sign-in against a real admin account (including a
     * disabled one — the row exists, so the audit FK holds). Attempts
     * against unknown emails cannot be audited without a migration
     * (admin_audit_logs.admin_id is a non-nullable FK) and stay
     * unaudited. No credential material is ever recorded, the response
     * is identical either way, and auditing must never break sign-in.
     */
    private function auditFailedLogin(string $email, ?string $ip): void
    {
        try {
            $admin = Admin::withTrashed()->where('email', $email)->first();
            if ($admin !== null) {
                AdminAudit::log($admin, 'admin.login_failed', Admin::class, $admin->id, null, $ip);
            }
        } catch (Throwable) {
            // Auditing must never turn a failed login into a 500.
        }
    }
}
