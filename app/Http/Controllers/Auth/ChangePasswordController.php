<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Support\SessionInvalidation;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password as PasswordRule;
use Illuminate\View\View;

/**
 * Change the signed-in marketplace account's password. Until now a
 * signed-in user could only use the emailed reset flow. The password
 * rule mirrors registration (RegisterRequest) and reset
 * (ResetPasswordController): at least 8 characters, with letters and
 * numbers. Mirrors the admin own-password change: current-password
 * check, remember token rotated, and the account's other web sessions
 * ended while the current session stays signed in.
 */
class ChangePasswordController extends Controller
{
    public function edit(): View
    {
        return view('settings.password');
    }

    public function update(Request $request): RedirectResponse
    {
        $user = $request->user();
        $data = $request->validate([
            'current_password' => ['required', 'string'],
            'password' => ['required', 'confirmed', PasswordRule::min(8)->letters()->numbers()],
        ]);

        if (! Hash::check($data['current_password'], $user->password)) {
            return back()->withErrors(['current_password' => 'Your current password is not right.']);
        }

        $user->forceFill([
            'password' => $data['password'],
            'remember_token' => Str::random(60),
        ])->save();

        // Same rule as a password reset: end the account's other
        // signed-in sessions, keeping only the current one.
        SessionInvalidation::forgetGuardSessions('web', (int) $user->id, $request->session()->getId());

        return redirect()->route('settings.index')->with('status', 'Your password was changed.');
    }
}
