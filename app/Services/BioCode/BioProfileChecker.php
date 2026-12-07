<?php

namespace App\Services\BioCode;

use App\Models\BioVerification;

interface BioProfileChecker
{
    /**
     * @return array{status: string, detail: string} status is one of
     *                                               verified|not_found|not_configured|manual_review|error
     */
    public function check(BioVerification $record): array;
}
