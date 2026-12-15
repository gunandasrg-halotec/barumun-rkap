<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;

/**
 * FR-IMP-01 — kosongkan data produksi dan biaya satu unit pada versi draf (mis. untuk demo impor).
 *
 * Tanpa `--hapus` perintah hanya menghitung. Dengan `--hapus`, cadangan JSON ditulis lebih dulu, lalu
 * semua penghapusan dijalankan dalam satu transaksi. Hanya unit dengan kode persis sama (KP tidak
 * menyentuh KP-TERNAK) dan hanya versi berstatus draf. Unit, versi, pusat biaya, dan kelompok kegiatan
 * dibiarkan; yang dihapus: baris rincian (OPEX/CAPEX) beserta nilai bulanannya, produksi rencana, RKB,
 * produksi histori hasil impor unit itu, dan riwayat impor (batch, baris, temuan).
 */
final class KosongkanUnit extends Command
{
    protected $signature = 'rkap:kosongkan-unit
        {unit : Kode unit persis, mis. KP}
        {--versi=* : Batasi ke kode versi tertentu; bawaan semua versi draf}
        {--hapus : Hapus sungguhan; tanpa ini hanya menghitung}
        {--tanpa-cadangan : Lewati cadangan JSON (tidak disarankan)}';

    protected $description = 'Kosongkan produksi, biaya, dan riwayat impor satu unit pada versi draf';

    public function handle(): int
    {
        $kode = strtoupper(trim((string) $this->argument('unit')));
        $units = DB::table('rkap_unit as u')->join('rkap_versi as v', 'v.id', '=', 'u.rkap_versi_id')
            ->whereRaw('upper(u.unit_kode) = ?', [$kode])->where('v.status', 'draf')
            ->when($this->option('versi'), fn ($q, $v) => $q->whereIn('v.kode', $v))
            ->get(['u.id', 'u.unit_ref', 'u.unit_kode', 'v.kode as versi']);
        if ($units->isEmpty()) {
            $this->error("Tidak ada unit {$kode} pada versi draf.");

            return self::FAILURE;
        }
        $ids = $units->pluck('id')->all();
        $refs = $units->pluck('unit_ref')->filter()->unique()->all();
        $this->line('Unit: '.$units->map(fn ($u) => "{$u->unit_kode} ({$u->versi})")->implode(', '));

        $kueri = $this->kueri($ids, $refs);
        $jumlah = array_map(fn ($q) => $q->count(), $kueri);
        foreach ($jumlah as $tabel => $n) {
            $this->line(sprintf('  %-18s %d baris', $tabel, $n));
        }
        if (! $this->option('hapus')) {
            $this->info('Hanya penghitungan. Tambahkan --hapus untuk menghapus.');

            return self::SUCCESS;
        }
        if (! $this->option('tanpa-cadangan')) {
            $dir = storage_path('app/cadangan');
            File::ensureDirectoryExists($dir);
            $berkas = $dir.'/kosongkan-'.$kode.'-'.now()->format('Ymd-His').'-'.Str::random(4).'.json';
            file_put_contents($berkas, json_encode(array_map(fn ($q) => $q->get(), $kueri), JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR));
            $this->info("Cadangan: {$berkas}");
        }
        DB::transaction(function () use ($ids, $refs, $kueri): void {
            $barisIds = $kueri['baris_rincian']->pluck('b.id')->all();
            foreach (array_chunk($barisIds, 1000) as $chunk) {
                DB::table('baris_rincian')->whereIn('asal_baris_id', $chunk)->update(['asal_baris_id' => null]);
            }
            foreach (['impor_batch', 'rkb', 'produksi_rencana'] as $tabel) {
                DB::table($tabel)->whereIn('rkap_unit_id', $ids)->delete();
            }
            foreach (array_chunk($barisIds, 1000) as $chunk) {
                DB::table('baris_rincian')->whereIn('id', $chunk)->delete();
            }
            if ($refs) {
                DB::table('produksi_histori')->whereIn('unit_ref', $refs)->delete();
            }
            DB::table('rkap_unit')->whereIn('id', $ids)->update(['status_siap' => 'belum', 'hasil_validasi' => null]);
        });
        $this->info('Selesai.');

        return self::SUCCESS;
    }

    /** @return array<string, Builder> */
    private function kueri(array $ids, array $refs): array
    {
        return [
            'baris_rincian' => DB::table('baris_rincian as b')->join('kelompok_kegiatan as k', 'k.id', '=', 'b.kelompok_id')
                ->join('pusat_biaya as p', 'p.id', '=', 'k.pusat_biaya_id')->whereIn('p.rkap_unit_id', $ids)->select('b.*'),
            'produksi_rencana' => DB::table('produksi_rencana')->whereIn('rkap_unit_id', $ids),
            'rkb' => DB::table('rkb')->whereIn('rkap_unit_id', $ids),
            'produksi_histori' => $refs ? DB::table('produksi_histori')->whereIn('unit_ref', $refs) : DB::table('produksi_histori')->whereRaw('false'),
            'impor_batch' => DB::table('impor_batch')->whereIn('rkap_unit_id', $ids),
        ];
    }
}
