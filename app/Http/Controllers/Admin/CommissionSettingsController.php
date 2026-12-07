<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\Admin\AdminAudit;
use App\Services\Admin\CommissionSettings;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use InvalidArgumentException;

class CommissionSettingsController extends Controller
{
    public function index(CommissionSettings $settings): View
    {
        return view('admin.commission.index', [
            'rules' => $settings->display(),
            'editable' => $settings->editable(),
        ]);
    }

    public function update(Request $request, CommissionSettings $settings): RedirectResponse
    {
        $admin = auth('admin')->user();

        $data = $request->validate(array_merge(
            CommissionSettings::moneyRules(),
            [
                'admin_contact_email' => ['nullable', 'email', 'max:150'],
                'verification_note' => ['nullable', 'string', 'max:1000'],
            ],
        ));

        try {
            $settings->update(array_filter($data, fn ($v) => $v !== null), $admin);
        } catch (InvalidArgumentException $e) {
            return back()->withErrors(['locked' => $e->getMessage()]);
        }

        AdminAudit::log($admin, 'settings.update', null, null, null, $request->ip());

        return redirect()->route('admin.settings.commission.index')->with('status', 'Settings saved.');
    }
}
