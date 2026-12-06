<?php

namespace App\Policies;

use App\Models\Conversation;
use App\Models\User;
use Illuminate\Auth\Access\Response;

class ConversationPolicy
{
    public function view(User $user, Conversation $conversation): Response
    {
        return $conversation->deal->isParty($user)
            ? Response::allow()
            : Response::deny('This conversation is private to the deal parties.');
    }
}
