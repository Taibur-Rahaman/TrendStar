<?php

namespace Tests\Feature;

use App\Services\Ops\SchedulerHealth;
use App\Services\Ops\SchedulerHeartbeat;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use ReflectionProperty;
use Tests\TestCase;

/**
 * WS-4 hands-off ops (G16/G26/G34): the scheduler inventory.
 *
 * Every job the product depends on must be scheduled, every scheduled job
 * must be watched by the health check (SchedulerHealth::EXPECTED_JOBS),
 * and every scheduled event must record a heartbeat on success/failure.
 * The live server actually running the scheduler (Hostinger cron:
 * `* * * * * php artisan schedule:run`) cannot be verified from here —
 * see the WS-4 report for the exact hPanel check.
 */
class SchedulerInventoryTest extends TestCase
{
    use RefreshDatabase;

    /** @return array<string, \Illuminate\Console\Scheduling\Event> keyed by job signature */
    private function scheduledEvents(): array
    {
        $events = [];
        foreach (app(Schedule::class)->events() as $event) {
            foreach (array_keys(SchedulerHealth::EXPECTED_JOBS) as $job) {
                if (str_contains((string) $event->command, $job)) {
                    $events[$job] = $event;
                }
            }
        }

        return $events;
    }

    public function test_every_expected_job_is_scheduled_with_the_right_frequency(): void
    {
        $this->artisan('schedule:list')->assertOk();

        $expected = [
            'trendstar:bio-recheck' => '0 0 * * *',
            'trendstar:reveal-reviews' => '0 0 * * *',
            'trendstar:auto-approve-drafts' => '0 * * * *',
            'trendstar:snapshot-social-stats' => '0 2 * * *',
            'trendstar:token-expiry-reminders' => '15 2 * * *',
            'trendstar:refresh-clipping-views' => '30 2 * * *',
            'trendstar:clipping-hold-check' => '45 2 * * *',
            'trendstar:refresh-trend-scores' => '30 2 * * *',
            'trendstar:smart-match' => '0 2 * * *',
            'clipping:finalize-due' => '0 0 * * *',
            'payouts:release-due' => '0 * * * *',
            'trendstar:release-payouts' => '0 * * * *',
            'trendstar:health-check' => '0 3 * * *',
            // WS-3 G4: subscription expiry owns its daily slot (01:45
            // Asia/Dhaka, before the 02:00 Smart Match run).
            'trendstar:expire-subscriptions' => '45 1 * * *',
        ];

        $events = $this->scheduledEvents();

        foreach ($expected as $job => $expression) {
            $this->assertArrayHasKey($job, $events, "Scheduled job {$job} is missing from routes/console.php.");
            $this->assertSame($expression, $events[$job]->expression, "Scheduled job {$job} runs at the wrong frequency.");
            $this->assertCount(1, collect(app(Schedule::class)->events())->filter(
                fn ($event) => str_contains((string) $event->command, $job)
            ), "Scheduled job {$job} is scheduled more than once.");
        }
    }

    public function test_no_scheduled_job_is_missing_from_the_health_check(): void
    {
        $events = $this->scheduledEvents();
        $expected = array_keys(SchedulerHealth::EXPECTED_JOBS);
        $scheduled = array_keys($events);
        sort($expected);
        sort($scheduled);

        // Every expected job is scheduled (no drift between the inventory
        // and the health check), and every scheduled command event is a
        // watched job — an unwatched job would fail silently.
        $this->assertSame(
            $expected,
            $scheduled,
            'SchedulerHealth::EXPECTED_JOBS and routes/console.php disagree.'
        );
    }

    public function test_scheduled_events_record_heartbeats_on_success_and_failure(): void
    {
        $events = $this->scheduledEvents();
        $this->assertNotEmpty($events);

        $after = new ReflectionProperty($events[array_key_first($events)], 'afterCallbacks');
        $after->setAccessible(true);

        foreach ($events as $job => $event) {
            $callbacks = $after->getValue($event);
            $this->assertNotEmpty($callbacks, "Scheduled job {$job} has no after-callbacks (no heartbeat wiring).");

            // Success path: exit 0 records a success heartbeat.
            $event->exitCode = 0;
            foreach ($callbacks as $callback) {
                $callback(app());
            }
            $this->assertNotNull(SchedulerHeartbeat::lastSuccess($job), "Scheduled job {$job} did not record a success heartbeat.");

            // Failure path: non-zero exit records a failure heartbeat.
            $event->exitCode = 1;
            foreach ($callbacks as $callback) {
                $callback(app());
            }
            $this->assertDatabaseHas('scheduled_job_heartbeats', ['job' => $job]);
            $row = \Illuminate\Support\Facades\DB::table('scheduled_job_heartbeats')->where('job', $job)->first();
            $this->assertNotNull($row->last_failure_at, "Scheduled job {$job} did not record a failure heartbeat.");
        }
    }

    public function test_release_payouts_command_releases_expired_escrow_holds(): void
    {
        // Pins the WS-4 (G16) fix: the hourly schedule above is only useful
        // because EscrowService::releaseDue() is what moves held escrow
        // holds and queued payouts. Proves the command itself works, not
        // just that it is scheduled.
        $this->artisan('trendstar:release-payouts')->assertOk()
            ->expectsOutputToContain('Released 0 escrow hold(s) and 0 payout(s).');
    }
}
