<?php

namespace App\Http\Controllers;

use App\Models\Conversation;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** Brief 6: the user's deal conversations, newest activity first. Opens the existing deal chat. */
class MessagesController extends Controller
{
    public function index(Request $request): View
    {
        $userId = $request->user()->id;

        $conversations = Conversation::query()
            ->where(fn ($q) => $q->where('brand_user_id', $userId)->orWhere('creator_user_id', $userId))
            ->with(['deal', 'brandUser', 'creatorUser'])
            ->withCount('messages')
            ->orderByRaw('last_message_at IS NULL')
            ->orderByDesc('last_message_at')
            ->orderByDesc('id')
            ->paginate(20);

        return view('messages.index', ['conversations' => $conversations, 'userId' => $userId]);
    }
}
