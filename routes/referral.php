<?php

use App\Http\Controllers\Admin\ReferralClaimController as AdminReferralClaimController;
use App\Http\Controllers\Admin\ReferralPayoutController as AdminReferralPayoutController;
use App\Http\Controllers\Referral\ClaimController;
use App\Http\Controllers\Referral\MyClaimsController;
use App\Http\Controllers\Referral\MyCodeController;
use App\Http\Controllers\Referral\SourceAttributionController;
use Illuminate\Support\Facades\Route;

/*
 * Lane G: hidden referral programme. No page in this file ever renders
 * the words "referral" or "commission" — the programme is invisible to
 * the people it pays. Route names are code only, never rendered text.
 */

// Public invite link: remember the code, then send the visitor to sign up.
Route::get('/r/{code}', function (string $code) {
    session(['signup_referral_code' => mb_strtoupper(trim($code))]);

    return redirect()->route('register');
})->name('referral.invite');

Route::middleware('auth')->group(function () {
    Route::get('/my-code', MyCodeController::class)->name('referral.my-code');
    Route::get('/my-claims', MyClaimsController::class)->name('referral.my-claims');
    Route::get('/claims/new', [ClaimController::class, 'create'])->name('referral.claims.create');
    Route::post('/claims', [ClaimController::class, 'store'])->middleware('throttle:10,60,referral-claim')->name('referral.claims.store');

    Route::get('/where-did-you-hear', [SourceAttributionController::class, 'show'])->name('referral.source.form');
    Route::post('/where-did-you-hear', [SourceAttributionController::class, 'store'])->middleware('throttle:30,60,source-attribution')->name('referral.source.store');
});

// Admin console: separate guard, separate login.
Route::prefix('admin')->name('admin.')->middleware('auth:admin')->group(function () {
    // Ledger + partner routes live in web.php (Lane D owns /admin/ledger as
    // admin.ledger.* and the partner routes as admin.referral.partner.*).
    // They were duplicated here; the duplicates REPLACED web.php's routes
    // in Laravel's collection (last registration wins per method+URI) and
    // deleted the admin.ledger.index/show names the admin nav uses.

    Route::get('/claims', [AdminReferralClaimController::class, 'index'])->name('referral.claims.index');
    Route::post('/claims/{claim}/verify', [AdminReferralClaimController::class, 'verify'])->name('referral.claims.verify');
    Route::post('/claims/{claim}/reject', [AdminReferralClaimController::class, 'reject'])->name('referral.claims.reject');

    Route::get('/payouts', [AdminReferralPayoutController::class, 'index'])->name('referral.payouts.index');
    Route::post('/payouts/aggregate', [AdminReferralPayoutController::class, 'aggregate'])->name('referral.payouts.aggregate');
    Route::post('/payouts/{payout}/mark-paid', [AdminReferralPayoutController::class, 'markPaid'])->name('referral.payouts.mark-paid');
});
