<?php

namespace App\Services\Admin;

use App\Models\Admin;
use App\Models\AdminSetting;
use InvalidArgumentException;

/**
 * Commission settings. The money keys are LOCKED — display-only in the
 * admin screen and rejected by ::update() even if posted. Only the small
 * allow-list of non-money keys may be changed, and every change is audit-logged.
 */
class CommissionSettings
{
    /** Money keys: locked. Never editable from the UI. */
    public const LOCKED_MONEY_KEYS = [
        'creator_commission_percent',
        'monthly_cashback_percent',
        'cashback_from_deal_number',
        'brand_fee_percent',
        'payout_hold_days',
        'draft_review_hours',
        'draft_auto_approve_hours',
        'referral_total_cap_bps',
    ];

    /** Non-money keys an admin may change. */
    public const EDITABLE_KEYS = [
        'admin_contact_email',
        'verification_note',
    ];

    public function display(): array
    {
        $trendstar = config('trendstar');

        return [
            'Brand fee' => $trendstar['brand_fee_percent'].'%',
            'Creator commission' => $trendstar['creator_commission_percent'].'% of deal',
            'Monthly cashback' => $trendstar['monthly_cashback_percent'].'% from deal '.$trendstar['cashback_from_deal_number'],
            'Payout hold' => $trendstar['payout_hold_days'].' days',
            'Draft review window' => $trendstar['draft_review_hours'].'h, auto-approve '.$trendstar['draft_auto_approve_hours'].'h',
            'Total cap' => ((int) $trendstar['referral']['total_cap_bps'] / 100).'% of deal',
            'Guarantee scope' => 'First deal of a brand and creator pair',
        ];
    }

    public function editable(): array
    {
        $values = [];
        foreach (self::EDITABLE_KEYS as $key) {
            $values[$key] = AdminSetting::get($key);
        }

        return $values;
    }

    /** @param  array<string, mixed>  $data */
    public function update(array $data, Admin $admin): void
    {
        foreach ($data as $key => $value) {
            if (in_array($key, self::LOCKED_MONEY_KEYS, true)) {
                throw new InvalidArgumentException("The setting '{$key}' is locked and cannot be changed from the admin screen.");
            }

            if (! in_array($key, self::EDITABLE_KEYS, true)) {
                throw new InvalidArgumentException("Unknown setting: {$key}");
            }

            $old = AdminSetting::get($key);
            AdminSetting::put($key, $value, $admin->id);
            AdminAudit::log($admin, 'settings.update', AdminSetting::class, null, [
                $key => [$old, $value],
            ]);
        }
    }
}
