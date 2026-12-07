<?php

namespace Database\Seeders;

use App\Enums\Mode;
use App\Models\BrandProfile;
use App\Models\Campaign;
use App\Models\CreatorProfile;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

/**
 * Sample creators, brands and campaigns so the homepage has something to show.
 * Demo accounts get random passwords and a reserved .test email domain, so nobody
 * can sign in to them. Never runs in production.
 */
class DemoMarketplaceSeeder extends Seeder
{
    public function run(): void
    {
        $creators = [
            // name, category, niche, city, avg views, eng%, rating, rate BDT, platforms, duration, deals, score, available, booked till
            ['Nusrat Jahan', 'beauty', 'Beauty & skincare', 'Dhaka', 142000, 6.8, 4.9, 8000, ['instagram', 'facebook'], '0:42', 14, 82, true, null],
            ['Tanvir Hasan', 'tech', 'Tech reviews', 'Chattogram', 96000, 5.1, 4.8, 12000, ['youtube', 'facebook'], '8:14', 9, 77, true, null],
            ['Raisa Karim', 'food', 'Home cooking', 'Sylhet', 210000, 7.4, 5.0, 10500, ['facebook', 'instagram'], '0:58', 21, 91, false, '+8 days'],
            ['Arif Mahmud', 'fitness', 'Fitness', 'Dhaka', 64000, 8.2, 4.9, 6000, ['instagram', 'tiktok'], '0:35', 6, 74, true, null],
            ['Mim Chowdhury', 'fashion', 'Fashion & modest wear', 'Dhaka', 118000, 5.9, 4.7, 9000, ['instagram', 'tiktok'], '0:29', 11, 79, true, null],
            ['Sadia Afrin', 'home', 'Home & Living', 'Rajshahi', 88000, 6.1, 4.8, 9500, ['facebook', 'instagram'], '0:40', 7, 84, true, null],
            ['Fahim Islam', 'home', 'DIY', 'Khulna', 41000, 9.3, 4.9, 5500, ['youtube', 'facebook'], '6:02', 4, 88, true, null],
            ['Jannat Rahman', 'food', 'Street food', 'Dhaka', 152000, 4.8, 4.6, 13000, ['facebook', 'tiktok'], '0:51', 16, 71, true, null],
            ['Rafi Hossain', 'travel', 'Travel', 'Cox\'s Bazar', 73000, 6.4, 4.7, 7500, ['instagram', 'youtube'], '1:10', 5, 76, true, null],
            ['Nabila Islam', 'gaming', 'Mobile gaming', 'Dhaka', 126000, 7.9, 4.8, 8500, ['youtube', 'tiktok'], '12:30', 8, 80, true, null],
        ];

        foreach ($creators as [$name, $cat, $niche, $city, $views, $eng, $rating, $rate, $platforms, $dur, $deals, $score, $available, $booked]) {
            $user = $this->demoUser($name, Mode::Creator);
            $profile = new CreatorProfile([
                'display_name' => $name,
                'category' => $cat,
                'niche_label' => $niche,
                'city' => $city,
                'platforms' => $platforms,
                'avg_views' => $views,
                'avg_views_last_10' => $views,
                'engagement_rate' => $eng,
                'rating' => $rating,
                'starting_rate_minor' => $rate * 100,
                'currency' => 'BDT',
                'sample_duration' => $dur,
                'completed_deals' => $deals,
                'trend_score' => $score,
                'is_available' => $available,
                'booked_until' => $booked ? now()->modify($booked)->toDateString() : null,
                'verification' => 'bio_code',
            ]);
            $profile->user()->associate($user)->save();
        }

        $brands = [
            ['Northwind Tea', 'food', 'Winter blend launch: morning routine Reels', ['1 Reel', '3 Stories', 'Usage 1 month'], 15000, 25000, 12],
            ['Arka Electronics', 'tech', 'Unbox and review our new 20,000 mAh power bank', ['Long-video integration', '1 Short'], 30000, 45000, 16],
            ['Saffron Lane', 'fashion', 'Winter capsule collection try-on haul', ['1 Reel', 'Carousel', 'Promo code'], 12000, 18000, 14],
            ['Kiln & Co.', 'home', 'Kitchen shelf makeover with our clay cookware', ['1 Reel', 'Story set'], 6000, 10000, 20],
            ['Lumen Skincare', 'beauty', 'Night serum routine, before and after', ['1 Reel', '2 Stories'], 9000, 14000, 18],
        ];

        foreach ($brands as $i => [$company, $cat, $title, $deliverables, $min, $max, $days]) {
            $user = $this->demoUser($company.' Team', Mode::Brand);
            $brand = new BrandProfile(['company_name' => $company, 'category' => $cat]);
            $brand->user()->associate($user)->save();

            $campaign = new Campaign([
                'title' => $title,
                'brief' => 'Sample brief for the demo marketplace. Real briefs include product details, talking points and do-and-don\'t lists.',
                'category' => $cat,
                'deliverables' => $deliverables,
                'budget_min_minor' => $min * 100,
                'budget_max_minor' => $max * 100,
                'currency' => 'BDT',
                'deadline' => now()->addDays($days)->toDateString(),
                'status' => 'open',
            ]);
            $campaign->owner()->associate($user);
            $campaign->created_at = now()->subHours(2 + $i * 5);
            $campaign->save();
        }
    }

    private function demoUser(string $name, Mode $mode): User
    {
        return User::create([
            'name' => $name,
            'email' => 'demo+'.Str::slug($name).'@trendstar.test',
            'password' => Str::password(32),
            'active_mode' => $mode,
        ]);
    }
}
