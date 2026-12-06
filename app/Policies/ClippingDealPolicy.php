<?php

namespace App\Policies;

use App\Models\ClippingDeal;
use App\Models\User;
use Illuminate\Auth\Access\Response;

class ClippingDealPolicy
{
    /** Only the brand or the creator on the deal may see it. */
    public function view(User $user, ClippingDeal $clipping): Response
    {
        $deal = $clipping->deal;

        return (int) $deal->brand_user_id === (int) $user->id
            || (int) $deal->creator_user_id === (int) $user->id
            ? Response::allow()
            : Response::deny('This clipping deal is not yours.');
    }

    /** Only the hired creator submits the post link, and only once the deal is funded. */
    public function submitPost(User $user, ClippingDeal $clipping): Response
    {
        $deal = $clipping->deal;

        if ((int) $deal->creator_user_id !== (int) $user->id) {
            return Response::deny('Only the hired creator can submit the post link.');
        }

        if ($deal->status !== 'funded') {
            return Response::deny('The post link can only be submitted after the brand funds escrow.');
        }

        return Response::allow();
    }
}
