<?php

namespace App\Policies;

use App\Models\Admin;
use App\Models\BioVerification;
use App\Models\CreatorProfile;
use App\Models\User;
use Illuminate\Auth\Access\Response;

class BioVerificationPolicy
{
    public function view(User|Admin $actor, BioVerification $verification): Response
    {
        if ($actor instanceof Admin) {
            return Response::allow();
        }

        $ownerId = CreatorProfile::where('id', $verification->creator_profile_id)->value('user_id');

        return $ownerId === $actor->id
            ? Response::allow()
            : Response::deny('This verification is not yours to view.');
    }

    public function verify(Admin $admin, BioVerification $verification): Response
    {
        return Response::allow();
    }
}
