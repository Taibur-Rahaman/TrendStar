<?php

namespace App\Domain\Social;

/**
 * Inputs to one TrendScore calculation. Followers are deliberately NOT
 * an input: a big follower count is not performance. Any component that
 * is null is missing data and is excluded (remaining weights renormalize),
 * never scored on data that does not exist.
 *
 * NOTE: never use ??= on these promoted readonly props — it is illegal
 * in PHP. Defaults are set in the signature only.
 */
final class TrendScoreInput
{
    public function __construct(
        public readonly ?float $viewsPerTaka = null, // delivered views per BDT 1 earned
        public readonly ?float $onTimeRate = null, // 0-1 share of completed deals delivered on time
        public readonly ?float $revisionRate = null, // 0-1 share of deals needing a revision
        public readonly bool $fakeViewFlag = false, // clipping lane flag; caps the score when true
        public readonly ?float $pairHistoryScore = null, // this pair's previous score, 0-100
        public readonly int $completedDeals = 0,
    ) {}
}
