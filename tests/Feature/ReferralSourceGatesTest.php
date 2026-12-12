<?php

namespace Tests\Feature;

use App\Domain\Payments\DealPayoutService;
use App\Domain\Payments\EscrowService;
use App\Domain\Referral\SourceAttributionService;
use App\Enums\Mode;
use App\Enums\PayoutMethod;
use App\Models\Campaign;
use App\Models\Deal;
use App\Models\SourceAttribution;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\Feature\Concerns\BuildsDeals;
use Tests\TestCase;

/**
 * Referral-source gates: the "Where did you hear about TrendStar?"
 * question is mandatory at signup and at the first deal, and it also
 * gates deal close and the first chat open (per pair per deal). The
 * answer is stored only — no money, matching or payout logic is
 * exercised here.
 */
class ReferralSourceGatesTest extends TestCase
{
    use BuildsDeals, RefreshDatabase;

    private function answer(User $user, string $context, array $data = ['source' => 'google'], ?User $other = null, ?Deal $deal = null): void
    {
        $pairKey = $other !== null
            ? SourceAttributionService::pairKey($user, $other, $deal)
            : null;

        app(SourceAttributionService::class)->record($user, $context, $data, $pairKey);
    }

    private function registerPayload(array $overrides = []): array
    {
        return array_merge([
            'name' => 'New User',
            'email' => 'newuser@example.com',
            'password' => 'secret123A',
            'password_confirmation' => 'secret123A',
            'intent' => 'creator',
            'source' => 'google',
        ], $overrides);
    }

    // -- Signup ---------------------------------------------------------

    public function test_register_without_source_is_rejected_and_creates_no_user(): void
    {
        $payload = $this->registerPayload();
        unset($payload['source']);

        $this->post('/register', $payload)->assertSessionHasErrors('source');

        $this->assertDatabaseCount('users', 0);
        $this->assertDatabaseCount('source_attributions', 0);
    }

    public function test_register_with_friend_but_no_name_or_phone_is_rejected(): void
    {
        $this->post('/register', $this->registerPayload(['source' => 'friend']))
            ->assertSessionHasErrors('friend_name');

        $this->assertDatabaseCount('users', 0);
        $this->assertDatabaseCount('source_attributions', 0);
    }

    public function test_register_with_friend_and_bad_phone_is_rejected(): void
    {
        $this->post('/register', $this->registerPayload([
            'source' => 'friend', 'friend_name' => 'Rahim Uddin', 'friend_phone' => 'not-a-phone',
        ]))->assertSessionHasErrors('friend_phone');

        $this->assertDatabaseCount('users', 0);
    }

    public function test_register_with_a_source_stores_the_signup_answer(): void
    {
        $this->post('/register', $this->registerPayload(['source' => 'facebook']))
            ->assertRedirect('/dashboard');

        $user = User::firstOrFail();
        $answer = SourceAttribution::query()->where('user_id', $user->id)->sole();
        $this->assertSame('signup', $answer->context);
        $this->assertSame('facebook', $answer->source);
        $this->assertNull($answer->friend_name);
        $this->assertNull($answer->friend_phone_hash);
    }

    public function test_register_with_friend_and_name_stores_the_name_only(): void
    {
        $this->post('/register', $this->registerPayload([
            'source' => 'friend', 'friend_name' => 'Rahim Uddin',
        ]))->assertRedirect('/dashboard');

        $answer = SourceAttribution::query()->sole();
        $this->assertSame('friend', $answer->source);
        $this->assertSame('Rahim Uddin', $answer->friend_name);
        $this->assertNull($answer->friend_phone_hash);
    }

    public function test_register_with_friend_and_phone_stores_only_the_hash(): void
    {
        $this->post('/register', $this->registerPayload([
            'source' => 'friend', 'friend_phone' => '01712345678',
        ]))->assertRedirect('/dashboard');

        $answer = SourceAttribution::query()->sole();
        $this->assertSame('friend', $answer->source);
        $this->assertNull($answer->friend_name);
        $this->assertSame(hash('sha256', '+8801712345678'), $answer->friend_phone_hash);
    }

