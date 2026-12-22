<?php

namespace App\Services\Admin;

use App\Domain\Money\CommissionCalculator;
use App\Models\Admin;
use App\Models\AdminSetting;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use Throwable;

/**
 * Commission settings. Money keys are EDITABLE from the admin screen
 * (/admin/settings/commission) and every change is audit-logged with
 * old value -> new value.
 *
 * How an edit reaches the payout code: the payout code reads
 * config('trendstar.*') / config('referral.cap_bps') — never the database
 * directly. An admin edit is stored in admin_settings and copied into
 * runtime config by ::applyOverrides(), which runs at boot
 * (AppServiceProvider) and immediately inside ::update() so the same
 * request already sees the new value. The config file values remain the
 * defaults when no override is stored.
 *
 * No dead settings: every key in EDITABLE_MONEY_KEYS is read by payout
 * code (see MONEY_KEY_CONFIG). The one exception to a 1:1 mapping is
 * 'referral_total_cap_bps': no payout code reads a flat key of that name —
 * ReferralService reads config('referral.cap_bps') in basis points. The
 * admin field is a percent; it is stored as a percent and applied as bps
 * to referral.cap_bps (and mirrored to trendstar.referral.total_cap_bps
 * so the display stays consistent).
 *
 * WS-6 v2 referral keys (first referrer 10% on the brand's first
 * completed deal then 1% flat for life, position holder flat 10%,
 * total cap 20%) are live but LOCKED: they are shown read-only via
 * ::display() and are not editable here. The creator cut stays 30%,
 * the brand fee stays 0%, and cashback stays 10% from the creator's
 * 2nd completed deal in a calendar month. Only the total cap remains
 * editable above; lowering it allocates the first tier first.
 */
