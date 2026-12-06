<?php

namespace App\Domain\Deals;

use App\Models\Deal;

/**
 * Auto-Approve (48h): a submitted draft auto-approves once its
 * auto_approve_at has passed — unless the deal is flagged or any
 * deliverable is in revision_requested. Auto-approval calls
 * Deal::markApproved(), so it still starts the 7-day payout hold.
 * Group C owns the deal flow; this only reads deal statuses.
 */
final class AutoApproveDrafts
{
    /** Auto-approve every due draft. Returns how many were approved. */
    public function run(): int
    {
        $due = Deal::query()
            ->where('status', 'draft_submitted')
            ->whereNotNull('auto_approve_at')
            ->where('auto_approve_at', '<=', now())
            ->whereNull('flagged_at')
            ->whereDoesntHave('deliverables', fn ($q) => $q->where('status', 'revision_requested'))
            ->get();

        foreach ($due as $deal) {
            $deal->markApproved();
        }

        return $due->count();
    }
}
