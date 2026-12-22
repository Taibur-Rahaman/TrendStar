<?php

namespace App\Models;

use App\Domain\Subscriptions\SubscriptionPlan;
use App\Enums\Mode;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

#[Fillable(['name', 'full_name', 'nickname', 'email', 'phone', 'password', 'active_mode', 'default_mode', 'locale', 'country'])]
#[Hidden(['password', 'remember_token', 'phone', 'email'])]
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable, SoftDeletes;

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'phone_verified_at' => 'datetime',
            'password' => 'hashed',
            'active_mode' => Mode::class,
            'deleted_at' => 'datetime',
            'notification_preferences' => 'array',
            'moderation_until' => 'datetime',
            'moderated_at' => 'datetime',
        ];
    }

    public function creatorProfile(): HasOne
    {
        return $this->hasOne(CreatorProfile::class);
    }

    public function brandProfile(): HasOne
    {
        return $this->hasOne(BrandProfile::class);
    }

    public function campaigns(): HasMany
    {
        return $this->hasMany(Campaign::class);
    }

    public function payoutMethods(): HasMany
    {
        return $this->hasMany(PayoutMethod::class);
    }

    public function roles(): HasMany
    {
        return $this->hasMany(UserRole::class);
    }

    public function phoneVerifications(): HasMany
    {
        return $this->hasMany(PhoneVerification::class);
    }

    public function referralCodes(): HasOne
    {
        return $this->hasOne(ReferralCode::class);
    }

    public function sourceAttributions(): HasMany
    {
        return $this->hasMany(SourceAttribution::class);
    }

    public function dealsAsBrand(): HasMany
    {
        return $this->hasMany(Deal::class, 'brand_user_id');
    }

    public function dealsAsCreator(): HasMany
    {
        return $this->hasMany(Deal::class, 'creator_user_id');
    }

    public function applications(): HasMany
    {
        return $this->hasMany(CampaignApplication::class);
    }

    /** @var array{ready:int,in_hold:int,paid:int,escrow_held:int}|null */
    private ?array $walletBalanceSummaryCache = null;

    /**
     * Dashboard UI redesign: the user's wallet totals, from the same
     * Payout / EscrowHold records the wallet page shows. No top-up flow
     * exists, so there is no "available cash" beyond these figures.
     *
     * One grouped payout query covers ready / in-hold / paid (previously
     * a separate sum per status), plus one escrow sum. The result is
     * memoised on this instance: the dashboard controller and the app
     * shell both read it in the same request, and a fresh instance (the
     * next request) re-reads from the database.
     *
     * @return array{ready:int,in_hold:int,paid:int,escrow_held:int}
     */
    public function walletBalanceSummary(): array
    {
        if ($this->walletBalanceSummaryCache !== null) {
            return $this->walletBalanceSummaryCache;
        }

        $byStatus = Payout::where('user_id', $this->id)
            ->whereIn('status', ['ready', 'processing', 'held', 'paid'])
            ->groupBy('status')
            ->selectRaw('status, SUM(amount_minor) as total')
            ->pluck('total', 'status');

        return $this->walletBalanceSummaryCache = [
            'ready' => (int) ($byStatus['ready'] ?? 0) + (int) ($byStatus['processing'] ?? 0),
            'in_hold' => (int) ($byStatus['held'] ?? 0),
            'paid' => (int) ($byStatus['paid'] ?? 0),
            'escrow_held' => (int) EscrowHold::whereHas('deal', fn ($q) => $q->where('brand_user_id', $this->id))
                ->whereIn('status', ['held', 'in_payout_hold', 'disputed'])->sum('amount_minor'),
        ];
    }

    public function navFavourites(): HasMany
    {
        return $this->hasMany(UserNavFavourite::class);
    }

    /**
     * Dashboard UI redesign: the nav keys shown as favourite chips under
     * the top bar. Saved rows win; a user who never saved any gets the
     * defaults for their current mode. Usage is not tracked, so removing
     * every saved favourite falls back to the defaults.
     */
    public function favouriteNavKeys(): array
    {
        $saved = $this->navFavourites()->pluck('nav_key')->all();

        if ($saved !== []) {
            return array_values(array_intersect(UserNavFavourite::KEYS, $saved));
        }

        return ($this->active_mode ?? Mode::Creator) === Mode::Brand
            ? UserNavFavourite::DEFAULTS_BRAND
            : UserNavFavourite::DEFAULTS_CREATOR;
    }

    public function socialAccounts(): HasMany
    {
        return $this->hasMany(SocialAccount::class);
    }

    public function subscriptions(): HasMany
    {
        return $this->hasMany(Subscription::class);
    }

    public function hasActiveSubscription(SubscriptionPlan|string $plan): bool
    {
        $value = $plan instanceof SubscriptionPlan ? $plan->value : $plan;

        return $this->subscriptions()
            ->where('plan', $value)
            ->where('status', 'active')
            ->where('ends_at', '>', now())
            ->exists();
    }

    public function ugcListings(): HasMany
    {
        return $this->hasMany(UgcListing::class, 'creator_user_id');
    }

    public function ugcLicenses(): HasMany
    {
        return $this->hasMany(UgcLicense::class, 'brand_user_id');
    }

    /**
     * Account standing set by an admin (Brief 8a). A suspension whose end
     * date has passed counts as lifted, so it ends on its own.
     */
    public function standing(): ?string
    {
        // Read raw attributes: a freshly created model has no such keys
        // yet, and strict mode would throw on a missing attribute.
        $status = $this->attributes['moderation_status'] ?? null;

        if ($status === 'suspended') {
            $until = array_key_exists('moderation_until', $this->attributes) ? $this->moderation_until : null;
            if ($until !== null && $until->isPast()) {
                return null;
            }
        }

        return in_array($status, ['banned', 'suspended', 'held'], true) ? $status : null;
    }

    /** Banned, or suspended and the suspension has not ended. */
    public function isLoginBlocked(): bool
    {
        return in_array($this->standing(), ['banned', 'suspended'], true);
    }

    /** On hold: may sign in and look around, may not post, apply, hire or be paid out. */
    public function isHeld(): bool
    {
        return $this->standing() === 'held';
    }

    /** @return array<int, int> ids of every account currently on hold (Brief 8a payout block). */
    public static function heldIds(): array
    {
        return static::query()->where('moderation_status', 'held')->pluck('id')->map(fn ($id) => (int) $id)->all();
    }

    /** The invite code this account signed up with, if any (Brief 8c). */
    public function signupInviteCode(): ?string
    {
        return $this->attributes['signup_invite_code'] ?? null;
    }

    /**
     * Light view (Brief 8c): someone who signed up through an invite link
     * and has neither a profile nor a deal yet sees only the invite area.
     */
    private ?bool $isInviteLightCache = null;

    public function isInviteLight(): bool
    {
        // Memoised on this instance: the dashboard controller and the
        // app shell (twice) ask in the same request, and each ask was
        // up to three exists() queries for an invite-code account.
        if ($this->isInviteLightCache !== null) {
            return $this->isInviteLightCache;
        }

        $code = $this->signupInviteCode();
        if ($code === null || $code === '') {
            return $this->isInviteLightCache = false;
        }

        if ($this->creatorProfile()->exists() || $this->brandProfile()->exists()) {
            return $this->isInviteLightCache = false;
        }

        return $this->isInviteLightCache = ! Deal::query()
            ->where('brand_user_id', $this->id)
            ->orWhere('creator_user_id', $this->id)
            ->exists();
    }

    public function isInMode(Mode $mode): bool
    {
        return $this->active_mode === $mode;
    }

    /**
     * In-app notification switches from the Settings page (Brief 6).
     * Keys missing from the stored preferences default to on.
     */
    public const NOTIFICATION_PREFERENCES = [
        'crm_issue_updates' => 'Support issue status changes',
        'dispute_updates' => 'Dispute status changes',
    ];

    public function wantsNotification(string $key): bool
    {
        return (bool) (($this->notification_preferences ?? [])[$key] ?? true);
    }

    public function initials(): string
    {
        $parts = preg_split('/\s+/', trim($this->name)) ?: [];
        $first = mb_substr($parts[0] ?? '', 0, 1);
        $last = count($parts) > 1 ? mb_substr(end($parts), 0, 1) : '';

        return mb_strtoupper($first.$last);
    }
}
