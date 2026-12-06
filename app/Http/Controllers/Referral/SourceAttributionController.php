<?php

namespace App\Http\Controllers\Referral;

use App\Domain\Referral\SourceAttributionService;
use App\Http\Controllers\Controller;
use App\Http\Requests\SourceAttributionRequest;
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
                $pairKey = SourceAttributionService::pairKey($user, $other);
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
