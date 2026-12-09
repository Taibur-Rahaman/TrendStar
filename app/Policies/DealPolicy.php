<?php

namespace App\Policies;

use App\Models\Deal;
use App\Models\User;
use Illuminate\Auth\Access\Response;

class DealPolicy
{
    public function view(User $user, Deal $deal): Response
    {
        return $deal->isParty($user) ? Response::allow() : Response::deny('This deal is private to its brand and creator.');
    }

    public function fund(User $user, Deal $deal): Response
    {
        if (! $deal->isBrand($user)) {
            return Response::deny('Only the brand can fund this deal.');
        }
        if ($deal->status !== 'awaiting_escrow') {
            return Response::deny('This deal is already funded.');
        }

        return Response::allow();
    }

    public function submitDraft(User $user, Deal $deal): Response
    {
        if (! $deal->isCreator($user)) {
            return Response::deny('Only the creator can submit a draft.');
        }
        if (! in_array($deal->status, ['funded', 'draft_submitted'], true)) {
            return Response::deny('The deal must be funded before a draft can be submitted.');
        }

        return Response::allow();
    }

    public function reviewDraft(User $user, Deal $deal): Response
    {
        if (! $deal->isBrand($user)) {
            return Response::deny('Only the brand can review the draft.');
        }
        if ($deal->status !== 'draft_submitted') {
            return Response::deny('No draft is awaiting review.');
        }

        return Response::allow();
    }

    public function submitFinalLink(User $user, Deal $deal): Response
    {
        if (! $deal->isCreator($user)) {
            return Response::deny('Only the creator can submit the final link.');
        }
        if (! in_array($deal->status, ['in_hold', 'paid_out'], true)) {
            return Response::deny('The draft must be approved before the final link can be posted.');
        }

        return Response::allow();
    }

    public function viewPayout(User $user, Deal $deal): Response
    {
        return $deal->isParty($user) ? Response::allow() : Response::deny('This payout is private to the deal parties.');
    }

    /**
     * H2: choosing the payout rail is the brand's decision (the payer) and
     * it is locked once the deal is funded. Either party switching the rail
     * mid-deal could strip the escrow guarantee unilaterally and strand a
     * funded hold; a mid-deal change needs both parties' agreement, which
     * has no mechanism yet, so it is refused outright.
     */
    public function selectPayoutRail(User $user, Deal $deal): Response
    {
        if (! $deal->isBrand($user)) {
            return Response::deny('Only the brand can change the payout rail.');
        }
        if ($deal->status !== 'awaiting_escrow') {
            return Response::deny('The payout rail is locked once the deal is funded.');
        }

        return Response::allow();
    }

    public function confirmPayout(User $user, Deal $deal): Response
    {
        if (! $deal->isCreator($user)) {
            return Response::deny('Only the creator can confirm receipt.');
        }

        return Response::allow();
    }

    public function review(User $user, Deal $deal): Response
    {
        if (! $deal->isParty($user)) {
            return Response::deny('Only a party to the deal can review it.');
        }
        if (! $deal->isReviewable()) {
            return Response::deny('Reviews open only on completed or paid-out deals.');
        }

        return Response::allow();
    }
}
