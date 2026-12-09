<?php

namespace App\Http\Controllers;

use App\Models\Admin;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Validator;
use Illuminate\View\View;

/**
 * One-time setup page (temporary — removed by a follow-up patch after use).
 *
 * Runs the pending migrations and creates the first admin account without
 * SSH/Terminal. Every request must present a token matching SETUP_TOKEN
 * (see config/setup.php); anything else gets a 404 with no hint the route
 * exists. No token value is ever written into code, tests or comments.
 *
 * The page is a standalone view on purpose: the app shell queries the
 * user_nav_favourites table, so it 500s until the migration has run.
 */
class SetupOnceController extends Controller
{
    public function show(Request $request): View
    {
        abort_unless($this->tokenIsValid($request), 404);

        return view('setup-once', [
            'token' => (string) $request->input('token', ''),
            'pendingMigrations' => $this->pendingMigrations(),
            'adminExists' => Admin::exists(),
        ]);
    }

    /** Run Artisan migrate --force and show what ran. Safe to hit twice. */
    public function migrate(Request $request): RedirectResponse
    {
        abort_unless($this->tokenIsValid($request), 404);

        Artisan::call('migrate', ['--force' => true]);

        return redirect()
            ->route('setup-once.show', ['token' => $request->input('token')])
            ->with('status', 'Migrations run.')
            ->with('migrate_output', Artisan::output());
    }

    /** Create the first (super) admin. Refuses when any admin exists. */
    public function createAdmin(Request $request): RedirectResponse
    {
        abort_unless($this->tokenIsValid($request), 404);

        $back = redirect()->route('setup-once.show', ['token' => $request->input('token')]);

        if (Admin::exists()) {
            return $back->withErrors([
                'admin' => 'An admin account already exists. This form can only create the first admin.',
            ]);
        }

        $validator = Validator::make($request->all(), [
            'email' => ['required', 'email', 'unique:admins,email'],
            'name' => ['required', 'string', 'max:255'],
            'password' => ['required', 'string', 'min:12', 'confirmed'],
        ]);

        if ($validator->fails()) {
            return $back->withErrors($validator)->withInput();
        }

        $data = $validator->validated();

        // Same creation path as `trendstar:make-admin`: the Admin model's
        // 'hashed' password cast does the hashing; is_super mirrors --super.
        Admin::create([
            'name' => $data['name'],
            'email' => mb_strtolower($data['email']),
            'password' => $data['password'],
            'is_super' => true,
        ]);

        return $back->with('status', "Admin {$data['email']} created (super admin). Sign in at /admin/login.");
    }

    /** Migration names on disk that have not run yet. */
    private function pendingMigrations(): array
    {
        try {
            $migrator = app('migrator');

            // The migrator's own paths list is empty outside console
            // commands; the migrate command always merges in the app's
            // migrations directory (see BaseCommand::getMigrationPaths).
            $paths = array_merge($migrator->paths(), [database_path('migrations')]);
            $files = $migrator->getMigrationFiles($paths);
            $ran = $migrator->getRepository()->getRan();

            return array_values(array_diff(array_keys($files), $ran));
        } catch (\Throwable) {
            // The migrations table itself may be missing on a fresh host;
            // the migrate action creates it. Don't 500 the setup page.
            return [];
        }
    }

    /**
     * The configured token: config first, then a direct read of the .env
     * file. The fallback matters on the live host: if the app ever runs
     * with a cached config, env() values added after the cache was built
     * are invisible to config(), and there is no terminal to clear it.
     */
    private function configuredToken(): ?string
    {
        $fromConfig = (string) (config('setup.token') ?? '');

        if ($fromConfig !== '') {
            return $fromConfig;
        }

        $envFile = base_path('.env');

        if (is_readable($envFile)) {
            foreach (file($envFile, FILE_IGNORE_NEW_LINES) as $line) {
                if (preg_match('/^\s*SETUP_TOKEN\s*=\s*(.*)\s*$/', $line, $matches)) {
                    $value = trim($matches[1], "\"'");

                    if ($value !== '') {
                        return $value;
                    }
                }
            }
        }

        return null;
    }

    private function tokenIsValid(Request $request): bool
    {
        $configured = $this->configuredToken();

        if ($configured === null || $configured === '') {
            return false;
        }

        $given = (string) $request->input('token', '');

        if ($given === '') {
            return false;
        }

        return hash_equals($configured, $given);
    }
}
