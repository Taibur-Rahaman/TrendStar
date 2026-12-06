<?php

namespace App\Console\Commands;

use App\Domain\Social\TrendScoreService;
use Illuminate\Console\Command;

class RefreshTrendScoresCommand extends Command
{
    protected $signature = 'trendstar:refresh-trend-scores {--brand= : Brand user id} {--creator= : Creator user id}';

    protected $description = 'Recompute and store TrendScores for brand/creator pairs (one pair, or all pairs with completed deals).';

    public function handle(TrendScoreService $service): int
    {
        $brand = $this->option('brand') ? (int) $this->option('brand') : null;
        $creator = $this->option('creator') ? (int) $this->option('creator') : null;

        if ($brand !== null && $creator !== null) {
            $record = $service->refreshForPair($brand, $creator);
            $this->info($record === null ? 'No completed deals for that pair.' : "TrendScore for pair {$brand}/{$creator}: {$record->score}".($record->provisional ? ' (provisional)' : ''));

            return self::SUCCESS;
        }

        $count = $service->refreshAll();
        $this->info("TrendScores refreshed for {$count} pair(s).");

        return self::SUCCESS;
    }
}