    public function test_register_page_shows_the_question(): void
    {
        $this->get('/register')->assertOk()->assertSee('Where did you hear about TrendStar?');
    }

    public function test_register_page_marks_the_source_field_as_required(): void
    {
        $response = $this->get('/register')->assertOk();

        // The select itself carries the required attribute (native
        // validation is off via the form's novalidate; the server
        // still enforces it — see test_register_without_source_is_rejected...).
        $response->assertSee('<select class="inp" id="source" name="source" required>', false);

        // ... and the label shows the visible asterisk marker, matching
        // the required fields elsewhere on the form.
        $response->assertSee('<label for="source">Where did you hear about TrendStar? <span aria-hidden="true" style="color:var(--bad)">*</span></label>', false);
    }

    // -- First deal: brand hires ----------------------------------------

    private function hirePair(): array
    {
        $brand = $this->makeUser('Brand', 'b@example.com', Mode::Brand);
        $creator = $this->makeUser('Creator', 'c@example.com', Mode::Creator);
        $campaign = $this->makeCampaign($brand);
        $application = $this->applyTo($creator, $campaign, 5000);

        return [$brand, $creator, $campaign, $application];
    }

    public function test_hire_is_blocked_without_a_first_deal_answer(): void
    {
        [$brand, $creator, $campaign, $application] = $this->hirePair();

        $response = $this->from("/campaigns/{$campaign->id}")
            ->actingAs($brand)
            ->post("/campaigns/{$campaign->id}/applications/{$application->id}/hire", ['milestone_mode' => 'full_upfront']);

        $response->assertRedirect();
        $this->assertStringContainsString('/where-did-you-hear', $response->headers->get('Location'));
        $this->assertStringContainsString('context=first_deal', urldecode($response->headers->get('Location')));
        $this->assertDatabaseCount('deals', 0);
    }

    public function test_hire_proceeds_once_the_first_deal_answer_is_given(): void
    {
        [$brand, $creator, $campaign, $application] = $this->hirePair();
        $this->answer($brand, 'first_deal');

        $this->actingAs($brand)
            ->post("/campaigns/{$campaign->id}/applications/{$application->id}/hire", ['milestone_mode' => 'full_upfront'])
            ->assertRedirect();

        $this->assertDatabaseCount('deals', 1);
    }

    public function test_hire_block_sends_the_user_back_to_the_campaign_page_after_answering(): void
    {
        [$brand, $creator, $campaign, $application] = $this->hirePair();

        $blocked = $this->from("/campaigns/{$campaign->id}")
            ->actingAs($brand)
            ->post("/campaigns/{$campaign->id}/applications/{$application->id}/hire", ['milestone_mode' => 'full_upfront']);
        $location = $blocked->headers->get('Location');
        parse_str((string) parse_url($location, PHP_URL_QUERY), $query);

        // The form sends the user back to the campaign page, not to a
        // GET on the POST-only hire URL.
        $this->assertSame("/campaigns/{$campaign->id}", $query['next']);

        $this->actingAs($brand)->post(route('referral.source.store'), [
            'context' => 'first_deal', 'source' => 'google', 'next' => $query['next'],
        ])->assertRedirect("/campaigns/{$campaign->id}");

        $this->actingAs($brand)
            ->post("/campaigns/{$campaign->id}/applications/{$application->id}/hire", ['milestone_mode' => 'full_upfront'])
            ->assertRedirect();
        $this->assertDatabaseCount('deals', 1);
    }

