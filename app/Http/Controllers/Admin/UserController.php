<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AdminAuditLog;
use App\Models\Deal;
use App\Models\User;
use App\Services\Admin\UserModeration;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use InvalidArgumentException;

/** Brief 8a #70-73: user list, search, profile view, ban / suspend / hold / undo. */
class UserController extends Controller
{
    public function index(Request $request): View
    {
        $q = trim((string) $request->query('q', ''));
        $standing = (string) $request->query('standing', '');

        $users = User::query()
            ->with(['creatorProfile', 'brandProfile'])
            ->when($q !== '', function ($query) use ($q) {
                $query->where(function ($w) use ($q) {
                    $w->where('name', 'like', "%{$q}%")
                        ->orWhere('email', 'like', "%{$q}%")
                        ->orWhere('phone', 'like', "%{$q}%");
                    if (ctype_digit($q)) {
                        $w->orWhere('id', (int) $q);
                    }
                });
            })
            ->when(in_array($standing, ['banned', 'suspended', 'held'], true), fn ($query) => $query->where('moderation_status', $standing))
            ->latest('id')
            ->paginate(25)
            ->withQueryString();

        return view('admin.users.index', ['users' => $users, 'q' => $q, 'standing' => $standing]);
    }

    public function show(User $user): View
    {
        $user->load(['creatorProfile', 'brandProfile']);

        return view('admin.users.show', [
            'user' => $user,
            'deals' => Deal::query()
                ->where('brand_user_id', $user->id)
                ->orWhere('creator_user_id', $user->id)
                ->latest('id')->limit(20)->get(),
            'history' => AdminAuditLog::query()
                ->where('target_type', User::class)->where('target_id', $user->id)
                ->with(['admin' => fn ($q) => $q->withTrashed()])->latest('id')->limit(20)->get(),
        ]);
    }

    public function moderate(Request $request, User $user, UserModeration $moderation): RedirectResponse
    {
        $data = $request->validate([
            'action' => ['required', 'in:'.implode(',', UserModeration::ACTIONS)],
            'reason' => ['required', 'string', 'min:3', 'max:500'],
            'days' => ['nullable', 'required_if:action,suspend', 'integer', 'min:1', 'max:365'],
        ]);

        try {
            $moderation->apply($user, $data['action'], $data['reason'], isset($data['days']) ? (int) $data['days'] : null, $request->user('admin'), $request->ip());
        } catch (InvalidArgumentException $e) {
            return back()->withErrors(['action' => $e->getMessage()]);
        }

        $done = ['ban' => 'banned', 'suspend' => 'suspended', 'hold' => 'put on hold'][$data['action']];

        return redirect()->route('admin.users.show', $user)->with('status', "Account {$done}.");
    }

    public function lift(Request $request, User $user, UserModeration $moderation): RedirectResponse
    {
        $data = $request->validate([
            'reason' => ['required', 'string', 'min:3', 'max:500'],
        ]);

        $moderation->lift($user, $data['reason'], $request->user('admin'), $request->ip());

        return redirect()->route('admin.users.show', $user)->with('status', 'Account restored to normal.');
    }
}
