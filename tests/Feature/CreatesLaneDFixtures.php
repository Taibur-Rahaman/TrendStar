<?php

namespace Tests\Feature;

use App\Enums\Mode;
use App\Models\Admin;
use App\Models\BrandProfile;
use App\Models\Campaign;
use App\Models\CreatorProfile;
use App\Models\Deal;
use App\Models\User;

trait CreatesLaneDFixtures
{
    protected function makeAdmin(array $overrides = []): Admin
    {
        return Admin::create(array_merge([
            'name' => 'Ops Admin',
            'email' => 'ops@trendstar.test',
            'password' => 'a-long-admin-secret',
        ], $overrides));
    }

    /** @return array{0: User, 1: BrandProfile} */
    protected function makeBrand(string $name = 'Acme Brand'): array
    {
        $user = User::create([
            'name' => $name.' Team',
            'email' => 'brand-'.str()->slug($name).'-'.uniqid().'@trendstar.test',
            'password' => 'brand-secret-123',
            'active_mode' => Mode::Brand,
        ]);
        $profile = new BrandProfile(['company_name' => $name, 'category' => 'beauty']);
        $profile->user()->associate($user)->save();

        return [$user, $profile];
    }

    /** @return array{0: User, 1: CreatorProfile} */
    protected function makeCreator(string $name = 'Dana Creator'): array
    {
        $user = User::create([
            'name' => $name,
            'email' => 'creator-'.str()->slug($name).'-'.uniqid().'@trendstar.test',
            'password' => 'creator-secret-123',
            'active_mode' => Mode::Creator,
        ]);
        $profile = new CreatorProfile([
            'display_name' => $name,
            'category' => 'beauty',
            'niche_label' => 'Beauty & skincare',
            'city' => 'Dhaka',
            'platforms' => ['instagram'],
            'avg_views' => 50000,
            'avg_views_last_10' => 50000,
            'starting_rate_minor' => 800000,
            'currency' => 'BDT',
        ]);
        $profile->user()->associate($user)->save();

        return [$user, $profile];
    }

    protected function makeCampaign(User $brandUser, array $overrides = []): Campaign
    {
        $campaign = new Campaign(array_merge([
            'title' => 'Launch Reel',
            'brief' => 'Demo brief.',
            'category' => 'beauty',
            'budget_min_minor' => 800000,
            'budget_max_minor' => 1200000,
            'currency' => 'BDT',
            'status' => 'open',
        ], $overrides));
        $campaign->owner()->associate($brandUser);
        $campaign->save();

        return $campaign;
    }

    protected function makeDeal(User $brandUser, User $creatorUser, array $overrides = []): Deal
    {
        return Deal::create(array_merge([
            'reference' => 'TS-'.random_int(10000, 99999),
            'brand_user_id' => $brandUser->id,
            'creator_user_id' => $creatorUser->id,
            'title' => 'Launch Reel',
            'amount_minor' => 1000000,
            'currency' => 'BDT',
            'commission_minor' => 300000,
            'creator_net_minor' => 700000,
            'status' => 'awaiting_escrow',
        ], $overrides));
    }

    protected function makeApprovedDeal(User $brandUser, User $creatorUser, array $overrides = []): Deal
    {
        return $this->makeDeal($brandUser, $creatorUser, array_merge([
            'status' => 'in_hold',
            'funded_at' => now()->subDay(),
            'approved_at' => now(),
            'payout_release_at' => now()->addDays(7),
        ], $overrides));
    }
}
