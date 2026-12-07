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
