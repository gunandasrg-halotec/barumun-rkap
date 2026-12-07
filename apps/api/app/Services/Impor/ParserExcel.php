<?php

namespace App\Services\Impor;

use App\Domain\Hitung\Desimal;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Exception as ExcelException;
use PhpOffice\PhpSpreadsheet\Reader\Xlsx;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;
use ZipArchive;

// FR-IMP-01..03, SRS-27..29. Parser hanya membaca sumber; pemetaan master dan CALC dilakukan sesudahnya.
final class ParserExcel
{
    private const HITUNG = [
        'kelompok', 'kegiatan_kode', 'bahan_kode', 'uraian', 'satuan', 'volume', 'dosis', 'konversi',
        'rotasi', 'tarif', 'faktor_alokasi', 'subkategori_ref', 'metode_fasing', 'bulan_tertentu', 'total',
    ];

    public const KOLOM = [
        'areal' => ['blok_kode', 'tahun_tanam', 'fase', 'luas_ha', 'pokok', 'jenis_non_tanaman'],
        'produksi' => ['tahun', 'bulan', 'kg', 'target_kg_ha', 'bjr', 'sebaran_persen'],
        'rkb' => ['kegiatan_kode', 'blok_kode', 'bulan', 'volume'],
        'tm' => self::HITUNG,
        'tbm' => ['pusat_biaya_kode', ...self::HITUNG],
        'panen' => self::HITUNG,
        'angkutan' => self::HITUNG,
        'bibitan' => self::HITUNG,
        'ternak' => self::HITUNG,
    ];

    private const PUSAT = ['tm' => 'TM', 'panen' => 'PNN', 'angkutan' => 'ANG', 'bibitan' => 'BIB', 'ternak' => 'TRN'];

    private const BULAN = ['jan', 'feb', 'mar', 'apr', 'mei', 'jun', 'jul', 'agu', 'sep', 'okt', 'nov', 'des'];

    public function baca(string $path, string $jenis): array
    {
        $gagal = fn (string $pesan): array => ['baris' => [], 'temuan' => [$this->temuan('ERR-IMP-01', $pesan)]];
        if (! $this->ukuranAman($path)) {
            return $gagal('Berkas XLSX tidak dapat dibaca atau melampaui batas ukuran.');
        }

        $peta = $jenis === 'excel_kebun_2027' ? config('impor_excel.lembar_2027') : [];
        $reader = (new Xlsx)->setReadDataOnly(true)->setReadEmptyCells(false);
        try {
            $nama = $reader->listWorksheetNames($path);
            if ($jenis === 'excel_kebun_2027') {
                $nama = array_filter($nama, fn ($lembar) => isset($peta[$this->namaLembar($lembar)]));
            } else {
                $nama = array_slice($nama, 0, 1);
            }
            if ($nama === []) {
                return $gagal('Tidak ada lembar yang dikenali untuk jenis templat ini.');
            }
            $reader->setLoadSheetsOnly(array_values($nama));
            foreach ($reader->listWorksheetInfo($path) as $info) {
                if (in_array($info['worksheetName'], $nama, true) && ($info['totalRows'] > 10_000 || $info['totalColumns'] > 256)) {
                    return $gagal('Lembar data melampaui batas 10.000 baris atau 256 kolom.');
                }
            }
            $buku = $reader->load($path);
        } catch (ExcelException|\ValueError) {
            return $gagal('Struktur berkas XLSX tidak dikenali.');
        }

        $hasil = ['baris' => [], 'temuan' => []];
        try {
            foreach ($buku->getWorksheetIterator() as $lembar) {
                $baris = match ($jenis) {
                    'biaya_umum' => $this->biayaUmum($lembar),
                    'excel_kebun_2027' => match ($pusat = $peta[$this->namaLembar($lembar->getTitle())]) {
                        'produksi' => $this->produksiLama($lembar),
                        'areal' => $this->arealLama($lembar),
                        default => $this->biayaLama($lembar, $pusat),
                    },
                    default => $this->baku($lembar, $jenis),
                };
                if ($baris === [] && ! ($jenis === 'excel_kebun_2027' && $pusat === 'areal' && count($nama) > 1)) {
                    $hasil['temuan'][] = $this->temuan('ERR-IMP-01', "Struktur atau data pada lembar {$lembar->getTitle()} tidak dikenali.");
                }
                array_push($hasil['baris'], ...$baris);
            }
        } finally {
            $buku->disconnectWorksheets();
        }

        return $hasil;
    }

