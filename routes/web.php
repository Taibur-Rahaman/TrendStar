<?php

use App\Http\Controllers\Admin;
use App\Http\Controllers\Auth\ChangePasswordController;
use App\Http\Controllers\Auth\ForgotPasswordController;
use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\Auth\RegisterController;
use App\Http\Controllers\Auth\ResetPasswordController;
use App\Http\Controllers\Brand;
use App\Http\Controllers\BrandAnalyticsController;
use App\Http\Controllers\BulkHireController;
use App\Http\Controllers\CampaignApplicationController;
use App\Http\Controllers\CampaignController;
use App\Http\Controllers\CampaignPostController;
use App\Http\Controllers\ClippingCampaignController;
use App\Http\Controllers\ClippingDealController;
use App\Http\Controllers\ClippingSnapshotController;
use App\Http\Controllers\Creator;
use App\Http\Controllers\CreatorController;
use App\Http\Controllers\CreatorProfileController;
use App\Http\Controllers\CrmIssueCommentController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\DealChatController;
use App\Http\Controllers\DealController;
use App\Http\Controllers\DealDeliverableController;
use App\Http\Controllers\DealDraftController;
use App\Http\Controllers\DealPayoutController;
use App\Http\Controllers\HomeController;
use App\Http\Controllers\Invite\InviteController;
use App\Http\Controllers\MessagesController;
use App\Http\Controllers\ModeController;
use App\Http\Controllers\MyCreatorsController;
use App\Http\Controllers\NavFavouriteController;
use App\Http\Controllers\RetainerController;
use App\Http\Controllers\ReviewController;
use App\Http\Controllers\SettingsController;
use App\Http\Controllers\SocialAccountController;
use App\Http\Controllers\SponsorMatchController;
use App\Http\Controllers\SubscriptionController;
use App\Http\Controllers\TriplePayController;
use App\Http\Controllers\UgcLibraryController;
use App\Http\Controllers\WalletController;
use App\Http\Controllers\WhitelistingController;
use Illuminate\Support\Facades\Route;

// Public marketplace
Route::get('/', HomeController::class)->name('home');
Route::get('/creators', CreatorController::class)->name('creators.index');
Route::get('/creators/{creatorProfile}', [CreatorProfileController::class, 'show'])->name('creators.show')->whereNumber('creatorProfile');
Route::get('/campaigns', [CampaignController::class, 'index'])->name('campaigns.index');
Route::get('/campaigns/{campaign}', [CampaignController::class, 'show'])->name('campaigns.show')->whereNumber('campaign');

// UGC Library (public browse; sold-exclusive listings hidden)
Route::get('/ugc', [UgcLibraryController::class, 'index'])->name('ugc.index');
Route::get('/ugc/create', [UgcLibraryController::class, 'create'])->middleware('auth')->name('ugc.create');
Route::get('/ugc/{listing}', [UgcLibraryController::class, 'show'])->name('ugc.show');

// Clipping campaigns (public view; create is auth-only and must register first
// so /clipping/campaigns/create is not swallowed by the {campaign} show route)
Route::get('/clipping/campaigns/create', [ClippingCampaignController::class, 'create'])->middleware('auth')->name('clipping.campaigns.create');
Route::get('/clipping/campaigns/{campaign}', [ClippingCampaignController::class, 'show'])->name('clipping.campaigns.show');

// Marketplace accounts (email or phone + password)
Route::middleware('guest')->group(function () {
    Route::get('/register', [RegisterController::class, 'create'])->name('register');
    Route::post('/register', [RegisterController::class, 'store'])->middleware('throttle:10,1,guest-register');
    Route::get('/login', [LoginController::class, 'create'])->name('login');
    Route::post('/login', [LoginController::class, 'store']);

    // Marketplace password recovery (Laravel password broker, token
    // table password_reset_tokens already exists from migration 0001;
    // no new migration). Email-only: phone-only accounts have no
    // address to send the link to.
    Route::get('/forgot-password', [ForgotPasswordController::class, 'create'])->name('password.request');
    Route::post('/forgot-password', [ForgotPasswordController::class, 'store'])->middleware('throttle:10,1,guest-forgot-password')->name('password.email');
    Route::get('/reset-password/{token}', [ResetPasswordController::class, 'create'])->name('password.reset');
    Route::post('/reset-password', [ResetPasswordController::class, 'store'])->middleware('throttle:10,1,guest-reset-password')->name('password.update');
});

