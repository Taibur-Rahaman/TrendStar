<?php

namespace Tests\Feature;

use App\Models\CrmIssue;
use App\Models\CrmIssueComment;
use App\Notifications\CrmIssueStatusChanged;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class CrmIssueTest extends TestCase
{
    use RefreshDatabase, CreatesLaneDFixtures;

    public function test_guest_is_redirected_from_brand_crm(): void
    {
        $this->get('/brand/crm')->assertRedirect('/login');
    }

    public function test_brand_without_profile_sees_no_profile_screen(): void
    {
        $user = $this->makeBrand()[0];
        // Remove the profile to simulate a brand account without one.
        $user->brandProfile()->delete();

        $this->actingAs($user)->get('/brand/crm')
            ->assertOk()
            ->assertSee('Support needs a brand profile');
    }

    public function test_brand_creates_an_issue_with_history_entry(): void
    {
        [$user, $brand] = $this->makeBrand();
        [$creatorUser, $creator] = $this->makeCreator();
        $campaign = $this->makeCampaign($user);
        $deal = $this->makeApprovedDeal($user, $creatorUser, ['campaign_id' => $campaign->id]);

        $response = $this->actingAs($user)->post('/brand/crm', [
            'title' => 'Draft arrived late',
            'body' => 'The draft was two days late.',
            'category' => 'deal',
            'priority' => 'high',
            'deal_id' => $deal->id,
            'campaign_id' => $campaign->id,
            'creator_profile_id' => $creator->id,
        ]);

        $response->assertRedirect();
        $this->assertDatabaseHas('crm_issues', [
            'brand_profile_id' => $brand->id,
            'title' => 'Draft arrived late',
            'status' => 'open',
            'priority' => 'high',
            'deal_id' => $deal->id,
            'campaign_id' => $campaign->id,
            'creator_profile_id' => $creator->id,
        ]);
        $issue = CrmIssue::first();
        $response->assertRedirect(route('brand.crm.show', $issue));
        $this->assertSame('The draft was two days late.', $issue->body);
        $this->assertSame('deal', $issue->category);
        $this->assertDatabaseHas('crm_issue_history', [
            'crm_issue_id' => $issue->id,
            'from_status' => null,
            'to_status' => 'open',
        ]);
    }

    public function test_brand_lists_issues_filtered_by_status(): void
    {
        [$user, $brand] = $this->makeBrand();
        CrmIssue::create([
            'brand_profile_id' => $brand->id, 'created_by_user_id' => $user->id,
            'title' => 'Open one', 'body' => 'Body.', 'category' => 'other', 'status' => 'open',
        ]);
        CrmIssue::create([
            'brand_profile_id' => $brand->id, 'created_by_user_id' => $user->id,
            'title' => 'Closed one', 'body' => 'Body.', 'category' => 'other', 'status' => 'closed',
        ]);

        $this->actingAs($user)->get('/brand/crm?status=open')
            ->assertOk()
            ->assertSee('Support issues')
            ->assertSee('Open one')
            ->assertDontSee('Closed one');
    }

    public function test_brand_sees_visible_comments_but_not_internal_notes(): void
    {
        [$user, $brand] = $this->makeBrand();
        $admin = $this->makeAdmin();
        $issue = CrmIssue::create([
            'brand_profile_id' => $brand->id, 'created_by_user_id' => $user->id,
            'title' => 'Payment question', 'body' => 'Body.', 'category' => 'payment', 'status' => 'open',
        ]);
        CrmIssueComment::create(['crm_issue_id' => $issue->id, 'author_user_id' => $user->id, 'body' => 'Public reply here.']);
        CrmIssueComment::create(['crm_issue_id' => $issue->id, 'author_admin_id' => $admin->id, 'body' => 'Secret internal note.', 'is_internal' => true]);

        $this->actingAs($user)->get(route('brand.crm.show', $issue))
            ->assertOk()
            ->assertSee('Payment question')
            ->assertSee('Public reply here.')
            ->assertDontSee('Secret internal note.');
    }

    public function test_involved_creator_can_view_and_reply(): void
    {
        [$brandUser, $brand] = $this->makeBrand();
        [$creatorUser, $creator] = $this->makeCreator();
        $deal = $this->makeApprovedDeal($brandUser, $creatorUser);
        $issue = CrmIssue::create([
            'brand_profile_id' => $brand->id, 'created_by_user_id' => $brandUser->id,
            'title' => 'Draft question', 'body' => 'Body.', 'category' => 'deal',
            'deal_id' => $deal->id, 'creator_profile_id' => $creator->id, 'status' => 'open',
        ]);

        $this->actingAs($creatorUser)->get(route('creator.crm.show', $issue))->assertOk()->assertSee('Draft question');

        $this->actingAs($creatorUser)->post(route('crm.comments.store', $issue), ['body' => 'Creator reply here.'])
            ->assertRedirect(route('creator.crm.show', $issue));
        $this->assertDatabaseHas('crm_issue_comments', ['crm_issue_id' => $issue->id, 'body' => 'Creator reply here.', 'author_user_id' => $creatorUser->id, 'is_internal' => false]);
        $this->assertDatabaseCount('crm_issue_comments', 1);
    }

    public function test_unrelated_user_cannot_view_an_issue(): void
    {
        [$brandUser, $brand] = $this->makeBrand();
        [$otherUser] = $this->makeCreator('Other Person');
        $issue = CrmIssue::create([
            'brand_profile_id' => $brand->id, 'created_by_user_id' => $brandUser->id,
            'title' => 'Private issue', 'body' => 'Body.', 'category' => 'other', 'status' => 'open',
        ]);

        $this->actingAs($otherUser)->get(route('brand.crm.show', $issue))->assertForbidden();
    }

    public function test_admin_moves_issue_and_brand_is_notified(): void
    {
        [$brandUser, $brand] = $this->makeBrand();
        $admin = $this->makeAdmin();
        $issue = CrmIssue::create([
            'brand_profile_id' => $brand->id, 'created_by_user_id' => $brandUser->id,
            'title' => 'Needs help', 'body' => 'Body.', 'category' => 'other', 'status' => 'open',
        ]);

        Notification::fake();

        $this->actingAs($admin, 'admin')
            ->patch(route('admin.crm.update', $issue), ['status' => 'in_progress'])
            ->assertRedirect(route('admin.crm.show', $issue));

        $this->assertDatabaseHas('crm_issues', ['id' => $issue->id, 'status' => 'in_progress']);
        $this->assertSame('in_progress', $issue->fresh()->status);
        $this->assertDatabaseHas('crm_issue_history', [
            'crm_issue_id' => $issue->id, 'from_status' => 'open', 'to_status' => 'in_progress',
            'changed_by_admin_id' => $admin->id,
        ]);
        $this->assertDatabaseHas('admin_audit_logs', ['action' => 'crm.status', 'target_id' => $issue->id]);
        Notification::assertSentTo($brandUser, CrmIssueStatusChanged::class);
    }
}