    private function ukuranAman(string $path): bool
    {
        $zip = new ZipArchive;
        if ($zip->open($path, ZipArchive::RDONLY) !== true) {
            return false;
        }
        try {
            $total = 0;
            if ($zip->numFiles > 1000) {
                return false;
            }
            for ($i = 0; $i < $zip->numFiles; $i++) {
                $total += $zip->statIndex($i)['size'] ?? 0;
                if ($total > 80 * 1024 * 1024) {
                    return false;
                }
            }

            return true;
        } finally {
            $zip->close();
        }
    }

    private function nilai(Worksheet $lembar, int $kolom, int $baris): mixed
    {
        if (! $lembar->cellExists([$kolom, $baris])) {
            return null;
        }
        $sel = $lembar->getCell([$kolom, $baris]);
        $nilai = $sel->getDataType() === DataType::TYPE_FORMULA
            ? ($sel->getOldCalculatedValue() ?? '(rumus tanpa nilai tersimpan)')
            : $sel->getValue();
        if (is_string($nilai) || $nilai instanceof \Stringable) {
            $nilai = trim((string) $nilai);

            return $nilai === '' ? null : $nilai;
        }

        return $nilai;
    }

    private function namaLembar(string $nama): string
    {
        return strtolower(trim(preg_replace('/\s+/u', ' ', $nama), " ,\t"));
    }

    private function temuan(string $kode, string $pesan, string $tingkat = 'galat'): array
    {
        return compact('kode', 'pesan', 'tingkat');
    }

    private function baris(Worksheet $lembar, int $nomor, array $data, array $temuan = []): array
    {
        // SRS-10: angka Excel dibaca sebagai float; simpan sebagai desimal persis, lihat Desimal::aman().
        return ['lembar' => $lembar->getTitle(), 'baris_excel' => $nomor,
            'data_mentah' => self::desimal($data), 'temuan' => $temuan];
    }

    /** @param array<string, mixed> $data */
    private static function desimal(array $data): array
    {
        return array_map(fn (mixed $nilai): mixed => is_array($nilai)
            ? self::desimal($nilai) : Desimal::aman($nilai), $data);
    }

    private function validasi(array $data, array $wajib, array $angka): array
    {
        $temuan = [];
        foreach ($wajib as $nama) {
            if (($data[$nama] ?? null) === null) {
                $temuan[] = $this->temuan('ERR-IMP-02', "Kolom {$nama} wajib diisi.");
            }
        }
        foreach ($angka as $nama) {
            $nilai = $data[$nama] ?? null;
            if ($nilai !== null && (! is_numeric($nilai) || ! is_finite((float) $nilai))) {
                $temuan[] = $this->temuan('ERR-IMP-02', "Kolom {$nama} harus berisi angka yang sah.");
            }
        }

        return $temuan;
    }

