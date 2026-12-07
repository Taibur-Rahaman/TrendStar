<?php

namespace Tests\Feature;

use App\Models\CreatorProfile;
use App\Models\Review;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AdminReviewModerationTest extends TestCase
{
    use CreatesLaneDFixtures, RefreshDatabase;

    private function makeReview(): Review
    {
        [$brandUser] = $this->makeBrand();
        [$creatorUser, $creator] = $this->makeCreator();
        $deal = $this->makeApprovedDeal($brandUser, $creatorUser);
        $creator->forceFill(['rating' => 5.0])->save();

        return Review::create([
            'deal_id' => $deal->id,
            'reviewer_user_id' => $brandUser->id,
            'reviewee_user_id' => $creatorUser->id,
            'reviewer_role' => 'brand',
            'rating' => 5,
            'body' => 'Great work.',
            'is_visible' => true,
            'visible_at' => now(),
        ]);
    }

    public function test_admin_sees_the_review_list(): void
    {
        $this->makeReview();
        $admin = $this->makeAdmin();

        $this->actingAs($admin, 'admin')->get('/admin/reviews')
            ->assertOk()
            ->assertSee('Great work.')
            ->assertSee('5/5')
            ->assertSee('Review moderation');
    }

    public function test_admin_removes_a_fake_review_and_rating_is_recalculated(): void
    {
        $review = $this->makeReview();
        $admin = $this->makeAdmin();

        $this->actingAs($admin, 'admin')
            ->delete(route('admin.reviews.destroy', $review))
            ->assertRedirect(route('admin.reviews.index'));

        $this->assertDatabaseHas('reviews', [
            'id' => $review->id,
            'is_removed_by_admin' => true,
            'is_visible' => false,
            'removed_by_admin_id' => $admin->id,
        ]);
        $this->assertDatabaseHas('admin_audit_logs', ['action' => 'review.remove', 'target_id' => $review->id]);
        $profile = CreatorProfile::where('user_id', $review->reviewee_user_id)->first();
        $this->assertSame(0.0, (float) $profile->rating);
    }

    public function test_brand_user_cannot_open_review_moderation(): void
    {
        [$brandUser] = $this->makeBrand();

        $this->actingAs($brandUser)->get('/admin/reviews')->assertRedirect('/admin/login');
    }
}
