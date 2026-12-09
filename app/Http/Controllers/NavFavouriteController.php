<?php

namespace App\Http\Controllers;

use App\Models\UserNavFavourite;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * The star toggle on each sidebar nav row: adds the item to the user's
 * favourites (shown as pill chips under the top bar) or removes it.
 * Keys are validated against the stable nav keys in the app shell; the
 * toggle only ever touches the signed-in user's own rows.
 */
class NavFavouriteController extends Controller
{
    public function toggle(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'key' => ['required', 'string', Rule::in(UserNavFavourite::KEYS)],
        ]);

        $user = $request->user();
        $existing = $user->navFavourites()->where('nav_key', $data['key'])->first();

        if ($existing) {
            $existing->delete();
        } else {
            $user->navFavourites()->create(['nav_key' => $data['key']]);
        }

        return back();
    }
}
