<?php

namespace App\Http\Controllers\Referral;

use App\Domain\Referral\SourceAttributionService;
use App\Http\Controllers\Controller;
use App\Http\Requests\SourceAttributionRequest;
use App\Models\Deal;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class SourceAttributionController extends Controller
{
    public function show(Request $request): View
    {
        $context = $request->query('context', SourceAttributionService::CONTEXT_SIGNUP);

        if (! in_array($context, SourceAttributionService::CONTEXTS, true)) {
            $context = SourceAttributionService::CONTEXT_SIGNUP;
        }

        return view('referral.source-form', [
            'context' => $context,
            'otherUserId' => $request->query('other_user_id'),
            'dealId' => $request->query('deal_id'),
            'next' => $request->query('next'),
        ]);
    }

    public function store(SourceAttributionRequest $request, SourceAttributionService $attribution): RedirectResponse
    {
        $data = $request->validated();
        $user = $request->user();

        $pairKey = null;

        if ($data['context'] === SourceAttributionService::CONTEXT_FIRST_CHAT && ! empty($data['other_user_id'])) {
            $other = User::find($data['other_user_id']);

            if ($other !== null) {
                $deal = null;

                // The first-chat gate is per pair per deal: scope the
                // stored key to the deal, but only when both people are
                // actually parties to it. Anything else stays per pair.
                if (! empty($data['deal_id'])) {
                    $candidate = Deal::find($data['deal_id']);

                    if ($candidate !== null
                        && in_array((int) $user->id, [(int) $candidate->brand_user_id, (int) $candidate->creator_user_id], true)
                        && in_array((int) $other->id, [(int) $candidate->brand_user_id, (int) $candidate->creator_user_id], true)
                    ) {
                        $deal = $candidate;
                    }
                }

                $pairKey = SourceAttributionService::pairKey($user, $other, $deal);
            }
        }

        $attribution->record($user, $data['context'], $data, $pairKey);

        $next = $data['next'] ?? null;

        if (is_string($next) && str_starts_with($next, '/')) {
            return redirect()->to($next)->with('status', 'Thanks — noted.');
        }

        return redirect()->route('dashboard')->with('status', 'Thanks — noted.');
    }
}
