<?php

namespace App\Policies;

use App\Enums\Mode;
use App\Models\Campaign;
use App\Models\User;
use Illuminate\Auth\Access\Response;

class CampaignPolicy
{
    /** Only Brand mode can post a campaign. */
    public function create(User $user): Response
    {
        return $user->isInMode(Mode::Brand)
            ? Response::allow()
            : Response::deny('Switch to Brand mode to post a campaign.');
    }

    /** Only the campaign owner manages its applications. */
    public function manageApplications(User $user, Campaign $campaign): Response
    {
        return $campaign->isOwnedBy($user)
            ? Response::allow()
            : Response::deny('Only the campaign owner can manage applications.');
    }

    /**
     * Locked rule: nobody can apply to their own campaign, even after
     * switching from Brand mode to Creator mode on the same account.
     */
    public function apply(User $user, Campaign $campaign): Response
    {
        if ($campaign->isOwnedBy($user)) {
            return Response::deny('You cannot apply to your own campaign.');
        }

        if (! $campaign->isOpen()) {
            return Response::deny('This campaign is no longer accepting applications.');
        }

        if ($campaign->applications()->where('user_id', $user->id)->exists()) {
            return Response::deny('You have already applied to this campaign.');
        }

        return Response::allow();
    }
}
