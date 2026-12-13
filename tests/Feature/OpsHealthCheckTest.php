<?php

namespace Tests\Feature;

use App\Models\Payout;
use App\Notifications\OpsDailyDigest;
use App\Notifications\OpsHealthAlert;
use App\Services\Ops\SchedulerHealth;
use App\Services\Ops\SchedulerHeartbeat;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

/**
 * WS-4 hands-off ops (G26): failure alerting + daily digest.
 *
 * `trendstar:health-check` runs daily: it alerts Admin (mail + database
 * notice) when anything is wrong, and sends the daily digest every day
 * regardless. Mail goes through the configured mailer (array in tests,
 * log-mode on live until SMTP is configured — G25, Sir-only).
 */
class OpsHealthCheckTest extends TestCase
{
    use RefreshDatabase;
    use CreatesLaneDFixtures;

    private string $emptyLog;

    protected function setUp(): void
    {
        parent::setUp();

        Notification::fake();

        // Point the log-spike check at a controlled empty file: the real
        // storage log could contain ERROR lines from other tests.
        $this->emptyLog = tempnam(sys_get_temp_dir(), 'trendstar-health-log');
        file_put_contents($this->emptyLog, '');
        config(['trendstar.ops.health_log_path' => $this->emptyLog]);
    }

    protected function tearDown(): void
    {
        @unlink($this->emptyLog);

        parent::tearDown();
    }

    private function seedFreshHeartbeats(array $except = []): void
    {
        foreach (array_keys(SchedulerHealth::EXPECTED_JOBS) as $job) {
            if (in_array($job, $except, true)) {
                continue;
            }

            SchedulerHeartbeat::recordSuccess($job);
        }
    }

    private function seedStaleHeartbeat(string $job, int $hoursAgo): void
    {
        DB::table('scheduled_job_heartbeats')->updateOrInsert(
            ['job' => $job],
            ['last_success_at' => now()->subHours($hoursAgo), 'updated_at' => now()]
        );
    }

    public function test_healthy_system_sends_digest_but_no_alert(): void
    {
        $admin = $this->makeAdmin();
        $this->seedFreshHeartbeats();

        $this->artisan('trendstar:health-check')->assertOk();

        Notification::assertNotSentTo($admin, OpsHealthAlert::class);
        Notification::assertSentTo($admin, OpsDailyDigest::class, function (OpsDailyDigest $n) {
            return $n->summary['jobs_ran_24h'] === count(SchedulerHealth::EXPECTED_JOBS)
                && $n->summary['jobs_stale'] === []
                && $n->summary['failed_jobs'] === 0;
        });
    }

    public function test_stale_job_triggers_alert_naming_the_job(): void
    {
        $admin = $this->makeAdmin();
        $this->seedFreshHeartbeats(except: ['trendstar:refresh-clipping-views']);
        $this->seedStaleHeartbeat('trendstar:refresh-clipping-views', 30);

        $this->artisan('trendstar:health-check')->assertOk();

        Notification::assertSentTo($admin, OpsHealthAlert::class, function (OpsHealthAlert $n) {
            return str_contains(implode("\n", $n->report['problems']), 'trendstar:refresh-clipping-views')
                && str_contains(implode("\n", $n->report['problems']), 'stale');
        });
        // The digest still goes out on an unhealthy day.
        Notification::assertSentTo($admin, OpsDailyDigest::class);
    }

    public function test_never_ran_job_triggers_alert(): void
    {
        $admin = $this->makeAdmin();
        $this->seedFreshHeartbeats(except: ['payouts:release-due']);

        $this->artisan('trendstar:health-check')->assertOk();

        Notification::assertSentTo($admin, OpsHealthAlert::class, function (OpsHealthAlert $n) {
            return str_contains(implode("\n", $n->report['problems']), 'payouts:release-due')
                && str_contains(implode("\n", $n->report['problems']), 'never run');
        });
    }

    public function test_failed_job_triggers_alert(): void
    {
        $admin = $this->makeAdmin();
        $this->seedFreshHeartbeats();

        DB::table('failed_jobs')->insert([
            'uuid' => (string) str()->uuid(),
            'connection' => 'database',
            'queue' => 'default',
            'payload' => '{}',
            'exception' => 'Test failure',
            'failed_at' => now(),
        ]);

        $this->artisan('trendstar:health-check')->assertOk();

        Notification::assertSentTo($admin, OpsHealthAlert::class, function (OpsHealthAlert $n) {
            return $n->report['failed_jobs'] === 1
                && str_contains(implode("\n", $n->report['problems']), '1 failed job');
        });
    }

