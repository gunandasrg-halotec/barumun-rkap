<?php

namespace App\Console\Commands;

use App\Models\PenggunaSesi;
use App\Otorisasi\AksesRkap;
use App\Services\AlurImpor;
use Illuminate\Console\Command;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Throwable;

/**
 * FR-IMP-01..07, API-40..44 — impor workbook RKAP dari `DOCS/data` tanpa unggah manual.
 *
 * Perintah ini **tidak** memakai jalur sendiri: ia memanggil `AlurImpor` yang sama dengan layar
 * Impor Excel, sehingga validasi, temuan, audit, dan syarat penyimpanan persis sama. Yang berbeda
 * hanya asal berkasnya — `DOCS/data` yang ikut di dalam gambar rilis, bukan unggahan peramban.
 *
 * Dua hal sengaja tidak diotomatiskan:
 *
 * 1. **Identitas.** Impor dicatat atas nama seseorang di `audit_log`, jadi perintah ini menolak
 *    berjalan tanpa `--sebagai=<email>` yang menunjuk sesi pengguna sungguhan (ENT-02). Tidak ada
 *    pengguna sintetis: jejak audit harus menunjuk orang yang benar-benar masuk dan berwenang.
 * 2. **Penyimpanan.** Tanpa `--simpan`, perintah berhenti setelah validasi dan hanya melaporkan
 *    hasilnya. Dengan `--simpan` pun `AlurImpor::simpan` tetap menolak bila ada temuan bertingkat
 *    galat atau temuan yang belum dikonfirmasi — keputusan pemetaan baris tetap milik manusia,
 *    dan itu dikerjakan di layar Impor Excel.
 */
final class ImporDataSumber extends Command
{
    protected $signature = 'rkap:impor-data-sumber
        {--sebagai= : Email pengguna yang pernah masuk; impor dicatat atas namanya}
        {--versi= : UUID versi RKAP tujuan; bawaan versi v0 tahun terbuka terakhir}
        {--unit=* : Batasi ke kode unit tertentu, mis. --unit=BN --unit=JM}
        {--berkas=* : Batasi ke nama berkas tertentu di DOCS/data}
        {--simpan : Simpan hasil impor, bukan hanya memvalidasi}
        {--bersihkan : Batalkan dulu batch unit sasaran yang belum tersimpan}
        {--dir= : Folder sumber; bawaan /srv/DOCS/data lalu DOCS/data di repositori}';

    protected $description = 'Impor workbook RKAP dari DOCS/data lewat alur Impor Excel yang sama dengan layar';

    /**
     * Pemetaan berkas ke unit, mengikuti tabel "Bahan sumber" di `DOCS/data/README.md`.
     * Kode unit dicocokkan tanpa memandang huruf besar/kecil (PDO menulis `KP-TERNAK`).
     *
     * @var array<string, string>
     */
    private const PETA = [
        'RKAP Produksi Binanga Tahun  2027.xlsx' => 'BN',
        'RKAP TM Binanga Tahun  2027.xlsx' => 'BN',
        'RKAP TBM II  BINANGA Tahun  2027.xlsx' => 'BN',
        'RKAP Produksi Janji Matogu Tahun  2027 (3).xlsx' => 'JM',
        'RKAP TM JM Tahun  2027.xlsx' => 'JM',
        'RKAP Produksi KP Tahun  2027 (2).xlsx' => 'KP',
        'RKAP TM KP Tahun  2027 (2).xlsx' => 'KP',
        'RKAP TBM II  KP Tahun  2027 (3).xlsx' => 'KP',
        'RKAP TBM III  KP Tahun  2027 (1).xlsx' => 'KP',
        'RKAP BIBITAN KP Tahun  2027 (2).xlsx' => 'KP',
        'RKAP ternak KP Tahun  2027 (1).xlsx' => 'KP-TERNAK',
    ];