class CommissionSettings
{
    /** Money keys an admin may change from the commission screen. */
    public const EDITABLE_MONEY_KEYS = [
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

    /**
     * Runtime config key(s) each money key controls. Values are stored in
     * admin_settings in the admin unit (percent for the referral cap) and
     * converted on apply: the referral cap is applied in basis points.
     */
    public const MONEY_KEY_CONFIG = [
        'creator_commission_percent' => ['trendstar.creator_commission_percent'],
        'monthly_cashback_percent' => ['trendstar.monthly_cashback_percent'],
        'cashback_from_deal_number' => ['trendstar.cashback_from_deal_number'],
        'brand_fee_percent' => ['trendstar.brand_fee_percent'],
        'payout_hold_days' => ['trendstar.payout_hold_days'],
        'draft_review_hours' => ['trendstar.draft_review_hours'],
        'draft_auto_approve_hours' => ['trendstar.draft_auto_approve_hours'],
        // Percent in the admin screen; basis points in config.
        'referral_total_cap_bps' => ['referral.cap_bps', 'trendstar.referral.total_cap_bps'],
    ];

    /** Validation rules for the money keys (the controller merges these in). */
    public static function moneyRules(): array
    {
        return [
            'creator_commission_percent' => ['nullable', 'integer', 'min:0', 'max:100'],
            'monthly_cashback_percent' => ['nullable', 'integer', 'min:0', 'max:100'],
            'cashback_from_deal_number' => ['nullable', 'integer', 'min:1'],
            'brand_fee_percent' => ['nullable', 'integer', 'min:0', 'max:100'],
            'payout_hold_days' => ['nullable', 'integer', 'min:1'],
            'draft_review_hours' => ['nullable', 'integer', 'min:1'],
            'draft_auto_approve_hours' => ['nullable', 'integer', 'min:1'],
            'referral_total_cap_bps' => ['nullable', 'integer', 'min:0', 'max:100'],
        ];
    }

    public function display(): array
    {
        $trendstar = config('trendstar');
        $percent = fn (int $bps) => rtrim(rtrim(number_format($bps / 100, 2, '.', ''), '0'), '.').'%';

        return [
            'Brand fee' => $trendstar['brand_fee_percent'].'%',
            'Creator commission' => $trendstar['creator_commission_percent'].'% of deal',
            'Monthly cashback' => $trendstar['monthly_cashback_percent'].'% from deal '.$trendstar['cashback_from_deal_number'],
            'Payout hold' => $trendstar['payout_hold_days'].' days',
            'Draft review window' => $trendstar['draft_review_hours'].'h, auto-approve '.$trendstar['draft_auto_approve_hours'].'h',
            // WS-6 referral model: live but locked (read-only here).
            'Referral first deal' => $percent((int) config('referral.first_deal_bps', 1000)).' of deal (locked)',
            'Referral later deals' => $percent((int) config('referral.later_deal_bps', 100)).' of deal (locked)',
            'Referral position holder' => $percent((int) config('referral.position_bps', 1000)).' of deal (locked)',
            'Total cap' => $percent((int) config('referral.cap_bps', 2000)).' of deal',
            'Guarantee scope' => 'First deal of a brand and creator pair',
        ];
    }

    public function editable(): array
    {
        $values = [];
        foreach (self::EDITABLE_MONEY_KEYS as $key) {
            $values[$key] = self::effectiveValue($key);
        }
        foreach (self::EDITABLE_KEYS as $key) {
            $values[$key] = AdminSetting::get($key);
        }

        return $values;
    }

    /** @param  array<string, mixed>  $data */
    public function update(array $data, Admin $admin): void
    {
        // L3: cashback can never exceed the commission — CommissionCalculator
        // throws when it does, which would 500 every money flow until the
        // settings are fixed. Check the EFFECTIVE values (submitted value
        // or the live value when a field is not in this save), so partial
        // saves cannot create an invalid pair in either direction.
        $commission = (int) ($data['creator_commission_percent'] ?? self::effectiveValue('creator_commission_percent'));
        $cashback = (int) ($data['monthly_cashback_percent'] ?? self::effectiveValue('monthly_cashback_percent'));
        if ($cashback > $commission) {
            throw new InvalidArgumentException(
                "Monthly cashback ({$cashback}%) cannot exceed the creator commission ({$commission}%)."
            );
        }

        foreach ($data as $key => $value) {
            if (in_array($key, self::EDITABLE_MONEY_KEYS, true)) {
                $old = self::effectiveValue($key);
                $value = (int) $value;
                AdminSetting::put(self::storedKey($key), $value, $admin->id);
                config(self::toConfigValues($key, $value));
                AdminAudit::log($admin, 'settings.update', AdminSetting::class, null, [
                    $key => [$old, $value],
                ]);

                continue;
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

        // A calculator resolved earlier in this request was built from the
        // old config; drop it so the next resolve reads the new rates.
        app()->forgetInstance(CommissionCalculator::class);
    }

    /**
     * Copy stored admin overrides into runtime config. Safe to call when
     * the table or the database is missing (migrations, fresh install):
     * the config file values simply stand.
     */
    public static function applyOverrides(): void
    {
        try {
            // One query for every stored override (this runs at boot on
            // every request; the old per-key reads plus the table check
            // cost nine queries before any page work). A missing table
            // or unreachable database throws and is caught below, so the
            // config file values simply stand, exactly as before.
            $storedKeys = array_map(fn ($key) => self::storedKey($key), self::EDITABLE_MONEY_KEYS);
            $stored = DB::table('admin_settings')->whereIn('key', $storedKeys)->pluck('value', 'key');

            foreach (self::EDITABLE_MONEY_KEYS as $key) {
                $json = $stored[self::storedKey($key)] ?? null;

                if ($json === null) {
                    continue;
                }

                $value = json_decode((string) $json, true);

                if ($value === null) {
                    continue;
                }

                config(self::toConfigValues($key, $value));
            }
        } catch (Throwable) {
            // Database unreachable: config file values stand.
        }
    }

    /** Current live value of a money key, in the admin unit (percent for the referral cap). */
    public static function effectiveValue(string $key): int
    {
        if ($key === 'referral_total_cap_bps') {
            return (int) (config('referral.cap_bps', 2000) / 100);
        }

        return (int) config(self::MONEY_KEY_CONFIG[$key][0]);
    }

    /** AdminSetting key a money value is stored under. */
    private static function storedKey(string $key): string
    {
        return $key === 'referral_total_cap_bps' ? $key : 'trendstar.'.$key;
    }

    /** @return array<string, int> config key => value pairs for a stored admin value. */
    private static function toConfigValues(string $key, mixed $value): array
    {
        $value = (int) $value;

        if ($key === 'referral_total_cap_bps') {
            return [
                'referral.cap_bps' => $value * 100,
                'trendstar.referral.total_cap_bps' => $value * 100,
            ];
        }

        return [self::MONEY_KEY_CONFIG[$key][0] => $value];
    }
}
