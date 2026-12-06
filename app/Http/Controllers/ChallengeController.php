<?php

namespace App\Http\Controllers;

use App\Domain\LaneI\ChallengeService;
use App\Http\Requests\StoreChallengePoolRequest;
use App\Models\ChallengeEntry;
use App\Models\ChallengePool;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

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
        $data = $request->validate([
            'video_url' => ['required', 'url', 'max:500'],
        ]);

        $this->challenges->submitEntry($challenge, $request->user(), $data['video_url']);

        return back()->with('status', 'Entry submitted. Views count for 30 days from now.');
    }

    public function recordViews(Request $request, ChallengeEntry $entry): RedirectResponse
    {
        $data = $request->validate([
            'views' => ['required', 'integer', 'min:0'],
        ]);

        $this->challenges->recordViews($entry, $data['views']);

        return back()->with('status', 'View report recorded. Views outside the 30-day window do not count.');
    }

    /** Admin-only in the merged tree (admin gate lives outside this lane). */
    public function judge(Request $request, ChallengePool $challenge): RedirectResponse
    {
        $this->challenges->judge($challenge);

        return back()->with('status', 'Challenge judged. Prizes and participation are in the 7-day hold.');
    }
}
