<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Illuminate\View\View;

/**
 * Email a password-reset link to a marketplace account. No user
 * enumeration: an unknown email gets the same success response as a
 * known one, so the existence of an account cannot be probed here.
 */
class ForgotPasswordController extends Controller
{
    public function create(): View
    {
        return view('auth.forgot-password');
    }

    public function store(Request $request): RedirectResponse
    {
        $request->validate([
            'email' => ['required', 'email', 'max:190'],
        ]);

        // Accounts store lowercased emails and the broker lookup is
        // exact, so normalize the same way login/registration do.
        Password::sendResetLink(['email' => Str::lower(trim((string) $request->input('email')))]);

        return back()->with('status', 'If an account exists for that email, we sent a password reset link.');
    }
}
