<?php

namespace App\Console\Commands;

use App\Integrasi\McpClient;
use App\Models\PenggunaSesi;
use App\Models\TahunAnggaran;
use App\Otorisasi\AksesRkap;
use App\Services\ArealStatemen;
use App\Services\Impor\ParserExcel;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use JsonException;
use Throwable;

/**
 * FR-DAT-03, ENT-15/16, API-11 — isi fase blok dan luas non-tanaman dari lembar areal statemen.
 *
 * Layar Areal & Kalender menyusun `areal_statemen` dari blok Panen ditambah pilihan fase per blok.
 * Untuk pengisian awal 2027 itu tidak cukup: **blok di Aplikasi Panen belum seluruhnya mutakhir**
 * (Binanga I A tercatat 2 ha / 236 pokok di Panen, sedangkan areal statemen kebun menulis 10,6 ha /
 * 1.678 pokok), dan pemilik produk menetapkan lembar "Areal Statemen" di workbook RKAP sebagai
 * acuan. Perintah ini karena itu mengambil **luas, pokok, dan tahun tanam dari workbook**, sambil
 * tetap memakai **id blok dari Panen** sebagai `blok_ref` supaya RKB, ekspor, dan layar tetap
 * menunjuk blok yang sama. Lihat `DOCS/issues/` untuk pencatatan penyimpangannya.
 *
 * Fase diturunkan dari umur tanaman pada tahun anggaran (umur = tahun − tahun tanam):
 * 0 → BIBITAN, 1 → TBM1, 2 → TBM2, 3 → TBM3, 4 ke atas → TM.
 *
 * Satu blok yang di workbook terpecah menjadi beberapa tahun tanam (Binanga I A: 1998, 2009, 2023,
 * 2025) digabung menjadi satu baris `areal_statemen` — tabelnya satu fase per blok. Luas dan pokok
 * dijumlahkan, tahun tanamnya diambil dari potongan terluas, persis seperti baris "Jumlah" di
 * workbook dan angka yang dipakai lembar biaya TM.
 *
 * Tanpa `--terapkan` perintah hanya menampilkan hasil hitungnya.
 */
final class IsiArealStatemen extends Command
{
    protected $signature = 'rkap:isi-areal
        {--sebagai= : Email pengguna yang pernah masuk dan berhak mengubah areal}
        {--tahun= : Tahun anggaran; bawaan tahun terbuka terakhir}
        {--unit=* : Batasi ke kode unit tertentu, mis. --unit=BN}
        {--alias= : Berkas JSON alias kode blok workbook ke kode blok Panen}
        {--dir= : Folder sumber; bawaan /srv/DOCS/data lalu DOCS/data di repositori}
        {--terapkan : Tulis hasilnya; tanpa ini hanya ditampilkan}';

    protected $description = 'Isi areal statemen (fase, luas, pokok) dari lembar areal statemen workbook RKAP';

    public function __construct(private readonly ParserExcel $parser, private readonly ArealStatemen $areal)
    {
        parent::__construct();
    }

    public function handle(McpClient $mcp): int
    {
        $pengguna = $this->pengguna();
        if (! $pengguna instanceof PenggunaSesi) {
            return self::FAILURE;
        }
        $dir = $this->folder();
        if ($dir === null) {
            return self::FAILURE;
        }
        $tahun = $this->tahun();
        if ($tahun === null) {
            return self::FAILURE;
        }
        $alias = $this->alias();
        if ($alias === null) {
            return self::FAILURE;
        }

        $tahunId = TahunAnggaran::idUntuk($tahun);
        $saring = array_map(strtoupper(...), (array) $this->option('unit'));
        $gagal = 0;
        $ditulis = 0;
        foreach ($this->rencana($tahunId, $dir, $saring) as [$kode, $unitRef, $berkas]) {
            $this->newLine();
            $this->line("• {$kode} ← ".basename($berkas));
            try {
                $ditulis += $this->satuUnit($mcp, $pengguna, $tahunId, $tahun, $kode, $unitRef, $berkas, $alias[$kode] ?? []) ? 1 : 0;
            } catch (Throwable $e) {
                $this->error('  gagal: '.(trim($e->getMessage()) !== '' ? $e->getMessage() : $e::class));
                $gagal++;
            }
        }

        $this->newLine();
        $this->line($this->option('terapkan')
            ? sprintf('Selesai: %d unit ditulis, %d gagal.', $ditulis, $gagal)
            : sprintf('Pratinjau saja: %d unit siap ditulis, %d gagal. Tambahkan --terapkan untuk menyimpan.', $ditulis, $gagal));

        return $gagal === 0 ? self::SUCCESS : self::FAILURE;
    }

