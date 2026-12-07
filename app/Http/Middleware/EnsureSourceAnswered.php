<?php

namespace App\Http\Middleware;

use App\Domain\Referral\SourceAttributionService;
use App\Models\Deal;
use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Gate a step behind one "Where did you hear?" answer.
 * Usage: ->middleware('source-answered:first_chat') — the context is
 * the middleware parameter. Guests pass through (auth handles them);
 * answered users pass through; everyone else is sent to the form with
 * a `next` URL back to where they were going.
 *
 * For first_chat the pair key comes from the route's {user} parameter
 * (the other party) and, when present, {deal}.
 */
class EnsureSourceAnswered
{
    public function __construct(
        private readonly SourceAttributionService $attribution,
    ) {}

    public function handle(Request $request, Closure $next, string $context = SourceAttributionService::CONTEXT_SIGNUP): Response
    {
        $user = $request->user();

        if ($user === null) {
            return $next($request);
        }

        $pairKey = null;

        if ($context === SourceAttributionService::CONTEXT_FIRST_CHAT) {
            $otherId = $request->route('user') ?? $request->route('other_user_id') ?? $request->input('other_user_id');

            if ($otherId !== null) {
                $other = User::find($otherId);

                if ($other !== null) {
                    $deal = $request->route('deal');
                    $pairKey = SourceAttributionService::pairKey(
                        $user,
                        $other,
                        $deal instanceof Deal ? $deal : null,
                    );
                }
            }
        }

        if ($this->attribution->answered($user, $context, $pairKey)) {
            return $next($request);
        }

        return redirect()->route('referral.source.form', [
            'context' => $context,
            'other_user_id' => $request->route('user') ?? $request->input('other_user_id'),
            'next' => $request->fullUrl(),
        ]);
    }
}
