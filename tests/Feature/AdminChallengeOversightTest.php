<?php

namespace Tests\Feature;

use App\Domain\LaneI\ChallengeService;
use App\Models\Admin;
use App\Models\AdminAuditLog;
use App\Models\ChallengePool;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use InvalidArgumentException;
use Tests\TestCase;

/**
 * E5 (admin79 re-audit): read-only admin challenge oversight plus an
 * audit row for the existing judge action. Pools are seeded through the
 * real ChallengeService, never by mocking the page. Judging itself is
 * unchanged — same endpoint, same money math; this lane only makes
 * escrowed pools discoverable and records who judged them.
 */
class AdminChallengeOversightTest extends TestCase
{
    use RefreshDatabase;

    private Admin $admin;

    private ChallengeService $service;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = Admin::create(['name' => 'Ops', 'email' => 'ops@trendstar.test', 'password' => 'a-long-admin-secret', 'is_super' => false]);
        $this->service = new ChallengeService;
    }

    public function test_admin_sees_pools_with_awaiting_flagged_first_and_linked(): void
    {
        $brand = $this->brand('brand@example.com');
        // Created first but still open for entries — must sort after the
        // awaiting pool below.
        $open = $this->pool($brand, '#OpenGlow', now()->addDays(5));
        $awaiting = $this->pool($brand, '#PastGlow', now()->subDays(2));
        $judged = $this->pool($brand, '#DoneGlow', now()->subDays(9));
        $this->service->judge($judged);

        $creator = $this->creator('c1@example.com');
        $this->service->submitEntry($awaiting, $creator, 'https://example.com/video-1', CarbonImmutable::now()->subDays(3));

        $response = $this->actingAs($this->admin, 'admin')->get(route('admin.challenges.index'));

        $response->assertOk()
            ->assertSee('Challenges')
            ->assertSee('#PastGlow')
            ->assertSee('#OpenGlow')
            ->assertSee('#DoneGlow')
            ->assertSee('Awaiting judging')
            ->assertSee('Escrowed — entries open')
            ->assertSee('Judged')
            ->assertSee('Brand brand@example.com')
            ->assertSee('10,000.00 BDT')
            ->assertSee('100.00 BDT')
            // Each row links to the existing challenge page, where the
            // existing judge button lives.
            ->assertSee(route('challenges.show', $awaiting), false)
            ->assertSee(route('challenges.show', $open), false);

        $this->assertSame(
            ['total' => 3, 'escrowed' => 2, 'awaiting' => 1, 'judged' => 1],
            $response->viewData('counts')
        );

        $ids = collect($response->viewData('pools')->items())->pluck('id')->all();
        $this->assertSame([$awaiting->id, $open->id, $judged->id], $ids);

        $row = collect($response->viewData('pools')->items())->firstWhere('id', $awaiting->id);
        $this->assertSame(1, (int) $row->entries_count);
        $this->assertSame(0, (int) $row->prizes_count);
    }

    public function test_awaiting_filter_shows_only_awaiting_pools(): void
    {
        $brand = $this->brand('brand@example.com');
        $this->pool($brand, '#OpenGlow', now()->addDays(5));
        $this->pool($brand, '#PastGlow', now()->subDays(2));

        $this->actingAs($this->admin, 'admin')
            ->get(route('admin.challenges.index', ['filter' => 'awaiting']))
            ->assertOk()
            ->assertSee('#PastGlow')
            ->assertDontSee('#OpenGlow');
    }

    public function test_empty_states_are_honest(): void
    {
        $this->actingAs($this->admin, 'admin')
            ->get(route('admin.challenges.index'))
            ->assertOk()
            ->assertSee('0 challenge pools')
            ->assertSee('No challenge pools have been created yet.');

        $this->actingAs($this->admin, 'admin')
            ->get(route('admin.challenges.index', ['filter' => 'awaiting']))
            ->assertOk()
            ->assertSee('No challenge pools are awaiting judging.');
    }

    public function test_page_is_read_only_and_adds_no_new_money_path(): void
    {
        $this->actingAs($this->admin, 'admin')
            ->post(route('admin.challenges.index'))
            ->assertStatus(405);

        // The only admin.challenges.* route is the read-only list; the
        // single judge endpoint is still the pre-existing one.
        $adminChallengeRoutes = collect(Route::getRoutes())
            ->filter(fn ($route) => str_starts_with((string) $route->getName(), 'admin.challenges.'));
        $this->assertCount(1, $adminChallengeRoutes);
        $this->assertSame(['GET', 'HEAD'], $adminChallengeRoutes->first()->methods());

        $judgeRoutes = collect(Route::getRoutes())
            ->filter(fn ($route) => $route->getName() === 'challenges.judge');
        $this->assertCount(1, $judgeRoutes);
    }

    public function test_guest_and_non_admin_cannot_see_the_page(): void
    {
        $this->get(route('admin.challenges.index'))
            ->assertRedirect(route('admin.login'));

        $user = User::factory()->create();
        $this->actingAs($user)
            ->get(route('admin.challenges.index'))
            ->assertRedirect(route('admin.login'));
    }

    public function test_admin_judge_writes_an_audit_row(): void
    {
        $brand = $this->brand('brand@example.com');
        $pool = $this->pool($brand, '#PastGlow', now()->subDays(2));
        $this->service->submitEntry($pool, $this->creator('c1@example.com'), 'https://example.com/video-1', CarbonImmutable::now()->subDays(3));

        $this->actingAs($this->admin, 'admin')
            ->post(route('challenges.judge', $pool))
            ->assertRedirect();

        $this->assertSame('judged', $pool->fresh()->status);

        $log = AdminAuditLog::query()->where('action', 'challenge.judge')->sole();
        $this->assertSame($this->admin->id, $log->admin_id);
        $this->assertSame(ChallengePool::class, $log->target_type);
        $this->assertSame($pool->id, $log->target_id);
        $this->assertSame(['escrowed', 'judged'], $log->changes['status']);
        $this->assertSame(1, $log->changes['entries']);
        $this->assertGreaterThan(0, $log->changes['prizes']);
    }

    public function test_non_admin_judge_is_403_and_writes_no_audit_row(): void
    {
        $brand = $this->brand('brand@example.com');
        $pool = $this->pool($brand, '#PastGlow', now()->subDays(2));

        $this->actingAs($this->creator('c1@example.com'))
            ->post(route('challenges.judge', $pool))
            ->assertForbidden();

        $this->assertSame('escrowed', $pool->fresh()->status);
        $this->assertSame(0, AdminAuditLog::query()->where('action', 'challenge.judge')->count());
    }

    public function test_failed_judge_writes_no_audit_row(): void
    {
        $brand = $this->brand('brand@example.com');
        $pool = $this->pool($brand, '#DoneGlow', now()->subDays(9));
        $this->service->judge($pool);

        // Already judged: the service refuses, and no audit row is
        // written for the failed attempt.
        $this->withoutExceptionHandling();
        try {
            $this->actingAs($this->admin, 'admin')->post(route('challenges.judge', $pool));
            $this->fail('Judging an already-judged pool should throw.');
        } catch (InvalidArgumentException) {
            $this->assertSame(0, AdminAuditLog::query()->where('action', 'challenge.judge')->count());
        }
    }

    private function pool(User $brand, string $hashtag, $deadline): ChallengePool
    {
        return $this->service->createPool($brand, [
            'hashtag' => $hashtag,
            'theme' => 'Glow routine '.$hashtag,
            'participant_limit' => 12,
            'pool_amount_minor' => 1_000_000,
            'participation_pay_minor' => 10_000,
            'entry_deadline' => $deadline,
        ]);
    }

    private function brand(string $email): User
    {
        return User::create(['name' => 'Brand '.$email, 'email' => $email, 'password' => 'secret123A']);
    }

    private function creator(string $email): User
    {
        return User::create(['name' => 'Creator '.$email, 'email' => $email, 'password' => 'secret123A']);
    }
}