    public function test_bulk_hire_is_blocked_without_a_first_deal_answer(): void
    {
        $brand = $this->makeUser('Brand', 'b@example.com', Mode::Brand);
        $creators = collect(range(1, 5))->map(fn ($i) => $this->makeUser("Creator {$i}", "c{$i}@example.com", Mode::Creator));
        $campaign = $this->makeCampaign($brand);

        $this->actingAs($brand)->post("/campaigns/{$campaign->id}/bulk-hire", [
            'creator_user_ids' => $creators->pluck('id')->all(),
            'amount_minor' => 200_000,
        ])->assertRedirect();
        $this->assertDatabaseCount('deals', 0);

        $this->answer($brand, 'first_deal');
        $this->actingAs($brand)->post("/campaigns/{$campaign->id}/bulk-hire", [
            'creator_user_ids' => $creators->pluck('id')->all(),
            'amount_minor' => 200_000,
        ])->assertRedirect();
        $this->assertDatabaseCount('deals', 5);
    }

    public function test_clipping_hire_and_post_link_are_blocked_without_a_first_deal_answer(): void
    {
        $brand = User::create(['name' => 'Brand', 'email' => 'brand-'.uniqid().'@example.com', 'password' => 'secret123A', 'active_mode' => Mode::Brand]);
        $creator = User::create(['name' => 'Creator', 'email' => 'creator-'.uniqid().'@example.com', 'password' => 'secret123A']);
        $creator->creatorProfile()->create(['display_name' => 'Creator', 'category' => 'food', 'verification' => 'bio_code']);

        $this->actingAs($brand)->post('/clipping/campaigns', [
            'title' => 'Clip this', 'brief' => 'Post our food video.', 'category' => 'food',
            'rate_per_1000' => 12, 'budget' => 10000, 'video_url' => 'https://example.com/video.mp4',
        ])->assertRedirect();
        $campaign = Campaign::where('title', 'Clip this')->firstOrFail();

        $this->actingAs($creator)->post("/clipping/campaigns/{$campaign->id}/apply")->assertRedirect();
        $application = $campaign->applications()->firstOrFail();

        // Hire blocked until the brand answers.
        $this->actingAs($brand)->post("/clipping/campaigns/{$campaign->id}/applications/{$application->id}/hire")
            ->assertRedirect();
        $this->assertDatabaseCount('deals', 0);

        $this->answer($brand, 'first_deal');
        $this->actingAs($brand)->post("/clipping/campaigns/{$campaign->id}/applications/{$application->id}/hire")
            ->assertRedirect();
        $deal = Deal::where('source', 'clipping')->firstOrFail();

        $this->actingAs($brand)->post("/clipping/deals/{$deal->id}/fund")->assertRedirect();

        // Post-link blocked until the creator answers.
        $this->actingAs($creator)->post("/clipping/deals/{$deal->id}/post-link", ['post_url' => 'https://example.com/post/1'])
            ->assertRedirect();
        $this->assertSame('funded', $deal->fresh()->status);

        $this->answer($creator, 'first_deal');
        $this->actingAs($creator)->post("/clipping/deals/{$deal->id}/post-link", ['post_url' => 'https://example.com/post/1'])
            ->assertRedirect();
        $this->assertSame('posted', $deal->fresh()->status);
    }

    // -- First deal: creator submits the first draft --------------------

    public function test_first_draft_is_blocked_without_a_first_deal_answer(): void
    {
        $brand = $this->makeUser('Brand', 'b@example.com', Mode::Brand);
        $creator = $this->makeUser('Creator', 'c@example.com', Mode::Creator);
        $deal = $this->fundedDeal($brand, $creator, 10000);

        Storage::fake('local');
        $response = $this->actingAs($creator)->post("/deals/{$deal->id}/draft", [
            'draft' => UploadedFile::fake()->create('draft.mp4', 100, 'video/mp4'),
            'caption' => 'Tasty reel draft',
        ]);

        $response->assertRedirect();
        $this->assertStringContainsString('context=first_deal', urldecode($response->headers->get('Location')));
        $this->assertSame('funded', $deal->fresh()->status);
    }

