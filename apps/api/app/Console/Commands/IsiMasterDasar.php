<?php

namespace App\Console\Commands;

use App\Models\PenggunaSesi;
use App\Otorisasi\AksesRkap;
use App\Services\PenyimpananDataDasar;
use Illuminate\Console\Command;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use JsonException;
use Throwable;

/**
 * API-12, ENT-09..11, FR-DAT-04/05 — isi master satuan dari berkas JSON.
 *
 * Dipakai saat menyiapkan lingkungan baru: tanpa master satuan, impor Excel menolak setiap baris
 * dengan ERR-IMP-03 "Satuan basis atau satuan kebutuhan tidak dikenal". Perintah ini memanggil
 * `PenyimpananDataDasar` yang sama dengan layar Data Dasar, jadi validasi dan audit identik.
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
    protected $signature = 'rkap:isi-satuan
        {--sebagai= : Email pengguna ADMIN yang pernah masuk; perubahan dicatat atas namanya}
        {--berkas= : Berkas JSON berisi daftar satuan}
        {--paksa : Perbarui satuan yang kodenya sudah ada}';

    protected $description = 'Isi master satuan dari berkas JSON lewat jalur Data Dasar yang sama dengan layar';

    public function handle(PenyimpananDataDasar $storage): int
    {
        $pengguna = $this->pengguna();
        if (! $pengguna instanceof PenggunaSesi) {
            return self::FAILURE;
        }

        $daftar = $this->daftar();
        if ($daftar === null) {
            return self::FAILURE;
        }

        $request = Request::create('/api/v1/satuan', 'POST');
        $request->setUserResolver(static fn (): PenggunaSesi => $pengguna);

        $dibuat = 0;
        $diubah = 0;
        $lewat = 0;
        $gagal = 0;
        foreach ($daftar as $satuan) {
            $kode = (string) $satuan['kode'];
            $ada = DB::table('satuan')->where('kode', $kode)->first();
            if ($ada && ! $this->option('paksa')) {
                $this->line("  = {$kode} sudah ada");
                $lewat++;

                continue;
            }
            try {
                $storage->simpan('satuan', DB::table('satuan')->where('id', $ada->id ?? null), [
                    'kode' => $kode,
                    'nama' => (string) $satuan['nama'],
                    'sinonim' => json_encode($satuan['sinonim'] ?? [], JSON_THROW_ON_ERROR),
                ], $request, (bool) $ada);
            } catch (Throwable $e) {
                $this->error("  ! {$kode} gagal: ".($e->getMessage() !== '' ? $e->getMessage() : $e::class));
                $gagal++;

                continue;
            }
            $this->line(sprintf('  %s %s — %s', $ada ? '~' : '+', $kode, $satuan['nama']));
            $ada ? $diubah++ : $dibuat++;
        }

        $this->newLine();
        $this->line(sprintf('dibuat=%d diubah=%d sudah-ada=%d gagal=%d · total master: %d',
            $dibuat, $diubah, $lewat, $gagal, DB::table('satuan')->count()));

        return $gagal === 0 ? self::SUCCESS : self::FAILURE;
    }

    /** @return list<array{kode: string, nama: string, sinonim?: list<string>}>|null */
    private function daftar(): ?array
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
            $this->error('Berkas harus berisi daftar objek satuan.');

            return null;
        }

        $kunci = [];
        foreach ($isi as $i => $satuan) {
            if (! is_array($satuan) || ! is_string($satuan['kode'] ?? null) || ! is_string($satuan['nama'] ?? null)) {
                $this->error("Baris ke-{$i} tidak punya kode dan nama berupa teks.");

                return null;
            }
            foreach ([$satuan['kode'], $satuan['nama'], ...($satuan['sinonim'] ?? [])] as $nama) {
                $k = mb_strtoupper(trim((string) preg_replace('/\s+/u', ' ', (string) $nama)));
                if (isset($kunci[$k]) && $kunci[$k] !== $i) {
                    $this->error("Kunci \"{$k}\" dipakai dua satuan berbeda; pengimpor akan menganggapnya tidak dikenal.");

                    return null;
                }
                $kunci[$k] = $i;
            }
        }

        return $isi;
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
            $this->error("Peran {$pengguna->peran} tidak berhak mengubah master satuan.");

            return null;
        }

        $this->line("Atas nama: {$pengguna->nama} <{$pengguna->email}> ({$pengguna->peran})");

        return $pengguna;
    }
}
