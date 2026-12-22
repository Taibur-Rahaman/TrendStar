<?php

namespace App\Http\Controllers\Creator;

use App\Http\Controllers\Controller;
use App\Models\CreatorAvailability;
use App\Models\CreatorPackage;
use App\Models\CreatorProfile;
use App\Models\CustomService;
use App\Models\PortfolioItem;
use App\Support\ProfileOptions;
use App\Support\WebpImage;
use App\Support\DeadlockRetry;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Brief 6: rate card (CreatorPackage + CreatorPackageItem), custom services
 * (CustomService), portfolio (PortfolioItem) and availability
 * (CreatorAvailability) for the signed-in creator's own profile.
 * Every item is looked up through the owner's profile, so nobody can touch
 * another creator's rows by guessing an id.
 */
class ProfileItemsController extends Controller
{
    private const ANCHORS = [
        'packages' => 'rate-card',
        'services' => 'services',
        'portfolio' => 'portfolio',
        'availability' => 'availability',
    ];

    public function storePackage(Request $request): RedirectResponse
    {
        $profile = $this->profile($request);

        $data = $request->validateWithBag('package', [
            'title' => ['required', 'string', 'max:120'],
            'description' => ['nullable', 'string', 'max:1000'],
            'bundle_price' => ['required', 'integer', 'min:100', 'max:100000000'],
            'items' => ['required', 'array', 'min:1', 'max:5'],
            'items.*.deliverable_type' => ['nullable', Rule::in(array_keys(ProfileOptions::DELIVERABLE_TYPES))],
            'items.*.platform' => ['nullable', Rule::in(array_keys(ProfileOptions::PLATFORMS))],
            'items.*.quantity' => ['nullable', 'integer', 'min:1', 'max:20'],
        ]);

        $items = collect($data['items'])
            ->filter(fn ($i) => ! empty($i['deliverable_type']) && ! empty($i['platform']))
            ->values();

        if ($items->isEmpty()) {
            return back()->withErrors(['items' => 'Add at least one deliverable with a platform.'], 'package')->withInput();
        }

        DeadlockRetry::transaction(function () use ($profile, $data, $items) {
            $package = $profile->creatorPackages()->create([
                'title' => $data['title'],
                'description' => $data['description'] ?? null,
                'bundle_price_minor' => (int) $data['bundle_price'] * 100,
                'currency' => $profile->currency ?? 'BDT',
                'is_active' => true,
            ]);
            foreach ($items as $item) {
                $package->creatorPackageItems()->create([
                    'deliverable_type' => $item['deliverable_type'],
                    'platform' => $item['platform'],
                    'quantity' => (int) ($item['quantity'] ?? 1),
                ]);
            }
        });

        $this->refreshStartingRate($profile);

        return $this->back('packages', 'Rate card item added.');
    }

    public function destroyPackage(Request $request, int $package): RedirectResponse
    {
        $this->profile($request)->creatorPackages()->findOrFail($package)->delete();
        $this->refreshStartingRate($this->profile($request));

        return $this->back('packages', 'Rate card item removed.');
    }

    public function storeService(Request $request): RedirectResponse
    {
        $profile = $this->profile($request);

        $data = $request->validateWithBag('service', [
            'title' => ['required', 'string', 'max:120'],
            'description' => ['required', 'string', 'max:2000'],
            'platform' => ['required', Rule::in([...array_keys(ProfileOptions::PLATFORMS), 'multi'])],
            'duration_text' => ['nullable', 'string', 'max:100'],
            'deliverables' => ['required', 'string', 'max:500'],
            'delivery_days' => ['required', 'integer', 'min:1', 'max:90'],
            'revisions_included' => ['required', 'integer', 'min:0', 'max:3'],
            'price' => ['required', 'integer', 'min:100', 'max:100000000'],
            'pricing_mode' => ['required', Rule::in(['fixed', 'starting_from'])],
        ], [], ['revisions_included' => 'revisions']);

        $profile->customServices()->create([
            'title' => $data['title'],
            'description' => $data['description'],
            'platform' => $data['platform'],
            'duration_text' => $data['duration_text'] ?? null,
            'deliverables' => collect(explode(',', $data['deliverables']))->map(fn ($d) => trim($d))->filter()->values()->all(),
            'delivery_days' => (int) $data['delivery_days'],
            'revisions_included' => (int) $data['revisions_included'],
            'price_minor' => (int) $data['price'] * 100,
            'currency' => $profile->currency ?? 'BDT',
            'pricing_mode' => $data['pricing_mode'],
            'status' => 'active',
        ]);

        $this->refreshStartingRate($profile);

        return $this->back('services', 'Service added.');
    }

    public function toggleService(Request $request, int $service): RedirectResponse
    {
        $row = $this->profile($request)->customServices()->findOrFail($service);
        // Paused services stay on the profile owner's page but are hidden from brands.
        $row->update(['status' => $row->status === 'active' ? 'paused' : 'active']);
        $this->refreshStartingRate($this->profile($request));

        return $this->back('services', $row->status === 'active' ? 'Service is live again.' : 'Service paused.');
    }

