# TrendStar — Brief 1: Laravel skeleton + guest homepage

## What's in this brief
- Laravel 13 monolith with Blade and Livewire 4. No Node build step: CSS lives in `public/css/trendstar.css`, fonts (Geist, OFL) are self-hosted in `public/fonts`, icons are Lucide SVGs inlined by `<x-icon>`.
- Accounts: email **or** phone + password. No social login. Phone numbers are stored in E.164 (`01712345678` becomes `+8801712345678`).
- One account, two roles: the Creator | Brand switch in the top bar sets `users.active_mode`. Brand mode shows "+ Post campaign" (posting itself arrives in Brief 2).
- Admin: separate `admins` table, separate `admin` guard, separate login at `/admin/login`. No admin is seeded; create one with `php artisan trendstar:make-admin`.
- Rule enforced in `App\Policies\CampaignPolicy`: nobody can apply to their own campaign, in either mode. `Deal` also refuses the same user on both sides.
- Guest homepage at `/` is a marketplace: search, categories, top creators (Livewire sort tabs), live campaigns, How it works, Join as creator / Hire as brand.
- English only. No language switch in the top bar (Bangla comes later, from Settings).

## Locked business rules
All numbers live in `config/trendstar.php` and are used by:
- `App\Domain\Money\CommissionCalculator`: brand fee 0%, TrendStar keeps 30% of the deal amount (base + add-ons), 10% cashback only from the creator's 2nd completed deal in a calendar month. Money is integer minor units.
- `App\Domain\Deals\MonthlyDealCounter`: counts deals per calendar month in `Asia/Dhaka`.
- `App\Domain\Deals\DealTimeline`: 72h draft review, 48h auto-approve, 7-day payout hold.

The hidden referral program is **not** built here and has no UI in creator or brand views.

## Payments
No live keys anywhere. `config/payments.php` reads PayStation, SSLCommerz and aamarPay settings from `.env`; every gateway defaults to disabled + sandbox. `.env.example` has empty placeholders only.

## Run it
```bash
composer install
cp .env.example .env
php artisan key:generate
touch database/database.sqlite      # or point DB_* at MySQL
php artisan migrate --seed           # demo creators, brands, campaigns (not in production)
php artisan trendstar:make-admin     # optional: first admin account
php artisan serve                    # http://localhost:8000
php artisan test                     # 27 tests
```
Demo accounts use random passwords and `@trendstar.test` emails, so nobody can sign in to them. Register a new account to try the flows.

## Not in this brief
Campaign posting, shortlist/hire, escrow checkout, drafts, payouts, creator profile editing, bio-code verification, real photo uploads (cards use tonal placeholders until a creator uploads media), referral tracking, Bangla locale.
