<?php

namespace App\Jobs;

use App\Domain\SmartMatch\SmartMatchRunner;
use App\Models\User;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

/** Nightly Smart Match run. Local scoring only — no external calls, no cost. */
class ComputeSmartMatches implements ShouldQueue
{
    use InteractsWithQueue, Queueable, SerializesModels;

    public function __construct(public readonly ?int $sponsorId = null) {}

    public function handle(SmartMatchRunner $runner): void
    {
        $sponsor = $this->sponsorId !== null ? User::find($this->sponsorId) : null;

        $runner->run($sponsor);
    }
}
