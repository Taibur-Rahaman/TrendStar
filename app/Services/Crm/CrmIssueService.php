<?php

namespace App\Services\Crm;

use App\Domain\Crm\CrmIssueStatus;
use App\Models\Admin;
use App\Models\BrandProfile;
use App\Models\CrmIssue;
use App\Models\CrmIssueComment;
use App\Models\CrmIssueHistory;
use App\Models\User;
use App\Notifications\CrmIssueStatusChanged;
use Illuminate\Support\Facades\Notification;
use InvalidArgumentException;

class CrmIssueService
{
    public function create(BrandProfile $brand, User $creator, array $data): CrmIssue
    {
        $issue = CrmIssue::create([
            'brand_profile_id' => $brand->id,
            'created_by_user_id' => $creator->id,
            'title' => $data['title'],
            'body' => $data['body'],
            'category' => $data['category'],
            'deal_id' => $data['deal_id'] ?? null,
            'campaign_id' => $data['campaign_id'] ?? null,
            'creator_profile_id' => $data['creator_profile_id'] ?? null,
            'priority' => $data['priority'] ?? 'medium',
            'status' => CrmIssueStatus::OPEN,
        ]);

        CrmIssueHistory::create([
            'crm_issue_id' => $issue->id,
            'changed_by_user_id' => $creator->id,
            'from_status' => null,
            'to_status' => CrmIssueStatus::OPEN,
            'note' => 'Issue created.',
        ]);

        return $issue;
    }

    /** @param  User|Admin  $actor */
    public function transition(CrmIssue $issue, string $to, User|Admin $actor, ?string $note = null): CrmIssue
    {
        if (! CrmIssueStatus::canTransition($issue->status, $to)) {
            throw new InvalidArgumentException("Cannot move an issue from {$issue->status} to {$to}.");
        }

        $from = $issue->status;
        $issue->forceFill(['status' => $to])->save();

        CrmIssueHistory::create([
            'crm_issue_id' => $issue->id,
            'changed_by_user_id' => $actor instanceof User ? $actor->id : null,
            'changed_by_admin_id' => $actor instanceof Admin ? $actor->id : null,
            'from_status' => $from,
            'to_status' => $to,
            'note' => $note,
        ]);

        $this->notifyStatusChange($issue, $from, $to, $actor);

        return $issue->refresh();
    }

    /** @param  User|Admin  $author */
    public function addComment(CrmIssue $issue, User|Admin $author, string $body, bool $isInternal = false): CrmIssueComment
    {
        // Internal notes are admin-only and are never shown to brand/creator.
        if ($isInternal && ! $author instanceof Admin) {
            throw new InvalidArgumentException('Only an admin can add an internal note.');
        }

        return CrmIssueComment::create([
            'crm_issue_id' => $issue->id,
            'author_user_id' => $author instanceof User ? $author->id : null,
            'author_admin_id' => $author instanceof Admin ? $author->id : null,
            'body' => $body,
            'is_internal' => $isInternal,
        ]);
    }

    /** @param  User|Admin  $actor */
    private function notifyStatusChange(CrmIssue $issue, string $from, string $to, User|Admin $actor): void
    {
        $recipients = collect();

        $brandUserId = BrandProfile::where('id', $issue->brand_profile_id)->value('user_id');
        if ($brandUserId) {
            $recipients->push(User::find($brandUserId));
        }

        $creatorUserId = $issue->involvedCreatorUserId();
        if ($creatorUserId) {
            $creator = User::find($creatorUserId);
            if ($creator) {
                $recipients->push($creator);
            }
        }

        if ($issue->assigned_admin_id && ! $actor instanceof Admin) {
            $admin = Admin::find($issue->assigned_admin_id);
            if ($admin) {
                $recipients->push($admin);
            }
        }

        $recipients = $recipients->filter()->unique('id');
        if ($recipients->isNotEmpty()) {
            Notification::send($recipients, new CrmIssueStatusChanged($issue, $from, $to));
        }
    }
}
