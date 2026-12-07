<?php

namespace App\Console\Commands;

use App\Domain\Hitung\PosAnggaran;
use App\Models\PenggunaSesi;
use App\Otorisasi\AksesRkap;
use App\Services\PenyimpananDataDasar;
use App\Services\PenyusunanRkap;
use Illuminate\Console\Command;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use JsonException;
use Throwable;

/**
 * API-12, ENT-09..11, FR-DAT-04/05 — isi master satuan atau bahan dari berkas JSON.
 *
 * Dipakai saat menyiapkan lingkungan baru: tanpa master satuan, impor Excel menolak setiap baris
 * dengan ERR-IMP-03 "Satuan basis atau satuan kebutuhan tidak dikenal"; tanpa master bahan muncul
 * ERR-IMP-10 "Bahan tidak cocok ke master". Perintah ini memanggil `PenyimpananDataDasar` yang
 * sama dengan layar Data Dasar, jadi validasi dan audit identik.
 *
 * Isi berkasnya **tidak** disimpan di repositori: daftar satuan adalah data milik produk, dan
 * `DOCS/data` hanya boleh disunting pemilik dokumen. Sebutkan jalurnya dengan `--berkas`.
 *
 * Bentuk berkas: `[{"kode":"KG","nama":"Kilogram","sinonim":["KGM"]}, …]`
 *
 * Catatan penting soal sinonim: pengimpor mengindeks `kode`, `nama`, dan sinonim setelah
 * dinormalkan ke huruf besar, dan **kunci yang menunjuk dua baris berbeda dianggap tidak
 * dikenal**. Dua satuan tidak boleh berbagi nama atau sinonim — perintah ini menolak berkas
 * seperti itu sebelum menulis apa pun.
 */
final class IsiMasterDasar extends Command
{
    protected $signature = 'rkap:isi-master
        {master : satuan, bahan, atau kegiatan}
        {--sebagai= : Email pengguna ADMIN yang pernah masuk; perubahan dicatat atas namanya}
        {--berkas= : Berkas JSON berisi daftarnya}
        {--paksa : Perbarui baris yang kodenya sudah ada}';

    protected $description = 'Isi master satuan, bahan, atau kegiatan dari berkas JSON lewat jalur Data Dasar yang sama dengan layar';

    public function handle(PenyimpananDataDasar $storage): int
    {
        $master = (string) $this->argument('master');
        if (! in_array($master, ['satuan', 'bahan', 'kegiatan'], true)) {
            $this->error('Master harus "satuan", "bahan", atau "kegiatan".');

            return self::FAILURE;
        }

        $pengguna = $this->pengguna();
        if (! $pengguna instanceof PenggunaSesi) {
            return self::FAILURE;
        }

        $daftar = $this->daftar($master);
        if ($daftar === null) {
            return self::FAILURE;
        }

        $request = Request::create('/api/v1/'.$master, 'POST');
        $request->setUserResolver(static fn (): PenggunaSesi => $pengguna);

        $dibuat = 0;
        $diubah = 0;
        $lewat = 0;
        $gagal = 0;
        foreach ($daftar as $baris) {
            $kode = (string) $baris['kode'];
            $ada = DB::table($master)->where('kode', $kode)->first();
            if ($ada && ! $this->option('paksa')) {
                $this->line("  = {$kode} sudah ada");
                $lewat++;

                continue;
            }
            $data = ['kode' => $kode, 'nama' => (string) $baris['nama']];
            if ($master !== 'kegiatan') {
                $data['sinonim'] = json_encode($baris['sinonim'] ?? [], JSON_THROW_ON_ERROR);
            }
            if ($master === 'kegiatan') {
                $pusat = (string) $baris['pusat_biaya_kode'];
                // S2-11, SRS-09a: tanpa pos_anggaran_default, kelompok Pemeliharaan TM masuk
                // `belum_terpetakan` dan unit tidak pernah siap (SRS-33 syarat 7). Bila berkas
                // tidak menyebutnya, pos diturunkan dari nama kegiatan menurut aturan S1-01.
                $data += [
                    'pusat_biaya_kode' => $pusat,
                    'satuan_basis' => (string) $baris['satuan_basis'],
                    'pos_anggaran_default' => $baris['pos_anggaran_default']
                        ?? ($pusat === 'TM' ? PosAnggaran::bawaanKegiatanTm((string) $baris['nama']) : PosAnggaran::bawaan($pusat)),
                    'subkategori_ref_default' => null,
                    'subkategori_nama' => null,
                    'ref_tidak_ditemukan' => false,
                    'aktif' => $baris['aktif'] ?? true,
                ];
            }
            if ($master === 'bahan') {
                $data += [
                    'jenis' => (string) $baris['jenis'],
                    'satuan_kode' => (string) $baris['satuan_kode'],
                    'isi_kemasan' => $baris['isi_kemasan'] ?? null,
                    'subkategori_ref_default' => null,
                    'subkategori_nama' => null,
                    'ref_tidak_ditemukan' => false,
                ];
            }
            try {
                $storage->simpan($master, DB::table($master)->where('id', $ada->id ?? null), $data, $request, (bool) $ada);
            } catch (Throwable $e) {
                $this->error("  ! {$kode} gagal: ".($e->getMessage() !== '' ? $e->getMessage() : $e::class));
                $gagal++;

                continue;
            }
            $this->line(sprintf('  %s %s — %s', $ada ? '~' : '+', $kode, $baris['nama']));
            $ada ? $diubah++ : $dibuat++;
        }

        $this->newLine();
        $this->line(sprintf('dibuat=%d diubah=%d sudah-ada=%d gagal=%d · total %s: %d',
            $dibuat, $diubah, $lewat, $gagal, $master, DB::table($master)->count()));

        return $gagal === 0 ? self::SUCCESS : self::FAILURE;
    }

