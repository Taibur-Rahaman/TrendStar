<?php

namespace App\Http\Controllers;

use App\Domain\Ugc\UgcPurchaseService;
use App\Http\Requests\StoreUgcListingRequest;
use App\Models\UgcLicense;
use App\Models\UgcListing;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;
use App\Support\WebpImage;
use InvalidArgumentException;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

class UgcLibraryController extends Controller
{
    public function __construct(private readonly UgcPurchaseService $purchases) {}

    public function index(Request $request): View
    {
        $niche = $request->string('niche')->toString() ?: null;
        $term = $request->string('q')->toString() ?: null;

        return view('ugc.index', [
            'listings' => UgcListing::available()
                ->inNiche($niche)
                ->search($term)
                ->with('creator.creatorProfile')
                ->latest()
                ->paginate(12)
                ->withQueryString(),
            'niche' => $niche,
            'term' => $term,
            'categories' => config('trendstar.categories'),
        ]);
    }

    public function create(): View
    {
        return view('ugc.create', ['categories' => config('trendstar.categories')]);
    }

    public function store(StoreUgcListingRequest $request): RedirectResponse
    {
        // listingData() stores the video + thumbnail before the listing
        // row exists; clean both up if creation then fails (orphan sweep).
        $data = $request->listingData();
        try {
            $listing = $request->user()->ugcListings()->create($data);
        } catch (Throwable $e) {
            Storage::disk('local')->delete($data['video_path']);
            WebpImage::delete($data['thumbnail_path'] ?? null);

            throw $e;
        }

        return redirect()->route('ugc.show', $listing)
            ->with('status', 'Video added to the UGC Library.');
    }

    public function show(UgcListing $listing): View
    {
        abort_unless($listing->status === 'active' || $listing->isOwnedBy(request()->user()), 404);

        $listing->load('creator.creatorProfile');

        return view('ugc.show', [
            'listing' => $listing,
            'canBuy' => request()->user() ? Gate::inspect('buy', $listing)->allowed() : false,
            'buyDenial' => request()->user() ? Gate::inspect('buy', $listing)->message() : null,
        ]);
    }

    /** Instant buy: Deal (source=ugc_purchase) + UgcLicense, file delivered at once. */
    public function buy(Request $request, UgcListing $listing): RedirectResponse
    {
        Gate::authorize('buy', $listing);

        $licenseType = $request->string('license_type')->toString() ?: 'non_exclusive';
        if (! in_array($licenseType, ['non_exclusive', 'exclusive'], true)) {
            $licenseType = 'non_exclusive';
        }

        try {
            $license = $this->purchases->buy($listing, $request->user(), $licenseType);
        } catch (InvalidArgumentException $e) {
            return redirect()->route('ugc.show', $listing)->withErrors(['buy' => $e->getMessage()]);
        }

        return redirect()->route('ugc.licenses.show', $license)
            ->with('status', 'Purchase complete. Your licence and download are ready — payout to the creator releases after 7 days.');
    }

    public function showLicense(UgcLicense $license): View
    {
        // Only the buying brand sees the licence. (No separate licence
        // policy: the licence belongs to the purchase, checked here.)
        abort_unless((int) $license->brand_user_id === (int) request()->user()->id, 403);

        return view('ugc.licenses.show', [
            'license' => $license->load(['listing', 'deal']),
        ]);
    }

    /** Download only for the buying brand, streamed from the private disk. */
    public function download(UgcLicense $license): StreamedResponse
    {
        abort_unless((int) $license->brand_user_id === (int) request()->user()->id, 403);

        $path = $license->listing->video_path;

        abort_unless(Storage::disk('local')->exists($path), 404);

        return Storage::disk('local')->download($path);
    }
}
