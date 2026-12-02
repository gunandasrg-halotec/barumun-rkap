<?php

namespace App\Providers;

use App\Models\PenggunaSesi;
use App\Otorisasi\AksesRkap;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        Gate::define('lihat-status-integrasi', fn (PenggunaSesi $pengguna): bool => AksesRkap::boleh($pengguna, 'lihat-status-integrasi'));
    }
}