    /** @return list<array<string, mixed>>|null */
    private function daftar(string $master): ?array
    {
        $jalur = (string) $this->option('berkas');
        if ($jalur === '' || ! is_file($jalur)) {
            $this->error('Sebutkan --berkas=<jalur json> yang ada.');

            return null;
        }
        try {
            $isi = json_decode((string) file_get_contents($jalur), true, 512, JSON_THROW_ON_ERROR);
        } catch (JsonException $e) {
            $this->error('Berkas bukan JSON yang sah: '.$e->getMessage());

            return null;
        }
        if (! is_array($isi) || ! array_is_list($isi) || $isi === []) {
            $this->error("Berkas harus berisi daftar objek {$master}.");

            return null;
        }

        $kunci = [];
        foreach ($isi as $i => $baris) {
            if (! is_array($baris) || ! is_string($baris['kode'] ?? null) || ! is_string($baris['nama'] ?? null)) {
                $this->error("Baris ke-{$i} tidak punya kode dan nama berupa teks.");

                return null;
            }
            if ($master === 'kegiatan' && ! $this->kegiatanSah($i, $baris)) {
                return null;
            }
            if ($master === 'bahan') {
                if (! is_string($baris['jenis'] ?? null) || ! is_string($baris['satuan_kode'] ?? null)) {
                    $this->error("Baris ke-{$i} ({$baris['kode']}) wajib punya jenis dan satuan_kode.");

                    return null;
                }
                if (! DB::table('satuan')->where('kode', $baris['satuan_kode'])->exists()) {
                    $this->error("Satuan \"{$baris['satuan_kode']}\" pada {$baris['kode']} belum ada di master satuan.");

                    return null;
                }
            }
            foreach ([$baris['kode'], $baris['nama'], ...($baris['sinonim'] ?? [])] as $nama) {
                $k = mb_strtoupper(trim((string) preg_replace('/\s+/u', ' ', (string) $nama)));
                if (isset($kunci[$k]) && $kunci[$k] !== $i) {
                    $this->error("Kunci \"{$k}\" dipakai dua baris berbeda; pengimpor akan menganggapnya tidak dikenal.");

                    return null;
                }
                $kunci[$k] = $i;
            }
        }

        return $isi;
    }

    /**
     * S2-11 — syarat satu baris master kegiatan, diperiksa sebelum apa pun ditulis.
     *
     * @param  array<string, mixed>  $baris
     */
    private function kegiatanSah(int $i, array $baris): bool
    {
        $kode = (string) $baris['kode'];
        $pusat = $baris['pusat_biaya_kode'] ?? null;
        if (! is_string($pusat) || ! isset(PenyusunanRkap::PUSAT[$pusat])) {
            $this->error("Baris ke-{$i} ({$kode}) wajib punya pusat_biaya_kode yang dikenal.");

            return false;
        }
        if (! is_string($baris['satuan_basis'] ?? null)
            || ! DB::table('satuan')->where('kode', $baris['satuan_basis'])->exists()) {
            $this->error("Satuan basis pada {$kode} belum ada di master satuan.");

            return false;
        }
        $pos = $baris['pos_anggaran_default'] ?? null;
        if ($pos !== null && ! in_array($pos, PosAnggaran::kode(), true)) {
            $this->error("Pos anggaran \"{$pos}\" pada {$kode} bukan kode pos anggaran yang ada.");

            return false;
        }

        return true;
    }

    private function pengguna(): ?PenggunaSesi
    {
        $email = (string) $this->option('sebagai');
        if ($email === '') {
            $this->error('Isi --sebagai=<email>. Perubahan master dicatat atas nama pengguna, bukan sistem.');

            return null;
        }
        $pengguna = PenggunaSesi::where('email', strtolower($email))->first();
        if (! $pengguna) {
            $this->error("Tidak ada sesi untuk {$email}. Pengguna itu harus masuk ke RKAP lebih dulu.");

            return null;
        }
        if (! AksesRkap::boleh($pengguna, 'satuan')) {
            $this->error("Peran {$pengguna->peran} tidak berhak mengubah master data dasar.");

            return null;
        }

        $this->line("Atas nama: {$pengguna->nama} <{$pengguna->email}> ({$pengguna->peran})");

        return $pengguna;
    }
}