    private function baku(Worksheet $lembar, string $jenis): array
    {
        $wajib = match ($jenis) {
            'areal' => ['luas_ha'],
            'produksi' => ['tahun', 'bulan'],
            'rkb' => ['kegiatan_kode', 'blok_kode', 'bulan', 'volume'],
            'tbm' => ['pusat_biaya_kode', 'kelompok', 'uraian', 'satuan', 'volume', 'tarif'],
            default => ['kelompok', 'uraian', 'satuan', 'volume', 'tarif'],
        };
        $angka = ['volume', 'dosis', 'konversi', 'rotasi', 'tarif', 'faktor_alokasi', 'total', 'luas_ha', 'pokok',
            'tahun_tanam', 'tahun', 'bulan', 'kg', 'target_kg_ha', 'bjr', 'sebaran_persen'];
        $kolom = self::KOLOM[$jenis] ?? [];
        $peta = [];
        for ($i = 1; $i <= Coordinate::columnIndexFromString($lembar->getHighestDataColumn()); $i++) {
            $nama = strtolower((string) $this->nilai($lembar, $i, 1));
            if (in_array($nama, $kolom, true)) {
                if (isset($peta[$nama])) {
                    return [];
                }
                $peta[$nama] = $i;
            }
        }
        if (array_diff($wajib, array_keys($peta)) !== []) {
            return [];
        }

        $hasil = [];
        $jenisBaris = in_array($jenis, ['areal', 'produksi', 'rkb'], true) ? $jenis : 'hitung';
        for ($r = 2; $r <= $lembar->getHighestDataRow(); $r++) {
            $data = array_map(fn ($kolom) => $this->nilai($lembar, $kolom, $r), $peta);
            if (count(array_filter($data, fn ($nilai) => $nilai !== null)) === 0) {
                continue;
            }
            $data['jenis'] = $jenisBaris;
            $data['pusat_biaya_kode'] = self::PUSAT[$jenis] ?? strtoupper((string) ($data['pusat_biaya_kode'] ?? ''));
            if (isset($data['bulan_tertentu'])) {
                $data['bulan_tertentu'] = explode(',', (string) $data['bulan_tertentu']);
            }
            $temuan = $this->validasi($data, $wajib, $angka);
            if ($jenis === 'tbm' && ! in_array($data['pusat_biaya_kode'], ['TBM1', 'TBM2', 'TBM3'], true)) {
                $temuan[] = $this->temuan('ERR-IMP-02', 'Kode pusat biaya TBM harus TBM1, TBM2, atau TBM3.');
            }
            $hasil[] = $this->baris($lembar, $r, $data, $temuan);
        }

        return $hasil;
    }

    private function biayaUmum(Worksheet $lembar): array
    {
        if (strtoupper((string) $this->nilai($lembar, 3, 5)) !== 'NO'
            || strtoupper((string) $this->nilai($lembar, 4, 5)) !== 'URAIAN'
            || ! in_array(strtoupper((string) $this->nilai($lembar, 19, 5)), ['JLH', 'JUMLAH'], true)) {
            return [];
        }
        foreach (self::BULAN as $i => $bulan) {
            if ($this->nomorBulan((string) $this->nilai($lembar, $i + 7, 6)) !== $i + 1) {
                return [];
            }
        }

        $kelompok = null;
        $jabatan = null;
        $nama = [];
        $hasil = [];
        for ($r = 8; $r <= $lembar->getHighestDataRow(); $r++) {
            $nomor = $this->nilai($lembar, 3, $r);
            $teks = $this->nilai($lembar, 4, $r);
            if ($nomor !== null) {
                $kelompok = is_numeric($nomor) && $nomor == (int) $nomor && $nomor >= 1 && $nomor <= 15 ? (int) $nomor : null;
                $jabatan = null;
                if ($kelompok !== null) {
                    $nama[$kelompok] = (string) $teks;
                }
            } elseif ($kelompok !== null && $teks !== null) {
                $nama[$kelompok] .= ' '.$teks;
            }
            $jabatan = $this->nilai($lembar, 5, $r) ?? $jabatan;
            $item = $this->nilai($lembar, 6, $r);
            $total = $this->nilai($lembar, 19, $r);
            $bulan = [];
            $temuan = [];
            for ($m = 1; $m <= 12; $m++) {
                $nilai = $this->nilai($lembar, $m + 6, $r);
                if ($nilai !== null && (! is_numeric($nilai) || ! is_finite((float) $nilai) || $nilai < 0 || $nilai > 999_999_999_999_999_999)) {
                    $temuan[] = $this->temuan('ERR-IMP-23', 'Nilai '.strtoupper(self::BULAN[$m - 1]).' harus berupa nominal tidak negatif.');
                }
                $bulan[] = $nilai ?? 0;
            }
            if ($item === null || preg_match('/^(jumlah|total)(\s|$)/i', (string) $item)) {
                continue;
            }
            if ($kelompok === null) {
                $temuan[] = $this->temuan('ERR-IMP-02', 'Nomor kelompok biaya umum harus antara 1 dan 15.');
            }
            if ($total !== null && (! is_numeric($total) || ! is_finite((float) $total))) {
                $temuan[] = $this->temuan('ERR-IMP-23', 'Nilai JLH harus berupa angka.');
            }
            if ($temuan === [] && $total !== null && abs((float) $total - array_sum($bulan)) > 1) {
                $temuan[] = $this->temuan('ERR-IMP-22', 'Nilai JLH berbeda dari jumlah Januari–Desember.', 'peringatan');
            }
            $hasil[] = $this->baris($lembar, $r, [
                'jenis' => 'nominal_bulanan', 'pusat_biaya_kode' => $kelompok !== null && $kelompok <= 2 ? 'GSK' : 'BUM',
                'kelompok_no' => $kelompok, 'jabatan' => $jabatan, 'item' => (string) $item, 'uraian' => (string) $item,
                'nominal_bulan' => $bulan, 'total' => $total, 'metode_fasing' => 'langsung',
            ], $temuan);
        }

        foreach ($hasil as &$baris) {
            $baris['data_mentah']['kelompok'] = $nama[$baris['data_mentah']['kelompok_no']] ?? null;
        }

        return $hasil;
    }

