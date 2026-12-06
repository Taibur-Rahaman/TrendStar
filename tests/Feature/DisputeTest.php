<?php

namespace Tests\Feature;

use App\Models\Dispute;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DisputeTest extends TestCase
{
    use RefreshDatabase, CreatesLaneDFixtures;

    public function test_brand_opens_a_dispute_inside_the_hold(): void
    {
        [$brandUser] = $this->makeBrand();
        [$creatorUser] = $this->makeCreator();
        $deal = $this->makeApprovedDeal($brandUser, $creatorUser);

        $response = $this->actingAs($brandUser)->post('/brand/disputes', [
            'deal_id' => $deal->id,
            'reason' => 'late_delivery',
            'description' => 'The draft was late.',
        ]);

        $response->assertRedirect();
        $this->assertDatabaseHas('disputes', [
            'deal_id' => $deal->id,
            'raised_by_user_id' => $brandUser->id,
            'reason' => 'late_delivery',
            'status' => 'open',
            'currency' => 'BDT',
        ]);
        $dispute = Dispute::first();
        $response->assertRedirect(route('brand.disputes.show', $dispute));
        $this->assertSame('The draft was late.', $dispute->description);
    }

    public function test_brand_cannot_open_a_dispute_after_the_hold(): void
    {
        [$brandUser] = $this->makeBrand();
        [$creatorUser] = $this->makeCreator();
        $deal = $this->makeApprovedDeal($brandUser, $creatorUser, [
            'approved_at' => now()->subDays(8),
            'payout_release_at' => now()->subDay(),
        ]);

        $this->actingAs($brandUser)->post('/brand/disputes', [
            'deal_id' => $deal->id,
            'reason' => 'late_delivery',
            'description' => 'Too late.',
        ])->assertSessionHasErrors('deal_id');

        $this->assertDatabaseCount('disputes', 0);
    }

    public function test_brand_cannot_open_a_dispute_before_approval(): void
    {
        [$brandUser] = $this->makeBrand();
        [$creatorUser] = $this->makeCreator();
        $deal = $this->makeDeal($brandUser, $creatorUser); // awaiting_escrow, no approved_at

        $this->actingAs($brandUser)->post('/brand/disputes', [
            'deal_id' => $deal->id,
            'reason' => 'quality',
            'description' => 'Not approved yet.',
        ])->assertSessionHasErrors('deal_id');

        $this->assertDatabaseCount('disputes', 0);
    }

    public function test_admin_resolves_a_dispute_with_a_refund(): void
    {
        [$brandUser] = $this->makeBrand();
        [$creatorUser] = $this->makeCreator();
        $deal = $this->makeApprovedDeal($brandUser, $creatorUser);
        $dispute = Dispute::create([
            'deal_id' => $deal->id, 'raised_by_user_id' => $brandUser->id,
            'reason' => 'quality', 'description' => 'Poor quality.', 'status' => 'open',
        ]);
        $admin = $this->makeAdmin();

        $this->actingAs($admin, 'admin')
            ->patch(route('admin.disputes.update', $dispute), [
                'outcome' => 'resolved_refund',
                'resolution' => 'Full refund issued.',
                'refund_amount_minor' => 1000000,
            ])
            ->assertRedirect(route('admin.disputes.show', $dispute));

        $this->assertDatabaseHas('disputes', [
            'id' => $dispute->id,
            'status' => 'resolved_refund',
            'refund_amount_minor' => 1000000,
            'resolved_by_admin_id' => $admin->id,
            'resolution' => 'Full refund issued.',
        ]);
        $this->assertNotNull($dispute->fresh()->resolved_at);
        $this->assertDatabaseHas('admin_audit_logs', ['action' => 'dispute.resolve', 'target_id' => $dispute->id]);
    }

    public function test_replacement_is_blocked_when_it_is_not_the_first_pair_deal(): void
    {
        [$brandUser] = $this->makeBrand();
        [$creatorUser] = $this->makeCreator();
        // An earlier deal for the same brand↔creator pair: the Guarantee no longer covers this pair.
        $this->makeApprovedDeal($brandUser, $creatorUser, ['reference' => 'TS-11111']);
        $deal = $this->makeApprovedDeal($brandUser, $creatorUser, ['reference' => 'TS-22222']);
        $dispute = Dispute::create([
            'deal_id' => $deal->id, 'raised_by_user_id' => $brandUser->id,
            'reason' => 'not_delivered', 'description' => 'Nothing delivered.', 'status' => 'open',
        ]);
        $admin = $this->makeAdmin();

        $this->actingAs($admin, 'admin')
            ->patch(route('admin.disputes.update', $dispute), [
                'outcome' => 'resolved_replacement',
                'resolution' => 'Replacement creator.',
            ])
            ->assertSessionHasErrors('outcome');

        $this->assertDatabaseHas('disputes', ['id' => $dispute->id, 'status' => 'open']);
    }
}
