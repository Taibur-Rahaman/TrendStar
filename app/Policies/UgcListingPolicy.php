<?php

namespace App\Policies;

use App\Models\UgcListing;
use App\Models\User;
use Illuminate\Auth\Access\Response;

class UgcListingPolicy
{
    public function view(?User $user, UgcListing $listing): Response
    {
        if ($listing->status === 'active') {
            return Response::allow();
        }

        // A sold-exclusive listing is hidden from everyone except its creator.
        return $listing->isOwnedBy($user)
            ? Response::allow()
            : Response::deny('This listing is no longer available.');
    }

    /** Brands buy; the creator can never buy their own listing. */
    public function buy(User $user, UgcListing $listing): Response
    {
        if ($listing->isOwnedBy($user)) {
            return Response::deny('You cannot buy your own listing.');
        }

        if ($listing->isSold()) {
            return Response::deny('This listing was already sold exclusively.');
        }

        return Response::allow();
    }
}
