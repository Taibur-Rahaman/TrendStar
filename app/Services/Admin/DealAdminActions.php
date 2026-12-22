<?php

namespace App\Services\Admin;

use App\Domain\Deals\DraftService;
use App\Domain\Deals\PayoutRelease;
use App\Domain\Payments\EscrowService;
use App\Models\Admin;
use App\Models\Deal;
use App\Models\Report;
use App\Models\WalletLedgerEntry;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Brief 8a admin powers on a single deal (#66, #67, #68). Every action
 * goes through the existing EscrowService / DraftService / PayoutRelease
 * primitives: no amount, rate or split is computed here.
 */
final class DealAdminActions
{
    public const PAYMENT_STATUSES = ['funded', 'released', 'refunded', 'cancelled'];

    /** Deal statuses a correction may start from. */
    private const ALLOWED_FROM = [
        'funded' => ['awaiting_escrow'],
        'released' => ['funded', 'draft_submitted', 'in_hold'],
        'refunded' => ['funded', 'draft_submitted', 'in_hold'],
        'cancelled' => ['awaiting_escrow', 'funded', 'draft_submitted', 'in_hold'],
    ];

    public function __construct(
        private readonly EscrowService $escrow,
        private readonly DraftService $drafts,
    ) {}

    /** @return array<int, string> */
    public static function allowedFrom(string $target): array
    {
        return self::ALLOWED_FROM[$target] ?? [];
    }

    /**
     * #66 Manual payment-status correction. Always writes a wallet ledger
     * row (the primitive's own row, or a zero-amount adjustment marker).
     */
    public function correctPaymentStatus(Deal $deal, string $target, string $reason, Admin $admin, ?string $ip = null): Deal
    {
        if (! in_array($target, self::PAYMENT_STATUSES, true)) {
            throw new InvalidArgumentException('Unknown payment status.');
        }

        // Single-attempt on purpose (no DeadlockRetry): the 'funded'
        // branch runs EscrowService::fund(), whose gateway charge
        // must never be replayed by a deadlock retry.
        return DB::transaction(function () use ($deal, $target, $reason, $admin, $ip) {
            // Lock + re-read before the allowed-from check and the held
            // total, so simultaneous corrections cannot both execute
            // (e.g. two refunds crediting the brand twice).
            Deal::query()->whereKey($deal->id)->lockForUpdate()->firstOrFail();
            $deal->refresh();

            $from = (string) $deal->status;
            if (! in_array($from, self::ALLOWED_FROM[$target], true)) {
                throw new InvalidArgumentException("A deal that is {$from} cannot be set to {$target}.");
            }

            $reference = 'ADMIN-'.$admin->id.'-'.now()->format('YmdHis');
            $detail = [];

            switch ($target) {
                case 'funded':
                    // Money arrived outside the gateway: recorded as a
                    // zero-fee "manual" stub payment by EscrowService::fund,
                    // which also writes the escrow_funded ledger row.
                    $deal = $this->escrow->fund($deal, 'manual');
                    break;

                case 'released':
                    [$holds, $payouts] = $this->escrow->releaseDeal($deal);
                    $deal->forceFill(['status' => 'released'])->save();
                    WalletLedgerEntry::record($deal->creator, 'adjustment', 0, $deal, $reference);
                    $detail = ['holds_released' => $holds, 'payouts_ready' => $payouts];
                    break;

                case 'refunded':
                    $held = (int) $deal->escrowHolds()->where('status', 'held')->sum('amount_minor');
                    [$holds, $payouts] = $this->escrow->refundDeal($deal, $held, $reference);
                    $deal->forceFill(['status' => 'refunded'])->save();
                    $detail = ['refunded_minor' => $held, 'holds_refunded' => $holds, 'payouts_cancelled' => $payouts];
                    break;

                case 'cancelled':
                    $held = (int) $deal->escrowHolds()->where('status', 'held')->sum('amount_minor');
                    if ($held > 0) {
                        [$holds, $payouts] = $this->escrow->refundDeal($deal, $held, $reference);
                        $detail = ['refunded_minor' => $held, 'holds_refunded' => $holds, 'payouts_cancelled' => $payouts];
                    } else {
                        WalletLedgerEntry::record($deal->brand, 'adjustment', 0, $deal, $reference);
                    }
                    $deal->forceFill(['status' => 'cancelled'])->save();
                    break;
            }

            AdminAudit::log($admin, 'deal.payment_status', Deal::class, $deal->id, [
                'status' => [$from, $target],
                'reason' => $reason,
                'reference' => $reference,
            ] + $detail, $ip);

            return $deal->fresh();
        });
    }

    /**
     * #67 Run the due releases now (the same code the hourly commands run).
     *
     * @return array{holds: int, payouts: int, deals: int}
     */
    public function runDueReleases(Admin $admin, string $reason, ?string $ip = null): array
    {
        [$holds, $payouts] = $this->escrow->releaseDue();
        $deals = PayoutRelease::releaseDue()->count();

        $result = ['holds' => $holds, 'payouts' => $payouts, 'deals' => $deals];

        AdminAudit::log($admin, 'payouts.release_due', null, null, $result + ['reason' => $reason], $ip);

        return $result;
    }

    /** #68 Approve a submitted draft on the brand's behalf. */
    public function approveDraft(Deal $deal, string $note, Admin $admin, ?string $ip = null): Deal
    {
        $deal = $this->drafts->reviewDraft($deal, 'approve');

        AdminAudit::log($admin, 'draft.approve', Deal::class, $deal->id, ['note' => $note], $ip);

        return $deal;
    }

    /** #68 Send a submitted draft back for changes. */
    public function rejectDraft(Deal $deal, string $note, ?int $feeMinor, Admin $admin, ?string $ip = null): Deal
    {
        $deal = $this->drafts->reviewDraft($deal, 'request_revision', $feeMinor);

        AdminAudit::log($admin, 'draft.reject', Deal::class, $deal->id, ['note' => $note, 'fee_minor' => $feeMinor], $ip);

        return $deal;
    }

    /** #68 Clear the open reports that stop auto-approval. Returns how many were cleared. */
    public function clearFlag(Deal $deal, string $note, Admin $admin, ?string $ip = null): int
    {
        $messageIds = $deal->conversation?->messages()->pluck('id') ?? collect();

        $ids = Report::query()->where('status', 'open')
            ->where(function ($q) use ($deal, $messageIds) {
                $q->where('deal_id', $deal->id);
                if ($messageIds->isNotEmpty()) {
                    $q->orWhereIn('message_id', $messageIds);
                }
            })->pluck('id');

        Report::query()->whereIn('id', $ids)->update([
            'status' => 'actioned',
            'handled_by_admin_id' => $admin->id,
        ]);

        AdminAudit::log($admin, 'draft.clear_flag', Deal::class, $deal->id, [
            'reports' => $ids->all(),
            'note' => $note,
        ], $ip);

        return $ids->count();
    }
}
