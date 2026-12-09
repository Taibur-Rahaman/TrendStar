<?php

namespace App\Services\Admin;

use App\Domain\Social\TrendScoreService;
use App\Models\Admin;
use App\Models\AdminSetting;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;
use Throwable;

/**
 * Brief 8b: admin-editable platform settings.
 *
 * Each setting maps to one config path that domain code already reads.
 * Overrides live in admin_settings as "platform.<key>" and are copied
 * over the config file defaults at boot (applyOverrides), the same way
 * CommissionSettings does for the money rates. The config files and the
 * seeder are never changed. Every change writes an AdminAudit row with
 * the old and new value.
 *
 * Money rates (commission, cashback, hold, referral cap, enrolment bonus,
 * Sponsor Premium price) are NOT here: they are shown read-only.
 */
final class PlatformSettings
{
    public const GROUPS = [
        'reviews' => 'Reviews and partners',
        'subscriptions' => 'Subscriptions',
        'deals' => 'Deal mechanics',
        'trendscore' => 'TrendScore',
        'verification' => 'Bio code and social',
        'content' => 'Clipping, uploads, categories',
    ];

    /** Perks the ladder code knows about. Faster payout is deliberately not one. */
    public const LADDER_PERKS = ['early_campaign_access' => 'Early campaign access', 'top_search' => 'Top of search'];

    public const WHITELIST_PLATFORMS = ['instagram' => 'Instagram', 'facebook' => 'Facebook', 'tiktok' => 'TikTok', 'youtube' => 'YouTube'];

