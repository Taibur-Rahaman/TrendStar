<?php

namespace Tests\Feature;

use App\Domain\Social\TrendScoreInput;
use App\Domain\Social\TrendScoreService;
use App\Models\Admin;
use App\Models\AdminAuditLog;
use App\Models\AdminSetting;
use App\Services\Admin\PlatformSettings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Admin79 re-audit §4 item 8, sub-gap #27: the TrendScore
 * minimum-deals-for-public-score value had no admin field. It is now
 * editable in the TrendScore group of PlatformSettings, boot-applied
 * over trendstar.trend_score.minimum_deals_for_public_score (the key
 * TrendScoreService::fromConfig() reads), audit-logged, default 3.
 *
 * Sub-gap #31 (separate clipping-thumbnail cap) is deliberately NOT
 * covered here: clipping campaigns have no thumbnail upload, no
 * thumbnail column and no trendstar.clipping.max_thumbnail_kb config
 * key anywhere, so there is no reader to wire a field to.
 */
class AdminSubGapsTest extends TestCase
{
    use RefreshDatabase;

    private Admin $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = Admin::create(['name' => 'Ops', 'email' => 'ops@trendstar.test', 'password' => 'a-long-admin-secret', 'is_super' => false]);
    }

    /** Current form values of a group, with overrides. */
    private function groupInput(string $group, array $overrides = []): array
    {
        $input = [];
        foreach (PlatformSettings::group($group) as $key => $def) {
            $value = PlatformSettings::formValue($key);
            $input[$key] = $def['type'] === 'bool' ? ($value ? '1' : '0') : $value;
        }

        return array_merge($input, $overrides);
    }

    private function save(string $group, array $overrides)
    {
        return $this->actingAs($this->admin, 'admin')
            ->patch(route('admin.settings.platform.update', $group), $this->groupInput($group, $overrides));
    }

    private function provisional(int $completedDeals): bool
    {
        return TrendScoreService::fromConfig()
            ->compute(new TrendScoreInput(onTimeRate: 1.0, completedDeals: $completedDeals))['provisional'];
    }

    public function test_minimum_deals_field_shows_with_the_unchanged_default(): void
    {
        $this->actingAs($this->admin, 'admin')
            ->get(route('admin.settings.platform.index', ['group' => 'trendscore']))
            ->assertOk()
            ->assertSee('Minimum deals for public TrendScore')
            ->assertSee('name="minimum_deals_for_public_score"', false);

        // Default unchanged when unset: config file value 3, no override row.
        $this->assertSame(3, (int) config('trendstar.trend_score.minimum_deals_for_public_score'));
        $this->assertNull(AdminSetting::get('platform.minimum_deals_for_public_score'));

        // Default behaviour: fewer than 3 completed deals is provisional.
        $this->assertTrue($this->provisional(2));
        $this->assertFalse($this->provisional(3));
    }

    public function test_admin_can_edit_minimum_deals_and_the_override_reaches_trendscore(): void
    {
        $this->save('trendscore', ['minimum_deals_for_public_score' => 5])
            ->assertRedirect(route('admin.settings.platform.index', ['group' => 'trendscore']));

        $this->assertSame(5, (int) config('trendstar.trend_score.minimum_deals_for_public_score'));
        $this->assertSame(5, AdminSetting::get('platform.minimum_deals_for_public_score'));

        $log = AdminAuditLog::query()->where('action', 'settings.platform.update')->sole();
        $this->assertSame([3, 5], $log->changes['minimum_deals_for_public_score']);

        // The reader actually sees it: 4 deals is now provisional, 5 is not.
        $this->assertTrue($this->provisional(4));
        $this->assertFalse($this->provisional(5));

        // The container singleton is rebuilt from the new config too.
        $this->assertTrue(app(TrendScoreService::class)
            ->compute(new TrendScoreInput(onTimeRate: 1.0, completedDeals: 4))['provisional']);

        // A fresh boot reads the stored override over the config default.
        config(['trendstar.trend_score.minimum_deals_for_public_score' => 3]);
        PlatformSettings::applyOverrides();
        $this->assertSame(5, (int) config('trendstar.trend_score.minimum_deals_for_public_score'));
        $this->assertTrue($this->provisional(4));
    }

    public function test_minimum_deals_validation_bounds_are_enforced(): void
    {
        $this->save('trendscore', ['minimum_deals_for_public_score' => -1])
            ->assertSessionHasErrors('minimum_deals_for_public_score');
        $this->save('trendscore', ['minimum_deals_for_public_score' => 1001])
            ->assertSessionHasErrors('minimum_deals_for_public_score');
        $this->save('trendscore', ['minimum_deals_for_public_score' => 'three'])
            ->assertSessionHasErrors('minimum_deals_for_public_score');

        // Nothing saved, nothing audited, default still in force.
        $this->assertSame(3, (int) config('trendstar.trend_score.minimum_deals_for_public_score'));
        $this->assertNull(AdminSetting::get('platform.minimum_deals_for_public_score'));
        $this->assertSame(0, AdminAuditLog::query()->count());
        $this->assertFalse($this->provisional(3));
    }

    public function test_minimum_deals_zero_and_upper_bound_are_accepted(): void
    {
        $this->save('trendscore', ['minimum_deals_for_public_score' => 0])->assertRedirect();
        $this->assertSame(0, (int) config('trendstar.trend_score.minimum_deals_for_public_score'));
        $this->assertFalse($this->provisional(0));

        $this->save('trendscore', ['minimum_deals_for_public_score' => 1000])->assertRedirect();
        $this->assertSame(1000, (int) config('trendstar.trend_score.minimum_deals_for_public_score'));
        $this->assertTrue($this->provisional(999));
        $this->assertFalse($this->provisional(1000));
    }
}
