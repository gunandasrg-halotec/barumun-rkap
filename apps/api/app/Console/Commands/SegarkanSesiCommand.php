<?php

namespace App\Console\Commands;

use App\Auth\Otentikasi;
use App\Models\PenggunaSesi;
use Illuminate\Console\Command;
use Laravel\Sanctum\PersonalAccessToken;

// JOB-03, SRS-05
final class SegarkanSesiCommand extends Command
{
    protected $signature = 'rkap:segarkan-sesi';

    protected $description = 'Segarkan cakupan sesi fake dan cabut token PDO basi';

    public function handle(Otentikasi $auth): int
    {
        PersonalAccessToken::query()->where('expires_at', '<=', now())->delete();

        PenggunaSesi::query()->whereHas('tokens')->where('diperbarui_pada', '<=', now()->subHour())
            ->eachById(function (PenggunaSesi $sesi) use ($auth): void {
                if (! $auth->segarkan($sesi)) {
                    $sesi->tokens()->delete();
                }
            });

        return self::SUCCESS;
    }
}
