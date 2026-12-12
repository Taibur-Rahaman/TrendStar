<?php

namespace App\Http\Middleware;

use App\Domain\Referral\SourceAttributionService;
use App\Models\Conversation;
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
 * (the other party) and, when present, {deal} — or, for the deal chat
 * routes, from the {conversation} (the other party to that conversation
 * and its deal, so the gate is per pair per deal). A visitor who is not
 * a party to the conversation passes through here; the controller's
 * authorization still refuses them.
 *
 * `next` is always a path, never an absolute URL: the answer form only
 * redirects back to paths starting with '/'. For POST routes the user
 * is sent back to the page they came from (the referer), where the
 * action button lives, instead of to a GET on a POST-only URL.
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
        $otherId = null;
        $dealId = null;

        if ($context === SourceAttributionService::CONTEXT_FIRST_CHAT) {
            $resolved = $this->resolveChatParty($request, $user);

            // Not a party to this conversation: leave it to the
            // controller's authorization (403), not to this gate.
            if ($resolved === false) {
                return $next($request);
            }

            [$other, $deal] = $resolved;

            if ($other !== null) {
                $otherId = $other->id;
                $dealId = $deal instanceof Deal ? $deal->id : null;
                $pairKey = SourceAttributionService::pairKey($user, $other, $deal);
            }
        }

        if ($this->attribution->answered($user, $context, $pairKey)) {
            return $next($request);
        }

        return redirect()->route('referral.source.form', [
            'context' => $context,
            'other_user_id' => $otherId ?? $request->route('user') ?? $request->input('other_user_id'),
            'deal_id' => $dealId,
            'next' => $this->resumePath($request),
        ]);
    }

    /**
     * Resolve the other party (and deal, when the chat belongs to one)
     * for a first-chat gate. Returns [?User, ?Deal], or false when the
     * current user is not a party to the conversation.
     *
     * @return array{0: ?User, 1: ?Deal}|false
     */
    private function resolveChatParty(Request $request, User $user): array|false
    {
        $conversation = $request->route('conversation');

        if ($conversation instanceof Conversation) {
            if ((int) $user->id === (int) $conversation->brand_user_id) {
                $other = User::find($conversation->creator_user_id);
            } elseif ((int) $user->id === (int) $conversation->creator_user_id) {
                $other = User::find($conversation->brand_user_id);
            } else {
                return false;
            }

            $deal = $conversation->deal;

            return [$other, $deal instanceof Deal ? $deal : null];
        }

        $otherId = $request->route('user') ?? $request->route('other_user_id') ?? $request->input('other_user_id');

        if ($otherId === null) {
            return [null, null];
        }

        $other = $otherId instanceof User ? $otherId : User::find($otherId);

        if ($other === null) {
            return [null, null];
        }

        $deal = $request->route('deal');

        return [$other, $deal instanceof Deal ? $deal : null];
    }

    /**
     * Where the answer form should send the user back to: this page for
     * GET requests, the page they came from for POST requests (the
     * action button lives there). Always a path — the form only
     * redirects back to paths starting with '/'.
     */
    private function resumePath(Request $request): string
    {
        $candidate = $request->isMethodCacheable()
            ? $request->fullUrl()
            : (string) $request->headers->get('referer', '');

        if ($candidate !== '') {
            $path = parse_url($candidate, PHP_URL_PATH);
            $query = parse_url($candidate, PHP_URL_QUERY);

            if (is_string($path) && str_starts_with($path, '/')) {
                return $path.($query !== null && $query !== '' ? '?'.$query : '');
            }
        }

        return (string) parse_url(route('dashboard'), PHP_URL_PATH);
    }
}