    public function handle(AlurImpor $alur): int
    {
        $pengguna = $this->pengguna();
        if (! $pengguna instanceof PenggunaSesi) {
            return self::FAILURE;
        }

        $dir = $this->folder();
        if ($dir === null) {
            return self::FAILURE;
        }

        $versi = $this->versi();
        if ($versi === null) {
            return self::FAILURE;
        }

        // Berkas diproses di dalam perintah ini, bukan dilempar ke antrean, supaya hasil tiap
        // berkas langsung terlihat dan kegagalan menghentikan laporan di tempat yang benar.
        config(['queue.default' => 'sync']);

        $rencana = $this->rencana($versi, $dir);
        if ($rencana === []) {
            $this->error('Tidak ada berkas yang cocok dengan saringan yang diberikan.');

            return self::FAILURE;
        }

        if ($this->option('bersihkan')) {
            $this->bersihkan($alur, $pengguna, $rencana);
        }

        $gagal = 0;
        $tertahan = 0;
        foreach ($rencana as [$berkas, $kode, $unitId]) {
            $this->line("• {$berkas} → {$kode}");
            try {
                $hasil = $this->satuBerkas($alur, $pengguna, $versi, $unitId, $dir.'/'.$berkas);
            } catch (Throwable $e) {
                $this->error('  gagal: '.$this->pesan($e));
                $gagal++;

                continue;
            }
            if ($hasil === false) {
                $tertahan++;
            }
        }

        $this->newLine();
        $this->line(sprintf('Selesai: %d berkas, %d gagal, %d tertahan temuan.', count($rencana), $gagal, $tertahan));
        if ($tertahan > 0) {
            $this->warn('Yang tertahan menunggu konfirmasi temuan di layar Impor Excel — itu keputusan manusia.');
        }

        return $gagal === 0 ? self::SUCCESS : self::FAILURE;
    }

    /**
     * Batalkan batch lama unit sasaran supaya layar Impor Excel tidak menumpuk percobaan.
     * Batch yang sudah `disimpan` tidak disentuh — `AlurImpor::batalkan` menolaknya.
     *
     * @param  list<array{0: string, 1: string, 2: string}>  $rencana
     */
    private function bersihkan(AlurImpor $alur, PenggunaSesi $pengguna, array $rencana): void
    {
        $unit = array_values(array_unique(array_column($rencana, 2)));
        $lama = DB::table('impor_batch')
            ->whereIn('rkap_unit_id', $unit)
            ->whereNotIn('status', ['disimpan', 'dibatalkan'])
            ->orderBy('created_at')
            ->get(['id', 'nama_berkas', 'status']);

        if ($lama->isEmpty()) {
            $this->line('Tidak ada batch lama yang perlu dibatalkan.');

            return;
        }

        $request = $this->permintaan($pengguna);
        foreach ($lama as $batch) {
            try {
                $alur->batalkan($request, $batch->id);
                $this->line("  × dibatalkan: {$batch->nama_berkas} ({$batch->status})");
            } catch (Throwable $e) {
                $this->warn("  ! gagal membatalkan {$batch->nama_berkas}: ".$this->pesan($e));
            }
        }
        $this->newLine();
    }

    /**
     * `abort_unless` melempar HttpException tanpa pesan, jadi kode statusnya diterjemahkan
     * supaya kegagalan tidak muncul sebagai baris kosong.
     */
    private function pesan(Throwable $e): string
    {
        $pesan = trim($e->getMessage());
        if ($pesan !== '') {
            return $pesan;
        }
        if ($e instanceof HttpExceptionInterface) {
            return match ($e->getStatusCode()) {
                403 => 'tidak berhak mengimpor unit ini (HTTP 403)',
                422 => 'unit atau versi tidak menerima impor ini (HTTP 422)',
                default => 'HTTP '.$e->getStatusCode(),
            };
        }

        return $e::class;
    }

    /** @return bool false bila tertahan temuan. */
    private function satuBerkas(AlurImpor $alur, PenggunaSesi $pengguna, string $versi, string $unitId, string $jalur): bool
    {
        $request = $this->permintaan(
            $pengguna,
            ['jenis_templat' => 'excel_kebun_2027'],
            ['berkas' => new UploadedFile($jalur, basename($jalur), null, null, true)],
        );

        $pratinjau = $alur->unggah($request, $versi, $unitId);
        $id = $pratinjau['id'] ?? null;
        $temuan = $pratinjau['temuan'] ?? [];
        $baris = count($pratinjau['baris'] ?? []);
        $galat = count(array_filter($temuan, static fn (array $t): bool => ($t['tingkat'] ?? null) === 'galat'));
        $this->line(sprintf('  %d baris, %d temuan (%d galat)', $baris, count($temuan), $galat));

        if (! $this->option('simpan')) {
            $this->line('  divalidasi saja (tanpa --simpan)');

            return true;
        }

        $simpan = $alur->simpan($this->permintaan($pengguna), (string) $id);
        $status = $simpan['status'] ?? ($simpan[0]['status'] ?? null);
        if ($status === 'disimpan') {
            $this->info('  disimpan');

            return true;
        }

        $this->warn('  tidak disimpan: masih ada temuan yang perlu dikonfirmasi');

        return false;
    }