    private function biayaLama(Worksheet $lembar, string $pusat): array
    {
        $header = null;
        for ($r = 1; $r <= 12 && $header === null; $r++) {
            for ($c = 1; $c <= 5; $c++) {
                if (in_array(strtolower((string) $this->nilai($lembar, $c, $r)), ['no', 'regk'], true)
                    && strtolower((string) $this->nilai($lembar, $c + 1, $r)) === 'uraian pekerjaan'
                    && strtolower((string) $this->nilai($lembar, $c + 9, $r)) === 'total biaya') {
                    $header = $r;
                    break;
                }
            }
        }
        if ($header === null) {
            return [];
        }
        $offset = $c;
        $kolom = ['kelompok_no', 'uraian', 'satuan', 'volume', 'dosis', 'kebutuhan', 'satuan_kebutuhan', 'tarif', 'rotasi', 'total', 'keterangan'];
        $kelompokNo = null;
        $kelompok = null;
        $induk = null;
        $penandaBahan = false;
        $hasil = [];
        for ($r = $header + 2; $r <= $lembar->getHighestDataRow(); $r++) {
            $data = [];
            foreach ($kolom as $i => $nama) {
                $data[$nama] = $this->nilai($lembar, $offset + $i, $r);
            }
            $uraian = (string) $data['uraian'];
            if ($data['kelompok_no'] !== null && $uraian !== '' && $data['tarif'] === null && $data['total'] === null) {
                $kelompokNo = $data['kelompok_no'];
                $kelompok = $uraian;
                $induk = null;
                $penandaBahan = false;
            }
            if ($data['tarif'] === null && $data['total'] === null && $data['satuan'] === null) {
                if (preg_match('/^(bahan\s*:?|alat\s*-\s*alat)$/i', $uraian)) {
                    $penandaBahan = true;
                } elseif ($uraian === '') {
                    $penandaBahan = false;
                }

                continue;
            }
            if (preg_match('/^(jumlah|jlh|total|sub\s*total)(\s|$)|^(?:rp|biaya)\s*\//i', $uraian)
                || ($data['satuan'] === null && $data['volume'] === null && ! is_numeric($data['tarif']) && ! is_numeric($data['rotasi']))) {
                continue;
            }
            $data['jenis'] = 'hitung';
            $data['pusat_biaya_kode'] = $pusat;
            $data['kelompok_no'] = $kelompokNo;
            $data['kelompok'] = $kelompok;
            $data['indikasi_bahan'] = preg_match('/^bahan\b/i', $uraian) === 1 || ($penandaBahan && preg_match("/^[' ]*-/u", $uraian) === 1);
            $data['uraian_induk'] = $data['indikasi_bahan'] ? $induk : null;
            if (! $data['indikasi_bahan']) {
                $induk = $uraian;
                $penandaBahan = false;
            }
            // Baris induk kelompok ("Pemupukan SM I", "- Memupuk Umur 16 Bulan"): hanya uraian,
            // satuan, dan volume; biayanya ada pada baris upah dan bahan di bawahnya. Namanya
            // sudah dicatat sebagai induk di atas, jadi baris ini tidak perlu ikut diimpor.
            if ($data['tarif'] === null && $data['total'] === null) {
                continue;
            }
            // Tarif kosong dengan total nol berarti biaya nihil di unit ini (mis. "Biaya dari
            // Binanga" pada angkutan JM), bukan tarif yang terlupa diisi.
            if ($data['tarif'] === null && is_numeric($data['total']) && (float) $data['total'] === 0.0) {
                $data['tarif'] = 0;
            }
            $this->operandLama($lembar, $r, $offset, $data);
            $hasil[] = $this->baris($lembar, $r, $data, $this->validasi($data,
                ['kelompok', 'uraian', 'satuan', 'volume', 'tarif', 'total'],
                ['volume', 'dosis', 'tarif', 'rotasi', 'total']));
        }

        return $hasil;
    }

