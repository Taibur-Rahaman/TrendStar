<?php

namespace App\Http\Controllers;

use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** Brief 6: account settings — mode, language note, in-app notification switches and recent notifications. */
class SettingsController extends Controller
{
    public function show(Request $request): View
    {
        $user = $request->user();

        return view('settings.index', [
            'user' => $user,
            'preferences' => User::NOTIFICATION_PREFERENCES,
            'notifications' => $user->notifications()->latest()->take(15)->get(),
        ]);
    }

    public function updateNotifications(Request $request): RedirectResponse
    {
        $request->validate([
            'notify' => ['nullable', 'array'],
            'notify.*' => ['in:1'],
        ]);

        $chosen = (array) $request->input('notify', []);
        $prefs = [];
        foreach (array_keys(User::NOTIFICATION_PREFERENCES) as $key) {
            $prefs[$key] = isset($chosen[$key]);
        }

        $request->user()->forceFill(['notification_preferences' => $prefs])->save();

        return redirect()->to(route('settings.index').'#notifications')->with('status', 'Notification settings saved.');
    }

    public function markNotificationsRead(Request $request): RedirectResponse
    {
        $request->user()->unreadNotifications()->update(['read_at' => now()]);

        return redirect()->to(route('settings.index').'#notifications');
    }
}
