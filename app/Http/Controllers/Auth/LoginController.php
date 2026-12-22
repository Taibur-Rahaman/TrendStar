<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Http\Middleware\EnforceAccountStanding;
use App\Support\Phone;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/** Sign in with email OR phone + password. No social login required. */
class LoginController extends Controller
{
    public function create(): View
    {
        return view('auth.login');
    }

    public function store(Request $request): RedirectResponse
    {
        $request->validate([
            'login' => ['required', 'string', 'max:190'],
            'password' => ['required', 'string'],
        ]);

        $login = trim((string) $request->input('login'));
        // Key the limiter on the same normalized identity the credential
        // lookup uses, so phone format variants of one number (01...,
        // +8801..., spaced/dashed) share a single attempt bucket instead
        // of each getting its own.
        $identity = Phone::looksLikePhone($login)
            ? (Phone::normalize($login) ?? Str::lower($login))
            : Str::lower($login);
        $key = 'login:'.$identity.'|'.$request->ip();

        if (RateLimiter::tooManyAttempts($key, 5)) {
            throw ValidationException::withMessages([
                'login' => 'Too many attempts. Try again in '.RateLimiter::availableIn($key).' seconds.',
            ]);
        }

        $credentials = Phone::looksLikePhone($login)
            ? ['phone' => Phone::normalize($login) ?? $login]
            : ['email' => Str::lower($login)];
        $credentials['password'] = (string) $request->input('password');

        if (! Auth::attempt($credentials, $request->boolean('remember'))) {
            RateLimiter::hit($key, 60);
            throw ValidationException::withMessages([
                'login' => 'These details do not match an account.',
            ]);
        }

        // Brief 8a: banned and suspended accounts cannot sign in.
        $user = Auth::user();
        if ($user->isLoginBlocked()) {
            Auth::guard('web')->logout();
            throw ValidationException::withMessages([
                'login' => EnforceAccountStanding::blockedMessage($user),
            ]);
        }

        RateLimiter::clear($key);
        $request->session()->regenerate();

        return redirect()->intended(route('dashboard'));
    }

    public function destroy(Request $request): RedirectResponse
    {
        Auth::guard('web')->logout();
        // Both guards share one session. Full invalidation would also
        // sign out a concurrent admin session, so when an admin is
        // signed in, rotate the session id (keeping its data) instead.
        if (Auth::guard('admin')->check()) {
            $request->session()->regenerate();
        } else {
            $request->session()->invalidate();
        }
        $request->session()->regenerateToken();

        return redirect()->route('home');
    }
}