    private function operandLama(Worksheet $lembar, int $r, int $c, array &$data): void
    {
        foreach (['volume', 'satuan', 'dosis', 'tarif'] as $nama) {
            $data[$nama.'_excel'] = $data[$nama];
        }
        // S2-20: rumus kolom Total Biaya menyebut sendiri operand mana yang dipakai Excel.
        // Bila rumus itu terbaca, ia yang menentukan operand — bukan tebakan atas kolom
        // volume/dosis — sehingga CALC-01 menghasilkan angka yang sama dengan Excel.
        if ($this->operandDariTotal($lembar, $r, $c, $data)) {
            $this->alokasiTarif($lembar, $r, $c, $data);

            return;
        }
        $rumus = strtoupper(str_replace(['$', ' '], '', (string) $lembar->getCell([$c + 5, $r])->getValue()));
        $vol = Coordinate::stringFromColumnIndex($c + 3).$r;
        $dosis = Coordinate::stringFromColumnIndex($c + 4).$r;
        $basis = preg_quote($vol, '/');
        $faktor = preg_quote($dosis, '/').'|[0-9]+(?:\.[0-9]+)?';
        if (preg_match("/^=(?:({$faktor})\*{$basis}|{$basis}(?:\*({$faktor}))?)\/([0-9]+(?:\.[0-9]+)?)$/", $rumus, $m)) {
            // Konversi eksplisit: dosis yang sudah diwujudkan di kolom volume tidak dikalikan kembali.
            $pengali = $m[1] ?: $m[2];
            $data['dosis'] = $pengali === $dosis ? $data['dosis'] : ($pengali !== '' ? $pengali : 1);
            $data['konversi'] = $m[3];
        } elseif (is_numeric($data['kebutuhan'])
            && preg_match('/^='.Coordinate::stringFromColumnIndex($c + 5)."([0-9]{1,5})\*{$dosis}\/([0-9]+)$/", $rumus, $m)
            && (int) $m[1] > 0 && (int) $m[1] < $r) {
            // Baris bahan semprot: basis adalah jumlah tangki pada baris upah, bukan dosis per ha di kolom volume.
            $basisUpah = $this->nilai($lembar, $c + 5, (int) $m[1]);
            if (is_numeric($basisUpah)) {
                $data['satuan'] = 'Kep';
                $data['volume'] = $basisUpah;
                $data['konversi'] = $m[2];
            }
        } elseif (is_numeric($data['kebutuhan']) && is_string($data['satuan_kebutuhan'])
            && trim($data['satuan_kebutuhan']) !== ''
            && strtolower((string) $data['satuan']) !== strtolower((string) $data['satuan_kebutuhan'])) {
            // shortcut: bila basis kedua saja yang sepadan dengan tarif (contoh tandan panen), pakai kebutuhan tercatat; lengkapi aturan per kegiatan setelah master disepakati.
            $data['volume'] = $data['kebutuhan'];
            $data['satuan'] = $data['satuan_kebutuhan'];
            $data['dosis'] = 1;
        }

        $this->alokasiTarif($lembar, $r, $c, $data);
    }

