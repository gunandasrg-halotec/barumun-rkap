<?php

namespace App\Jobs;

use App\Services\AlurImpor;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Throwable;

// JOB-01, SRS-29, NFR-07
final class ProsesImporExcel implements ShouldQueue
{
    use Queueable;

    public int $tries = 2;

    public int $timeout = 60;

    public function __construct(public readonly string $batchId) {}

    public function handle(AlurImpor $alur): void
    {
        $alur->proses($this->batchId);
    }

    public function failed(?Throwable $exception): void
    {
        app(AlurImpor::class)->catatKegagalan($this->batchId);
    }
}