    /**
     * key => [group, label, type, config path, rules, help]
     *
     * @return array<string, array{group: string, label: string, type: string, path: string, rules: array, help: string, options?: array}>
     */
    public static function definitions(): array
    {
        $int = fn (int $min, int $max) => ['required', 'integer', "min:{$min}", "max:{$max}"];

        $defs = [
            // ---------------------------------------------------- reviews / partners
            'review_reveal_days' => ['reviews', 'Review reveal (days)', 'int', 'trendstar.review_reveal_days', $int(1, 90), 'Days before a one-sided review is shown. 1 to 90.'],
            'referral_decay_start_bps' => ['reviews', 'Partner decay start (bps)', 'int', 'referral.decay_start_bps', $int(0, 10000), 'Basis points on a brand\'s first deal (100 bps = 1%). 0 to 10,000, and never above the total cap.'],
            'referral_decay_step_bps' => ['reviews', 'Partner decay step (bps)', 'int', 'referral.decay_step_bps', $int(0, 10000), 'Drop per later deal, in basis points. 0 to the start value.'],
            'referral_decay_floor_bps' => ['reviews', 'Partner decay floor (bps)', 'int', 'referral.decay_floor_bps', $int(0, 10000), 'The rate never falls below this. 0 to the start value.'],
            'referral_claim_threshold' => ['reviews', 'Claim score threshold', 'int', 'referral.claim_score_threshold', $int(0, 100), 'Claims scoring at or above this pass the automatic check. 0 to 100.'],
            'guarantee_enabled' => ['reviews', 'First-deal guarantee', 'bool', 'trendstar.guarantee.enabled', ['boolean'], 'Turns the first-deal guarantee on dispute refunds on or off.'],

            // ---------------------------------------------------- subscriptions
            'brand_pro_price_minor' => ['subscriptions', 'Brand Pro price (poisha)', 'int', 'trendstar.subscriptions.brand_pro.price_minor', $int(0, 100000000), 'Monthly price in minor units: 149900 = BDT 1,499. 0 or more.'],
            'creator_boost_price_minor' => ['subscriptions', 'Creator Boost price (poisha)', 'int', 'trendstar.subscriptions.creator_boost.price_minor', $int(0, 100000000), 'Monthly price in minor units: 29900 = BDT 299. 0 or more.'],

            // ---------------------------------------------------- deal mechanics
            'triple_pay_affiliate_bps' => ['deals', 'Triple Pay default affiliate rate (bps)', 'int', 'trendstar.triple_pay.default_affiliate_commission_bps', $int(0, 10000), 'Default per-sale share in basis points. 0 to 10,000.'],
            'triple_pay_view_rate_minor' => ['deals', 'Triple Pay view rate (poisha per 1,000 views)', 'int', 'trendstar.triple_pay.view_rate_minor_per_thousand', $int(0, 100000000), 'Minor units per 1,000 views: 1000 = BDT 10. 0 or more.'],
            'whitelisting_fee_percent' => ['deals', 'Whitelisting fee (% per 30 days)', 'int', 'trendstar.whitelisting.fee_percent_per_30_days', $int(0, 100), 'Percent of the deal per 30 days. Must sit between the min and max.'],
            'whitelisting_fee_min' => ['deals', 'Whitelisting fee minimum (%)', 'int', 'trendstar.whitelisting.fee_percent_min', $int(0, 100), '0 to 100.'],
            'whitelisting_fee_max' => ['deals', 'Whitelisting fee maximum (%)', 'int', 'trendstar.whitelisting.fee_percent_max', $int(0, 100), '0 to 100, not below the minimum.'],
            'whitelisting_platforms' => ['deals', 'Whitelisting platforms', 'subset', 'trendstar.whitelisting.platforms', ['required', 'array', 'min:1'], 'At least one platform.', self::WHITELIST_PLATFORMS],
            'whitelisting_durations' => ['deals', 'Whitelisting durations (days)', 'int_list', 'trendstar.whitelisting.durations_days', ['required', 'string', 'max:120'], 'Comma-separated whole days, each 1 to 365. Example: 30, 60.'],
            'trusted_pair_deals' => ['deals', 'Trusted Pair: successful deals needed', 'int', 'trendstar.trusted_pair.successful_deals_required', $int(1, 50), '1 to 50.'],
            'bulk_hire_minimum' => ['deals', 'Bulk Hire minimum creators', 'int', 'trendstar.bulk_hire.minimum_creators', $int(2, 500), '2 to 500.'],
            'retainer_durations' => ['deals', 'Retainer lengths (months)', 'int_list', 'trendstar.retainer.durations_months', ['required', 'string', 'max:120'], 'Comma-separated whole months, each 1 to 36. Example: 3, 6, 12.'],
            'retainer_deliverables' => ['deals', 'Retainer default deliverables', 'string_list', 'trendstar.retainer.default_deliverables', ['required', 'string', 'max:1000'], 'One per line, up to 10 lines of 60 characters.'],
            'retainer_exclusivity' => ['deals', 'Retainer category exclusivity', 'bool', 'trendstar.retainer.category_exclusivity', ['boolean'], 'Blocks a creator from two exclusive retainers in one category.'],
            'ladder_perks' => ['deals', 'Ladder perks', 'subset', 'trendstar.ladder.perks', ['nullable', 'array'], 'Faster payout is never a perk: the hold applies at every level.', self::LADDER_PERKS],

            // ---------------------------------------------------- TrendScore
            'top_trend_score' => ['trendscore', 'Top TrendScore', 'int', 'trendstar.top_trend_score', $int(0, 100), 'Score that counts as top tier for Smart Match. 0 to 100.'],
            'weight_views_per_taka' => ['trendscore', 'Weight: views per taka', 'int', 'trendstar.trend_score.weights.views_per_taka', $int(0, 100), 'The four weights must add up to 100.'],
            'weight_on_time_rate' => ['trendscore', 'Weight: on-time rate', 'int', 'trendstar.trend_score.weights.on_time_rate', $int(0, 100), 'Percent, 0 to 100.'],
            'weight_revision_rate' => ['trendscore', 'Weight: revision rate', 'int', 'trendstar.trend_score.weights.revision_rate', $int(0, 100), 'Percent, 0 to 100.'],
            'weight_pair_history' => ['trendscore', 'Weight: pair history', 'int', 'trendstar.trend_score.weights.pair_history', $int(0, 100), 'Percent, 0 to 100.'],
            'views_benchmark' => ['trendscore', 'Views-per-taka benchmark', 'int', 'trendstar.trend_score.views_per_taka_benchmark', $int(1, 100000), 'Views per BDT 1 that earn full marks. 1 or more.'],
            'fake_view_cap' => ['trendscore', 'Fake-view score cap', 'int', 'trendstar.trend_score.fake_view_score_cap', $int(0, 100), 'A fake-view flag caps the score at this. 0 to 100.'],

            // ---------------------------------------------------- bio code / social
            'bio_code_validity_minutes' => ['verification', 'Bio code valid for (minutes)', 'int', 'trendstar.bio_code.validity_minutes', $int(1, 1440), '1 to 1,440 (one day).'],
            'bio_code_max_checks' => ['verification', 'Bio code max checks', 'int', 'trendstar.bio_code.max_checks', $int(1, 100), '1 to 100.'],
            'bio_code_recheck_days' => ['verification', 'Bio badge re-check (days)', 'int', 'trendstar.bio_code.recheck_days', $int(1, 365), '1 to 365.'],
            'social_token_expiry_days' => ['verification', 'Social token expiry (days)', 'int', 'trendstar.social.token_expiry_days', $int(1, 365), '1 to 365.'],
            'social_reconnect_days' => ['verification', 'Reconnect reminder (days before expiry)', 'int', 'trendstar.social.reconnect_reminder_days', $int(1, 60), '1 to 60, and shorter than the token expiry.'],
            'social_sandbox' => ['verification', 'Social sandbox', 'bool', 'trendstar.social.sandbox', ['boolean'], 'Off by default. Only enable in local/testing — production ignores it. No live platform client exists yet, so the nightly snapshot has no client while it is off.'],

            // ---------------------------------------------------- clipping / uploads / categories
            'clipping_window_days' => ['content', 'Clipping window (days)', 'int', 'trendstar.clipping.window_days', $int(1, 365), '1 to 365.'],
            'clipping_max_video_kb' => ['content', 'Clipping video cap (KB)', 'int', 'trendstar.clipping.max_video_kb', $int(1024, 1048576), '1 MB to 1 GB, in KB. 102400 = 100 MB.'],
            'ugc_max_video_kb' => ['content', 'UGC video cap (KB)', 'int', 'trendstar.ugc.max_video_kb', $int(1024, 1048576), '1 MB to 1 GB, in KB.'],
            'ugc_max_thumbnail_kb' => ['content', 'UGC thumbnail cap (KB)', 'int', 'trendstar.ugc.max_thumbnail_kb', $int(64, 51200), '64 KB to 50 MB, in KB.'],
            'categories' => ['content', 'Homepage categories', 'categories', 'trendstar.categories', ['required', 'string', 'max:2000'], 'One per line as key|Label. Keys are lowercase letters, digits or underscores. 1 to 12 lines. A key still used by a campaign, creator or listing cannot be removed.'],
        ];

        // The ladder thresholds: three levels x four measures.
        foreach (['rising', 'star', 'ambassador'] as $level) {
            $defs["ladder_{$level}_deals"] = ['deals', ucfirst($level).': completed deals', 'int', "trendstar.ladder.thresholds.{$level}.completed_deals", $int(1, 1000), 'Levels must rise: rising, then star, then ambassador.'];
            $defs["ladder_{$level}_score"] = ['deals', ucfirst($level).': TrendScore', 'int', "trendstar.ladder.thresholds.{$level}.trend_score", $int(0, 100), '0 to 100.'];
            $defs["ladder_{$level}_on_time_bps"] = ['deals', ucfirst($level).': on-time delivery (bps)', 'int', "trendstar.ladder.thresholds.{$level}.on_time_delivery_bps", $int(0, 10000), '0 to 10,000 (9500 = 95%).'];
            $defs["ladder_{$level}_rating"] = ['deals', ucfirst($level).': rating', 'float', "trendstar.ladder.thresholds.{$level}.rating", ['required', 'numeric', 'min:0', 'max:5'], '0 to 5.'];
        }

        $out = [];
        foreach ($defs as $key => $d) {
            $out[$key] = [
                'group' => $d[0], 'label' => $d[1], 'type' => $d[2], 'path' => $d[3],
                'rules' => $d[4], 'help' => $d[5], 'options' => $d[6] ?? [],
            ];
        }

        return $out;
    }

