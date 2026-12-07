<?php

namespace Database\Seeders;

use App\Domain\BioCode\BioCodeService;
use App\Enums\Mode;
use App\Models\BioVerification;
use App\Models\BrandProfile;
use App\Models\Campaign;
use App\Models\CreatorProfile;
use App\Models\Deal;
use App\Models\EscrowHold;
use App\Models\User;
use App\Services\Admin\ReferralLedgerService;
use App\Services\Crm\CrmIssueService;
use App\Services\Disputes\DisputeService;
use Illuminate\Database\Seeder;

/**
 * Lane D demo data (run standalone: php artisan db:seed --class=CrmAdminDemoSeeder).
 * Creates 2 CRM issues, 1 dispute, 2 bio verifications, 1 referral ledger
 * row and 1 escrow hold. No live keys, no real money moves.
 */
class CrmAdminDemoSeeder extends Seeder
{
    public function run(): void
    {
        $brandUser = User::create([
            'name' => 'Demo Brand',
            'email' => 'demo-brand@trendstar.test',
            'password' => 'demo-brand-secret-1',
            'active_mode' => Mode::Brand,
        ]);
        $brand = new BrandProfile(['company_name' => 'Demo Brand Co.', 'category' => 'beauty']);
        $brand->user()->associate($brandUser)->save();

        $creatorUser = User::create([
            'name' => 'Demo Creator',
            'email' => 'demo-creator@trendstar.test',
            'password' => 'demo-creator-secret-1',
            'active_mode' => Mode::Creator,
        ]);
        $creator = new CreatorProfile([
            'display_name' => 'Demo Creator',
            'category' => 'beauty',
            'niche_label' => 'Beauty & skincare',
            'city' => 'Dhaka',
            'platforms' => ['instagram'],
            'avg_views' => 50000,
            'avg_views_last_10' => 50000,
            'starting_rate_minor' => 800000,
            'currency' => 'BDT',
        ]);
        $creator->user()->associate($creatorUser)->save();

        $campaign = new Campaign([
            'title' => 'Demo launch Reel',
            'brief' => 'Demo campaign for the CRM seeder.',
            'category' => 'beauty',
            'budget_min_minor' => 800000,
            'budget_max_minor' => 1200000,
            'currency' => 'BDT',
            'status' => 'open',
        ]);
        $campaign->owner()->associate($brandUser);
        $campaign->save();

        $deal = Deal::create([
            'reference' => 'TS-90001',
            'campaign_id' => $campaign->id,
            'brand_user_id' => $brandUser->id,
            'creator_user_id' => $creatorUser->id,
            'title' => 'Demo launch Reel',
            'amount_minor' => 1000000,
            'currency' => 'BDT',
            'commission_minor' => 300000,
            'creator_net_minor' => 700000,
            'status' => 'in_hold',
            'funded_at' => now()->subDay(),
            'approved_at' => now(),
            'payout_release_at' => now()->addDays(7),
        ]);

        EscrowHold::create([
            'deal_id' => $deal->id,
            'amount_minor' => 1000000,
            'currency' => 'BDT',
            'status' => 'in_payout_hold',
            'approved_at' => now(),
            'hold_release_at' => now()->addDays(7),
        ]);

        $crm = new CrmIssueService;
        $crm->create($brand, $brandUser, [
            'title' => 'Draft arrived late',
            'body' => 'The first draft arrived two days after the agreed date.',
            'category' => 'deal',
            'priority' => 'high',
            'deal_id' => $deal->id,
            'campaign_id' => $campaign->id,
            'creator_profile_id' => $creator->id,
        ]);
        $crm->create($brand, $brandUser, [
            'title' => 'Payment question',
            'body' => 'When does the 7-day hold end for this deal?',
            'category' => 'payment',
            'priority' => 'medium',
            'deal_id' => $deal->id,
        ]);

        (new DisputeService)->open($deal, $brandUser, 'late_delivery', 'The draft was submitted late.');

        $codes = new BioCodeService;
        BioVerification::create([
            'creator_profile_id' => $creator->id,
            'platform' => 'instagram',
            'handle' => '@democreator',
            'method' => 'bio_code',
            'code_hash' => $codes->hashCode('TS-7K2Q9'),
            'status' => 'pending',
            'badge' => 'claimed',
            'checks_used' => 0,
            'expires_at' => now()->addMinutes(15),
        ]);
        BioVerification::create([
            'creator_profile_id' => $creator->id,
            'platform' => 'youtube',
            'handle' => 'DemoCreator',
            'method' => 'screenshot_manual',
            'code_hash' => $codes->hashCode('TS-3M8ZX'),
            'status' => 'verified',
            'badge' => 'verified_bio',
            'checks_used' => 1,
            'checked_via' => 'manual',
            'expires_at' => now()->addMinutes(15),
            'verified_at' => now(),
            'recheck_due_at' => now()->addDays(90),
        ]);

        $first = User::create(['name' => 'First Referrer', 'email' => 'first@trendstar.test', 'password' => 'first-referrer-secret']);
        $holder = User::create(['name' => 'Position Holder', 'email' => 'holder@trendstar.test', 'password' => 'position-holder-secret']);
        (new ReferralLedgerService)->snapshotForDeal($deal, $first->id, $holder->id, 1);
    }
}
