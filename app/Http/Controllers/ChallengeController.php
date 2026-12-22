<?php

namespace App\Http\Controllers;

use App\Domain\LaneI\ChallengeService;
use App\Http\Requests\StoreChallengePoolRequest;
use App\Models\ChallengeEntry;
use App\Models\ChallengePool;
use App\Services\Admin\AdminAudit;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use InvalidArgumentException;

class ChallengeController extends Controller
{
    public function __construct(private readonly ChallengeService $challenges = new ChallengeService) {}

    public function show(ChallengePool $challenge): View
    {
        $challenge->load(['entries.creator', 'prizes.creator']);

        return view('challenges.show', ['pool' => $challenge]);
    }

    public function store(StoreChallengePoolRequest $request): RedirectResponse
    {
        $pool = $this->challenges->createPool($request->user(), [
            'hashtag' => $request->string('hashtag'),
            'theme' => $request->string('theme'),
            'participant_limit' => $request->integer('participant_limit'),
            'pool_amount_minor' => $request->integer('pool_amount') * 100,
            'participation_pay_minor' => $request->integer('participation_pay') * 100,
            'entry_deadline' => $request->date('entry_deadline'),
        ]);

        return redirect()->route('challenges.show', $pool)
            ->with('status', 'Challenge pool created and escrowed.');
    }

    public function submitEntry(Request $request, ChallengePool $challenge): RedirectResponse
    {
        // The pool's brand cannot enter its own challenge (self-dealing:
        // it could report its own views and win its own prize pool back).
        // ChallengeService::submitEntry() enforces the same rule.
        abort_unless((int) $challenge->brand_user_id !== (int) $request->user()->id, 403, 'You cannot enter your own challenge.');

        $data = $request->validate([
            'video_url' => ['required', 'url', 'max:500'],
        ]);

        $this->challenges->submitEntry($challenge, $request->user(), $data['video_url']);

        return back()->with('status', 'Entry submitted. Views count for 30 days from now.');
    }

    public function recordViews(Request $request, ChallengeEntry $entry): RedirectResponse
    {
        // H1: only the pool's brand or the entry's own creator may report
        // views — a third party could otherwise crown any entry (including
        // their own) or zero out a rival, and views decide the prizes.
        $entry->loadMissing('pool');
        $user = $request->user();
        abort_unless(
            (int) $entry->pool->brand_user_id === (int) $user->id
                || (int) $entry->creator_user_id === (int) $user->id,
            403,
            'Only the challenge brand or the entry creator can report views.'
        );

        $data = $request->validate([
            'views' => ['required', 'integer', 'min:0'],
        ]);

        try {
            $this->challenges->recordViews($entry, $data['views']);
        } catch (InvalidArgumentException $e) {
            return back()->withErrors(['views' => $e->getMessage()]);
        }

        return back()->with('status', 'View report recorded. Views outside the 30-day window do not count.');
    }

    /** Admin-only: the admin gate lives in this controller, not in a comment. */
    public function judge(Request $request, ChallengePool $challenge): RedirectResponse
    {
        abort_unless(auth('admin')->check(), 403, 'Only an admin can judge a challenge.');

        $statusBefore = $challenge->status;
        $this->challenges->judge($challenge);

        // E5: judging moves escrowed money into payout deals, so it is
        // audit-logged like every other admin money action. Logged only
        // after a successful judge — a refused (non-admin) or failed
        // (already judged) attempt writes nothing.
        AdminAudit::log(auth('admin')->user(), 'challenge.judge', ChallengePool::class, $challenge->id, [
            'status' => [$statusBefore, $challenge->fresh()->status],
            'entries' => $challenge->entries()->count(),
            'prizes' => $challenge->prizes()->count(),
        ], $request->ip());

        return back()->with('status', 'Challenge judged. Prizes and participation are in the 7-day hold.');
    }
}