    /**
     * Tarif yang sudah dialokasikan di Excel (`=2386000/200*162.87`) dipecah menjadi tarif penuh
     * × faktor alokasi, supaya hasil kalinya tetap sama tetapi asal angkanya terlihat.
     */
    private function alokasiTarif(Worksheet $lembar, int $r, int $c, array &$data): void
    {
        $tarif = str_replace(' ', '', (string) $lembar->getCell([$c + 7, $r])->getValue());
        if (is_numeric($data['tarif']) && preg_match('/^=([0-9]+(?:\.[0-9]+)?)\/([0-9]+(?:\.[0-9]+)?)\*\d+(?:\*\d+%)?$/', $tarif, $m)
            && $m[2] > 0 && $m[1] > 0 && $m[1] <= $m[2]) {
            $data['faktor_alokasi'] = round($m[1] / $m[2], 6);
            $data['tarif'] = round($data['tarif'] / ($m[1] / $m[2]), 6);
        }
    }

    /**
     * S2-20 — turunkan operand dari rumus kolom *Total Biaya* (kolom ke-10 lembar lama).
     *
     * Rumus itu adalah pernyataan Excel sendiri tentang biaya baris: yang disebutnya sebagai
     * faktor itulah operand yang berlaku. Kolom *Kebutuhan setahun* kerap menjadi basis yang
     * sepadan dengan tarif (24 HK, 3.319 sak, 0,9468 liter), sedangkan kolom *Volume* dan
     * *Dosis* hanya menjadi bahan hitungnya — memakai Volume membuat angka impor berbeda dari
     * Excel. Nilai sel dipakai apa adanya (termasuk hasil rumus antar baris), jadi rujukan di
     * dalam Kebutuhan tidak perlu ditafsirkan ulang.
     *
     * Hanya rumus berupa perkalian/pembagian sel baris ini dan angka tetap yang diterima;
     * `SUM`, penjumlahan, atau rujukan baris lain dikembalikan ke penafsiran lama.
     *
     * @return bool true bila operand berhasil diturunkan dari rumus Total Biaya.
     */
    private function operandDariTotal(Worksheet $lembar, int $r, int $c, array &$data): bool
    {
        $rumus = strtoupper(str_replace(['$', ' '], '', (string) $lembar->getCell([$c + 9, $r])->getValue()));
        if ($rumus === '' || $rumus[0] !== '=') {
            return false;
        }
        // Kolom ke-4..ke-9 lembar lama: volume, dosis, kebutuhan, satuan kebutuhan, tarif, rotasi.
        $kolom = [];
        foreach (['volume' => 3, 'dosis' => 4, 'kebutuhan' => 5, 'tarif' => 7, 'rotasi' => 8] as $nama => $geser) {
            $kolom[Coordinate::stringFromColumnIndex($c + $geser).$r] = $nama;
        }

        $faktor = [];
        $kali = 1.0;
        $bagi = 1.0;
        $pembagi = false;
        foreach (preg_split('/(?<=[\/*])|(?=[\/*])/', substr($rumus, 1)) as $bagian) {
            if ($bagian === '*' || $bagian === '/') {
                $pembagi = $bagian === '/';

                continue;
            }
            if ($bagian === '') {
                continue;
            }
            if (isset($kolom[$bagian])) {
                if ($pembagi || isset($faktor[$kolom[$bagian]])) {
                    return false;
                }
                $faktor[$kolom[$bagian]] = true;

                continue;
            }
            if (! preg_match('/^[0-9]+(?:\.[0-9]+)?$/', $bagian) || (float) $bagian === 0.0) {
                return false;
            }
            $pembagi ? $bagi *= (float) $bagian : $kali *= (float) $bagian;
        }

        // Tanpa tarif, rumus itu bukan perkalian biaya baris (mis. jumlah antar kolom).
        if (! isset($faktor['tarif']) || ! is_numeric($data['tarif'])) {
            return false;
        }

        $nilai = static fn (string $nama): float => is_numeric($data[$nama] ?? null) ? (float) $data[$nama] : 1.0;
        // Basis kuantitas: kolom Kebutuhan lebih dulu, lalu Volume, lalu Dosis — mengikuti kolom
        // mana yang betul-betul disebut rumus. Faktor kuantitas sisanya masuk ke dosis.
        $basis = null;
        foreach (['kebutuhan', 'volume', 'dosis'] as $nama) {
            if ($basis === null && isset($faktor[$nama]) && is_numeric($data[$nama] ?? null)) {
                $basis = $nama;
            }
        }
        $dosis = $kali;
        foreach (['kebutuhan', 'volume', 'dosis'] as $nama) {
            if ($nama !== $basis && isset($faktor[$nama])) {
                $dosis *= $nilai($nama);
            }
        }
        if ($basis === 'kebutuhan') {
            $satuan = is_string($data['satuan_kebutuhan']) ? trim($data['satuan_kebutuhan']) : '';
            if ($satuan !== '') {
                $data['satuan'] = $satuan;
            }
        }
        // Excel kadang menghitung biaya tanpa kuantitas sama sekali (mis. `=tarif*rotasi`).
        // Kuantitas Excel tetap tersimpan di `volume_excel` dan kolom Kebutuhan.
        $volume = $basis === null ? 1.0 : (float) $data[$basis];

        $data['volume'] = $volume;
        $data['dosis'] = $dosis;
        $data['konversi'] = $bagi;
        $data['rotasi'] = isset($faktor['rotasi']) ? $nilai('rotasi') : 1;

        return true;
    }

