<?php

namespace App\Http\Controllers;

use App\Domain\Deals\DraftService;
use App\Http\Requests\ReviewDraftRequest;
use App\Http\Requests\StoreDraftRequest;
use App\Http\Requests\SubmitFinalLinkRequest;
use App\Models\Deal;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Storage;
use InvalidArgumentException;
use Throwable;

class DealDraftController extends Controller
{
    public function store(StoreDraftRequest $request, Deal $deal, DraftService $drafts): RedirectResponse
    {
        // Pin the PRIVATE disk explicitly (like the UGC video): a draft is
        // deal-private work product, so it must never land on the public
        // disk just because FILESYSTEM_DISK was changed on the server.
        $path = $request->file('draft')->store("deals/{$deal->id}/drafts", 'local');
        try {
            $drafts->submitDraft($deal, $path, $request->validated('caption'));
        } catch (Throwable $e) {
            // Orphan sweep: the file is stored before the service runs, so
            // any failure there (status race, DB error) must not leave a
            // private draft file with no deliverable row pointing at it.
            Storage::disk('local')->delete($path);

            throw $e;
        }

        return redirect()->route('deals.show', $deal)->with('status', 'Draft submitted. The brand has 72 hours to review.');
    }

    public function review(ReviewDraftRequest $request, Deal $deal, DraftService $drafts): RedirectResponse
    {
        $data = $request->validated();
        try {
            $fee = isset($data['extra_revision_fee']) ? (int) $data['extra_revision_fee'] * 100 : null;
            $drafts->reviewDraft($deal, $data['action'], $fee);
        } catch (InvalidArgumentException $e) {
            return back()->withErrors(['action' => $e->getMessage()]);
        }

        $message = $data['action'] === 'approve'
            ? 'Draft approved. The 7-day payout hold has started.'
            : 'Revision requested. The creator has been notified.';

        return redirect()->route('deals.show', $deal)->with('status', $message);
    }

    public function finalLink(SubmitFinalLinkRequest $request, Deal $deal, DraftService $drafts): RedirectResponse
    {
        try {
            $drafts->submitFinalLink($deal, $request->validated('final_url'));
        } catch (InvalidArgumentException $e) {
            return back()->withErrors(['final_url' => $e->getMessage()]);
        }

        return redirect()->route('deals.show', $deal)->with('status', 'Final link posted.');
    }
}
