<?php

namespace App\Http\Controllers;

use App\Enums\Mode;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** The Creator | Brand switch in the top bar. Same account, different working mode. */
class ModeController extends Controller
{
    public function update(Request $request): RedirectResponse
    {
        $data = $request->validate(['mode' => ['required', Rule::enum(Mode::class)]]);

        $request->user()->forceFill(['active_mode' => $data['mode']])->save();

        return redirect()->route('dashboard');
    }
}
