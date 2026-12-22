<?php

namespace App\Http\Controllers;

use App\Domain\LaneI\LiveSessionService;
use App\Http\Requests\StoreLiveSessionRequest;
use App\Models\LiveSession;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class LiveSessionController extends Controller
{
    public function __construct(private readonly LiveSessionService $sessions = new LiveSessionService) {}

    public function create(Request $request): View
    {
        $creators = User::whereHas('creatorProfile')->with('creatorProfile')->orderBy('name')->get();

        return view('live-sessions.create', [
            'creators' => $creators,
            'brand' => $request->user()->brandProfile,
        ]);
    }

    public function store(StoreLiveSessionRequest $request): RedirectResponse
    {
        $creator = User::findOrFail($request->integer('creator_user_id'));

        $products = collect($request->input('products'))->map(fn (array $p) => [
            'name' => $p['name'],
            'price_minor' => isset($p['price']) ? (int) $p['price'] * 100 : null,
            'url' => $p['url'] ?? null,
        ])->all();

        $session = $this->sessions->schedule($request->user(), $creator, [
            'title' => $request->string('title'),
            'scheduled_at' => $request->date('scheduled_at'),
            'products' => $products,
            'flat_fee_minor' => $request->integer('flat_fee') * 100,
            'affiliate_rate_percent' => $request->input('affiliate_rate_percent'),
            'promo_code' => $request->input('promo_code'),
            'takeover_instructions' => $request->input('takeover_instructions'),
        ]);

        return redirect()->route('live-sessions.show', $session)
            ->with('status', 'Live session scheduled. Escrow it once the brand has paid.');
    }

    public function show(Request $request, LiveSession $liveSession): View
    {
        // The show page carries the flat fee, takeover instructions,
        // affiliate sales and the completion report — private to the
        // session's brand and creator, like every write sibling below.
        $this->authorizeSessionParty($request, $liveSession);

        $liveSession->load(['products', 'affiliateSales', 'deal', 'brand', 'creator']);

        return view('live-sessions.show', ['session' => $liveSession]);
    }

    public function markEscrowed(Request $request, LiveSession $liveSession): RedirectResponse
    {
        $this->authorizeSessionParty($request, $liveSession);

        $this->sessions->markEscrowed($liveSession);

        return back()->with('status', 'Session escrowed. The payments lane charges the brand here.');
    }

    public function start(Request $request, LiveSession $liveSession): RedirectResponse
    {
        $this->authorizeSessionParty($request, $liveSession);

        $this->sessions->start($liveSession);

        return back()->with('status', 'Session is live.');
    }

    public function complete(Request $request, LiveSession $liveSession): RedirectResponse
    {
        $this->authorizeSessionParty($request, $liveSession);

        $data = $request->validate([
            'views' => ['required', 'integer', 'min:0'],
            'comments' => ['required', 'integer', 'min:0'],
            'sales' => ['required', 'integer', 'min:0'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ]);

        $this->sessions->completeWithReport(
            $liveSession, $data['views'], $data['comments'], $data['sales'], $data['notes'] ?? null,
        );

        return back()->with('status', 'Report filed. The 7-day payout hold has started.');
    }

    public function cancel(Request $request, LiveSession $liveSession): RedirectResponse
    {
        $this->authorizeSessionParty($request, $liveSession);

        $this->sessions->cancel($liveSession);

        return back()->with('status', 'Live session cancelled.');
    }

    /**
     * H1: only a party to the session (its brand or its creator) may drive
     * its lifecycle. The show page renders the same buttons to both parties,
     * so the check is party-level, not per-action — the hole being closed
     * is third-party control of someone else's session and report.
     */
    private function authorizeSessionParty(Request $request, LiveSession $liveSession): void
    {
        $user = $request->user();
        abort_unless(
            (int) $liveSession->brand_user_id === (int) $user->id
                || (int) $liveSession->creator_user_id === (int) $user->id,
            403,
            'Only the session brand or creator can do this.'
        );
    }
}
