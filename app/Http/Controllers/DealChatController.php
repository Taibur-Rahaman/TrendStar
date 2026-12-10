<?php

namespace App\Http\Controllers;

use App\Http\Requests\ReportMessageRequest;
use App\Http\Requests\StoreMessageRequest;
use App\Models\Conversation;
use App\Models\Message;
use App\Models\Report;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

class DealChatController extends Controller
{
    public function show(Conversation $conversation): View
    {
        $this->authorize('view', $conversation);

        $conversation->load(['deal.brand', 'deal.creator', 'messages.user']);

        return view('deals.chat', ['conversation' => $conversation, 'deal' => $conversation->deal]);
    }

    public function store(StoreMessageRequest $request, Conversation $conversation): RedirectResponse
    {
        // Same parties-only gate as show()/report(): the form request also
        // checks the deal policy, this is the controller-level enforcement.
        $this->authorize('view', $conversation);

        $user = $request->user();

        // Record which side the message was sent from. The sender's active
        // mode is the fact (a creator-1 account posting in Brand mode is a
        // brand-side message); fall back to inferring from the deal parties
        // when the mode is unset.
        $sentAs = $user->active_mode?->value
            ?? ((int) $user->id === (int) $conversation->brand_user_id ? 'brand'
                : ((int) $user->id === (int) $conversation->creator_user_id ? 'creator' : null));

        $conversation->messages()->create([
            'user_id' => $user->id,
            'body' => $request->validated('body'),
            'is_flagged' => false,
            'sent_as' => $sentAs,
        ]);

        return redirect()->route('deals.chat', $conversation);
    }

    public function report(ReportMessageRequest $request, Conversation $conversation, Message $message): RedirectResponse
    {
        $this->authorize('view', $conversation);

        // L1: the reported message must belong to this conversation — a
        // party to conversation A could otherwise flag a message from
        // conversation B and pollute its moderation state.
        abort_unless((int) $message->conversation_id === (int) $conversation->id, 404);

        Report::create([
            'deal_id' => $conversation->deal_id,
            'message_id' => $message->id,
            'reporter_id' => $request->user()->id,
            'reason' => $request->validated('reason'),
            'status' => 'open',
        ]);
        $message->forceFill(['is_flagged' => true])->save();

        return redirect()->route('deals.chat', $conversation)->with('status', 'Message reported. Our team will review it.');
    }
}
