<?php

use App\Http\Controllers\ChallengeController;
use App\Http\Controllers\GiftingController;
use App\Http\Controllers\LiveAffiliateController;
use App\Http\Controllers\LiveSessionController;
use App\Http\Controllers\SeederShortlistController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Lane I — Live Selling, Challenge Campaigns, Gifting / Seeding
|--------------------------------------------------------------------------
| WIRING NOTE (merge lane): this file is NOT required from routes/web.php
| by the patch. Add ONE line to routes/web.php, inside the existing file:
|
|     require __DIR__.'/live_challenge_gifting.php';
|
| The require is deliberately left out of this patch so the merge lane
| owns the single web.php edit and no lane patch ever touches Brief 1
| files. Until that line is added, these routes do not exist.
*/

Route::middleware('auth')->group(function () {
    // Live Selling / Page Takeover
    Route::get('/live-sessions/create', [LiveSessionController::class, 'create'])->name('live-sessions.create');
    Route::post('/live-sessions', [LiveSessionController::class, 'store'])->name('live-sessions.store');
    Route::get('/live-sessions/{liveSession}', [LiveSessionController::class, 'show'])->name('live-sessions.show');
    Route::post('/live-sessions/{liveSession}/escrow', [LiveSessionController::class, 'markEscrowed'])->name('live-sessions.escrow');
    Route::post('/live-sessions/{liveSession}/start', [LiveSessionController::class, 'start'])->name('live-sessions.start');
    Route::post('/live-sessions/{liveSession}/complete', [LiveSessionController::class, 'complete'])->name('live-sessions.complete');
    Route::post('/live-sessions/{liveSession}/cancel', [LiveSessionController::class, 'cancel'])->name('live-sessions.cancel');

    // Live affiliate sales (promo code / link)
    Route::post('/live-sessions/{liveSession}/sales', [LiveAffiliateController::class, 'store'])->name('live-sessions.sales.store');
    Route::get('/affiliate-sales/{sale}', [LiveAffiliateController::class, 'show'])->name('affiliate-sales.show');

    // Challenge Campaigns
    Route::post('/challenges', [ChallengeController::class, 'store'])->name('challenges.store');
    Route::get('/challenges/{challenge}', [ChallengeController::class, 'show'])->name('challenges.show');
    Route::post('/challenges/{challenge}/entries', [ChallengeController::class, 'submitEntry'])->name('challenges.entries.store');
    Route::post('/challenge-entries/{entry}/views', [ChallengeController::class, 'recordViews'])->name('challenge-entries.views.store');

    // Gifting / Seeding
    Route::get('/gifts', [GiftingController::class, 'index'])->name('gifts.index');
    Route::post('/gifts', [GiftingController::class, 'store'])->name('gifts.store');
    Route::post('/gifts/{shipment}/transition', [GiftingController::class, 'transition'])->name('gifts.transition');
    Route::get('/seeders/shortlist', [SeederShortlistController::class, 'index'])->name('seeders.shortlist');
});

// Judging is admin-only (security fix H1): the route accepts either guard
// for authentication, but the controller requires the admin guard — a
// marketplace-only session gets 403, not a silent pass.
Route::post('/challenges/{challenge}/judge', [ChallengeController::class, 'judge'])
    ->middleware('auth:web,admin')->name('challenges.judge');