    private function produksiLama(Worksheet $lembar): array
    {
        $tahun = null;
        $luas = null;
        $bagian = '';
        $hasil = [];
        for ($r = 1; $r <= $lembar->getHighestDataRow(); $r++) {
            for ($c = 2; $c <= 3; $c++) {
                $teks = (string) $this->nilai($lembar, $c, $r);
                if (preg_match('/\b(RKAP|REALISASI|RELISASI|TARGET|RENCANA) PRODUKSI\b|^RELISASI S\/D/i', $teks)) {
                    $bagian = $teks;
                }
                if (preg_match('/^TAHUN\s+(20\d{2})\s+LUAS\s+([0-9.,]+)/i', $teks, $m)) {
                    $tahun = (int) $m[1];
                    $luas = str_replace(',', '.', $m[2]);
                }
                $bulan = $this->nomorBulan($teks);
                if ($tahun === null || $bulan === null) {
                    continue;
                }
                $data = ['jenis' => 'produksi', 'uraian' => "$teks $tahun", 'tahun' => $tahun, 'bulan' => $bulan, 'luas_ha' => $luas];
                foreach (['kg', 'tandan', 'target_kg_ha', 'bjr', 'sebaran_persen', 'hari_panen'] as $i => $nama) {
                    $data[$nama] = $this->nilai($lembar, $c + 1 + $i, $r);
                }
                $data['bagian_excel'] = $bagian;
                $data['rencana_excel'] = preg_match('/\b(RKAP|RENCANA|TARGET) PRODUKSI\b/i', $bagian) === 1;
                $data['keterangan'] = $this->nilai($lembar, $c + 7, $r);
                $data['hanya_pratinjau'] = preg_match('/\bDATA REALISASI PRODUKSI\b/i', $bagian) !== 1
                    || stripos((string) $data['keterangan'], 'estimasi') !== false;
                $hasil[] = $this->baris($lembar, $r, $data, $this->validasi($data, ['kg'], ['kg', 'tandan', 'target_kg_ha', 'bjr', 'sebaran_persen', 'hari_panen']));
                break;
            }
        }

        return $hasil;
    }

