<?php

namespace App\Http\Controllers\Creator;

use App\Http\Controllers\Controller;
use App\Models\CreatorProfile;
use App\Support\ProfileOptions;
use App\Support\WebpImage;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Brief 6: one form that creates the creator profile when none exists and
 * edits it afterwards. Rate card, custom services, portfolio and availability
 * are managed on the same page once the profile exists (ProfileItemsController).
 * Private details (phone, email, payout numbers, documents) are never edited
 * or shown here.
 */
class ProfileController extends Controller
{
    public function edit(Request $request): View
    {
        $profile = $request->user()->creatorProfile()
            ->with([
                'creatorPackages' => fn ($q) => $q->with('creatorPackageItems')->latest(),
                'customServices' => fn ($q) => $q->latest(),
                'portfolioItems' => fn ($q) => $q->orderBy('sort_order')->orderBy('id'),
                'availability' => fn ($q) => $q->where('date', '>=', today())->orderBy('date'),
            ])
            ->first();

        return view('creator.profile.edit', [
            'profile' => $profile,
            'user' => $request->user(),
            'categories' => ProfileOptions::categories(),
        ]);
    }

    public function save(Request $request): RedirectResponse
    {
        $categories = array_keys(ProfileOptions::categories());

        $data = $request->validate([
            'display_name' => ['required', 'string', 'max:120'],
            'nickname' => ['nullable', 'string', 'max:60'],
            'bio' => ['nullable', 'string', 'max:280'],
            'city' => ['nullable', 'string', 'max:60'],
            'niches' => ['required', 'array', 'min:1', 'max:3'],
            'niches.*' => ['string', Rule::in($categories)],
            'languages' => ['required', 'array', 'min:1'],
            'languages.*' => ['string', Rule::in(array_keys(ProfileOptions::LANGUAGES))],
            'handles' => ['nullable', 'array'],
            'handles.*' => ['nullable', 'string', 'max:100', 'regex:/^@?[A-Za-z0-9._\-]+$/'],
            'followers_count' => ['nullable', 'integer', 'min:0', 'max:2000000000'],
            'avg_views_last_10' => ['nullable', 'integer', 'min:0', 'max:2000000000'],
            'engagement_rate' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'audience_age_range' => ['nullable', Rule::in(ProfileOptions::AUDIENCE_AGE_RANGES)],
            'audience_locations' => ['nullable', 'string', 'max:200'],
            'available_for_work' => ['nullable', 'boolean'],
            'photo' => array_merge(['nullable'], WebpImage::RULES, [WebpImage::decodableRule()]),
        ], [
            'handles.*.regex' => 'Use only the handle, for example @yourname, not a full link.',
            'niches.required' => 'Pick at least one niche.',
            'languages.required' => 'Pick at least one language.',
        ]);

        // Only the four supported platforms; blank handles are dropped.
        $handles = [];
        foreach (array_keys(ProfileOptions::PLATFORMS) as $platform) {
            $handle = trim((string) ($data['handles'][$platform] ?? ''));
            if ($handle !== '') {
                $handles[$platform] = '@'.ltrim($handle, '@');
            }
        }

        $niches = array_values(array_unique($data['niches']));
        $labels = array_map(fn ($n) => ProfileOptions::categories()[$n], $niches);
        $locations = collect(explode(',', (string) ($data['audience_locations'] ?? '')))
            ->map(fn ($l) => trim($l))->filter()->unique()->take(5)->values()->all();

        $avgViews = (int) ($data['avg_views_last_10'] ?? 0);
        $engagement = round((float) ($data['engagement_rate'] ?? 0), 2);
        $available = $request->boolean('available_for_work');

        $attributes = [
            'display_name' => $data['display_name'],
            'nickname' => $data['nickname'] ?? null,
            'bio' => $data['bio'] ?? null,
            'city' => $data['city'] ?? null,
            'niches' => $niches,
            'category' => $niches[0],
            'niche_label' => mb_substr(implode(' & ', array_slice($labels, 0, 2)), 0, 80),
            'languages' => array_values(array_unique($data['languages'])),
            'social_handles' => $handles,
            'platforms' => array_keys($handles),
            'followers_count' => (int) ($data['followers_count'] ?? 0),
            // Brief 1 and Lane B both store these; keep the two naming sets in step.
            'avg_views_last_10' => $avgViews,
            'avg_views' => $avgViews,
            'engagement_rate' => $engagement,
            'engagement_rate_bps' => (int) round($engagement * 100),
            'audience_age_range' => $data['audience_age_range'] ?? null,
            'audience_locations' => $locations,
            'available_for_work' => $available,
            'is_available' => $available,
        ];

        $user = $request->user();
        $profile = $user->creatorProfile()->first();
        $creating = $profile === null;

        if ($creating) {
            $profile = new CreatorProfile;
            $profile->user()->associate($user);
        }
        $profile->fill($attributes);

        // Orphan sweep: delete the old photo only after the new path is
        // safely saved. Deleting it first meant a failed save left the
        // row pointing at a deleted file and the new upload orphaned.
        $oldPhoto = null;
        $newPhoto = null;
        if ($request->hasFile('photo')) {
            $oldPhoto = $profile->photo_path;
            $newPhoto = WebpImage::store($request->file('photo'), 'creators/'.$user->id);
            $profile->photo_path = $newPhoto;
            $profile->avatar_path = $newPhoto;
        }

        try {
            $profile->save();
        } catch (\Throwable $e) {
            WebpImage::delete($newPhoto);

            throw $e;
        }

        if ($newPhoto !== null && $oldPhoto && $oldPhoto !== $newPhoto) {
            WebpImage::delete($oldPhoto);
        }

        return redirect()->route('creator.profile.edit')->with('status', $creating
            ? 'Profile created. Add your rate card, services and best Reels below.'
            : 'Profile saved.');
    }
}