Route::middleware('auth')->group(function () {
    Route::post('/logout', [LoginController::class, 'destroy'])->name('logout');
    Route::get('/dashboard', DashboardController::class)->name('dashboard');
    Route::post('/mode', [ModeController::class, 'update'])->name('mode.update');
    Route::post('/nav-favourites', [NavFavouriteController::class, 'toggle'])->name('nav-favourites.toggle');
    Route::post('/campaigns/{campaign}/apply', [CampaignApplicationController::class, 'store'])->name('campaigns.apply');

    // Brief 6: sidebar destinations (Messages, Wallet, Settings)
    Route::get('/messages', [MessagesController::class, 'index'])->name('messages.index');
    Route::get('/wallet', [WalletController::class, 'index'])->name('wallet.index');
    Route::get('/settings', [SettingsController::class, 'show'])->name('settings.index');
    // Signed-in password change (the emailed reset flow above is for
    // signed-out recovery). Throttle matches the admin own-password
    // change: 5 attempts per hour, in its own bucket.
    Route::get('/settings/password', [ChangePasswordController::class, 'edit'])->name('settings.password.edit');
    Route::put('/settings/password', [ChangePasswordController::class, 'update'])->middleware('throttle:5,60,account-password-change')->name('settings.password.update');
    Route::put('/settings/notifications', [SettingsController::class, 'updateNotifications'])->name('settings.notifications.update');
    Route::post('/settings/notifications/read', [SettingsController::class, 'markNotificationsRead'])->name('settings.notifications.read');

    // Lane J — Triple Pay, Whitelisting, Creator Ladder, Bulk Hire, Trusted Pair, Retainer
    Route::get('/my-creators', [MyCreatorsController::class, 'index'])->name('my-creators.index');
    Route::post('/my-creators/{pair}/rebook', [MyCreatorsController::class, 'rebook'])->name('my-creators.rebook');
    Route::post('/deals/{deal}/promo-code', [TriplePayController::class, 'applyPromoCode'])->name('deals.promo-code.store');
    Route::post('/deals/{deal}/whitelisting', [WhitelistingController::class, 'store'])->name('deals.whitelisting.store');
    Route::post('/whitelisting/{license}/activate', [WhitelistingController::class, 'activate'])->name('whitelisting.activate');
    // "Where did you hear?" gates (source-answered): the first-deal gate
    // sits on every route that creates a deal (brand hires) and on the
    // creator's first substantive action on a deal (first draft, first
    // clipping post link). The deal-close gate sits on the two receipt
    // confirmations that close a deal as paid_out. The first-chat gate
    // sits on the deal chat routes, per pair per deal.
    Route::post('/campaigns/{campaign}/bulk-hire', [BulkHireController::class, 'store'])->middleware('source-answered:first_deal')->name('campaigns.bulk-hire.store');
    Route::post('/retainers', [RetainerController::class, 'store'])->name('retainers.store');
    Route::post('/retainers/{retainer}/bill', [RetainerController::class, 'bill'])->name('retainers.bill');
    Route::post('/deals/{deal}/deliverables', [DealDeliverableController::class, 'store'])->name('deals.deliverables.store');
    Route::post('/deals/{deal}/deliverables/{deliverable}/request-revision', [DealDeliverableController::class, 'requestRevision'])->name('deals.deliverables.request-revision');

    // Subscriptions (Brand Pro / Creator Boost / Sponsor Premium)
    Route::get('/subscriptions', [SubscriptionController::class, 'index'])->name('subscriptions.index');
    Route::post('/subscriptions', [SubscriptionController::class, 'store'])->name('subscriptions.store');
    Route::post('/subscriptions/{subscription}/renew', [SubscriptionController::class, 'renew'])->name('subscriptions.renew');
    Route::delete('/subscriptions/{subscription}', [SubscriptionController::class, 'destroy'])->name('subscriptions.destroy');

    // Brand Pro analytics
    Route::get('/brand/analytics', [BrandAnalyticsController::class, 'index'])->name('brand.analytics');

    // Sponsor Premium Smart Match lists
    Route::get('/sponsor/matches', [SponsorMatchController::class, 'index'])->name('sponsor.matches');

    // Clipping pay-per-view
    // The two list routes live here (auth-only) while create/show stay
    // public above: GET /clipping/campaigns is a different URI from
    // /clipping/campaigns/create, so it is never swallowed by the show
    // route — but keep the create route declared before {campaign} anyway.
    Route::get('/clipping/campaigns', [ClippingCampaignController::class, 'index'])->name('clipping.campaigns.index');
    Route::get('/clipping/deals', [ClippingDealController::class, 'index'])->name('clipping.deals.index');
    Route::post('/clipping/campaigns', [ClippingCampaignController::class, 'store'])->name('clipping.campaigns.store');
    Route::post('/clipping/campaigns/{campaign}/apply', [ClippingDealController::class, 'apply'])->name('clipping.campaigns.apply');
    Route::post('/clipping/campaigns/{campaign}/applications/{application}/hire', [ClippingDealController::class, 'hire'])->middleware('source-answered:first_deal')->name('clipping.applications.hire');
    Route::get('/clipping/deals/{deal}', [ClippingDealController::class, 'show'])->name('clipping.deals.show');
    Route::post('/clipping/deals/{deal}/fund', [ClippingDealController::class, 'fund'])->name('clipping.deals.fund');
    Route::post('/clipping/deals/{deal}/post-link', [ClippingDealController::class, 'submitPostLink'])->middleware('source-answered:first_deal')->name('clipping.deals.post-link');
    Route::post('/clipping/deals/{clipping}/snapshots', [ClippingSnapshotController::class, 'store'])->name('clipping.snapshots.store');

    // UGC Library
    Route::post('/ugc', [UgcLibraryController::class, 'store'])->name('ugc.store');
    Route::post('/ugc/{listing}/buy', [UgcLibraryController::class, 'buy'])->name('ugc.buy');
    Route::get('/ugc/licenses/{license}', [UgcLibraryController::class, 'showLicense'])->name('ugc.licenses.show');
    Route::get('/ugc/licenses/{license}/download', [UgcLibraryController::class, 'download'])->name('ugc.download');
    Route::get('/campaigns/create', [CampaignPostController::class, 'create'])->name('campaigns.create');
    Route::post('/campaigns', [CampaignPostController::class, 'store'])->name('campaigns.store');
    Route::post('/campaigns/{campaign}/applications/{application}/shortlist', [CampaignApplicationController::class, 'shortlist'])->name('campaigns.applications.shortlist');
    Route::post('/campaigns/{campaign}/applications/{application}/reject', [CampaignApplicationController::class, 'reject'])->name('campaigns.applications.reject');
    Route::post('/campaigns/{campaign}/applications/{application}/hire', [CampaignApplicationController::class, 'hire'])->middleware('source-answered:first_deal')->name('campaigns.applications.hire');

    // Connected social accounts (Lane K): optional, read-only OAuth.
    Route::get('/social-accounts', [SocialAccountController::class, 'index'])->name('social-accounts.index');
    Route::get('/social-accounts/connect/{platform}', [SocialAccountController::class, 'connect'])->name('social-accounts.connect');
    Route::get('/social-accounts/callback/{platform}', [SocialAccountController::class, 'callback'])->name('social-accounts.callback');
    Route::post('/social-accounts/{socialAccount}/disconnect', [SocialAccountController::class, 'disconnect'])->name('social-accounts.disconnect');

    Route::get('/deals/{deal}', [DealController::class, 'show'])->name('deals.show');
    Route::post('/deals/{deal}/fund', [DealController::class, 'fund'])->name('deals.fund');
    Route::post('/deals/{deal}/draft', [DealDraftController::class, 'store'])->middleware('source-answered:first_deal')->name('deals.draft.store');
    Route::post('/deals/{deal}/draft/review', [DealDraftController::class, 'review'])->name('deals.draft.review');
    Route::post('/deals/{deal}/final-link', [DealDraftController::class, 'finalLink'])->name('deals.final-link');
    Route::get('/deals/{deal}/payout', [DealPayoutController::class, 'show'])->name('deals.payout');
    Route::post('/deals/{deal}/payout/method', [DealPayoutController::class, 'storeMethod'])->middleware('throttle:20,60,payout-method')->name('deals.payout.method');
    // Sensitive-write throttles: the third throttle parameter is a key
    // prefix — without it Laravel keys every throttle bucket by user/IP
    // alone and these routes would share one counter.
    // Lane K: rail selection (PATCH) + non-escrow receipt confirmation.
    // MERGE: K's confirm route keeps the name deals.payout.confirm; Lane C's
    // per-payout escrow route is renamed deals.payouts.confirm (its URI has
    // /payouts/{payout}/) — no C test uses the old name (they use literal URIs).
    Route::patch('/deals/{deal}/payout', [DealPayoutController::class, 'update'])->middleware('throttle:30,60,payout-rail')->name('deals.payout.update');
    Route::post('/deals/{deal}/payout/confirm', [DealPayoutController::class, 'confirmReceipt'])->middleware('source-answered:deal_close')->name('deals.payout.confirm');
    Route::post('/deals/{deal}/payouts/{payout}/confirm', [DealPayoutController::class, 'confirm'])->middleware('source-answered:deal_close')->name('deals.payouts.confirm');
    Route::post('/deals/{deal}/reviews', [ReviewController::class, 'store'])->name('deals.reviews.store');
    Route::get('/chat/{conversation}', [DealChatController::class, 'show'])->middleware('source-answered:first_chat')->name('deals.chat');
    Route::post('/chat/{conversation}/messages', [DealChatController::class, 'store'])->middleware('source-answered:first_chat')->name('deals.chat.messages');
    Route::post('/chat/{conversation}/messages/{message}/report', [DealChatController::class, 'report'])->middleware('source-answered:first_chat')->name('deals.chat.report');

    // Brand CRM + disputes (Lane D)
    Route::prefix('brand')->name('brand.')->group(function () {
        // Brief 6: brand profile create + edit (one form)
        Route::get('/profile', [Brand\ProfileController::class, 'edit'])->name('profile.edit');
        Route::post('/profile', [Brand\ProfileController::class, 'save'])->name('profile.save');
        Route::get('/crm', [Brand\CrmIssueController::class, 'index'])->name('crm.index');
        Route::get('/crm/create', [Brand\CrmIssueController::class, 'create'])->name('crm.create');
        Route::post('/crm', [Brand\CrmIssueController::class, 'store'])->name('crm.store');
        Route::get('/crm/{issue}', [Brand\CrmIssueController::class, 'show'])->name('crm.show');
        Route::patch('/crm/{issue}', [Brand\CrmIssueController::class, 'update'])->name('crm.update');
        Route::get('/disputes', [Brand\DisputeController::class, 'index'])->name('disputes.index');
        Route::get('/disputes/create', [Brand\DisputeController::class, 'create'])->name('disputes.create');
        Route::post('/disputes', [Brand\DisputeController::class, 'store'])->name('disputes.store');
        Route::get('/disputes/{dispute}', [Brand\DisputeController::class, 'show'])->name('disputes.show');
    });

    // Creator bio verification + CRM (Lane D)
    Route::prefix('creator')->name('creator.')->group(function () {
        // Brief 6: creator profile create + edit (one form) and its rate card / services / portfolio / availability
        Route::get('/profile', [Creator\ProfileController::class, 'edit'])->name('profile.edit');
        Route::post('/profile', [Creator\ProfileController::class, 'save'])->name('profile.save');
        Route::post('/profile/packages', [Creator\ProfileItemsController::class, 'storePackage'])->name('profile.packages.store');
        Route::delete('/profile/packages/{package}', [Creator\ProfileItemsController::class, 'destroyPackage'])->name('profile.packages.destroy')->whereNumber('package');
        Route::post('/profile/services', [Creator\ProfileItemsController::class, 'storeService'])->name('profile.services.store');
        Route::patch('/profile/services/{service}', [Creator\ProfileItemsController::class, 'toggleService'])->name('profile.services.toggle')->whereNumber('service');
        Route::delete('/profile/services/{service}', [Creator\ProfileItemsController::class, 'destroyService'])->name('profile.services.destroy')->whereNumber('service');
        Route::post('/profile/portfolio', [Creator\ProfileItemsController::class, 'storePortfolio'])->name('profile.portfolio.store');
        Route::delete('/profile/portfolio/{item}', [Creator\ProfileItemsController::class, 'destroyPortfolio'])->name('profile.portfolio.destroy')->whereNumber('item');
        Route::post('/profile/availability', [Creator\ProfileItemsController::class, 'storeAvailability'])->name('profile.availability.store');
        Route::delete('/profile/availability/{availability}', [Creator\ProfileItemsController::class, 'destroyAvailability'])->name('profile.availability.destroy')->whereNumber('availability');
        Route::get('/bio', [Creator\BioVerificationController::class, 'index'])->name('bio.index');
        Route::post('/bio', [Creator\BioVerificationController::class, 'store'])->middleware('throttle:10,60,bio-issue')->name('bio.store');
        Route::get('/bio/{bioVerification}', [Creator\BioVerificationController::class, 'show'])->name('bio.show');
        Route::post('/bio/{bioVerification}/check', [Creator\BioVerificationController::class, 'check'])->middleware('throttle:10,15,bio-check')->name('bio.check');
        Route::post('/bio/{bioVerification}/proof', [Creator\BioVerificationController::class, 'submitProof'])->middleware('throttle:10,60,bio-proof')->name('bio.proof');
        Route::get('/crm', [Creator\CrmIssueController::class, 'index'])->name('crm.index');
        Route::get('/crm/{issue}', [Creator\CrmIssueController::class, 'show'])->name('crm.show');
    });

    // Shared CRM comment thread (brand + creator; admins use the admin route).
    Route::post('/crm/issues/{issue}/comments', [CrmIssueCommentController::class, 'store'])->name('crm.comments.store');
});