    public function test_queue_backlog_triggers_alert(): void
    {
        $admin = $this->makeAdmin();
        $this->seedFreshHeartbeats();

        $rows = [];
        for ($i = 0; $i < SchedulerHealth::QUEUE_BACKLOG_THRESHOLD + 1; $i++) {
            $rows[] = [
                'queue' => 'default',
                'payload' => '{}',
                'attempts' => 0,
                'reserved_at' => null,
                'available_at' => now()->timestamp,
                'created_at' => now()->timestamp,
            ];
        }
        DB::table('jobs')->insert($rows);

        $this->artisan('trendstar:health-check')->assertOk();

        Notification::assertSentTo($admin, OpsHealthAlert::class, function (OpsHealthAlert $n) {
            return str_contains(implode("\n", $n->report['problems']), 'backlog');
        });
    }

    public function test_error_log_spike_triggers_alert_but_old_errors_do_not(): void
    {
        $admin = $this->makeAdmin();
        $this->seedFreshHeartbeats();

        $now = now()->format('Y-m-d H:i:s');
        $old = now()->subDays(2)->format('Y-m-d H:i:s');
        $lines = "[{$old}] testing.ERROR: two days old — must not count\n";
        for ($i = 0; $i < SchedulerHealth::LOG_ERROR_SPIKE_THRESHOLD + 1; $i++) {
            $lines .= "[{$now}] testing.ERROR: spike line {$i}\n";
        }
        $lines .= "[{$now}] testing.INFO: not an error\n";
        file_put_contents($this->emptyLog, $lines);

        $this->artisan('trendstar:health-check')->assertOk();

        Notification::assertSentTo($admin, OpsHealthAlert::class, function (OpsHealthAlert $n) {
            return $n->report['log_errors_24h'] === SchedulerHealth::LOG_ERROR_SPIKE_THRESHOLD + 1
                && str_contains(implode("\n", $n->report['problems']), 'Error-log spike');
        });
    }

    public function test_digest_renders_real_counts_for_payouts_signups_and_bio_checks(): void
    {
        $admin = $this->makeAdmin();
        $this->seedFreshHeartbeats();

        [$brandUser] = $this->makeBrand();
        [$creatorUser] = $this->makeCreator();
        $deal = $this->makeApprovedDeal($brandUser, $creatorUser);

        // One payout due (hold ended, still queued) …
        Payout::create([
            'deal_id' => $deal->id,
            'user_id' => $creatorUser->id,
            'amount_minor' => 700000,
            'status' => 'queued',
            'hold_release_at' => now()->subHour(),
        ]);
        // … and one released in the last 24h.
        $released = Payout::create([
            'deal_id' => $deal->id,
            'user_id' => $creatorUser->id,
            'amount_minor' => 700000,
            'status' => 'paid_out',
            'hold_release_at' => now()->subDays(8),
        ]);
        $released->forceFill(['paid_out_at' => now()->subHour()])->save();

        $this->artisan('trendstar:health-check')->assertOk();

        Notification::assertSentTo($admin, OpsDailyDigest::class, function (OpsDailyDigest $n) {
            $s = $n->summary;

            return $s['jobs_ran_24h'] === count(SchedulerHealth::EXPECTED_JOBS)
                && $s['payouts_due'] === 1
                && $s['payouts_released_24h'] === 1
                && $s['new_signups_24h'] === 2
                && $s['bio_first_payout_pending'] === 1;
        });

        // The mailed digest actually renders those numbers as text.
        Notification::assertSentTo($admin, OpsDailyDigest::class, function (OpsDailyDigest $n) use ($admin) {
            $mail = $n->toMail($admin);
            $text = implode("\n", $mail->introLines);

            return str_contains($text, 'Payouts due (hold ended, still queued): 1.')
                && str_contains($text, 'Payouts released in the last 24h: 1.')
                && str_contains($text, 'New signups in the last 24h: 2.')
                && str_contains($text, 'Creators waiting on the bio check before their first payout: 1.');
        });
    }

    public function test_no_admins_means_no_notifications_but_command_still_succeeds(): void
    {
        $this->seedFreshHeartbeats();

        $this->artisan('trendstar:health-check')->assertOk()
            ->expectsOutputToContain('No admins exist; digest not sent.');

        Notification::assertNothingSent();
    }

    public function test_heartbeat_recording_survives_a_missing_table(): void
    {
        // Live may lag on migrations (101+102 are unrun there); a missing
        // heartbeat table must never break a scheduled job.
        \Illuminate\Support\Facades\Schema::dropIfExists('scheduled_job_heartbeats');

        SchedulerHeartbeat::recordSuccess('trendstar:bio-recheck');
        SchedulerHeartbeat::recordFailure('trendstar:bio-recheck', 'boom');
        $this->assertNull(SchedulerHeartbeat::lastSuccess('trendstar:bio-recheck'));
        $this->assertSame([], SchedulerHeartbeat::all());

        // And the health check degrades to "never ran" instead of crashing.
        $report = app(SchedulerHealth::class)->check();
        $this->assertFalse($report['healthy']);
        $this->assertTrue(collect($report['jobs'])->every(fn ($j) => $j['status'] === 'never'));
    }
}
