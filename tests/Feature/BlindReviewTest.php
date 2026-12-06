<?php

namespace Tests\Feature;

use App\Enums\Mode;
use App\Models\Admin;
use App\Models\Review;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\Concerns\BuildsDeals;
use Tests\TestCase;

class BlindReviewTest extends TestCase
{
    use BuildsDeals, RefreshDatabase;

    private function approvedPair(): array
    {
        $brand = $this->makeUser('Brand', 'b@example.com', Mode::Brand);
        $creator = $this->makeUser('Creator', 'c@example.com', Mode::Creator);
        $deal = $this->approvedDeal($brand, $creator, 10000);

        return [$brand, $creator, $deal];
    }

    public function test_cannot_review_before_approval(): void
    {
        $brand = $this->makeUser('Brand', 'b@example.com', Mode::Brand);
        $creator = $this->makeUser('Creator', 'c@example.com', Mode::Creator);
        $deal = $this->fundedDeal($brand, $creator, 10000);

        $this->actingAs($brand)->post("/deals/{$deal->id}/reviews", ['rating' => 5, 'body' => 'Great'])->assertForbidden();
        $this->assertDatabaseCount('reviews', 0);
    }

    public function test_first_review_stays_hidden_until_both_are_in(): void
    {
        [$brand, $creator, $deal] = $this->approvedPair();

        $this->actingAs($brand)->post("/deals/{$deal->id}/reviews", ['rating' => 5, 'body' => 'Great work'])->assertRedirect();

        $review = Review::first();
        $this->assertFalse($review->is_visible);
        $this->actingAs($creator)->get("/deals/{$deal->id}")->assertOk()->assertDontSee('Great work');
    }

    public function test_both_reviews_publish_together(): void
    {
        [$brand, $creator, $deal] = $this->approvedPair();

        $this->actingAs($brand)->post("/deals/{$deal->id}/reviews", ['rating' => 5, 'body' => 'Great work']);
        $this->actingAs($creator)->post("/deals/{$deal->id}/reviews", ['rating' => 4, 'body' => 'Smooth brand']);

        $this->assertTrue(Review::where('reviewer_id', $brand->id)->first()->is_visible);
        $this->assertTrue(Review::where('reviewer_id', $creator->id)->first()->is_visible);
        $this->actingAs($creator)->get("/deals/{$deal->id}")->assertOk()->assertSee('Great work')->assertSee('Smooth brand');
    }

    public function test_duplicate_review_returns_422(): void
    {
        [$brand, $creator, $deal] = $this->approvedPair();

        $this->actingAs($brand)->post("/deals/{$deal->id}/reviews", ['rating' => 5, 'body' => 'Great work'])->assertRedirect();
        $this->actingAs($brand)->post("/deals/{$deal->id}/reviews", ['rating' => 4, 'body' => 'Again'])->assertStatus(422);
        $this->assertDatabaseCount('reviews', 1);
    }

    public function test_single_review_reveals_after_14_days(): void
    {
        [$brand, $creator, $deal] = $this->approvedPair();

        $this->actingAs($brand)->post("/deals/{$deal->id}/reviews", ['rating' => 5, 'body' => 'Great work']);
        Review::first()->forceFill(['created_at' => now()->subDays(15)])->save();

        $this->artisan('trendstar:reveal-reviews')->assertOk();

        $this->assertTrue(Review::first()->fresh()->is_visible);
    }

    public function test_admin_can_remove_a_fake_review(): void
    {
        [$brand, $creator, $deal] = $this->approvedPair();
        $this->actingAs($brand)->post("/deals/{$deal->id}/reviews", ['rating' => 5, 'body' => 'Great work']);
        $this->actingAs($creator)->post("/deals/{$deal->id}/reviews", ['rating' => 4, 'body' => 'Smooth brand']);
        $review = Review::where('reviewer_id', $brand->id)->first();

        $admin = Admin::create(['name' => 'Admin', 'email' => 'admin@example.com', 'password' => 'secret123456']);
        $this->actingAs($admin, 'admin')->post("/admin/reviews/{$review->id}/remove", ['reason' => 'Fake review'])->assertRedirect();

        $review = $review->fresh();
        $this->assertNotNull($review->removed_at);
        $this->assertFalse($review->is_visible);
        $this->assertDatabaseHas('reviews', ['id' => $review->id]); // row kept, not hard-deleted
    }
}
