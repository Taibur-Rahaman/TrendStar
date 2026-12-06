<?php

namespace App\Services\BioCode;

use App\Models\BioVerification;

/**
 * Screenshot + admin manual check (the working Day 1 path). The checker
 * never approves on its own — it hands the record to the admin queue.
 */
class ManualBioChecker implements BioProfileChecker
{
    public function check(BioVerification $record): array
    {
        if ($record->screenshot_path) {
            return [
                'status' => 'manual_review',
                'detail' => 'Screenshot submitted. An admin reviews the handle, the code and the date.',
            ];
        }

        return [
            'status' => 'manual_review',
            'detail' => 'Submit a screenshot showing the handle, the code and the date, or ask an admin to review the bio.',
        ];
    }
}