    /** @param array<string, string> $alias */
    private function satuUnit(McpClient $mcp, PenggunaSesi $pengguna, string $tahunId, int $tahun,
        string $kode, string $unitRef, string $berkas, array $alias): bool
    {
        // SRS-06: mengubah areal hanya hak MANAJER_KEBUN yang unitnya dalam cakupan. Pratinjau
        // tidak menulis apa pun dan hanya menampilkan data yang boleh dibaca pengguna, jadi
        // haknya diperiksa sesuai yang benar-benar dilakukan.
        $aksi = $this->option('terapkan') ? 'areal' : 'baca';
        if (! AksesRkap::boleh($pengguna, $aksi, $unitRef)) {
            $this->warn($aksi === 'areal'
                ? "  dilewati: {$pengguna->peran} tidak berhak mengubah areal unit ini (hanya MANAJER_KEBUN dengan unit ini dalam cakupannya)"
                : "  dilewati: {$pengguna->peran} tidak berhak membaca unit ini");

            return false;
        }

        [$blokExcel, $nonTanaman] = $this->bacaWorkbook($berkas, $tahun);
        if ($blokExcel === []) {
            $this->warn('  dilewati: tidak ada baris areal statemen yang terbaca');

            return false;
        }

        $panen = $mcp->panggilPanen('list_blok', ['unit' => $kode]);
        if ($panen['sumber_basi']) {
            $this->warn('  dilewati: referensi blok Panen basi');

            return false;
        }
        $perKode = [];
        foreach ($panen['data'] as $row) {
            $perKode[self::kunci($row['kode_blok'])] = $row;
        }

        $fase = [];
        $sumber = [];
        $takCocok = [];
        foreach ($blokExcel as $b) {
            $cari = self::kunci($alias[$b['blok_kode']] ?? $b['blok_kode']);
            $asal = $perKode[$cari] ?? null;
            if ($asal === null || ! $asal['aktif']) {
                $takCocok[] = $b['blok_kode'];

                continue;
            }
            // ENT-15: komposisi tahun tanam di dalam blok dipertahankan apa adanya dari workbook.
            $fase[] = ['blok_ref' => $asal['id'], 'komposisi' => array_map(
                static fn (array $k): array => array_intersect_key($k, array_flip(['tahun_tanam', 'fase', 'luas_ha', 'pokok'])),
                $b['komposisi'])];
            $sumber[] = $asal;
            foreach ($b['komposisi'] as $i => $k) {
                $this->line(sprintf('  %-8s %s %-10s %4d %-6s %9s ha %7d pokok%s',
                    $i === 0 ? $b['blok_kode'] : '', $i === 0 ? '→' : ' ', $i === 0 ? $asal['kode_blok'] : '',
                    $k['tahun_tanam'], $k['fase'], $k['luas_ha'], $k['pokok'],
                    $k['label'] !== '' && self::kunci($k['label']) !== self::kunci($k['fase'])
                        ? '   (workbook menulis "'.$k['label'].'")' : ''));
            }
        }
        foreach ($panen['data'] as $row) {
            if ($row['aktif'] && ! in_array($row['id'], array_column($fase, 'blok_ref'), true)) {
                $this->line(sprintf('  %-8s   (tidak ada di areal statemen workbook; tanpa fase)', '·'.$row['kode_blok']));
            }
        }
        if ($takCocok !== []) {
            $this->warn('  blok workbook tanpa padanan di Panen: '.implode(', ', $takCocok)
                .' — pakai --alias untuk memasangkannya.');
        }
        if ($fase === []) {
            $this->warn('  dilewati: tidak ada blok yang berpadanan');

            return false;
        }
        foreach ($nonTanaman as $n) {
            $this->line(sprintf('  luas lain  %-12s %8s ha', $n['jenis'], $n['luas_ha']));
        }

        if (! $this->option('terapkan')) {
            return true;
        }
        $this->areal->simpan($tahunId, $unitRef, $fase, $nonTanaman === [] ? null : $nonTanaman,
            $sumber, $pengguna->pdo_user_id, null);
        $this->info(sprintf('  ditulis: %d blok (%d baris tahun tanam), %d luas non-tanaman',
            count($fase), array_sum(array_map(static fn (array $f): int => count($f['komposisi']), $fase)), count($nonTanaman)));

        return true;
    }

