# INTEGRATION.md — Lane G (hidden referral) into the Brief 1 tree

Lane G ships **new files only**. The patch contains no hunks for Brief 1
files, so the small edits below must be applied by hand (or by the
integrator) after `git apply`. Each section gives the exact code.

Applies to: Brief 1 base (HEAD `365a994` + Brief 1 patch, 157 files).
Lane G files: `config/referral.php`, `app/Domain/Referral/*`,
`app/Models/Referral*` (+ `SourceAttribution`, `EnrollmentBonus`),
`database/migrations/2026_12_06_00054{0,1}_*`, `routes/referral.php`,
`app/Http/Controllers/Referral/*`, `app/Http/Controllers/Admin/Referral*`,
`app/Http/Requests/SourceAttributionRequest.php`,
`app/Http/Middleware/EnsureSourceAnswered.php`,
`resources/views/referral/*`, `resources/views/admin/referral/*`.

---

## 1. Load the routes — `routes/web.php`

At the end of `routes/web.php`, add:

```php
require __DIR__.'/referral.php';
```

## 2. Register the middleware alias — `bootstrap/app.php`

In `bootstrap/app.php`, inside `->withMiddleware(...)`, add:

```php
$middleware->alias([
    'source-answered' => \App\Http\Middleware\EnsureSourceAnswered::class,
]);
```

Usage: `->middleware('source-answered:first_chat')` (see §6).

## 3. Deal — `app/Models/Deal.php`

Hide the snapshot columns from every serialisation (the programme is
invisible; a deal's JSON must never leak who brought the brand in):

```php
protected $hidden = ['referral_first_user_id', 'referral_position_user_id', 'referral_snapshot'];
```

Add the relations (the columns come from migration `000541`):

```php
public function referralFirstUser(): BelongsTo
{
    return $this->belongsTo(User::class, 'referral_first_user_id');
}

public function referralPositionUser(): BelongsTo
{
    return $this->belongsTo(User::class, 'referral_position_user_id');
}

public function referralLedger(): HasOne
{
    return $this->hasOne(ReferralLedger::class);
}
```

(`HasOne` import: `Illuminate\Database\Eloquent\Relations\HasOne`.)

## 4. BrandProfile — `app/Models/BrandProfile.php`

Add the partner relations (columns from migration `000541`):

```php
public function firstReferrer(): BelongsTo
{
    return $this->belongsTo(User::class, 'current_first_referrer_user_id');
}

public function positionHolder(): BelongsTo
{
    return $this->belongsTo(User::class, 'current_position_holder_user_id');
}

public function referralLedgers(): HasMany
{
    return $this->hasMany(ReferralLedger::class);
}

public function referralClaims(): HasMany
{
    return $this->hasMany(ReferralClaim::class);
}

public function enrollmentBonus(): HasOne
{
    return $this->hasOne(EnrollmentBonus::class);
}
```

## 5. User — `app/Models/User.php`

Add `nickname` to the `#[Fillable]` list (column from migration
`000541`; used for fuzzy name matching in claims):

```php
#[Fillable(['name', 'nickname', 'email', 'phone', 'password', 'active_mode'])]
```

## 6. Signup wiring — profiles lane

Brief 1 signup creates the User only; the BrandProfile is created by
the profiles lane. **When a BrandProfile is first created**, the
profiles lane must call:

```php
app(\App\Domain\Referral\ReferralLedgerService::class)
    ->bindBrandFromSignup($brandProfile, session('signup_referral_code'));
```

`session('signup_referral_code')` is set by the public invite link
`GET /r/{code}` (routes/referral.php), which redirects to the register
page. If there is no code, or the code is invalid, the call is a
no-op and the brand is created normally. The raw code as typed is
stored on `brand_profiles.referred_by` either way.

## 7. Deal lifecycle — deals lane

- **At deal creation**, after the Deal is saved, call:

```php
app(\App\Domain\Referral\ReferralLedgerService::class)->snapshotPartners($deal);
```

This freezes the brand's current partners onto the deal. Later
partner changes never rewrite a deal's snapshot.

- **Exactly when a deal reaches its terminal completed state**
  (status `paid_out` — or `completed` if the deals lane names the
  terminal state that way; confirm which one the deals lane uses),
  call:

```php
app(\App\Domain\Referral\ReferralLedgerService::class)->recordCompletedDeal($deal);
```

The call is idempotent: a second call for the same deal returns the
existing ledger row. It writes the ledger row (10% cap split, decay
from the brand's completed-deal count) and, on the brand's first
completed deal, the enrolment-bonus placeholder row (amount 0,
undecided — see §9).

## 8. Chat + deal gates — chat lane / deals lane

Gate the first chat open per pair/deal, the first deal, and deal close
with the middleware from §2:

```php
// Chat lane: first message / first chat open, per pair (and per deal when a deal is in scope)
Route::middleware('source-answered:first_chat')->...

// Deals lane: first deal creation
Route::middleware('source-answered:first_deal')->...

// Deals lane: deal close / completion step
Route::middleware('source-answered:deal_close')->...
```

For `first_chat` the middleware reads the other party from the route's
`{user}` parameter (or `other_user_id`) and, when a `{deal}` route
parameter is present, scopes the pair key to that deal. Answered users
pass through; unanswered users are sent to the neutral
"Where did you hear?" form with a `next` URL back.

## 9. Placeholders the integrator must NOT fill in

- **Enrolment bonus amount: UNDECIDED.** `config/referral.php`
  `enrollment_bonus_minor` defaults to `0`. A row is still recorded
  on the brand's first completed deal (amount 0, status `pending`,
  `EnrollmentBonus::isPayable()` false) so the trigger is testable.
  Set the number only when the owner decides it. Do not guess.
- `ReferralPayout.payout_method_id` has **no foreign key** — the
  payout-methods table lands in another lane. Add the FK + relation
  to `ReferralPayout` when it lands.
- No live payment keys are used anywhere in this lane (by design).
  Payouts record channel (`bKash`/`Nagad`) + external reference only.

## 10. Verify after applying

```bash
php artisan migrate            # 000540 creates 8 tables; 000541 alters 3 Brief 1 tables
php artisan test --filter=Referral
```

Expected: 42 Lane G tests (11 ReferralService + 5 ReferralMoney +
5 NameMatcher + 7 SourceAttributionValidation + 8 ReferralFlow +
6 ReferralAdminAccess), plus the 27 Brief 1 tests.
