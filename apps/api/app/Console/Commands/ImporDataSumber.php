<?php

namespace App\Console\Commands;

use App\Integrasi\McpClient;
use App\Models\PenggunaSesi;
use App\Otorisasi\AksesRkap;
use App\Services\AlurImpor;
use Illuminate\Console\Command;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use JsonException;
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
        {--peta= : Berkas aturan usulan sub-kategori PDO; bawaan database/data/peta_subkategori_pdo.json}
        {--tanpa-peta : Jangan usulkan sub-kategori sama sekali}
        {--konfirmasi : Konfirmasi peringatan yang bukan selisih nilai/tarif, atas nama --sebagai}
        {--dir= : Folder sumber; bawaan /srv/DOCS/data lalu DOCS/data di repositori}';

    protected $description = 'Impor workbook RKAP dari DOCS/data lewat alur Impor Excel yang sama dengan layar';

    /**
     * Pemetaan berkas ke unit, mengikuti tabel "Bahan sumber" di `DOCS/data/README.md`.
     * Kode unit dicocokkan tanpa memandang huruf besar/kecil (PDO menulis `KP-TERNAK`).
     *
     * @var array<string, string>
     */
    public const PETA = [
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
        // K-44: TBM I Sosa (tanam 2026, termasuk kacangan) dianggarkan di unit SS, bukan SS-RPL.
        'RKAP Produksi Sosa Tahun  2027.xlsx' => 'SS',
        'RKAP TM Sosa Tahun  2027.xlsx' => 'SS',
        'RKAP TBM I  Sosa Tahun  2027.xlsx' => 'SS',
    ];

    /**
     * S2-20 — peringatan yang mengubah angka anggaran; `--konfirmasi` tidak menyentuhnya.
     *
     * @var list<string>
     */
    public const PUTUSAN_MANUSIA = ['ERR-IMP-10', 'ERR-IMP-11', 'ERR-IMP-12', 'ERR-IMP-13'];

    /** @var list<array{pusat: list<string>, cocok: string, kode: string, bahan?: bool}> */
    private array $aturan = [];

    /** @var array<string, string> kode sub-kategori PDO → id */
    private array $subkategori = [];

    /** @var array<string, int> uraian yang tidak tercakup aturan mana pun */
    private array $takTerpeta = [];

    public function handle(AlurImpor $alur, McpClient $mcp): int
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

        if (! $this->option('tanpa-peta') && ! $this->muatPeta($mcp)) {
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
        if ($this->takTerpeta !== []) {
            arsort($this->takTerpeta);
            $this->warn(sprintf('%d uraian tidak tercakup aturan sub-kategori:', count($this->takTerpeta)));
            foreach (array_slice($this->takTerpeta, 0, 40, true) as $nama => $jumlah) {
                $this->line("  ? {$nama} ({$jumlah})");
            }
            $this->newLine();
        }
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

    /**
     * Muat aturan usulan sub-kategori dan terjemahkan kodenya ke id PDO lewat MCP.
     * Tanpa referensi yang segar, usulan tidak dibuat sama sekali (K-01: tidak ada salinan tabel).
     */
    private function muatPeta(McpClient $mcp): bool
    {
        $jalur = (string) $this->option('peta') ?: database_path('data/peta_subkategori_pdo.json');
        if (! is_file($jalur)) {
            $this->error("Berkas aturan sub-kategori tidak ada: {$jalur}. Pakai --tanpa-peta bila memang tidak dipakai.");

            return false;
        }
        try {
            $isi = json_decode((string) file_get_contents($jalur), true, 512, JSON_THROW_ON_ERROR);
        } catch (JsonException $e) {
            $this->error('Berkas aturan bukan JSON yang sah: '.$e->getMessage());

            return false;
        }
        $this->aturan = $isi['aturan'] ?? [];

        $referensi = $mcp->panggil('list_subcategories', ['include_inactive' => false]);
        if ($referensi['sumber_basi']) {
            $this->error('Referensi sub-kategori PDO basi; usulan tidak dibuat. Jalankan rkap:sinkron-referensi lebih dulu.');

            return false;
        }
        foreach ($referensi['data'] as $row) {
            if ($row['is_active'] ?? false) {
                $this->subkategori[strtoupper((string) $row['code'])] = $row['id'];
            }
        }

        // Aturan yang kodenya tidak ada atau tidak aktif di PDO dibuang, bukan dipaksakan:
        // barisnya akan muncul sebagai "tidak tercakup" dan tetap menunggu pilihan penyusun.
        $hilang = array_values(array_unique(array_diff(array_column($this->aturan, 'kode'), array_keys($this->subkategori))));
        if ($hilang !== []) {
            $this->warn('Kode sub-kategori tidak ada atau tidak aktif di PDO, aturannya dilewati: '.implode(', ', $hilang));
            $this->aturan = array_values(array_filter($this->aturan,
                fn (array $a): bool => isset($this->subkategori[$a['kode']])));
        }
        $this->line(sprintf('Aturan sub-kategori: %d, referensi PDO aktif: %d', count($this->aturan), count($this->subkategori)));

        return true;
    }

    /**
     * Usulkan sub-kategori untuk baris yang belum punya, lalu konfirmasi peringatan bila diminta.
     * Keduanya lewat `AlurImpor::konfirmasi`, jalur yang sama dengan tombol di layar.
     *
     * @param  array<string, mixed>  $pratinjau
     * @return array<string, mixed> pratinjau terbaru
     */
    private function lengkapi(AlurImpor $alur, PenggunaSesi $pengguna, array $pratinjau): array
    {
        $pemetaan = [];
        foreach ($pratinjau['baris'] ?? [] as $baris) {
            $m = $baris['hasil_pemetaan'] ?? [];
            if (($m['subkategori_ref'] ?? null) !== null || ! isset($m['pusat_biaya_kode'])) {
                continue;
            }
            $kode = $this->usul($m, $baris['data_mentah'] ?? []);
            if ($kode !== null) {
                $pemetaan[] = ['impor_baris_id' => $baris['id'], 'subkategori_ref' => $this->subkategori[$kode]];
            }
        }
        if ($pemetaan !== []) {
            $pratinjau = $alur->konfirmasi($this->permintaan($pengguna), (string) $pratinjau['id'], ['pemetaan' => $pemetaan]);
            $this->line(sprintf('  %d baris diberi usulan sub-kategori', count($pemetaan)));
        }

        if (! $this->option('konfirmasi')) {
            return $pratinjau;
        }
        // S2-20: peringatan yang menyangkut uang tidak boleh dikonfirmasi borongan dari konsol.
        // ERR-IMP-10 (bahan tidak cocok), ERR-IMP-11 (harga janggal), ERR-IMP-12 (tarif
        // diseragamkan) dan ERR-IMP-13 (total berbeda dari Excel) diputuskan orang di layar
        // Impor Excel, satu per satu, karena masing-masing mengubah angka anggaran.
        $ids = [];
        foreach ($pratinjau['temuan'] ?? [] as $temuan) {
            if ($temuan['tingkat'] === 'peringatan'
                && ! in_array($temuan['kode'], self::PUTUSAN_MANUSIA, true)
                && $temuan['dikonfirmasi_pada'] === null) {
                $ids[] = $temuan['id'];
            }
        }
        if ($ids !== []) {
            $pratinjau = $alur->konfirmasi($this->permintaan($pengguna), (string) $pratinjau['id'], ['temuan_ids' => $ids]);
            $this->line(sprintf('  %d peringatan dikonfirmasi atas nama %s', count($ids), $pengguna->email));
        }

        return $pratinjau;
    }

    /**
     * @param  array<string, mixed>  $m
     * @param  array<string, mixed>  $mentah
     */
    private function usul(array $m, array $mentah): ?string
    {
        $pusat = (string) $m['pusat_biaya_kode'];
        $uraian = self::normal((string) ($m['uraian'] ?? ''));
        $bahan = ($m['bahan_id'] ?? null) !== null || (bool) ($mentah['indikasi_bahan'] ?? false);
        foreach ($this->aturan as $aturan) {
            if (! in_array($pusat, $aturan['pusat'], true)
                || (isset($aturan['bahan']) && $aturan['bahan'] !== $bahan)
                || preg_match('/'.$aturan['cocok'].'/u', $uraian) !== 1) {
                continue;
            }

            return $aturan['kode'];
        }
        $this->takTerpeta[$pusat.' · '.$uraian] ??= 0;
        $this->takTerpeta[$pusat.' · '.$uraian]++;

        return null;
    }

    /**
     * S2-20 — tabel rekonsiliasi per pusat biaya sebelum penyimpanan: Total Excel, total hasil
     * hitung ulang CALC-01, selisihnya, dan berapa baris yang belum punya sub-kategori. Angka
     * yang sama ditampilkan layar Impor Excel di atas tombol Simpan.
     *
     * @param  array<string, mixed>  $pratinjau
     */
    private function rekonsiliasi(array $pratinjau): void
    {
        $rekap = $pratinjau['ringkasan']['pusat_biaya'] ?? [];
        if ($rekap === []) {
            return;
        }
        $rupiah = static fn (mixed $nilai): string => number_format((float) ($nilai ?? 0), 0, ',', '.');
        foreach ($rekap as $pusat) {
            $selisih = (float) ($pusat['selisih'] ?? 0);
            $baris = sprintf('    %-5s %3d baris · Excel %18s · hitung %18s · selisih %18s',
                $pusat['kode'], $pusat['jumlah_baris'] ?? 0,
                $rupiah($pusat['total_excel'] ?? 0), $rupiah($pusat['total_hitung'] ?? 0), $rupiah($selisih));
            abs($selisih) < 1 ? $this->line($baris) : $this->warn($baris);
        }
        $tanpa = 0;
        foreach ($pratinjau['baris'] ?? [] as $row) {
            $m = $row['hasil_pemetaan'] ?? [];
            if (isset($m['pusat_biaya_kode']) && ($m['subkategori_ref'] ?? null) === null) {
                $tanpa++;
            }
        }
        if ($tanpa > 0) {
            $this->warn(sprintf('    %d baris belum punya sub-kategori PDO', $tanpa));
        }
    }

    /** @param iterable<array<string, mixed>> $temuan */
    private function ringkasTemuan(iterable $temuan): string
    {
        $per = [];
        foreach ($temuan as $t) {
            $per[$t['kode'].' '.$t['pesan']] ??= 0;
            $per[$t['kode'].' '.$t['pesan']]++;
        }
        if ($per === []) {
            return 'masih ada temuan yang perlu dikonfirmasi';
        }
        arsort($per);

        return implode('; ', array_map(
            static fn (string $pesan, int $jumlah): string => "{$pesan} ({$jumlah})",
            array_keys($per), $per,
        ));
    }

    private static function normal(string $teks): string
    {
        return mb_strtoupper(trim(preg_replace('/\s+/u', ' ', ltrim($teks, " '-\t"))));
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
        if ($this->aturan !== [] || $this->option('konfirmasi')) {
            $pratinjau = $this->lengkapi($alur, $pengguna, $pratinjau);
        }
        $temuan = $pratinjau['temuan'] ?? [];
        $baris = count($pratinjau['baris'] ?? []);
        $galat = count(array_filter($temuan, static fn (array $t): bool => ($t['tingkat'] ?? null) === 'galat'));
        $this->line(sprintf('  %d baris, %d temuan (%d galat)', $baris, count($temuan), $galat));
        $this->rekonsiliasi($pratinjau);

        if (! $this->option('simpan')) {
            $this->line('  divalidasi saja (tanpa --simpan)');

            return true;
        }

        try {
            $simpan = $alur->simpan($this->permintaan($pengguna), (string) $id);
        } catch (HttpResponseException $e) {
            // AlurImpor menolak lewat respons HTTP 422; di konsol itu bukan kegagalan perintah,
            // melainkan temuan yang memang harus diselesaikan orang.
            $sisa = array_filter($temuan, static fn (array $t): bool => $t['tingkat'] === 'galat'
                || ($t['tingkat'] === 'peringatan' && $t['dikonfirmasi_pada'] === null));
            $this->warn(sprintf('  tidak disimpan: %s', $this->ringkasTemuan($sisa)));

            return false;
        }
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
            // S2-23: workbook 2027 berlaku untuk unit kebun dan ternak (lembar "Ternak" → TRN).
            // AlurImpor::unggah masih menolak jenis unit lain (422); unit HO belum punya templat
            // sama sekali (K-12) — dilewati dengan alasan yang disebutkan, bukan gagal tanpa pesan.
            if (! in_array($baris->jenis, ['kebun', 'ternak'], true)) {
                $this->warn("Unit {$kode} berjenis {$baris->jenis}; impor Excel hanya untuk unit kebun dan ternak. Dilewati: {$berkas}");

                continue;
            }
            $rencana[] = [$berkas, $kode, $baris->id];
        }

        return $rencana;
    }
}
