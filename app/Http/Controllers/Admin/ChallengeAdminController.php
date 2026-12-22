<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ChallengePool;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * E5 (admin79 re-audit): read-only challenge oversight.
 *
 * Challenge judging already exists (POST /challenges/{challenge}/judge,
 * admin-gated in ChallengeController::judge(), button on the challenge
 * page) but there was no admin page listing pools, so an admin could not
 * discover which escrowed pools await judging. This page only lists what
 * already exists and links each row to that challenge page, where the
 * existing judge button lives. No new judge endpoint, no money path, no
 * behaviour change: judging stays exactly as it was.
 *
 * "Awaiting judging" = status escrowed with the entry deadline already
 * passed. Escrowed pools whose deadline is still ahead are still taking
 * entries; they are flagged separately and sorted after the awaiting
 * ones. Judged pools sort last.
 */
class ChallengeAdminController extends Controller
{
    public function index(Request $request): View
    {
        $filter = $request->query('filter') === 'awaiting' ? 'awaiting' : 'all';
        $now = now();

        $pools = ChallengePool::query()
            ->with('brand')
            ->withCount(['entries', 'prizes'])
            ->when($filter === 'awaiting', fn ($query) => $query
                ->where('status', 'escrowed')
                ->whereNotNull('entry_deadline')
                ->where('entry_deadline', '<', $now))
            // Awaiting-judging first, then escrowed still open, then the
            // rest (judged etc.); earliest deadline first within a group.
            ->orderByRaw(
                "CASE WHEN status = 'escrowed' AND entry_deadline IS NOT NULL AND entry_deadline < ? THEN 0 "
                ."WHEN status = 'escrowed' THEN 1 ELSE 2 END",
                [$now]
            )
            ->orderBy('entry_deadline')
            ->orderByDesc('id')
            ->paginate(25)
            ->withQueryString();

        return view('admin.challenges.index', [
            'pools' => $pools,
            'filter' => $filter,
            'counts' => [
                'total' => ChallengePool::query()->count(),
                'escrowed' => ChallengePool::query()->where('status', 'escrowed')->count(),
                'awaiting' => ChallengePool::query()
                    ->where('status', 'escrowed')
                    ->whereNotNull('entry_deadline')
                    ->where('entry_deadline', '<', $now)
                    ->count(),
                'judged' => ChallengePool::query()->where('status', 'judged')->count(),
            ],
        ]);
    }
}
