<?php

namespace Tests\Feature;

use App\Models\SourceAttribution;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class SourceAttributionValidationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        if (! Route::has('referral.my-code')) {
            // In production web.php requires this file inside the web
            // middleware group; mirror that here so session/CSRF work.
            Route::middleware('web')->group(base_path('routes/referral.php'));
            // Routes are registered after boot here (in production
            // web.php requires this file), so refresh the name look-ups
            // the framework normally rebuilds when matching a request.
            Route::getRoutes()->refreshNameLookups();
            Route::getRoutes()->refreshActionLookups();
        }
    }

    private function postSource(User $user, array $data)
    {
        return $this->actingAs($user)->post(route('referral.source.store'), $data);
    }

    public function test_friend_answer_without_name_or_phone_is_rejected(): void
    {
        $user = User::factory()->create();

        $this->postSource($user, ['context' => 'signup', 'source' => 'friend'])
            ->assertSessionHasErrors('friend_name');

        $this->assertSame(0, SourceAttribution::query()->count());
    }

    public function test_friend_answer_with_a_name_only_is_accepted(): void
    {
        $user = User::factory()->create();

        $this->postSource($user, [
            'context' => 'signup', 'source' => 'friend', 'friend_name' => 'Rahim Uddin',
        ])->assertRedirect(route('dashboard'));

        $this->assertSame(1, SourceAttribution::query()->count());
        $this->assertNull(SourceAttribution::first()->friend_phone_hash);
    }

    public function test_friend_answer_with_a_phone_only_is_accepted_and_hashed(): void
    {
        $user = User::factory()->create();

        $this->postSource($user, [
            'context' => 'signup', 'source' => 'friend', 'friend_phone' => '01712345678',
        ])->assertRedirect(route('dashboard'));

        $answer = SourceAttribution::first();
        $this->assertSame(hash('sha256', '+8801712345678'), $answer->friend_phone_hash);
    }

    public function test_invalid_phone_is_blocked(): void
    {
        $user = User::factory()->create();

        $this->postSource($user, [
            'context' => 'signup', 'source' => 'friend',
            'friend_name' => 'Rahim Uddin', 'friend_phone' => 'not-a-phone',
        ])->assertSessionHasErrors('friend_phone');

        $this->assertSame(0, SourceAttribution::query()->count());
    }

    public function test_non_friend_sources_need_no_friend_details(): void
    {
        $user = User::factory()->create();
        $other = User::factory()->create();
        $another = User::factory()->create();

        $cases = [
            ['facebook', 'signup', []],
            ['instagram', 'first_deal', []],
            ['google', 'deal_close', []],
            ['youtube', 'first_chat', ['other_user_id' => $other->id]],
            ['other', 'first_chat', ['other_user_id' => $another->id]],
        ];

        foreach ($cases as [$source, $context, $extra]) {
            $this->postSource($user, array_merge(
                ['context' => $context, 'source' => $source],
                $extra,
            ))->assertRedirect(route('dashboard'));
        }

        $this->assertSame(5, SourceAttribution::query()->count());
    }

    public function test_unknown_context_is_rejected(): void
    {
        $user = User::factory()->create();

        $this->postSource($user, ['context' => 'something_else', 'source' => 'google'])
            ->assertSessionHasErrors('context');
    }

    public function test_first_chat_gate_is_per_pair(): void
    {
        $user = User::factory()->create();
        $otherA = User::factory()->create();
        $otherB = User::factory()->create();

        $this->postSource($user, [
            'context' => 'first_chat', 'source' => 'other', 'other_user_id' => $otherA->id,
        ])->assertRedirect(route('dashboard'));

        // Same pair again: stored once, not twice.
        $this->postSource($user, [
            'context' => 'first_chat', 'source' => 'other', 'other_user_id' => $otherA->id,
        ])->assertRedirect(route('dashboard'));

        $this->assertSame(1, SourceAttribution::query()->where('context', 'first_chat')->count());

        // A different pair is a different gate.
        $this->postSource($user, [
            'context' => 'first_chat', 'source' => 'other', 'other_user_id' => $otherB->id,
        ])->assertRedirect(route('dashboard'));

        $this->assertSame(2, SourceAttribution::query()->where('context', 'first_chat')->count());

        $keys = SourceAttribution::query()->where('context', 'first_chat')->pluck('pair_key')->all();
        $this->assertNotSame($keys[0], $keys[1]);
    }
}