    /**
     * Baca lembar areal statemen menjadi komposisi tahun tanam per blok.
     *
     * ENT-15: umumnya satu blok satu tahun tanam, tetapi Binanga I A memuat 1998, 2009, 2023, dan
     * sisipan 2025 sekaligus — potongannya dipertahankan, tidak diratakan. Fase tiap potongan
     * diturunkan dari umurnya pada tahun anggaran; label di kolom keterangan workbook ikut dibawa
     * sebagai `label` supaya perbedaannya dapat ditampilkan, bukan diam-diam ditimpa.
     *
     * @return array{0: list<array{blok_kode: string, komposisi: list<array<string, mixed>>}>, 1: list<array{jenis: string, luas_ha: string}>}
     */
    private function bacaWorkbook(string $berkas, int $tahun): array
    {
        $hasil = $this->parser->baca($berkas, 'excel_kebun_2027');
        $blok = [];
        $nonTanaman = [];
        foreach ($hasil['baris'] as $row) {
            $d = $row['data_mentah'];
            if (($d['jenis'] ?? null) !== 'areal') {
                continue;
            }
            if (isset($d['jenis_non_tanaman'])) {
                $nonTanaman[$d['jenis_non_tanaman']] = ['jenis' => $d['jenis_non_tanaman'],
                    'luas_ha' => (string) round((float) $d['luas_ha'], 6)];

                continue;
            }
            $kode = trim((string) ($d['blok_kode'] ?? ''));
            $tanam = (int) ($d['tahun_tanam'] ?? 0);
            if ($kode === '' || $tanam < 1900 || ! is_numeric($d['luas_ha'] ?? null) || ! is_numeric($d['pokok'] ?? null)) {
                continue;
            }
            // Satu blok dapat menulis tahun tanam yang sama di beberapa baris; itu dijumlahkan.
            $blok[$kode][$tanam] ??= ['tahun_tanam' => $tanam, 'luas_ha' => 0.0, 'pokok' => 0.0,
                'fase' => self::fase($tahun - $tanam), 'label' => trim((string) ($d['fase'] ?? ''))];
            $blok[$kode][$tanam]['luas_ha'] += (float) $d['luas_ha'];
            $blok[$kode][$tanam]['pokok'] += (float) $d['pokok'];
        }

        $siap = [];
        foreach ($blok as $kode => $bagian) {
            ksort($bagian);
            $siap[] = ['blok_kode' => (string) $kode, 'komposisi' => array_values(array_map(
                static fn (array $k): array => [...$k,
                    'luas_ha' => (string) round($k['luas_ha'], 6), 'pokok' => (int) round($k['pokok'])],
                $bagian))];
        }

        return [$siap, array_values($nonTanaman)];
    }

