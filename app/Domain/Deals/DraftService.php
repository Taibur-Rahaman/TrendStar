<?php

namespace App\Domain\Deals;

use App\Domain\Payments\EscrowService;
use App\Models\Deal;
use App\Models\DealDeliverable;
use App\Models\Report;
use InvalidArgumentException;

/**
 * Draft upload / review / revision / final link / auto-approve.
 * - Brand reviews within 72h; unflagged drafts auto-approve after 48h.
 * - 2 revision rounds free; round 3+ needs a fee (min BDT 100) that joins the deal amount.
 * - A "flag" is an open report on the deal or any of its chat messages.
 */
final class DraftService
{
    public function __construct(private readonly EscrowService $escrow) {}

    public function submitDraft(Deal $deal, string $filePath, ?string $caption = null): DealDeliverable
    {
        if (! in_array($deal->status, ['funded', 'draft_submitted'], true)) {
            throw new InvalidArgumentException('The deal must be funded before a draft can be submitted.');
        }

        // Each submission is its own row: a revision_requested row stays as
        // history so revision rounds can be counted (round 3+ needs a fee).
        $deliverable = $deal->deliverables()->where('status', 'pending')->orderBy('id')->first()
            ?? $deal->deliverables()->create(['type' => 'reel', 'quantity' => 1, 'status' => 'pending']);

        $deliverable->forceFill([
            'file_path' => $filePath,
            'caption' => $caption,
            'status' => 'draft_submitted',
            'submitted_at' => now(),
        ])->save();

        $deal->markDraftSubmitted();

        return $deliverable->fresh();
    }

    public function revisionRoundsUsed(Deal $deal): int
    {
        return $deal->deliverables()->where('status', 'revision_requested')->count();
    }

    /** Brand reviews a submitted draft. $action: approve | request_revision. */
    public function reviewDraft(Deal $deal, string $action, ?int $extraRevisionFeeMinor = null): Deal
    {
        if ($deal->status !== 'draft_submitted') {
            throw new InvalidArgumentException('No draft is awaiting review on this deal.');
        }

        $deliverable = $deal->deliverables()->where('status', 'draft_submitted')->latest('id')->first();

        if ($action === 'approve') {
            $deliverable?->forceFill(['status' => 'approved', 'approved_at' => now()])->save();

            return $this->escrow->finaliseApproval($deal);
        }

        if ($action === 'request_revision') {
            $used = $this->revisionRoundsUsed($deal);
            if ($used >= 2) {
                if ($extraRevisionFeeMinor === null || $extraRevisionFeeMinor < 10000) {
                    throw new InvalidArgumentException('Round 3+ revisions need a fee of at least BDT 100.');
                }
                $deal->addons()->create([
                    'code' => 'extra_revision',
                    'label' => AddonCatalog::labelFor('extra_revision'),
                    'amount_minor' => $extraRevisionFeeMinor,
                    'meta' => ['round' => $used + 1],
                ]);
                $deal->forceFill([
                    'addons_amount_minor' => (int) $deal->addons_amount_minor + $extraRevisionFeeMinor,
                    'amount_minor' => (int) $deal->amount_minor + $extraRevisionFeeMinor,
                ])->save();
            }
            $deliverable?->forceFill(['status' => 'revision_requested'])->save();
            $deal->forceFill(['status' => 'funded'])->save();

            return $deal->fresh();
        }

        throw new InvalidArgumentException('Unknown review action.');
    }

    /** Creator posts the approved video and submits the final public link. */
    public function submitFinalLink(Deal $deal, string $url): Deal
    {
        $host = mb_strtolower(parse_url($url, PHP_URL_HOST) ?? '');
        $allowed = ['facebook.com', 'www.facebook.com', 'instagram.com', 'www.instagram.com', 'tiktok.com', 'www.tiktok.com', 'youtube.com', 'www.youtube.com', 'youtu.be'];
        if (! in_array($host, $allowed, true)) {
            throw new InvalidArgumentException('Final links must be Facebook, Instagram, TikTok or YouTube.');
        }

        $deliverable = $deal->deliverables()->where('status', 'approved')->latest('id')->first()
            ?? $deal->deliverables()->latest('id')->first();
        $deliverable?->forceFill(['final_url' => $url, 'status' => 'posted', 'posted_at' => now()])->save();
        $deal->forceFill(['posted_at' => now()])->save();

        return $deal->fresh();
    }

    public function isFlagged(Deal $deal): bool
    {
        $messageIds = $deal->conversation?->messages()->pluck('id') ?? collect();

        return Report::query()->where('status', 'open')
            ->where(function ($q) use ($deal, $messageIds) {
                $q->where('deal_id', $deal->id);
                if ($messageIds->isNotEmpty()) {
                    $q->orWhereIn('message_id', $messageIds);
                }
            })->exists();
    }

    /** Auto-approve every due, unflagged draft. Returns the number approved. */
    public function autoApproveDue(): int
    {
        $count = 0;
        $deals = Deal::query()->where('status', 'draft_submitted')
            ->whereNotNull('auto_approve_at')->where('auto_approve_at', '<=', now())->get();
        foreach ($deals as $deal) {
            if ($this->isFlagged($deal)) {
                continue;
            }
            $deal->deliverables()->where('status', 'draft_submitted')->update(['status' => 'approved', 'approved_at' => now()]);
            $this->escrow->finaliseApproval($deal);
            $count++;
        }

        return $count;
    }
}
