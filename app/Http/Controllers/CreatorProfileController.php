<?php

namespace App\Http\Controllers;

use App\Models\CreatorProfile;
use Illuminate\View\View;

/**
 * Brief 6: public creator profile. Shows only public fields. Phone, email,
 * payout numbers and verification documents live on users /
 * creator_private_details / payout_methods and are never loaded here.
 */
class CreatorProfileController extends Controller
{
    public function show(CreatorProfile $creatorProfile): View
    {
        $creatorProfile->load([
            'creatorPackages' => fn ($q) => $q->where('is_active', true)->with('creatorPackageItems')->orderBy('bundle_price_minor'),
            'customServices' => fn ($q) => $q->where('status', 'active')->orderBy('price_minor'),
            'portfolioItems' => fn ($q) => $q->orderBy('sort_order')->orderBy('id')->limit(5),
            'availability' => fn ($q) => $q->where('date', '>=', today())->where('date', '<=', today()->addDays(30))->orderBy('date'),
        ]);

        return view('creators.show', [
            'profile' => $creatorProfile,
            'isOwner' => auth()->id() === $creatorProfile->user_id,
        ]);
    }
}
