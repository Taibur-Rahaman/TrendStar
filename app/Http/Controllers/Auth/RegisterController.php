<?php

namespace App\Http\Controllers\Auth;

use App\Domain\Referral\ReferralLedgerService;
use App\Domain\Referral\SourceAttributionService;
use App\Enums\Mode;
use App\Http\Controllers\Controller;
use App\Http\Requests\RegisterRequest;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

class RegisterController extends Controller
{
    public function create(Request $request): View
    {
        $intent = Mode::tryFrom((string) $request->query('as')) ?? Mode::Creator;

        return view('auth.register', ['intent' => $intent]);
    }

    public function store(RegisterRequest $request): RedirectResponse
    {
        $data = $request->validated();

        // The intent picked at sign-up becomes the default mode. It can be switched any time.
        $user = User::create([
            'name' => $data['name'],
            'email' => $data['email'] ?? null,
            'phone' => $data['phone'] ?? null,
            'password' => $data['password'],
            'active_mode' => $data['intent'],
        ]);

        // The "Where did you hear?" answer is mandatory at signup: store
        // it once, neutrally. Nothing here matches a referrer, pays
        // anyone, or touches money — it is only the stored answer.
        app(SourceAttributionService::class)->record($user, SourceAttributionService::CONTEXT_SIGNUP, [
            'source' => $data['source'],
            'friend_name' => $data['friend_name'] ?? null,
            'friend_phone' => $data['friend_phone'] ?? null,
        ]);

        // Brief 8c: keep the invite code the visitor arrived with, so the
        // light view and the brand binding still work in a later session.
        $invite = $request->session()->get('signup_referral_code');
        if (is_string($invite) && app(ReferralLedgerService::class)->findCode($invite) !== null) {
            $user->forceFill(['signup_invite_code' => mb_strtoupper(trim($invite))])->save();
        }

        Auth::login($user);
        $request->session()->regenerate();

        return redirect()->route('dashboard')->with('status', 'Welcome to TrendStar.');
    }
}
