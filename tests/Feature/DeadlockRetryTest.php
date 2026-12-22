<?php

namespace Tests\Feature;

use App\Support\DeadlockRetry;
use Illuminate\Database\QueryException;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use PDOException;
use RuntimeException;
use Tests\TestCase;

/**
 * Bounded retry-on-deadlock. Deliberately NOT RefreshDatabase: the
 * retry only happens at the outermost transaction, so these tests run
 * against a scratch table with no wrapping transaction and simulate
 * the MariaDB deadlock error Laravel's detector recognises.
 */
class DeadlockRetryTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Schema::dropIfExists('deadlock_retry_probe');
        Schema::create('deadlock_retry_probe', function (Blueprint $table) {
            $table->id();
            $table->string('label');
        });
    }

    protected function tearDown(): void
    {
        Schema::dropIfExists('deadlock_retry_probe');
        parent::tearDown();
    }

    private function deadlock(): QueryException
    {
        return new QueryException(
            DB::connection()->getName(),
            'insert into deadlock_retry_probe (label) values (?)',
            ['x'],
            new PDOException('Deadlock found when trying to get lock; try restarting transaction'),
        );
    }

    public function test_deadlock_rolls_back_the_attempt_and_retries(): void
    {
        $attempts = 0;
        $result = DeadlockRetry::transaction(function () use (&$attempts) {
            $attempts++;
            DB::table('deadlock_retry_probe')->insert(['label' => 'attempt-'.$attempts]);
            if ($attempts < 3) {
                throw $this->deadlock();
            }

            return 'committed';
        });

        $this->assertSame('committed', $result);
        $this->assertSame(3, $attempts);
        // Only the committed attempt's write survives.
        $this->assertSame(['attempt-3'], DB::table('deadlock_retry_probe')->pluck('label')->all());
    }

    public function test_retry_is_bounded_and_the_deadlock_surfaces(): void
    {
        $attempts = 0;
        try {
            DeadlockRetry::transaction(function () use (&$attempts) {
                $attempts++;
                DB::table('deadlock_retry_probe')->insert(['label' => 'attempt-'.$attempts]);
                throw $this->deadlock();
            });
            $this->fail('An always-deadlocking transaction must surface the error.');
        } catch (QueryException) {
            $this->assertSame(DeadlockRetry::ATTEMPTS, $attempts);
            $this->assertSame(0, DB::table('deadlock_retry_probe')->count());
        }
    }

    public function test_non_deadlock_failures_are_not_retried(): void
    {
        $attempts = 0;
        try {
            DeadlockRetry::transaction(function () use (&$attempts) {
                $attempts++;
                throw new RuntimeException('business refusal');
            });
            $this->fail('A business refusal must surface immediately.');
        } catch (RuntimeException) {
            $this->assertSame(1, $attempts);
        }
    }
}
