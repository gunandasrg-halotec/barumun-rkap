<?php

namespace App\Jobs;

use App\Services\KonteksRkap;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

// SRS-26, JOB-05: simpan outbox dalam transaksi; gangguan antrean/gateway tidak membatalkan persetujuan.
final class KirimNotifikasiPersetujuan implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public int $timeout = 15;

    public function __construct(public readonly string $notifikasiId) {}

    public static function catat(string $versi, string $status): void
    {
        $penerima = $status === 'diajukan' ? ['direktur_operasional', 'direktur_keuangan'] : ['manajer_keuangan'];
        foreach ($penerima as $peran) {
            $kolom = KonteksRkap::kolom();
            DB::table('notifikasi_persetujuan')->insert([...$kolom, 'rkap_versi_id' => $versi,
                'status_versi' => $status, 'penerima' => $peran, 'coba_lagi_pada' => now()]);
            DB::afterCommit(fn () => self::antrekan($kolom['id']));
        }
    }

    public static function antrekan(string $id): void
    {
        try {
            self::dispatch($id);
        } catch (Throwable) {
            Log::warning('Antrean notifikasi RKAP tidak tersedia.', ['id' => $id]);
        }
    }

    public static function ulangi(): void
    {
        DB::table('notifikasi_persetujuan')->whereNull('terkirim_pada')->where('percobaan', '<', 5)
            ->where('coba_lagi_pada', '<=', now())->orderBy('id')->chunkById(100, function ($rows): void {
                foreach ($rows as $row) {
                    self::antrekan($row->id);
                }
            });
    }

    public function handle(): void
    {
        DB::transaction(function (): void {
            $q = DB::table('notifikasi_persetujuan')->where('id', $this->notifikasiId);
            $row = $q->lockForUpdate()->first();
            if (! $row || $row->terkirim_pada || $row->percobaan >= 5 || now()->lt($row->coba_lagi_pada)) {
                return;
            }

            $versi = DB::table('rkap_versi as v')->join('tahun_anggaran as t', 't.id', '=', 'v.tahun_anggaran_id')
                ->where('v.id', $row->rkap_versi_id)->first(['v.kode', 't.tahun']);
            $pesan = match ($row->status_versi) {
                'diajukan' => 'diajukan dan menunggu persetujuan Anda.',
                'disetujui_sebagian' => 'disetujui satu direktur. Persetujuan direktur lainnya masih ditunggu.',
                'disahkan' => 'disahkan dan berlaku.',
                'dikembalikan' => 'dikembalikan. Buka RKAP untuk melihat alasan.',
            };
            $setting = config('layanan_rkap.whatsapp');
            $nomor = preg_replace('/\D/', '', (string) ($setting[$row->penerima] ?? ''));
            if (str_starts_with($nomor, '0')) {
                $nomor = '62'.substr($nomor, 1);
            }
            $url = rtrim((string) $setting['url'], '/');
            $galat = null;
            if ($url === '' || ! preg_match('/^[1-9]\d{7,14}$/D', $nomor)
                || ! $setting['username'] || ! $setting['password'] || ! $setting['device_id']) {
                $galat = 'Konfigurasi gateway/penerima belum lengkap.';
            } else {
                $url .= str_ends_with($url, '/send/message') ? '' : '/send/message';
                try {
                    $response = Http::withBasicAuth($setting['username'], $setting['password'])
                        ->withHeaders(['X-Device-Id' => $setting['device_id']])->withoutRedirecting()->timeout(5)
                        ->post($url, ['phone' => $nomor, 'message' => "RKAP {$versi->tahun} ({$versi->kode}) $pesan"]);
                    if (! $response->successful()) {
                        $galat = 'Gateway menolak pengiriman (HTTP '.$response->status().').';
                    }
                } catch (Throwable) {
                    $galat = 'Gateway tidak dapat dihubungi.';
                }
            }
            $q->update(['percobaan' => $row->percobaan + 1, 'galat' => $galat, 'updated_at' => now(),
                'terkirim_pada' => $galat === null ? now() : null, 'coba_lagi_pada' => now()->addMinutes(5)]);
        });
    }
}
