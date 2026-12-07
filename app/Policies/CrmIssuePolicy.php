<?php

namespace App\Policies;

use App\Models\Admin;
use App\Models\BrandProfile;
use App\Models\CrmIssue;
use App\Models\User;
use Illuminate\Auth\Access\Response;

class CrmIssuePolicy
{
    public function view(User|Admin $actor, CrmIssue $issue): Response
    {
        if ($actor instanceof Admin) {
            return Response::allow();
        }

        $brandUserId = BrandProfile::where('id', $issue->brand_profile_id)->value('user_id');
        if ($brandUserId === $actor->id) {
            return Response::allow();
        }

        if ($issue->involvedCreatorUserId() === $actor->id) {
            return Response::allow();
        }

        return Response::deny('This issue is not yours to view.');
    }

    public function comment(User|Admin $actor, CrmIssue $issue): Response
    {
        return $this->view($actor, $issue);
    }

    public function update(User|Admin $actor, CrmIssue $issue): Response
    {
        if ($actor instanceof Admin) {
            return Response::allow();
        }

        $brandUserId = BrandProfile::where('id', $issue->brand_profile_id)->value('user_id');

        return $brandUserId === $actor->id
            ? Response::allow()
            : Response::deny('Only the brand or an admin can change this issue.');
    }
}