    /** FR-DAT-03: fase dari umur tanaman pada tahun anggaran. */
    private static function fase(int $umur): string
    {
        return match (true) {
            $umur <= 0 => 'BIBITAN',
            $umur === 1 => 'TBM1',
            $umur === 2 => 'TBM2',
            $umur === 3 => 'TBM3',
            default => 'TM',
        };
    }

    /** Kode blok ditulis beragam: "II - A", "II A", "IIA" menunjuk blok yang sama. */
    private static function kunci(string $kode): string
    {
        return strtoupper((string) preg_replace('/[^A-Za-z0-9]/', '', $kode));
    }

    /** @return list<array{0: string, 1: string, 2: string}> */
    private function rencana(string $tahunId, string $dir, array $saring): array
    {
        $unit = DB::table('rkap_unit as u')->join('rkap_versi as v', 'v.id', '=', 'u.rkap_versi_id')
            ->where('v.tahun_anggaran_id', $tahunId)->where('u.jenis', 'kebun')
            ->distinct()->get(['u.unit_kode', 'u.unit_ref']);

        $rencana = [];
        foreach (ImporDataSumber::PETA as $berkas => $kode) {
            if (! str_starts_with($berkas, 'RKAP Produksi ')) {
                continue;
            }
            $kode = strtoupper($kode);
            if ($saring !== [] && ! in_array($kode, $saring, true)) {
                continue;
            }
            $baris = $unit->first(fn (object $u): bool => strtoupper($u->unit_kode) === $kode);
            if (! $baris) {
                $this->warn("Unit {$kode} tidak ada di tahun ini, dilewati: {$berkas}");

                continue;
            }
            if (! is_file($dir.'/'.$berkas)) {
                $this->warn("Berkas tidak ada, dilewati: {$berkas}");

                continue;
            }
            $rencana[] = [$kode, $baris->unit_ref, $dir.'/'.$berkas];
        }

        return $rencana;
    }

    /** @return array<string, array<string, string>>|null */
    private function alias(): ?array
    {
        $jalur = (string) $this->option('alias') ?: database_path('data/alias_blok_areal.json');
        if (! is_file($jalur)) {
            return [];
        }
        try {
            $isi = json_decode((string) file_get_contents($jalur), true, 512, JSON_THROW_ON_ERROR);
        } catch (JsonException $e) {
            $this->error('Berkas alias bukan JSON yang sah: '.$e->getMessage());

            return null;
        }

        return is_array($isi['alias'] ?? null) ? $isi['alias'] : [];
    }

    private function pengguna(): ?PenggunaSesi
    {
        $email = (string) $this->option('sebagai');
        if ($email === '') {
            $this->error('Isi --sebagai=<email>. Perubahan areal dicatat atas nama pengguna, bukan sistem.');

            return null;
        }
        $pengguna = PenggunaSesi::where('email', strtolower($email))->first();
        if (! $pengguna) {
            $this->error("Tidak ada sesi untuk {$email}. Pengguna itu harus masuk ke RKAP lebih dulu.");

            return null;
        }
        $this->line("Atas nama: {$pengguna->nama} <{$pengguna->email}> ({$pengguna->peran})");

        return $pengguna;
    }

    private function folder(): ?string
    {
        $dir = (string) $this->option('dir');
        foreach ($dir !== '' ? [$dir] : ['/srv/DOCS/data', base_path('../../DOCS/data')] as $calon) {
            if (is_dir($calon)) {
                return rtrim($calon, '/');
            }
        }
        $this->error('Folder sumber tidak ditemukan. Sebutkan dengan --dir=.');

        return null;
    }

    private function tahun(): ?int
    {
        $tahun = (int) $this->option('tahun');
        if ($tahun > 0) {
            return $tahun;
        }
        $tahun = DB::table('tahun_anggaran')->where('status', 'dibuka')->orderByDesc('tahun')->value('tahun');
        if ($tahun === null) {
            $this->error('Tidak ada tahun anggaran terbuka. Sebutkan dengan --tahun=.');

            return null;
        }

        return (int) $tahun;
    }
}