    private function arealLama(Worksheet $lembar): array
    {
        $hasil = [];
        $header = [];
        $fase = null;
        $blok = null;
        $tahun = null;
        $luasLain = false;
        for ($r = 5; $r <= $lembar->getHighestDataRow(); $r++) {
            if ($header === []) {
                for ($c = 2; $c <= 6; $c++) {
                    $nama = strtolower(preg_replace('/\s+/', ' ', (string) $this->nilai($lembar, $c, $r)));
                    if (in_array($nama, ['blok', 'tahun tanam', 'luas', 'jumlah pokok'], true)) {
                        $header[$nama] = $c;
                    }
                }

                continue;
            }
            if (! isset($header['blok'], $header['tahun tanam'], $header['luas'], $header['jumlah pokok'])) {
                break;
            }
            $kode = $this->nilai($lembar, $header['blok'], $r);
            $tt = $this->nilai($lembar, $header['tahun tanam'], $r);
            $luas = $this->nilai($lembar, $header['luas'], $r);
            $label = (string) $this->nilai($lembar, 2, $r);
            $ket = (string) $this->nilai($lembar, 8, $r);
            if ($header['blok'] === 4 && strcasecmp($label, 'Luas Lain Lain') === 0) {
                $luasLain = true;
            }
            if ($luasLain && is_numeric($luas) && $label !== '' && ! preg_match('/^(jumlah|total)\b/i', $label)) {
                $hasil[] = $this->baris($lembar, $r, [
                    'jenis' => 'areal', 'uraian' => $label, 'luas_ha' => $luas, 'hanya_pratinjau' => true,
                    'jenis_non_tanaman' => match (strtolower(explode(' ', $label)[0])) {
                        'kantor' => 'kantor', 'perumahan' => 'perumahan', 'bibitan' => 'bibitan', default => 'lain',
                    },
                ]);
            }
            if ($luasLain || preg_match('/^(jumlah|total)\b/i', (string) $kode)) {
                continue;
            }
            if ($kode !== null) {
                $blok = $kode;
            }
            $pokok = $this->nilai($lembar, $header['jumlah pokok'], $r);
            $faseBaris = $header['blok'] === 4 ? $label : $ket;
            if ($header['jumlah pokok'] === 5) {
                $pokok = $this->nilai($lembar, 13, $r);
                $faseBaris = $kode !== null && $pokok !== null ? 'TM' : '';
            }
            if (preg_match('/^TBM\s*([123])$/i', (string) $tt) && preg_match('/^Tahun Tanam\s+(20\d{2})$/i', $ket, $m)) {
                $faseBaris = (string) $tt;
                $tt = (int) $m[1];
            }
            if (is_numeric($tt) && $tt >= 1900 && $tt <= 2100) {
                $tahun = $tt;
            } elseif ($tt !== null) {
                continue;
            }
            if ($blok === null || $tahun === null || ! is_numeric($luas) || ! is_numeric($pokok)
                || ($header['blok'] !== 3 || $header['tahun tanam'] === 2) && $kode === null) {
                continue;
            }
            if ($faseBaris !== '') {
                $fase = $faseBaris;
            }
            $hasil[] = $this->baris($lembar, $r, [
                'jenis' => 'areal', 'uraian' => (string) $blok, 'blok_kode' => $blok, 'tahun_tanam' => $tahun, 'hanya_pratinjau' => true,
                'fase' => $fase, 'luas_ha' => $luas, 'pokok' => $pokok,
            ]);
        }

        return $hasil;
    }

    private function nomorBulan(string $teks): ?int
    {
        $kode = strtolower(substr($teks, 0, 3));
        $kode = match ($kode) {
            'peb' => 'feb', 'agt' => 'agu', 'nop' => 'nov', default => $kode,
        };
        $i = array_search($kode, self::BULAN, true);

        return $i === false ? null : $i + 1;
    }
}
