<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Admin;
use App\Services\Admin\AdminAudit;
use Illuminate\Auth\SessionGuard;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Throwable;

/**
 * Brief 8a #74, #75, #77: create, disable / re-enable admins, change and
 * reset passwords. Managing other admins is super-admin only (gate
 * "manage-admins"); any admin may change their own password.
 */
class AdminAccountController extends Controller
{
    public function index(Request $request): View
    {
        return view('admin.admins.index', [
            'admins' => Admin::withTrashed()->orderBy('id')->get(),
            'me' => $request->user('admin'),
            'canManage' => Gate::forUser($request->user('admin'))->allows('manage-admins'),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        Gate::forUser($request->user('admin'))->authorize('manage-admins');

        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'email', 'max:190', Rule::unique('admins', 'email')],
            'password' => ['required', 'string', 'min:12', 'max:200'],
            'is_super' => ['nullable', 'boolean'],
        ]);

        $admin = Admin::create([
            'name' => $data['name'],
            'email' => mb_strtolower($data['email']),
            'password' => $data['password'],
            'is_super' => (bool) ($data['is_super'] ?? false),
        ]);

        AdminAudit::log($request->user('admin'), 'admin.create', Admin::class, $admin->id, [
            'email' => $admin->email,
            'is_super' => $admin->is_super,
        ], $request->ip());

        return back()->with('status', "Admin {$admin->email} created.");
    }

    public function disable(Request $request, int $admin): RedirectResponse
    {
        Gate::forUser($request->user('admin'))->authorize('manage-admins');
        $target = Admin::findOrFail($admin);
        $data = $request->validate(['reason' => ['required', 'string', 'min:3', 'max:500']]);

        if ($target->id === $request->user('admin')->id) {
            return back()->withErrors(['reason' => 'You cannot disable your own account.']);
        }

        if ($target->is_super && Admin::query()->where('is_super', true)->count() <= 1) {
            return back()->withErrors(['reason' => 'The last super admin cannot be disabled.']);
        }

        $target->delete();

        AdminAudit::log($request->user('admin'), 'admin.disable', Admin::class, $target->id, ['reason' => $data['reason']], $request->ip());

        return back()->with('status', "Admin {$target->email} disabled. They can no longer sign in.");
    }

    public function enable(Request $request, int $admin): RedirectResponse
    {
        Gate::forUser($request->user('admin'))->authorize('manage-admins');
        $target = Admin::onlyTrashed()->findOrFail($admin);
        $data = $request->validate(['reason' => ['required', 'string', 'min:3', 'max:500']]);

        $target->restore();

        AdminAudit::log($request->user('admin'), 'admin.enable', Admin::class, $target->id, ['reason' => $data['reason']], $request->ip());

        return back()->with('status', "Admin {$target->email} re-enabled.");
    }

    /** Super admin sets a new password for another admin (#77 reset). */
    public function resetPassword(Request $request, int $admin): RedirectResponse
    {
        Gate::forUser($request->user('admin'))->authorize('manage-admins');
        $target = Admin::findOrFail($admin);
        $data = $request->validate(['password' => ['required', 'string', 'min:12', 'max:200', 'confirmed']]);

        $target->forceFill(['password' => $data['password'], 'remember_token' => null])->save();

        // L5: a reset must end the target's other sessions (e.g. after a
        // suspected compromise) — clearing remember_token alone leaves them
        // valid until they expire.
        $this->invalidateAdminSessions($target);

        AdminAudit::log($request->user('admin'), 'admin.password_reset', Admin::class, $target->id, null, $request->ip());

        return back()->with('status', "Password reset for {$target->email}.");
    }

    /**
     * Delete every database session that holds the target admin's login.
     * The sessions table stores the serialized session; the admin guard's
     * login key is `login_admin_<sha1(SessionGuard::class)>`. Best-effort:
     * if the table is missing (or the driver is not database) the password
     * reset itself has already succeeded.
     */
    private function invalidateAdminSessions(Admin $target): void
    {
        try {
            if (! Schema::hasTable('sessions')) {
                return;
            }

            $loginKey = 'login_admin_'.sha1(SessionGuard::class);

            foreach (DB::table('sessions')->select('id', 'payload')->get() as $row) {
                $data = @unserialize((string) $row->payload);
                if (is_array($data) && isset($data[$loginKey]) && (int) $data[$loginKey] === (int) $target->id) {
                    DB::table('sessions')->where('id', $row->id)->delete();
                }
            }
        } catch (Throwable) {
            // Session invalidation must never break the password reset.
        }
    }

    /** Any admin changes their own password (#77 change). */
    public function changeOwnPassword(Request $request): RedirectResponse
    {
        $me = $request->user('admin');
        $data = $request->validate([
            'current_password' => ['required', 'string'],
            'password' => ['required', 'string', 'min:12', 'max:200', 'confirmed'],
        ]);

        if (! Hash::check($data['current_password'], $me->password)) {
            return back()->withErrors(['current_password' => 'Your current password is not right.']);
        }

        $me->forceFill(['password' => $data['password']])->save();

        AdminAudit::log($me, 'admin.password_change', Admin::class, $me->id, null, $request->ip());

        return back()->with('status', 'Your password was changed.');
    }
}
