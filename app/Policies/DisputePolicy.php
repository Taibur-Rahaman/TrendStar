<?php

namespace App\Policies;

use App\Models\Admin;
use App\Models\Dispute;
use App\Models\User;
use Illuminate\Auth\Access\Response;

class DisputePolicy
{
    public function view(User|Admin $actor, Dispute $dispute): Response
    {
        if ($actor instanceof Admin) {
            return Response::allow();
        }

        $deal = \App\Models\Deal::find($dispute->deal_id);
        if ($deal && in_array($actor->id, [$deal->brand_user_id, $deal->creator_user_id], true)) {
            return Response::allow();
        }

        return Response::deny('This dispute is not yours to view.');
    }

    public function create(User $user, \App\Models\Deal $deal): Response
    {
        if ($deal->brand_user_id !== $user->id) {
            return Response::deny('Only the brand on a deal can open a dispute.');
        }

        return Response::allow();
    }
}
