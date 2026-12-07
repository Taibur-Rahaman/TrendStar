<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\Admin\CommissionSettings;
use App\Services\Admin\PlatformSettings;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** Brief 8b: grouped platform settings. Money rates are shown read-only. */
class PlatformSettingsController extends Controller
{
    public function index(Request $request): View
    {
        $group = (string) $request->query('group', 'reviews');
        if (! array_key_exists($group, PlatformSettings::GROUPS)) {
            $group = 'reviews';
        }

        $defs = PlatformSettings::group($group);
        $values = [];
        foreach (array_keys($defs) as $key) {
            $values[$key] = PlatformSettings::formValue($key);
        }

        return view('admin.settings.platform', [
            'groups' => PlatformSettings::GROUPS,
            'group' => $group,
            'defs' => $defs,
            'values' => $values,
            'ownerSet' => $this->ownerSet(),
        ]);
    }

    public function update(Request $request, string $group, PlatformSettings $settings): RedirectResponse
    {
        abort_unless(array_key_exists($group, PlatformSettings::GROUPS), 404);

        $keys = array_keys(PlatformSettings::group($group));
        $changes = $settings->update($group, $request->only($keys), $request->user('admin'), $request->ip());

        $message = $changes === [] ? 'Nothing changed.' : count($changes).' setting(s) saved.';

        return redirect()->route('admin.settings.platform.index', ['group' => $group])->with('status', $message);
    }

    /**
     * Read-only rows: the locked money model. No form on this page can
     * change them.
     *
     * @return array<string, string>
     */
    private function ownerSet(): array
    {
        $sponsor = (int) config('trendstar.subscriptions.sponsor_premium.price_minor', 0);
        $bonus = (int) config('referral.enrollment_bonus_minor', 0);

        return (new CommissionSettings)->display() + [
            'Sponsor Premium price' => 'BDT '.number_format($sponsor / 100).' / month',
            'Enrolment bonus' => $bonus > 0 ? 'BDT '.number_format($bonus / 100, 2) : '0 (not payable)',
        ];
    }
}