    /** @return array<string, array> definitions of one group */
    public static function group(string $group): array
    {
        if (! array_key_exists($group, self::GROUPS)) {
            throw new InvalidArgumentException("Unknown settings group: {$group}");
        }

        return array_filter(self::definitions(), fn ($d) => $d['group'] === $group);
    }

    /** Live value of a setting (override or config default). */
    public static function value(string $key): mixed
    {
        return config(self::definitions()[$key]['path']);
    }

    /** Value as the edit form shows it. */
    public static function formValue(string $key): mixed
    {
        $def = self::definitions()[$key];
        $value = self::value($key);

        return match ($def['type']) {
            'int_list' => implode(', ', (array) $value),
            'string_list' => implode("\n", (array) $value),
            'categories' => collect((array) $value)->map(fn ($label, $k) => "{$k}|{$label}")->implode("\n"),
            'subset' => array_values((array) $value),
            default => $value,
        };
    }

    /** Copy stored overrides over the config file defaults (called at boot). */
    public static function applyOverrides(): void
    {
        try {
            if (! Schema::hasTable('admin_settings')) {
                return;
            }

            $stored = DB::table('admin_settings')->where('key', 'like', 'platform.%')->pluck('value', 'key');
            $defs = self::definitions();

            foreach ($stored as $storedKey => $json) {
                $key = substr($storedKey, strlen('platform.'));
                if (! isset($defs[$key])) {
                    continue;
                }
                $value = json_decode((string) $json, true);
                if ($value !== null) {
                    config([$defs[$key]['path'] => $value]);
                }
            }
        } catch (Throwable) {
            // Database unreachable: config file values stand.
        }
    }

