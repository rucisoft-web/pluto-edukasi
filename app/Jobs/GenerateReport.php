<?php

namespace App\Jobs;

use App\Models\ReportSnapshot;
use App\Services\Reports;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

/** NFR-04: ekspor besar asinkron (POST → 202 job ID). */
class GenerateReport implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 2;

    public function __construct(public int $snapshotId) {}

    public function handle(Reports $reports): void
    {
        if ($s = ReportSnapshot::find($this->snapshotId)) {
            $reports->generate($s);
        }
    }
}
