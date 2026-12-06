<?php

namespace Tests\Feature\Concerns;

use App\Domain\Deals\DraftService;
use App\Domain\Deals\HireService;
use App\Domain\Payments\EscrowService;
use App\Enums\Mode;
use App\Models\Campaign;
use App\Models\CampaignApplication;
use App\Models\Deal;
use App\Models\User;

trait BuildsDeals
{
    protected function makeUser(string $name, string $email, Mode $mode = Mode::Creator): User
    {
        return User::create(['name' => $name, 'email' => $email, 'password' => 'secret123A', 'active_mode' => $mode]);
    }

    protected function makeCampaign(User $owner, array $overrides = []): Campaign
    {
        $campaign = new Campaign(array_merge([
            'title' => 'Food Reel Campaign',
            'brief' => 'Make a tasty reel.',
            'category' => 'food',
            'deliverables' => ['1 Reel'],
            'budget_min_minor' => 500000,
            'budget_max_minor' => 900000,
            'status' => 'open',
        ], $overrides));
        $campaign->owner()->associate($owner)->save();

        return $campaign;
    }

    protected function applyTo(User $creator, Campaign $campaign, int $rateBdt = 5000): CampaignApplication
    {
        $application = $campaign->applications()->make([
            'quoted_rate_minor' => $rateBdt * 100,
            'message' => 'I would love to do this.',
        ]);
        $application->user_id = $creator->id;
        $application->save();

        return $application;
    }

    protected function hireDeal(CampaignApplication $application, array $addons = [], string $milestoneMode = 'full_upfront'): Deal
    {
        return app(HireService::class)->hire($application, $addons, $milestoneMode);
    }

    protected function fundedDeal(User $brand, User $creator, int $rateBdt = 10000, array $addons = [], string $milestoneMode = 'full_upfront'): Deal
    {
        $campaign = $this->makeCampaign($brand);
        $application = $this->applyTo($creator, $campaign, $rateBdt);
        $deal = $this->hireDeal($application, $addons, $milestoneMode);

        return app(EscrowService::class)->fund($deal);
    }

    protected function approvedDeal(User $brand, User $creator, int $rateBdt = 10000, array $addons = [], string $milestoneMode = 'full_upfront'): Deal
    {
        $deal = $this->fundedDeal($brand, $creator, $rateBdt, $addons, $milestoneMode);
        app(DraftService::class)->submitDraft($deal, "deals/{$deal->id}/drafts/draft.mp4", 'Tasty reel draft');
        app(DraftService::class)->reviewDraft($deal->fresh(), 'approve');

        return $deal->fresh();
    }
}
