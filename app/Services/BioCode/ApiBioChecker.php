<?php

namespace App\Services\BioCode;

use App\Models\BioVerification;

/**
 * Official read-only social APIs only. Day 1 there are no keys and no app
 * review, so this always reports `not_configured` — the manual screenshot +
 * admin review path is the working Day 1 path. Never scrape a profile page.
 */
class ApiBioChecker implements BioProfileChecker
{
    public function check(BioVerification $record): array
    {
        $configured = match ($record->platform) {
            'instagram', 'facebook' => (bool) config('services.meta.client_id'),
            'youtube' => (bool) config('services.youtube.client_id'),
            'tiktok' => (bool) config('services.tiktok.client_id'),
            default => false,
        };

        if (! $configured) {
            return [
                'status' => 'not_configured',
                'detail' => 'No API credentials are configured for '.$record->platform.'. Use the manual review path.',
            ];
        }

        // Keys exist but live polling is a Day 2+ dependency (app review).
        return [
            'status' => 'not_configured',
            'detail' => 'Live API polling is not enabled yet for '.$record->platform.'. Use the manual review path.',
        ];
    }
}