    /**
     * Validate and save one group. Returns the changed keys.
     *
     * @param  array<string, mixed>  $input
     * @return array<string, array{0: mixed, 1: mixed}>
     *
     * @throws ValidationException
     */
    public function update(string $group, array $input, Admin $admin, ?string $ip = null): array
    {
        $defs = self::group($group);

        // Unticked checkboxes are absent from the request.
        foreach ($defs as $key => $def) {
            if ($def['type'] === 'bool') {
                $input[$key] = filter_var($input[$key] ?? false, FILTER_VALIDATE_BOOLEAN) ? 1 : 0;
            }
            if ($def['type'] === 'subset') {
                $input[$key] = array_values(array_intersect((array) ($input[$key] ?? []), array_keys($def['options'])));
            }
        }

        $rules = [];
        foreach ($defs as $key => $def) {
            $rules[$key] = $def['rules'];
        }

        $validator = Validator::make($input, $rules, [], collect($defs)->map(fn ($d) => $d['label'])->all());
        $validator->after(function ($v) use ($defs, $input) {
            if ($v->errors()->isNotEmpty()) {
                return;
            }
            foreach ($this->crossCheck($defs, $input) as $field => $message) {
                $v->errors()->add($field, $message);
            }
        });
        $validator->validate();

        $changes = [];
        foreach ($defs as $key => $def) {
            $new = $this->cast($def, $input[$key] ?? null);
            $old = self::value($key);

            if ($this->same($old, $new)) {
                continue;
            }

            AdminSetting::put('platform.'.$key, $new, $admin->id);
            config([$def['path'] => $new]);
            AdminAudit::log($admin, 'settings.platform.update', AdminSetting::class, null, [
                $key => [$old, $new],
            ], $ip);
            $changes[$key] = [$old, $new];
        }

        // Resolved earlier in this request from the old config.
        app()->forgetInstance(TrendScoreService::class);

        return $changes;
    }