    public function test_first_draft_proceeds_once_the_first_deal_answer_is_given(): void
    {
        $brand = $this->makeUser('Brand', 'b@example.com', Mode::Brand);
        $creator = $this->makeUser('Creator', 'c@example.com', Mode::Creator);
        $deal = $this->fundedDeal($brand, $creator, 10000);
        $this->answer($creator, 'first_deal');

        Storage::fake('local');
        $this->actingAs($creator)->post("/deals/{$deal->id}/draft", [
            'draft' => UploadedFile::fake()->create('draft.mp4', 100, 'video/mp4'),
            'caption' => 'Tasty reel draft',
        ])->assertRedirect();

        $this->assertSame('draft_submitted', $deal->fresh()->status);
    }

    // -- Deal close ------------------------------------------------------

    public function test_escrow_payout_confirm_is_blocked_without_a_deal_close_answer(): void
    {
        $brand = $this->makeUser('Brand', 'b@example.com', Mode::Brand);
        $creator = $this->makeUser('Creator', 'c@example.com', Mode::Creator);
        $deal = $this->approvedDeal($brand, $creator, 10000);
        app(EscrowService::class)->releaseDue();
        $this->travelTo(now()->addDays(8));
        app(EscrowService::class)->releaseDue();
        $payout = $deal->payouts()->first();
        $this->assertSame('ready', $payout->fresh()->status);

        $response = $this->actingAs($creator)->post("/deals/{$deal->id}/payouts/{$payout->id}/confirm");

        $response->assertRedirect();
        $this->assertStringContainsString('context=deal_close', urldecode($response->headers->get('Location')));
        $this->assertSame('ready', $payout->fresh()->status);
        $this->assertNotSame('paid_out', $deal->fresh()->status);
    }

    public function test_escrow_payout_confirm_proceeds_once_the_deal_close_answer_is_given(): void
    {
        $brand = $this->makeUser('Brand', 'b@example.com', Mode::Brand);
        $creator = $this->makeUser('Creator', 'c@example.com', Mode::Creator);
        $deal = $this->approvedDeal($brand, $creator, 10000);
        app(EscrowService::class)->releaseDue();
        $this->travelTo(now()->addDays(8));
        app(EscrowService::class)->releaseDue();
        $payout = $deal->payouts()->first();
        $this->answer($creator, 'deal_close');

        $this->actingAs($creator)->post("/deals/{$deal->id}/payouts/{$payout->id}/confirm")->assertRedirect();

        $this->assertSame('paid_out', $payout->fresh()->status);
        $this->assertSame('paid_out', $deal->fresh()->status);
    }

    public function test_non_escrow_receipt_confirm_is_blocked_without_a_deal_close_answer(): void
    {
        $brand = User::create(['name' => 'Brand', 'email' => 'b@example.com', 'password' => 'secret123A']);
        $creator = User::create(['name' => 'Creator', 'email' => 'c@example.com', 'password' => 'secret123A']);
        $deal = Deal::create([
            'reference' => 'TS-20418', 'brand_user_id' => $brand->id, 'creator_user_id' => $creator->id,
            'title' => 'Reel', 'amount_minor' => 1_000_000,
        ]);
        // Rail first (a funded deal cannot change rails), then mark the
        // work as done — the state confirmReceipt needs.
        (new DealPayoutService)->selectMethod($deal, PayoutMethod::P2p, 'wise', ['account_reference' => 'WISE-1']);
        $deal->forceFill(['status' => 'funded'])->save();

        $response = $this->actingAs($creator)->post("/deals/{$deal->id}/payout/confirm");

        $response->assertRedirect();
        $this->assertStringContainsString('context=deal_close', urldecode($response->headers->get('Location')));
        $this->assertNotSame('paid_out', $deal->fresh()->status);

        $this->answer($creator, 'deal_close');
        $this->actingAs($creator)->post("/deals/{$deal->id}/payout/confirm")->assertRedirect();
        $this->assertSame('paid_out', $deal->fresh()->status);
    }

    // -- First chat, per pair per deal ------------------------------------