    /**
     * @param  array<string, mixed>  $isi
     * @param  array<string, UploadedFile>  $berkas
     */
    private function permintaan(PenggunaSesi $pengguna, array $isi = [], array $berkas = []): Request
    {
        // Berkas wajib lewat argumen $files; ditaruh di $parameters, `$request->file()` null.
        $request = Request::create('/api/v1/impor', 'POST', $isi, [], $berkas);
        $request->setUserResolver(static fn (): PenggunaSesi => $pengguna);

        return $request;
    }

    private function pengguna(): ?PenggunaSesi
    {
        $email = (string) $this->option('sebagai');
        if ($email === '') {
            $this->error('Isi --sebagai=<email>. Impor dicatat atas nama pengguna, bukan atas nama sistem.');

            return null;
        }

        $pengguna = PenggunaSesi::where('email', strtolower($email))->first();
        if (! $pengguna) {
            $this->error("Tidak ada sesi untuk {$email}. Pengguna itu harus masuk ke RKAP lebih dulu.");

            return null;
        }
        if (! AksesRkap::boleh($pengguna, 'impor', null) && ! $pengguna->punyaAksesSemuaUnit()) {
            $this->error("Peran {$pengguna->peran} tidak berhak mengimpor.");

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

    private function versi(): ?string
    {
        $versi = (string) $this->option('versi');
        if ($versi !== '') {
            return $versi;
        }

        $id = DB::table('rkap_versi as v')
            ->join('tahun_anggaran as t', 't.id', '=', 'v.tahun_anggaran_id')
            ->where('t.status', 'dibuka')
            ->orderByDesc('t.tahun')->orderBy('v.kode')
            ->value('v.id');

        if ($id === null) {
            $this->error('Tidak ada versi RKAP pada tahun yang terbuka. Buka tahun anggaran lebih dulu.');
        }

        return $id;
    }

    /** @return list<array{0: string, 1: string, 2: string}> */
    private function rencana(string $versi, string $dir): array
    {
        $unitFilter = array_map(strtoupper(...), (array) $this->option('unit'));
        $berkasFilter = (array) $this->option('berkas');

        $unit = DB::table('rkap_unit')->where('rkap_versi_id', $versi)->get(['id', 'unit_kode', 'jenis'])
            ->keyBy(fn (object $u): string => strtoupper($u->unit_kode));

        $rencana = [];
        foreach (self::PETA as $berkas => $kode) {
            if ($unitFilter !== [] && ! in_array(strtoupper($kode), $unitFilter, true)) {
                continue;
            }
            if ($berkasFilter !== [] && ! in_array($berkas, $berkasFilter, true)) {
                continue;
            }
            if (! is_file($dir.'/'.$berkas)) {
                $this->warn("Berkas tidak ada, dilewati: {$berkas}");

                continue;
            }
            $baris = $unit->get(strtoupper($kode));
            if (! $baris) {
                $this->warn("Unit {$kode} tidak ada di versi ini, dilewati: {$berkas}");

                continue;
            }
            // AlurImpor::unggah menolak unit selain jenis `kebun` (422). Unit ternak dan HO
            // karena itu belum punya jalur impor Excel sama sekali — dilewati dengan alasan
            // yang disebutkan, bukan dibiarkan gagal tanpa pesan.
            if ($baris->jenis !== 'kebun') {
                $this->warn("Unit {$kode} berjenis {$baris->jenis}; impor Excel hanya untuk unit kebun. Dilewati: {$berkas}");

                continue;
            }
            $rencana[] = [$berkas, $kode, $baris->id];
        }

        return $rencana;
    }
}