// Admin: separate login, separate guard
Route::prefix('admin')->name('admin.')->group(function () {
    Route::middleware('guest:admin')->group(function () {
        Route::get('/login', [Admin\AuthController::class, 'create'])->name('login');
        Route::post('/login', [Admin\AuthController::class, 'store']);
    });

    Route::middleware('auth:admin')->group(function () {
        Route::get('/', Admin\DashboardController::class)->name('dashboard');
        Route::post('/logout', [Admin\AuthController::class, 'destroy'])->name('logout');
        // WS-4: mark this admin's unread system notices (ops alerts + digest) read.
        Route::post('/notifications/read', [Admin\DashboardController::class, 'markNotificationsRead'])->name('notifications.read');

        // Clipping admin: rate floors + fake-view / deletion flags (pages: admin.clipping.*).
        Route::post('/clipping-rate-floors', [Admin\ClippingAdminController::class, 'storeFloor'])->name('clipping-rate-floors.store');
        Route::post('/clipping-deals/{clipping}/flag', [Admin\ClippingAdminController::class, 'flag'])->name('clipping-deals.flag');

        // Lane D: verification queue (bio, phone, payout)
        Route::get('/verification', [Admin\VerificationQueueController::class, 'index'])->name('verification.index');
        Route::get('/verification/bio/{bioVerification}', [Admin\VerificationQueueController::class, 'show'])->name('verification.show');
        Route::post('/verification/approve', [Admin\VerificationQueueController::class, 'approve'])->name('verification.approve');
        Route::post('/verification/reject', [Admin\VerificationQueueController::class, 'reject'])->name('verification.reject');

        // Lane D: CRM
        Route::get('/crm', [Admin\CrmIssueController::class, 'index'])->name('crm.index');
        Route::get('/crm/{issue}', [Admin\CrmIssueController::class, 'show'])->name('crm.show');
        Route::patch('/crm/{issue}', [Admin\CrmIssueController::class, 'update'])->name('crm.update');
        Route::post('/crm/{issue}/assign', [Admin\CrmIssueController::class, 'assign'])->name('crm.assign');
        Route::post('/crm/issues/{issue}/comments', [CrmIssueCommentController::class, 'store'])->name('crm.comments.store');

        // Lane D: disputes
        Route::get('/disputes', [Admin\DisputeController::class, 'index'])->name('disputes.index');
        Route::get('/disputes/{dispute}', [Admin\DisputeController::class, 'show'])->name('disputes.show');
        Route::patch('/disputes/{dispute}', [Admin\DisputeController::class, 'update'])->name('disputes.update');
        Route::post('/disputes/{dispute}/note', [Admin\DisputeController::class, 'note'])->name('disputes.note');

        // Lane D: campaign / payment monitor (read-only)
        Route::get('/monitor', [Admin\CampaignMonitorController::class, 'index'])->name('monitor.index');
        Route::get('/monitor/deals/{deal}', [Admin\CampaignMonitorController::class, 'show'])->name('monitor.show');

        // Lane D: fake-review removal
        Route::get('/reviews', [Admin\ReviewModerationController::class, 'index'])->name('reviews.index');
        Route::delete('/reviews/{review}', [Admin\ReviewModerationController::class, 'destroy'])->name('reviews.destroy');

        // Lane D: commission settings (money values editable by admin, audit-logged)
        Route::get('/settings/commission', [Admin\CommissionSettingsController::class, 'index'])->name('settings.commission.index');
        Route::patch('/settings/commission', [Admin\CommissionSettingsController::class, 'update'])->name('settings.commission.update');

        // Lane D: bio verification review
        Route::get('/bio', [Admin\BioVerificationController::class, 'index'])->name('bio.index');
        Route::get('/bio/{bioVerification}', [Admin\BioVerificationController::class, 'show'])->name('bio.show');
        Route::post('/bio/{bioVerification}/verify', [Admin\BioVerificationController::class, 'verify'])->name('bio.verify');
        Route::post('/bio/{bioVerification}/reject', [Admin\BioVerificationController::class, 'reject'])->name('bio.reject');
        Route::post('/bio/recheck', [Admin\BioVerificationController::class, 'recheck'])->name('bio.recheck');

        // Lane D: admin-only ledger + partner history
        // Lane G partner routes come FIRST: /ledger/brand/{brand} must match
        // before /ledger/{ledger} swallows 'brand' as a ledger id.
        Route::get('/ledger/brand/{brand}', [Admin\ReferralLedgerController::class, 'partner'])->name('referral.partner.show');
        Route::post('/ledger/brand/{brand}/partner', [Admin\ReferralLedgerController::class, 'reassignPartner'])->name('referral.partner.reassign');
        Route::get('/ledger', [Admin\ReferralLedgerController::class, 'index'])->name('ledger.index');
        Route::get('/ledger/{ledger}', [Admin\ReferralLedgerController::class, 'show'])->name('ledger.show');
        Route::post('/ledger/{ledger}/mark-paid', [Admin\ReferralLedgerController::class, 'markPaid'])->name('ledger.mark-paid');
        Route::get('/partners', [Admin\ReferralPartnerController::class, 'index'])->name('partners.index');
        Route::get('/partners/{brand}', [Admin\ReferralPartnerController::class, 'show'])->name('partners.show');
        // #61/#62 reconciliation: POST /partners (partners.store) removed.
        // It wrote partner history only -- it never updated the brand's
        // current partner fields that referral money reads, had no
        // same-person guard, and allowed backdated/role changes history
        // alone could not honour. The single partner-change path is
        // POST /ledger/brand/{brand}/partner (referral.partner.reassign)
        // above; /partners is now read-only history.

        // Brief 8a: users (#70-73)
        Route::get('/users', [Admin\UserController::class, 'index'])->name('users.index');
        Route::get('/users/{user}', [Admin\UserController::class, 'show'])->name('users.show');
        Route::post('/users/{user}/moderate', [Admin\UserController::class, 'moderate'])->name('users.moderate');
        Route::post('/users/{user}/lift', [Admin\UserController::class, 'lift'])->name('users.lift');

        // Brief 8a: deal controls (#66-68)
        Route::get('/deals/{deal}', [Admin\DealControlController::class, 'show'])->name('deals.show');
        Route::post('/deals/{deal}/payment-status', [Admin\DealControlController::class, 'paymentStatus'])->name('deals.payment-status');
        Route::post('/deals/{deal}/draft/approve', [Admin\DealControlController::class, 'approveDraft'])->name('deals.draft.approve');
        Route::post('/deals/{deal}/draft/reject', [Admin\DealControlController::class, 'rejectDraft'])->name('deals.draft.reject');
        Route::post('/deals/{deal}/clear-flag', [Admin\DealControlController::class, 'clearFlag'])->name('deals.clear-flag');
        Route::post('/payouts-release-due', [Admin\DealControlController::class, 'releaseDue'])->name('payouts.release-due');

        // Brief 8a: campaigns (#69)
        Route::get('/campaigns', [Admin\CampaignAdminController::class, 'index'])->name('campaigns.index');
        Route::get('/campaigns/{campaign}', [Admin\CampaignAdminController::class, 'edit'])->name('campaigns.edit');
        Route::patch('/campaigns/{campaign}', [Admin\CampaignAdminController::class, 'update'])->name('campaigns.update');

        // Brief 8a: admin accounts (#74, #75, #77) — managing others is super-admin only
        Route::get('/admins', [Admin\AdminAccountController::class, 'index'])->name('admins.index');
        Route::post('/admins', [Admin\AdminAccountController::class, 'store'])->middleware('throttle:10,60,admin-create')->name('admins.store');
        Route::post('/admins/{admin}/disable', [Admin\AdminAccountController::class, 'disable'])->whereNumber('admin')->name('admins.disable');
        Route::post('/admins/{admin}/enable', [Admin\AdminAccountController::class, 'enable'])->whereNumber('admin')->name('admins.enable');
        Route::post('/admins/{admin}/password', [Admin\AdminAccountController::class, 'resetPassword'])->middleware('throttle:10,60,admin-password-reset')->whereNumber('admin')->name('admins.password');
        Route::post('/account/password', [Admin\AdminAccountController::class, 'changeOwnPassword'])->middleware('throttle:5,60,admin-password-change')->name('account.password');

        // Brief 8a: audit log (#78)
        Route::get('/audit', [Admin\AuditLogController::class, 'index'])->name('audit.index');

        // E2: scheduler health (read-only heartbeat listing)
        Route::get('/scheduler-health', [Admin\SchedulerHealthController::class, 'index'])->name('scheduler-health.index');

        // E6: invite-code oversight (read-only; admin guard only)
        Route::get('/invite-codes', [Admin\InviteCodeController::class, 'index'])->name('invite-codes.index');

        // E5: challenge oversight (read-only list; judging stays on the
        // existing challenges.judge endpoint from the challenge page)
        Route::get('/challenges', [Admin\ChallengeAdminController::class, 'index'])->name('challenges.index');

        // Brief 8b: platform settings, subscriptions, clipping pages (#64, #65)
        Route::get('/settings/platform', [Admin\PlatformSettingsController::class, 'index'])->name('settings.platform.index');
        Route::patch('/settings/platform/{group}', [Admin\PlatformSettingsController::class, 'update'])->name('settings.platform.update');
        Route::get('/subscriptions', [Admin\SubscriptionAdminController::class, 'index'])->name('subscriptions.index');
        Route::post('/subscriptions/grant', [Admin\SubscriptionAdminController::class, 'grant'])->name('subscriptions.grant');
        Route::post('/subscriptions/{subscription}/cancel', [Admin\SubscriptionAdminController::class, 'cancel'])->name('subscriptions.cancel');
        Route::post('/subscriptions/{subscription}/refund', [Admin\SubscriptionAdminController::class, 'refund'])->name('subscriptions.refund');
        Route::get('/clipping/rate-floors', [Admin\ClippingAdminController::class, 'floors'])->name('clipping.floors');
        Route::get('/clipping/flags', [Admin\ClippingAdminController::class, 'flags'])->name('clipping.flags');
    });
});

// Lane G: hidden referral programme routes (invite link, my-code, claims,
// source attribution, admin claims/payouts/ledger). The ledger index/show
// URLs are already served by Lane D's routes above; the referral file's
// copies share the same URLs and names under admin.referral.*.
require __DIR__.'/referral.php';

// Lane I: live selling / page takeover + challenge campaigns + gifting/seeding.
require __DIR__.'/live_challenge_gifting.php';

// Brief 8c: "Invite & Earn" area (both modes) and the neutral share link.
Route::middleware('auth')->get('/invite', [InviteController::class, 'show'])->name('invite.index');

// APP_URL/{CODE}, e.g. /TS-RAKIB-4821. Registered last and constrained to
// the code shape, so it can never shadow another page.
Route::get('/{code}', [InviteController::class, 'visit'])
    ->where('code', '(?i:'.preg_quote((string) config('referral.code_prefix', 'TS'), '/').')-[A-Za-z]{1,12}-[0-9]{4}')
    ->name('invite.visit');