    private function chatPair(): array
    {
        $brand = $this->makeUser('Brand', 'b@example.com', Mode::Brand);
        $creator = $this->makeUser('Creator', 'c@example.com', Mode::Creator);
        $deal = $this->fundedDeal($brand, $creator);

        return [$brand, $creator, $deal, $deal->conversation];
    }

    public function test_first_chat_open_is_blocked_without_an_answer_for_that_pair_and_deal(): void
    {
        [$brand, $creator, $deal, $conversation] = $this->chatPair();

        $response = $this->actingAs($creator)->get("/chat/{$conversation->id}");

        $response->assertRedirect();
        $location = urldecode($response->headers->get('Location'));
        $this->assertStringContainsString('/where-did-you-hear', $location);
        $this->assertStringContainsString('context=first_chat', $location);
        $this->assertStringContainsString('other_user_id='.$brand->id, $location);
        $this->assertStringContainsString('deal_id='.$deal->id, $location);
        $this->assertStringContainsString('next=%2Fchat%2F'.$conversation->id, $response->headers->get('Location'));
    }

    public function test_first_chat_open_returns_to_the_chat_after_answering(): void
    {
        [$brand, $creator, $deal, $conversation] = $this->chatPair();

        $blocked = $this->actingAs($creator)->get("/chat/{$conversation->id}");
        parse_str((string) parse_url($blocked->headers->get('Location'), PHP_URL_QUERY), $query);

        $this->actingAs($creator)->post(route('referral.source.store'), [
            'context' => 'first_chat', 'source' => 'youtube',
            'other_user_id' => $query['other_user_id'], 'deal_id' => $query['deal_id'],
            'next' => $query['next'],
        ])->assertRedirect("/chat/{$conversation->id}");

        $this->actingAs($creator)->get("/chat/{$conversation->id}")->assertOk()->assertSee($deal->title);
    }

    public function test_first_chat_gate_is_per_pair_per_deal(): void
    {
        [$brand, $creator, $deal, $conversation] = $this->chatPair();

        // Answer for deal 1: its chat opens.
        $this->answer($creator, 'first_chat', ['source' => 'other'], $brand, $deal);
        $this->actingAs($creator)->get("/chat/{$conversation->id}")->assertOk();

        // Same pair, second deal: gated again.
        $deal2 = $this->fundedDeal($brand, $creator);
        $conversation2 = $deal2->conversation;

        $this->actingAs($creator)->get("/chat/{$conversation2->id}")->assertRedirect();
        $this->assertStringContainsString(
            'context=first_chat',
            urldecode($this->actingAs($creator)->get("/chat/{$conversation2->id}")->headers->get('Location'))
        );

        // Answering for deal 2 opens it, without touching deal 1.
        $this->answer($creator, 'first_chat', ['source' => 'other'], $brand, $deal2);
        $this->actingAs($creator)->get("/chat/{$conversation2->id}")->assertOk();
        $this->actingAs($creator)->get("/chat/{$conversation->id}")->assertOk();
    }

    public function test_first_chat_message_send_is_blocked_until_answered(): void
    {
        [$brand, $creator, $deal, $conversation] = $this->chatPair();

        $this->actingAs($creator)->post("/chat/{$conversation->id}/messages", ['body' => 'Hello.'])
            ->assertRedirect();
        $this->assertDatabaseCount('messages', 0);

        $this->answer($creator, 'first_chat', ['source' => 'google'], $brand, $deal);
        $this->actingAs($creator)->post("/chat/{$conversation->id}/messages", ['body' => 'Hello.'])
            ->assertRedirect();
        $this->assertDatabaseCount('messages', 1);
    }

    public function test_stranger_opening_a_chat_still_gets_403_not_the_answer_form(): void
    {
        [$brand, $creator, $deal, $conversation] = $this->chatPair();
        $stranger = $this->makeUser('Stranger', 's@example.com', Mode::Creator);

        $this->actingAs($stranger)->get("/chat/{$conversation->id}")->assertForbidden();
    }
}
