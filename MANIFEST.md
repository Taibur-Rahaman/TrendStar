# TrendStar Lane B — Manifest (rebuilt 2026-12-06)

71 tables: 64 CREATE migrations for new tables + 7 hasColumn-guarded
ALTER migrations for tables Brief 1 already creates. Numbered
`2026_12_06_000400`–`000470`, after Brief 1's `000100/000200/000300`.

| # | Table | Migration file | Type | Depends on |
|---|-------|----------------|------|------------|
| 1 | `users` | `2026_12_06_000400_add_lane_b_columns_to_users_table.php` | ALTER (Brief 1 table) | — |
| 2 | `admins` | `2026_12_06_000401_add_lane_b_columns_to_admins_table.php` | ALTER (Brief 1 table) | — |
| 3 | `user_roles` | `2026_12_06_000402_create_user_roles_table.php` | CREATE | `users` |
| 4 | `creator_profiles` | `2026_12_06_000403_add_lane_b_columns_to_creator_profiles_table.php` | ALTER (Brief 1 table) | `users` |
| 5 | `creator_private_details` | `2026_12_06_000404_create_creator_private_details_table.php` | CREATE | `creator_profiles` |
| 6 | `brand_profiles` | `2026_12_06_000405_add_lane_b_columns_to_brand_profiles_table.php` | ALTER (Brief 1 table) | `users` |
| 7 | `brand_team_members` | `2026_12_06_000406_create_brand_team_members_table.php` | CREATE | `brand_profiles`, `users` |
| 8 | `payout_methods` | `2026_12_06_000407_create_payout_methods_table.php` | CREATE | `users` |
| 9 | `phone_verifications` | `2026_12_06_000408_create_phone_verifications_table.php` | CREATE | `users` |
| 10 | `rate_cards` | `2026_12_06_000409_create_rate_cards_table.php` | CREATE | `creator_profiles` |
| 11 | `rate_card_items` | `2026_12_06_000410_create_rate_card_items_table.php` | CREATE | `rate_cards` |
| 12 | `custom_services` | `2026_12_06_000411_create_custom_services_table.php` | CREATE | `creator_profiles` |
| 13 | `creator_packages` | `2026_12_06_000412_create_creator_packages_table.php` | CREATE | `creator_profiles` |
| 14 | `creator_package_items` | `2026_12_06_000413_create_creator_package_items_table.php` | CREATE | `creator_packages` |
| 15 | `creator_availability` | `2026_12_06_000414_create_creator_availability_table.php` | CREATE | `creator_profiles` |
| 16 | `creator_delivery_settings` | `2026_12_06_000415_create_creator_delivery_settings_table.php` | CREATE | `creator_profiles` |
| 17 | `portfolio_items` | `2026_12_06_000416_create_portfolio_items_table.php` | CREATE | `creator_profiles` |
| 18 | `promo_codes` | `2026_12_06_000417_create_promo_codes_table.php` | CREATE | `creator_profiles` |
| 19 | `ugc_listings` | `2026_12_06_000418_create_ugc_listings_table.php` | CREATE | `creator_profiles` |
| 20 | `campaigns` | `2026_12_06_000419_add_lane_b_columns_to_campaigns_table.php` | ALTER (Brief 1 table) | `brand_profiles`, `brand_team_members` |
| 21 | `campaign_items` | `2026_12_06_000420_create_campaign_items_table.php` | CREATE | `campaigns` |
| 22 | `campaign_applications` | `2026_12_06_000421_add_lane_b_columns_to_campaign_applications_table.php` | ALTER (Brief 1 table) | `campaigns`, `creator_profiles` |
| 23 | `challenge_pools` | `2026_12_06_000422_create_challenge_pools_table.php` | CREATE | `campaigns` |
| 24 | `challenge_entries` | `2026_12_06_000423_create_challenge_entries_table.php` | CREATE | `challenge_pools`, `creator_profiles` |
| 25 | `gifting_trackings` | `2026_12_06_000424_create_gifting_trackings_table.php` | CREATE | `campaigns`, `creator_profiles` |
| 26 | `connected_social_accounts` | `2026_12_06_000425_create_connected_social_accounts_table.php` | CREATE | `creator_profiles` |
| 27 | `social_stat_snapshots` | `2026_12_06_000426_create_social_stat_snapshots_table.php` | CREATE | `connected_social_accounts` |
| 28 | `bio_verifications` | `2026_12_06_000427_create_bio_verifications_table.php` | CREATE | `connected_social_accounts`, `creator_profiles`, `admins` |
| 29 | `trend_scores` | `2026_12_06_000428_create_trend_scores_table.php` | CREATE | `creator_profiles`, `brand_profiles` |
| 30 | `niche_adjacency` | `2026_12_06_000429_create_niche_adjacency_table.php` | CREATE | — |
| 31 | `smart_match_scores` | `2026_12_06_000430_create_smart_match_scores_table.php` | CREATE | `campaigns`, `brand_profiles`, `creator_profiles` |
| 32 | `creator_ladder_history` | `2026_12_06_000431_create_creator_ladder_history_table.php` | CREATE | `creator_profiles` |
| 33 | `retainers` | `2026_12_06_000432_create_retainers_table.php` | CREATE | `brand_profiles`, `creator_profiles` |
| 34 | `deals` | `2026_12_06_000433_add_lane_b_columns_to_deals_table.php` | ALTER (Brief 1 table) | `campaigns`, `brand_profiles`, `creator_profiles`, `custom_services`, `creator_packages`, `ugc_listings`, `retainers`, `brand_team_members`, `users` |
| 35 | `deal_creators` | `2026_12_06_000434_create_deal_creators_table.php` | CREATE | `deals`, `creator_profiles` |
| 36 | `deal_addons` | `2026_12_06_000435_create_deal_addons_table.php` | CREATE | `deals` |
| 37 | `deal_milestones` | `2026_12_06_000436_create_deal_milestones_table.php` | CREATE | `deals` |
| 38 | `deal_deliverables` | `2026_12_06_000437_create_deal_deliverables_table.php` | CREATE | `deals` |
| 39 | `live_sessions` | `2026_12_06_000438_create_live_sessions_table.php` | CREATE | `deals` |
| 40 | `clipping_deals` | `2026_12_06_000439_create_clipping_deals_table.php` | CREATE | `deals` |
| 41 | `clipping_view_snapshots` | `2026_12_06_000440_create_clipping_view_snapshots_table.php` | CREATE | `clipping_deals` |
| 42 | `ugc_licenses` | `2026_12_06_000441_create_ugc_licenses_table.php` | CREATE | `deals`, `ugc_listings` |
| 43 | `trusted_pairs` | `2026_12_06_000442_create_trusted_pairs_table.php` | CREATE | `brand_profiles`, `creator_profiles`, `deals` |
| 44 | `payments` | `2026_12_06_000443_create_payments_table.php` | CREATE | `users` |
| 45 | `escrow_holds` | `2026_12_06_000444_create_escrow_holds_table.php` | CREATE | `deals`, `deal_milestones` |
| 46 | `wallet_ledger` | `2026_12_06_000445_create_wallet_ledger_table.php` | CREATE | `deals`, `users` |
| 47 | `payouts` | `2026_12_06_000446_create_payouts_table.php` | CREATE | `deals`, `deal_creators`, `users`, `payout_methods` |
| 48 | `monthly_deal_counters` | `2026_12_06_000447_create_monthly_deal_counters_table.php` | CREATE | `creator_profiles` |
| 49 | `cashback_ledger` | `2026_12_06_000448_create_cashback_ledger_table.php` | CREATE | `deals`, `deal_creators`, `creator_profiles` |
| 50 | `subscription_plans` | `2026_12_06_000449_create_subscription_plans_table.php` | CREATE | — |
| 51 | `subscriptions` | `2026_12_06_000450_create_subscriptions_table.php` | CREATE | `users`, `subscription_plans` |
| 52 | `affiliate_sales` | `2026_12_06_000451_create_affiliate_sales_table.php` | CREATE | `promo_codes`, `deals`, `live_sessions`, `brand_profiles` |
| 53 | `referral_codes` | `2026_12_06_000452_create_referral_codes_table.php` | CREATE | `users` |
| 54 | `referral_partner_history` | `2026_12_06_000453_create_referral_partner_history_table.php` | CREATE | `brand_profiles`, `users`, `admins` |
| 55 | `source_attributions` | `2026_12_06_000454_create_source_attributions_table.php` | CREATE | `users`, `deals` |
| 56 | `referral_claims` | `2026_12_06_000455_create_referral_claims_table.php` | CREATE | `brand_profiles`, `users`, `admins`, `source_attributions` |
| 57 | `referral_code_uses` | `2026_12_06_000456_create_referral_code_uses_table.php` | CREATE | `referral_codes`, `brand_profiles`, `users`, `deals` |
| 58 | `referral_payouts` | `2026_12_06_000457_create_referral_payouts_table.php` | CREATE | `users`, `payout_methods`, `admins` |
| 59 | `referral_ledger` | `2026_12_06_000458_create_referral_ledger_table.php` | CREATE | `deals`, `brand_profiles`, `users`, `referral_payouts` |
| 60 | `enrollment_bonuses` | `2026_12_06_000459_create_enrollment_bonuses_table.php` | CREATE | `brand_profiles`, `users` |
| 61 | `reviews` | `2026_12_06_000460_create_reviews_table.php` | CREATE | `deals`, `users`, `admins` |
| 62 | `disputes` | `2026_12_06_000461_create_disputes_table.php` | CREATE | `deals`, `users`, `admins` |
| 63 | `crm_issues` | `2026_12_06_000462_create_crm_issues_table.php` | CREATE | `brand_profiles`, `users`, `deals`, `campaigns`, `creator_profiles`, `admins` |
| 64 | `crm_issue_comments` | `2026_12_06_000463_create_crm_issue_comments_table.php` | CREATE | `crm_issues`, `users`, `admins` |
| 65 | `crm_issue_history` | `2026_12_06_000464_create_crm_issue_history_table.php` | CREATE | `crm_issues`, `users`, `admins` |
| 66 | `conversations` | `2026_12_06_000465_create_conversations_table.php` | CREATE | `deals`, `campaigns`, `users` |
| 67 | `messages` | `2026_12_06_000466_create_messages_table.php` | CREATE | `conversations`, `users` |
| 68 | `notifications` | `2026_12_06_000467_create_notifications_table.php` | CREATE | — |
| 69 | `reports` | `2026_12_06_000468_create_reports_table.php` | CREATE | `users`, `admins` |
| 70 | `admin_settings` | `2026_12_06_000469_create_admin_settings_table.php` | CREATE | `admins` |
| 71 | `admin_audit_logs` | `2026_12_06_000470_create_admin_audit_logs_table.php` | CREATE | `admins` |

## FK-order check

0 violations. Every FK target is a Brief 1 table or an earlier file
in the `000400`–`000470` sequence. Deals ALTER (`000433`) runs after
retainers (`000432`) so all its FK targets exist.
