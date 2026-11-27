<?php

namespace App\Jobs;

use App\Services\EksporLaporan;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Throwable;

// JOB-04, API-65.
final class BuatEksporLaporan implements ShouldQueue
{
    use Queueable;

    public int $timeout = 60;

    public int $tries = 1;

    public function __construct(public readonly string $id) {}

    public function handle(EksporLaporan $ekspor): void
    {
        $ekspor->proses($this->id);
    }

    public function failed(?Throwable $exception): void
    {
        app(EksporLaporan::class)->gagal($this->id);
    }
}
