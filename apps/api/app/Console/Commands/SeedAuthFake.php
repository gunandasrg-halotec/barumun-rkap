<?php

namespace App\Console\Commands;

use App\Auth\Otentikasi;
use App\Auth\Peran;
use App\Models\PenggunaFake;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

// SRS-05/06: akun demo lokal, tanpa kredensial bawaan.
final class SeedAuthFake extends Command
{
    protected $signature = 'rkap:seed-auth';

    protected $description = 'Siapkan akun demo autentikasi RKAP lokal';

    public function handle(): int
    {
        if (! Otentikasi::fakeAktif()) {
            $this->error('Seeder hanya diizinkan dengan AUTH_DRIVER=fake pada lingkungan lokal/pengujian.');

            return self::FAILURE;
        }

        $password = config('rkap_auth.fake_password');
        if (! is_string($password) || strlen($password) < 12 || strlen($password) > 72) {
            $this->error('Isi AUTH_FAKE_PASSWORD dengan 12 hingga 72 byte.');

            return self::FAILURE;
        }
        $hash = Hash::make($password);

        DB::transaction(function () use ($hash): void {
            foreach (Peran::cases() as $peran) {
                $email = strtolower(str_replace('_', '.', $peran->value)).'@rkap.test';
                $unit = match ($peran) {
                    Peran::ManajerKebun => ['00000000-0000-4000-8000-000000000002', '00000000-0000-4000-8000-000000000003'],
                    Peran::AsistenKebun, Peran::Kerani, Peran::StaffKeuangan, Peran::StaffPurchasing, Peran::StaffAgronomi => ['00000000-0000-4000-8000-000000000001'],
                    default => [],
                };
                PenggunaFake::query()->updateOrCreate(['email' => $email], [
                    'nama' => ucwords(str_replace('_', ' ', strtolower($peran->value))),
                    'kata_sandi' => $hash,
                    'peran' => $peran->value,
                    'unit_refs' => $unit,
                    'aktif' => true,
                ]);
            }
        });

        $this->info('Akun demo tersedia di domain @rkap.test.');

        return self::SUCCESS;
    }
}
