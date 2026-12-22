<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Support\SessionInvalidation;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password as PasswordRule;
use Illuminate\View\View;

/**
 * Reset a marketplace account password from an emailed token. The
 * password rule mirrors registration (RegisterRequest): at least
 * 8 characters, with letters and numbers. A token is single-use and
 * expires after 60 minutes, per the password broker config.
 */
class ResetPasswordController extends Controller
{
    public function create(Request $request, string $token): View
    {
        return view('auth.reset-password', [
            'token' => $token,
            'email' => (string) $request->query('email', ''),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $request->validate([
            'token' => ['required', 'string'],
            'email' => ['required', 'email', 'max:190'],
            'password' => ['required', 'confirmed', PasswordRule::min(8)->letters()->numbers()],
        ]);

        $resetUserId = null;
        $status = Password::reset(
            [
                // Accounts store lowercased emails; broker lookup is exact.
                'email' => Str::lower(trim((string) $request->input('email'))),
                'password' => $request->input('password'),
                'password_confirmation' => $request->input('password_confirmation'),
                'token' => $request->input('token'),
            ],
            function ($user, string $password) use (&$resetUserId): void {
                $resetUserId = $user->id;
                $user->forceFill([
                    'password' => $password,
                    'remember_token' => Str::random(60),
                ])->save();
            }
        );

        if ($status === Password::PASSWORD_RESET && $resetUserId !== null) {
            // A reset must end the account's other signed-in sessions
            // (e.g. after a suspected compromise), not just rotate the
            // remember token — same rule as the admin password reset.
            SessionInvalidation::forgetGuardSessions('web', (int) $resetUserId);
        }

        if ($status !== Password::PASSWORD_RESET) {
            return back()->withInput($request->only('email'))->withErrors(['email' => __($status)]);
        }

        return redirect()->route('login')->with('status', 'Your password was reset. Log in with your new password.');
    }
}