    /** @return array<string, string> field => message */
    private function crossCheck(array $defs, array $input): array
    {
        $errors = [];
        $n = fn (string $k) => (int) ($input[$k] ?? 0);

        if (isset($defs['referral_decay_start_bps'])) {
            $cap = (int) config('referral.cap_bps', 1000);
            if ($n('referral_decay_start_bps') > $cap) {
                $errors['referral_decay_start_bps'] = "The start cannot be above the total cap ({$cap} bps), which is set by the owner.";
            }
            if ($n('referral_decay_floor_bps') > $n('referral_decay_start_bps')) {
                $errors['referral_decay_floor_bps'] = 'The floor cannot be above the start.';
            }
            if ($n('referral_decay_step_bps') > $n('referral_decay_start_bps')) {
                $errors['referral_decay_step_bps'] = 'The step cannot be above the start.';
            }
        }

        if (isset($defs['whitelisting_fee_percent'])) {
            if ($n('whitelisting_fee_min') > $n('whitelisting_fee_max')) {
                $errors['whitelisting_fee_min'] = 'The minimum cannot be above the maximum.';
            } elseif ($n('whitelisting_fee_percent') < $n('whitelisting_fee_min') || $n('whitelisting_fee_percent') > $n('whitelisting_fee_max')) {
                $errors['whitelisting_fee_percent'] = 'The fee must sit between the minimum and the maximum.';
            }

            foreach (['whitelisting_durations' => [1, 365], 'retainer_durations' => [1, 36]] as $field => [$min, $max]) {
                $parts = array_filter(array_map('trim', explode(',', (string) $input[$field])), fn ($p) => $p !== '');
                if ($parts === [] || count($parts) > 10) {
                    $errors[$field] = 'Enter 1 to 10 numbers separated by commas.';

                    continue;
                }
                foreach ($parts as $p) {
                    if (! ctype_digit($p) || (int) $p < $min || (int) $p > $max) {
                        $errors[$field] = "Each value must be a whole number from {$min} to {$max}.";
                        break;
                    }
                }
            }

            $lines = $this->lines((string) $input['retainer_deliverables']);
            if ($lines === [] || count($lines) > 10 || collect($lines)->contains(fn ($l) => mb_strlen($l) > 60)) {
                $errors['retainer_deliverables'] = 'Enter 1 to 10 lines of up to 60 characters.';
            }

            $prev = null;
            foreach (['rising', 'star', 'ambassador'] as $level) {
                $cur = [$n("ladder_{$level}_deals"), $n("ladder_{$level}_score"), $n("ladder_{$level}_on_time_bps"), (float) $input["ladder_{$level}_rating"]];
                if ($prev !== null) {
                    foreach ($cur as $i => $v) {
                        if ($v < $prev[$i]) {
                            $errors["ladder_{$level}_deals"] = ucfirst($level).' thresholds cannot be lower than the level below it.';
                            break;
                        }
                    }
                }
                $prev = $cur;
            }
        }

        if (isset($defs['weight_views_per_taka'])) {
            $sum = $n('weight_views_per_taka') + $n('weight_on_time_rate') + $n('weight_revision_rate') + $n('weight_pair_history');
            if ($sum !== 100) {
                $errors['weight_views_per_taka'] = "The four weights must add up to 100 (now {$sum}).";
            }
        }

        if (isset($defs['social_sandbox'])) {
            // M4: the sandbox is opt-in (off by default). The old check that
            // forced it ON on every save is removed — it would silently
            // re-enable the sandbox the first time an admin saved this
            // section. With it off, the nightly snapshot has no client and
            // fails loudly until a live platform client exists.
            if ($n('social_reconnect_days') >= $n('social_token_expiry_days')) {
                $errors['social_reconnect_days'] = 'The reminder must come before the token expires.';
            }
        }

        if (isset($defs['categories'])) {
            $parsed = $this->parseCategories((string) $input['categories']);
            if ($parsed === null) {
                $errors['categories'] = 'Use one key|Label per line. Keys: lowercase letters, digits, underscores, up to 30 characters. Labels: up to 40 characters.';
            } elseif (count($parsed) < 1 || count($parsed) > 12) {
                $errors['categories'] = 'Keep between 1 and 12 categories.';
            } else {
                $removed = array_diff(array_keys((array) config('trendstar.categories')), array_keys($parsed));
                $inUse = array_values(array_filter($removed, fn ($k) => self::categoryInUse($k)));
                if ($inUse !== []) {
                    $errors['categories'] = 'Still in use, so it cannot be removed: '.implode(', ', $inUse).'.';
                }
            }
        }

        return $errors;
    }

    private function cast(array $def, mixed $raw): mixed
    {
        return match ($def['type']) {
            'int' => (int) $raw,
            'float' => round((float) $raw, 2),
            'bool' => (bool) $raw,
            'int_list' => array_values(array_map('intval', array_filter(array_map('trim', explode(',', (string) $raw)), fn ($p) => $p !== ''))),
            'string_list' => $this->lines((string) $raw),
            'subset' => array_values((array) $raw),
            'categories' => $this->parseCategories((string) $raw) ?? [],
            default => $raw,
        };
    }

    private function same(mixed $a, mixed $b): bool
    {
        if (is_float($a) || is_float($b)) {
            return abs((float) $a - (float) $b) < 0.001;
        }

        return json_encode($a) === json_encode($b);
    }

    /** @return array<int, string> */
    private function lines(string $raw): array
    {
        return array_values(array_filter(array_map('trim', preg_split('/\r\n|\r|\n/', $raw) ?: []), fn ($l) => $l !== ''));
    }

    /** @return array<string, string>|null null when a line is malformed */
    private function parseCategories(string $raw): ?array
    {
        $out = [];
        foreach ($this->lines($raw) as $line) {
            $parts = array_map('trim', explode('|', $line, 2));
            if (count($parts) !== 2 || ! preg_match('/^[a-z0-9_]{1,30}$/', $parts[0]) || $parts[1] === '' || mb_strlen($parts[1]) > 40) {
                return null;
            }
            $out[$parts[0]] = $parts[1];
        }

        return $out;
    }

    public static function categoryInUse(string $key): bool
    {
        $checks = [
            ['campaigns', 'category'],
            ['campaigns', 'niche'],
            ['creator_profiles', 'category'],
            ['ugc_listings', 'niche'],
            ['clipping_rate_floors', 'category'],
        ];

        foreach ($checks as [$table, $column]) {
            if (Schema::hasColumn($table, $column) && DB::table($table)->where($column, $key)->exists()) {
                return true;
            }
        }

        return false;
    }
}