    public function destroyService(Request $request, int $service): RedirectResponse
    {
        $row = $this->profile($request)->customServices()->findOrFail($service);
        $row->update(['status' => 'deleted']);
        $row->delete();
        $this->refreshStartingRate($this->profile($request));

        return $this->back('services', 'Service removed.');
    }

    public function storePortfolio(Request $request): RedirectResponse
    {
        $profile = $this->profile($request);

        if ($profile->portfolioItems()->count() >= ProfileOptions::MAX_PORTFOLIO_ITEMS) {
            return back()->withErrors(['media_url' => 'You can show up to '.ProfileOptions::MAX_PORTFOLIO_ITEMS.' Reels. Remove one first.'], 'portfolio');
        }

        $data = $request->validateWithBag('portfolio', [
            'title' => ['required', 'string', 'max:120'],
            'media_url' => ['required', 'url:https', 'max:500'],
            'platform' => ['required', Rule::in(array_keys(ProfileOptions::PLATFORMS))],
            'views' => ['nullable', 'integer', 'min:0', 'max:2000000000'],
            'thumbnail' => array_merge(['nullable'], WebpImage::RULES, [WebpImage::decodableRule()]),
        ]);

        $item = new PortfolioItem([
            'title' => $data['title'],
            'media_url' => $data['media_url'],
            'platform' => $data['platform'],
            'views_at_upload' => (int) ($data['views'] ?? 0),
            'sort_order' => (int) $profile->portfolioItems()->max('sort_order') + 1,
            'is_featured' => true,
        ]);
        $item->creator_profile_id = $profile->id;
        if ($request->hasFile('thumbnail')) {
            $item->thumbnail_path = WebpImage::store($request->file('thumbnail'), 'creators/'.$profile->user_id.'/portfolio', 900);
        }
        try {
            $item->save();
        } catch (\Throwable $e) {
            // Orphan sweep: a failed create must not leave the stored
            // thumbnail behind with no row pointing at it.
            WebpImage::delete($item->thumbnail_path);

            throw $e;
        }

        return $this->back('portfolio', 'Reel added to your portfolio.');
    }

    public function destroyPortfolio(Request $request, int $item): RedirectResponse
    {
        $row = $this->profile($request)->portfolioItems()->findOrFail($item);
        // Orphan sweep: row first, file second — if the row delete fails
        // the thumbnail must still exist for the surviving row.
        $thumbnail = $row->thumbnail_path;
        $row->delete();
        WebpImage::delete($thumbnail);

        return $this->back('portfolio', 'Reel removed.');
    }

    public function storeAvailability(Request $request): RedirectResponse
    {
        $profile = $this->profile($request);

        $data = $request->validateWithBag('availability', [
            'from' => ['required', 'date', 'after_or_equal:today'],
            'to' => ['nullable', 'date', 'after_or_equal:from', 'before_or_equal:'.today()->addDays(180)->toDateString()],
            'status' => ['required', Rule::in(array_keys(ProfileOptions::AVAILABILITY_STATUSES))],
            'note' => ['nullable', 'string', 'max:255'],
        ]);

        $from = \Carbon\CarbonImmutable::parse($data['from']);
        $to = isset($data['to']) ? \Carbon\CarbonImmutable::parse($data['to']) : $from;

        if ($from->diffInDays($to) > 60) {
            return back()->withErrors(['to' => 'Set at most 60 days at a time.'], 'availability')->withInput();
        }

        DeadlockRetry::transaction(function () use ($profile, $from, $to, $data) {
            for ($day = $from; $day->lte($to); $day = $day->addDay()) {
                // whereDate: the date cast writes a time part on some drivers.
                $row = CreatorAvailability::query()
                    ->where('creator_profile_id', $profile->id)
                    ->whereDate('date', $day->toDateString())
                    ->first() ?? new CreatorAvailability(['creator_profile_id' => $profile->id, 'date' => $day->toDateString()]);
                $row->fill(['status' => $data['status'], 'note' => $data['note'] ?? null])->save();
            }
        });

        return $this->back('availability', 'Availability updated.');
    }

    public function destroyAvailability(Request $request, int $availability): RedirectResponse
    {
        $this->profile($request)->availability()->findOrFail($availability)->delete();

        return $this->back('availability', 'Date cleared.');
    }

    private function profile(Request $request): CreatorProfile
    {
        $profile = $request->user()->creatorProfile()->first();
        abort_if($profile === null, 404);

        return $profile;
    }

    /** "From BDT X" on creator cards follows the cheapest live rate card item or service. */
    private function refreshStartingRate(CreatorProfile $profile): void
    {
        $prices = array_filter([
            $profile->creatorPackages()->where('is_active', true)->min('bundle_price_minor'),
            $profile->customServices()->where('status', 'active')->min('price_minor'),
        ], fn ($v) => $v !== null);

        $profile->forceFill(['starting_rate_minor' => $prices === [] ? 0 : (int) min($prices)])->save();
    }

    private function back(string $section, string $message): RedirectResponse
    {
        return redirect()->to(route('creator.profile.edit').'#'.self::ANCHORS[$section])->with('status', $message);
    }
}
