<?php

namespace App\Services;

use App\Domain\Hitung\Desimal;
use App\Domain\Hitung\GalatHitung;
use App\Domain\Hitung\KalenderKerja;
use App\Domain\Hitung\MesinAnggaran;
use App\Domain\Hitung\PosAnggaran;
use App\Integrasi\McpClient;
use Brick\Math\BigDecimal;
use Brick\Math\Exception\MathException;
use Brick\Math\RoundingMode;
use Illuminate\Support\Facades\DB;

// FR-IMP-03..06, SRS-28/29, CALC-01/02/05.
final class PengolahanImpor
{
    public function __construct(private McpClient $mcp) {}

    public function pratinjau(object $unit, array $baris, array $pemetaan = []): array
    {
        $unitKode = $unit->kebun_kode;
        $batasHarga = BigDecimal::of(100)->plus(Pengaturan::nilai('kewajaran_ambang_persen'));
        $lama = DB::table('harga_satuan')->where('tahun_anggaran_id', $unit->tahun_anggaran_id)
            ->where('ref_tidak_ditemukan', false)->get();
        $harga = $lama->where('kebun_kode', $unitKode)->keyBy('bahan_id');
        $satuan = $this->indeks(DB::table('satuan')->get());
        $bahan = DB::table('bahan')->get()->keyBy('id');
        $alias = $this->indeks($bahan);
        $kegiatan = DB::table('kegiatan')->where('aktif', true)->get()->groupBy('pusat_biaya_kode')
            ->map(fn ($group) => $this->indeks($group));
        $tpl = DB::table('templat_biaya_umum')->where('kode_templat', 'BU-2027')->get()->groupBy('kelompok_no');
        $pusat = DB::table('pusat_biaya')->where('rkap_unit_id', $unit->id)->pluck('id', 'kode');
        $sub = [];
        if (collect($baris)->contains(fn ($row) => in_array($row['data_mentah']['jenis'] ?? 'hitung', ['hitung', 'nominal_bulanan'], true))) {
            $referensi = $this->mcp->panggil('list_subcategories', ['include_inactive' => false]);
            if (! $referensi['sumber_basi']) {
                $sub = array_column(array_filter($referensi['data'], fn ($r) => $r['is_active']), null, 'id');
            }
        }
        $temuan = $tertinggi = $hasil = $histori = [];
        $temu = function ($i, string $kode, string $pesan, string $tingkat = 'galat') use (&$temuan): void {
            $temuan[] = ['index' => $i, 'kode' => $kode, 'pesan' => $pesan, 'tingkat' => $tingkat];
        };

        $rencana = $rkbBaru = [];
        $blok = DB::table('areal_statemen')->where('tahun_anggaran_id', $unit->tahun_anggaran_id)
            ->where('unit_ref', $unit->unit_ref ?? null)->get();
        $masterKegiatan = $kegiatan->flatten(1)->keyBy('kode');
        foreach ($baris as $i => $row) {
            $d = $row['data_mentah'];
            $jenis = $d['jenis'] ?? 'hitung';
            $excel = is_numeric($d['total'] ?? null) && BigDecimal::of(Desimal::aman($d['total']))->abs()->isLessThan('999999999999999999')
                ? self::angka($d['total'], 2) : null;
            $hasil[$i] = ['lembar' => $row['lembar'], 'baris_excel' => $row['baris_excel'], 'data_mentah' => $d,
                'hasil_pemetaan' => [], 'total_excel' => $excel, 'total_hitung' => null, 'selisih' => null];
            if (! in_array($jenis, ['hitung', 'nominal_bulanan'], true)) {
                $tahun = filter_var($d['tahun'] ?? null, FILTER_VALIDATE_INT);
                $bulan = filter_var($d['bulan'] ?? null, FILTER_VALIDATE_INT);
                $rencanaTahun = $jenis === 'produksi' && $tahun === (int) $unit->tahun
                    && (! isset($d['bagian_excel']) || ($d['rencana_excel'] ?? false));
                if ($jenis === 'areal' || (($d['hanya_pratinjau'] ?? false) && ! $rencanaTahun)) {
                    $acuan = $jenis === 'areal' ? $blok->firstWhere('blok_kode', $d['blok_kode'] ?? null) : null;
                    $hasil[$i]['hasil_pemetaan'] = ['jenis' => 'referensi', 'luas_ha_acuan' => $acuan?->luas_ha, 'pokok_acuan' => $acuan?->pokok];

                    continue;
                }
                if ($jenis === 'rkb' || $rencanaTahun) {
                    if ($unit->jenis !== 'kebun' || $bulan < 1 || $bulan > 12) {
                        $temu($i, 'ERR-IMP-02', 'Unit atau bulan untuk rencana tidak sah.');
                    } elseif ($jenis === 'rkb') {
                        $k = $masterKegiatan[$d['kegiatan_kode'] ?? ''] ?? null;
                        $bl = $blok->where('blok_kode', $d['blok_kode'] ?? '')->values();
                        $vol = $d['volume'] ?? null;
                        if (! $k || $bl->count() !== 1 || ! $this->desimalValid($vol)
                            || isset($rkbBaru[$k->id][$bl->first()->blok_ref][$bulan])) {
                            $temu($i, 'ERR-IMP-02', 'RKB ganda, kegiatan/blok tidak cocok, atau volume tidak sah.');
                        } else {
                            $ref = $bl->first()->blok_ref;
                            $rkbBaru[$k->id][$ref][$bulan] = self::angka($vol, 6);
                            $hasil[$i]['hasil_pemetaan'] = ['jenis' => 'rkb', 'kegiatan_id' => $k->id, 'blok_ref' => $ref,
                                'bulan' => $bulan, 'volume' => self::angka($vol, 6)];
                            $temu($i, 'FR-IMP-08', 'Konfirmasi penggantian RKB untuk kegiatan dan blok ini.', 'peringatan');
                        }
                    } elseif (isset($rencana[$bulan]) || ! $this->desimalValid($d['target_kg_ha'] ?? null)
                        || ! $this->desimalValid($d['bjr'] ?? null) || BigDecimal::of(Desimal::aman($d['bjr']))->isZero()
                        || ! $this->desimalValid($d['sebaran_persen'] ?? null) || BigDecimal::of(Desimal::aman($d['sebaran_persen']))->isGreaterThan(100)) {
                        $temu($i, 'ERR-IMP-02', 'Rencana produksi ganda atau target, BJR, sebaran tidak sah.');
                    } else {
                        $rencana[$bulan] = ['index' => $i, ...$d];
                    }

                    continue;
                }
                $kunci = ($d['tahun'] ?? '').':'.($d['bulan'] ?? '');
                if ($jenis === 'produksi' && $unit->jenis === 'kebun' && is_numeric($d['kg'] ?? null)
                    && in_array($bulan, range(1, 12), true)
                    && $tahun >= 1900 && (int) $d['tahun'] < $unit->tahun
                    && BigDecimal::of(Desimal::aman($d['kg']))->isGreaterThanOrEqualTo(0) && BigDecimal::of(Desimal::aman($d['kg']))->isLessThanOrEqualTo(99999999999999)
                    && ! isset($histori[$kunci])) {
                    $hasil[$i]['hasil_pemetaan'] = ['jenis' => 'produksi', 'tahun' => (int) $d['tahun'],
                        'bulan' => (int) $d['bulan'], 'kg' => self::angka($d['kg'], 0)];
                    $histori[$kunci] = true;
                } else {
                    $temu($i, 'ERR-IMP-01', 'Baris bukan histori produksi unik atau belum memiliki kontrak simpan.');
                }

                continue;
            }

            $kode = $d['pusat_biaya_kode'] ?? '';
            $uraian = trim((string) ($d['uraian'] ?? ''));
            $nomor = (int) ($d['kelompok_no'] ?? 1);
            $kelompok = trim((string) ($d['kelompok'] ?? '')) ?: (PenyusunanRkap::PUSAT[$kode] ?? '');
            $m = ['jenis' => $jenis, 'uraian' => $uraian, 'pusat_biaya_kode' => $kode,
                'kelompok_no' => max(1, $nomor), 'kelompok' => mb_substr($kelompok, 0, 255)];
            if (! $pusat->has($kode) || ($jenis === 'nominal_bulanan' && ! in_array($kode, ['GSK', 'BUM'], true))) {
                $temu($i, 'ERR-IMP-01', 'Pusat biaya tidak sesuai dengan unit tujuan.');

                continue;
            }
            if ($uraian === '' || mb_strlen($uraian) > 255) {
                $temu($i, 'ERR-IMP-02', 'Uraian wajib diisi, paling banyak 255 karakter.');

                continue;
            }

            $default = null;
            try {
                if ($jenis === 'nominal_bulanan') {
                    $grup = $tpl->get($nomor);
                    if (! $grup || $grup->first()->pusat_biaya_kode !== $kode) {
                        $temu($i, 'ERR-IMP-01', 'Kelompok biaya umum tidak dikenal.');

                        continue;
                    }
                    $item = $grup->first(fn ($t) => self::normal($t->item) === self::normal($d['item'] ?? $uraian)
                        && self::normal($t->jabatan ?? '') === self::normal($d['jabatan'] ?? ''));
                    if (! $item) {
                        $temu($i, 'ERR-IMP-21', 'Item baru pada kelompok biaya umum.', 'peringatan');
                    }
                    $m['kelompok'] = $grup->first()->kelompok_nama;
                    $m['templat_item_id'] = $item?->id;
                    $m['metode_fasing'] = 'langsung';
                    $m['bulan'] = MesinAnggaran::fasing(0, 'langsung', $d['nominal_bulan'] ?? []);
                    $default = $item?->subkategori_ref_default ?? $this->subkategoriUmum($sub, $nomor, $d);
                } else {
                    $nama = self::normal($uraian);
                    $bahanTeks = self::normal($d['bahan_kode'] ?? preg_replace('/^bahan\s*:\s*/iu', '', $uraian));
                    $k = $kegiatan[$kode][self::normal($d['kegiatan_kode'] ?? $nama)] ?? null;
                    $b = isset($pemetaan[$i]['bahan_id']) ? $bahan->get($pemetaan[$i]['bahan_id']) : ($alias[$bahanTeks] ?? null);
                    $wajibBahan = isset($d['bahan_kode']) || ($d['indikasi_bahan'] ?? false) || preg_match('/^bahan\s*:/iu', $uraian);
                    if (($wajibBahan || isset($pemetaan[$i]['bahan_id'])) && ! $b) {
                        $temu($i, 'ERR-IMP-10', 'Bahan tidak cocok ke master; pilih bahan.', 'peringatan');
                    }
                    $basis = $satuan[self::normal($d['satuan'] ?? '')]->kode ?? null;
                    $satuanHarga = $satuan[self::normal($d['satuan_kebutuhan'] ?? $d['satuan'] ?? '')]->kode ?? null;
                    // Satuan kebutuhan hanya dipakai untuk mencocokkan harga master bahan; pada
                    // baris upah kolom itu kerap berisi label seperti "Premi", dan nilai rupiahnya
                    // tidak bergantung padanya. Jadi wajib dikenal hanya bila barisnya berbahan.
                    if ($basis === null || ($b && $satuanHarga === null)) {
                        $temu($i, 'ERR-IMP-03', 'Satuan basis atau satuan kebutuhan tidak dikenal.');
                    } elseif ($b && $b->satuan_kode !== $satuanHarga) {
                        $temu($i, 'ERR-IMP-03', 'Satuan tarif Excel berbeda dari satuan harga master bahan.');
                    }
                    $m += ['satuan_kode' => $basis, 'bahan_id' => $b?->id, 'kegiatan_id' => $k?->id, 'sumber_volume' => 'manual',
                        'metode_fasing' => $d['metode_fasing'] ?? 'rata', 'bulan_tertentu' => $d['bulan_tertentu'] ?? []];
                    foreach (['volume', 'tarif', 'dosis', 'rotasi', 'konversi', 'faktor_alokasi'] as $field) {
                        $nilai = $d[$field] ?? (in_array($field, ['volume', 'tarif'], true) ? null : 1);
                        $nilai = Desimal::aman($nilai);
                        if (! is_numeric($nilai) || BigDecimal::of($nilai)->isNegative() || BigDecimal::of($nilai)->isGreaterThan('99999999999999')) {
                            $temu($i, 'ERR-IMP-02', 'Nilai '.$field.' wajib berupa angka sah.');

                            continue 2;
                        }
                        $m[$field] = self::angka($nilai, 6);
                    }
                    if (! in_array($m['metode_fasing'], ['rata', 'rkb', 'produksi', 'bulan_tertentu'], true)) {
                        $temu($i, 'ERR-IMP-02', 'Metode fasing tidak dikenal.');

                        continue;
                    }
                    $default = $b->subkategori_ref_default ?? $k->subkategori_ref_default ?? null;
                    if ($b && $b->satuan_kode === $satuanHarga && $basis !== null) {
                        $acuan = $lama->where('bahan_id', $b->id)->where('satuan_kode', $satuanHarga)
                            ->where('kebun_kode', '!=', $unitKode)->pluck('harga')->all();
                        $ambigu = ! isset($pemetaan[$i]['bahan_id']) && in_array($unit->unit_kode, ['BN', 'JM'], true)
                            && str_contains($bahanTeks, 'DOLOMIT') && BigDecimal::of($m['tarif'])->isEqualTo(147500);
                        if ($ambigu || ($acuan && BigDecimal::of($m['tarif'])->multipliedBy(100)->isGreaterThan(BigDecimal::of(max($acuan))->multipliedBy($batasHarga)))) {
                            $temu($i, 'ERR-IMP-11', 'Harga janggal; periksa identitas bahan dan satuan harga.', 'peringatan');
                        }
                        if ($ambigu) {
                            $temu($i, 'ERR-IMP-10', 'Dolomit Rp147.500 di Binanga/JM mungkin Rock Phosphate; pilih bahan yang benar.', 'peringatan');
                        } else {
                            $sebelum = $tertinggi[$b->id] ?? $harga[$b->id]->harga ?? 0;
                            $tertinggi[$b->id] = BigDecimal::of($m['tarif'])->isGreaterThan($sebelum) ? $m['tarif'] : self::angka($sebelum, 6);
                        }
                    }
                    $m['tarif_ditimpa'] = ! $b;
                    $m['alasan_tarif'] = $b ? null : 'Tarif tercatat pada sumber impor.';
                }
            } catch (GalatHitung|MathException $err) {
                $temu($i, 'ERR-IMP-23', 'Nilai bulanan tidak sah: '.$err->getMessage());

                continue;
            }
            $ref = $pemetaan[$i]['subkategori_ref'] ?? $d['subkategori_ref'] ?? $default;
            $m['subkategori_ref'] = $sub[$ref]['id'] ?? null;
            $m['subkategori_nama'] = $sub[$ref]['name'] ?? null;
            // Pemetaan sub-kategori PDO tidak memblokir impor (penyusun impor belum tentu mengenalnya).
            // Baris tanpa pemetaan tersimpan kosong, dilengkapi di menu Pemetaan Sub-kategori PDO, dan
            // ValidasiRkap menahan pengajuan selama masih ada yang kosong (SRS-33).
            $hasil[$i]['hasil_pemetaan'] = $m;
        }

        if ($rencana !== []) {
            ksort($rencana);
            $awal = reset($rencana);
            $sebaran = Desimal::semua(array_column($rencana, 'sebaran_persen'));
            $target = Desimal::semua(array_column($rencana, 'target_kg_ha'));
            $lamaExcel = isset($awal['bagian_excel']);
            $jumlah = BigDecimal::sum(...$sebaran);
            if (count($rencana) !== 12 || ($lamaExcel ? $jumlah->minus(100)->abs()->isGreaterThan('0.000001') :
                (! $jumlah->isEqualTo(100) || count(array_unique($target)) !== 1))) {
                $temu($awal['index'], 'ERR-IMP-02', 'Rencana produksi memerlukan 12 bulan lengkap, target tahunan dan sebaran 100%.');
            } else {
                // Excel lama berisi produktivitas bulanan, bukan target kg/ha setahun.
                $luas = (string) BigDecimal::sum(0, ...$blok->where('fase', 'TM')->pluck('luas_ha')->all());
                $libur = $this->mcp->panggilPanen('list_hari_libur', ['tahun' => (int) $unit->tahun]);
                $kalender = KalenderKerja::perBulan((int) $unit->tahun, $libur['data']);
                // CALC-06: kolom kg bulanan workbook dipakai apa adanya sebagai rencana awal yang
                // dapat diubah di layar. Hanya bila kolom itu tidak lengkap, kg dihitung ulang dari
                // target kg/ha dikali luas TM — kedua angka di workbook lama kerap tidak sejalan
                // (Binanga menulis tiga luas berbeda; Janji Matogu menulis jumlah yang tidak sama
                // dengan deret bulanannya).
                $kgExcel = array_map(fn (array $d): mixed => $d['kg'] ?? null, $rencana);
                $pakaiKg = $lamaExcel && ! in_array(false, array_map($this->desimalValid(...), $kgExcel), true);
                $kgSetahun = $pakaiKg ? (string) BigDecimal::sum(...Desimal::semua(array_values($kgExcel))) : '0';
                if ($pakaiKg && BigDecimal::of($kgSetahun)->isPositive()) {
                    $bobot = Desimal::semua(array_values($kgExcel));
                    $persen = array_map(fn ($n) => (string) BigDecimal::of($n)->dividedBy(100, 2),
                        MesinAnggaran::fasing(10000, 'produksi', $bobot));
                    // Alokasi memakai sebaran berketelitian penuh agar kg tiap bulan tetap sama
                    // dengan workbook; yang disimpan sebagai sebaran tetap dua desimal.
                    $halus = array_map(fn ($n) => (string) BigDecimal::of($n)->dividedBy(1000000, 6),
                        MesinAnggaran::fasing(100000000, 'produksi', $bobot));
                    $bulanProduksi = MesinAnggaran::produksi($kgSetahun, 1, 1, $halus, $kalender)['bulan'];
                    $target = MesinAnggaran::rasio($kgSetahun, BigDecimal::of($luas)->isZero() ? null : $luas, 6) ?? '0.000000';
                } else {
                    $target = self::angka($lamaExcel ? BigDecimal::sum(...$target) : $target[0], 6);
                    $persen = array_map(fn ($n) => (string) BigDecimal::of($n)->dividedBy(100, 2),
                        MesinAnggaran::fasing(10000, 'produksi', $sebaran));
                    $bulanProduksi = MesinAnggaran::produksi($target, $luas, 1, $persen, $kalender)['bulan'];
                }
                foreach ($bulanProduksi as $j => $b) {
                    $d = $rencana[$b['bulan']];
                    $hasil[$d['index']]['hasil_pemetaan'] = ['jenis' => 'produksi_rencana', ...$b, 'target_kg_ha' => $target,
                        'bjr' => self::angka($d['bjr'], 6), 'tandan' => MesinAnggaran::rasio($b['kg'], $d['bjr'], 6),
                        'sebaran_persen' => $persen[$j], 'luas_tm' => $luas];
                    $temu($d['index'], 'FR-IMP-08', 'Konfirmasi penggantian rencana produksi unit.', 'peringatan');
                }
            }
        }
        $rekap = $perKelompok = $seragam = [];
        $rkb = [];
        $lamaRkb = DB::table('rkb')->where('rkap_unit_id', $unit->id)->get();
        $rkbDiimpor = $rkbBaru;
        foreach ($lamaRkb as $r) {
            if (! isset($rkbDiimpor[$r->kegiatan_id][$r->blok_ref])) {
                $rkbBaru[$r->kegiatan_id][$r->blok_ref][$r->bulan] = $r->volume;

            }
        }
        foreach ($rkbBaru as $id => $grup) {
            foreach ($grup as $bulan) {
                foreach ($bulan as $b => $volume) {
                    $rkb[$id][$b] = (string) BigDecimal::of($rkb[$id][$b] ?? 0)->plus($volume);
                }
            }
        }
        $produksi = DB::table('produksi_rencana')->where('rkap_unit_id', $unit->id)->pluck('kg', 'bulan');
        foreach ($bulanProduksi ?? [] as $b) {
            $produksi[$b['bulan']] = $b['kg'];
        }
        foreach ($hasil as $i => &$row) {
            $m = &$row['hasil_pemetaan'];
            if (! isset($m['pusat_biaya_kode'])) {
                continue;
            }
            $nominal = $m['jenis'] === 'nominal_bulanan';
            try {
                $id = $m['bahan_id'] ?? null;
                if ($id && isset($tertinggi[$id]) && ! BigDecimal::of($m['tarif'])->isEqualTo($tertinggi[$id])) {
                    $temu($i, 'ERR-IMP-12', 'Tarif diseragamkan dari Rp'.$m['tarif'].' ke Rp'.$tertinggi[$id].'.', 'peringatan');
                    $seragam[] = ['bahan' => $bahan[$id]->nama, 'bahan_id' => $id, 'tarif_excel' => $m['tarif'],
                        'tarif_kebun' => $harga[$id]->harga ?? null, 'tarif_hitung' => $tertinggi[$id]];
                    $m['tarif'] = $tertinggi[$id];
                }
                $total = $nominal ? self::angka((string) BigDecimal::sum(...$m['bulan']), 2) : MesinAnggaran::hitung($m)['total'];
                if (! $nominal) {
                    $bobot = match ($m['metode_fasing']) {
                        'rkb' => array_map(fn ($b) => $rkb[$m['kegiatan_id']][$b] ?? 0, range(1, 12)),
                        'produksi' => array_map(fn ($b) => $produksi[$b] ?? 0, range(1, 12)),
                        default => $m['bulan_tertentu'],
                    };
                    $m['bulan'] = MesinAnggaran::fasing($total, $m['metode_fasing'], $bobot);
                }
            } catch (GalatHitung|MathException|\TypeError $err) {
                $temu($i, 'ERR-IMP-02', 'Rumus atau fasing tidak sah: '.$err->getMessage());

                continue;
            }
            $row['total_hitung'] = $total;
            if ($row['total_excel'] !== null) {
                $beda = BigDecimal::of($total)->minus($row['total_excel']);
                $row['selisih'] = (string) $beda;
                if (! $nominal && ! $beda->isZero()) {
                    $temu($i, 'ERR-IMP-13', 'Total hasil hitung ulang berbeda dari Excel.', 'peringatan');
                }
            }
            $kode = $m['pusat_biaya_kode'];
            $grup = $kode.':'.$m['kelompok_no'].':'.$m['kelompok'];
            $rekap[$kode] ??= ['kode' => $kode, 'nama' => PenyusunanRkap::PUSAT[$kode], 'jumlah_baris' => 0];
            $perKelompok[$grup] ??= ['kode' => $kode, 'nama' => $m['kelompok'], 'jumlah_baris' => 0];
            foreach (['total_excel', 'total_hitung', 'selisih'] as $field) {
                $rekap[$kode][$field] = (string) BigDecimal::of($rekap[$kode][$field] ?? 0)->plus($row[$field] ?? 0);
                $perKelompok[$grup][$field] = (string) BigDecimal::of($perKelompok[$grup][$field] ?? 0)->plus($row[$field] ?? 0);
            }
            $rekap[$kode]['jumlah_baris']++;
            $perKelompok[$grup]['jumlah_baris']++;
        }
        unset($row, $m);
        if ($hasil !== [] && ! collect($hasil)->contains(fn ($r) => ($r['hasil_pemetaan']['jenis'] ?? '') !== 'referensi')) {
            $temu(null, 'ERR-IMP-01', 'Berkas hanya berisi data referensi; tidak ada baris yang dapat disimpan.');
        }

        return ['baris' => $hasil, 'temuan' => $temuan, 'ringkasan' => [
            'pusat_biaya' => array_values($rekap), 'kelompok' => array_values($perKelompok),
            'penyeragaman_harga' => $seragam, 'harga_tertinggi' => $tertinggi,
        ]];
    }

    // API-44: replacement is scoped to previously imported rows, never the whole center.
    public function simpan(object $unit, array $baris, array $ringkasan, string $oleh, ?string $ip = null): void
    {
        $kelompok = $baru = $bulan = $histori = $rencana = $rkb = [];
        $pusat = DB::table('pusat_biaya')->where('rkap_unit_id', $unit->id)->pluck('id', 'kode');
        $kodeTerpakai = array_unique(array_filter(array_column(array_column($baris, 'hasil_pemetaan'), 'pusat_biaya_kode')));
        $lama = DB::table('baris_rincian as b')->join('kelompok_kegiatan as g', 'g.id', '=', 'b.kelompok_id')
            ->whereIn('g.pusat_biaya_id', $pusat->only($kodeTerpakai)->values())
            ->where('b.sumber', 'impor')->get(['b.id', 'b.impor_baris_id', 'b.total', 'b.kelompok_id']);
        $idsLama = $lama->pluck('id');
        if (DB::table('baris_rincian')->whereIn('induk_upah_id', $idsLama)->whereNotIn('id', $idsLama)->exists()) {
            throw new GalatHitung('ERR-IMP-00', 'Baris impor lama masih dirujuk baris lain. Lepas rujukan sebelum mengganti.');
        }
        DB::table('baris_rincian')->whereIn('id', $idsLama)->delete();
        foreach ($lama as $r) {
            AuditLog::append('baris_rincian', $r->id, 'ganti_impor', (array) $r, null, $oleh, $ip);
        }
        foreach ($baris as $row) {
            $m = $row['hasil_pemetaan'];
            if ($m['jenis'] === 'referensi') {
                continue;
            }
            $identitas = KonteksRkap::kolom($oleh);
            if (in_array($m['jenis'], ['rkb', 'produksi_rencana'], true)) {
                $jenis = $m['jenis'];
                unset($m['jenis']);
                $nilai = [...$identitas, ...$m, 'rkap_unit_id' => $unit->id];
                if ($jenis === 'rkb') {
                    $rkb[$m['kegiatan_id']][$m['blok_ref']][] = $nilai;
                } else {
                    $rencana[] = $nilai;
                }

                continue;
            }
            if ($m['jenis'] === 'produksi') {
                $histori[] = [...$identitas, 'unit_ref' => $unit->unit_ref, 'tahun' => $m['tahun'],
                    'bulan' => $m['bulan'], 'kg' => $m['kg'], 'sumber' => 'impor_excel'];

                continue;
            }
            $kode = $m['pusat_biaya_kode'];
            $pusatId = $pusat[$kode];
            $no = $m['kelompok_no'];
            $nama = $m['kelompok'];
            $isNominal = $m['jenis'] === 'nominal_bulanan';
            $kunci = $kode.':'.$no.':'.$nama;
            if (! isset($kelompok[$kunci])) {
                $templat = $isNominal ? 'BU-2027-'.$no : null;
                $data = DB::table('kelompok_kegiatan')->where('pusat_biaya_id', $pusatId)
                    ->where('templat_kelompok_kode', $templat)->where('no', $no)->where('nama', $nama)->value('id');
                if ($data === null) {
                    $kolom = KonteksRkap::kolom($oleh);
                    $data = $kolom['id'];
                    // SRS-09a: pos anggaran default; TM mengikuti master kegiatan baris pertama kelompok.
                    DB::table('kelompok_kegiatan')->insert([...$kolom, 'pusat_biaya_id' => $pusatId,
                        'no' => $no, 'nama' => $nama, 'urutan' => $no, 'templat_kelompok_kode' => $templat,
                        'pos_anggaran_kode' => PosAnggaran::bawaan($kode,
                            isset($m['kegiatan_id']) ? DB::table('kegiatan')->where('id', $m['kegiatan_id'])->value('pos_anggaran_default') : null,
                            $isNominal ? $no : null, $unit->jenis)]);
                }
                $kelompok[$kunci] = $data;
            }
            $rincian = array_intersect_key($m, array_flip(['jenis', 'uraian', 'kegiatan_id', 'bahan_id', 'satuan_kode',
                'volume', 'sumber_volume', 'dosis', 'konversi', 'rotasi', 'tarif', 'tarif_ditimpa', 'alasan_tarif',
                'faktor_alokasi', 'metode_fasing', 'subkategori_ref', 'subkategori_nama', 'templat_item_id']));
            if ($isNominal && ($m['templat_item_id'] ?? null)) {
                if (DB::table('baris_rincian')->where('kelompok_id', $kelompok[$kunci])->where('templat_item_id', $m['templat_item_id'])->exists()
                    || isset($itemSimpan[$m['templat_item_id']])) {
                    throw new GalatHitung('ERR-IMP-00', 'Item biaya umum ganda atau sudah diisi di layar.');
                }
                $itemSimpan[$m['templat_item_id']] = true;
            }
            $baru[] = [...$identitas, 'kelompok_id' => $kelompok[$kunci], 'impor_baris_id' => $row['id'],
                'sumber' => 'impor', 'total' => $row['total_hitung'], ...$rincian,
                'bulan_tertentu' => json_encode($m['bulan_tertentu'] ?? [], JSON_THROW_ON_ERROR)];
            foreach ($m['bulan'] as $i => $nilai) {
                $bulan[] = [...KonteksRkap::kolom($oleh), 'baris_id' => $identitas['id'], 'bulan' => $i + 1, 'nilai' => $nilai];
            }
        }

        // Bulk inserts must share column order and shape (mixed nominal and calculation uploads).
        $kolomInti = array_fill_keys(['kegiatan_id', 'bahan_id', 'satuan_kode', 'volume', 'dosis', 'konversi', 'rotasi',
            'tarif', 'alasan_tarif', 'faktor_alokasi', 'templat_item_id'], null);
        foreach (array_chunk($baru, 300) as $bagian) {
            DB::table('baris_rincian')->insert(array_map(fn ($r) => [...$kolomInti, 'sumber_volume' => 'manual', 'tarif_ditimpa' => false, ...$r], $bagian));
        }
        foreach ($baru as $r) {
            AuditLog::append('baris_rincian', $r['id'], 'buat_impor', null,
                array_intersect_key($r, array_flip(['impor_baris_id', 'total', 'kelompok_id'])), $oleh, $ip);
        }
        foreach (array_chunk($bulan, 1000) as $bagian) {
            DB::table('baris_bulan')->insert($bagian);
        }
        if ($rencana !== []) {
            DB::table('produksi_rencana')->where('rkap_unit_id', $unit->id)->delete();
            DB::table('produksi_rencana')->insert($rencana);
        }
        foreach ($rkb as $id => $grup) {
            foreach ($grup as $ref => $rows) {
                DB::table('rkb')->where('rkap_unit_id', $unit->id)->where('kegiatan_id', $id)->where('blok_ref', $ref)->delete();
                DB::table('rkb')->insert($rows);
            }
        }
        foreach (array_chunk($histori, 500) as $bagian) {
            DB::table('produksi_histori')->upsert($bagian, ['unit_ref', 'tahun', 'bulan'], ['kg', 'sumber', 'updated_at', 'updated_by']);
        }
        $this->simpanHarga($unit, $ringkasan['harga_tertinggi'] ?? [], $oleh, $ip);
        DB::table('rkap_unit')->where('id', $unit->id)->update(['status_siap' => 'draf', 'hasil_validasi' => null]);
    }

    private function simpanHarga(object $unit, array $harga, string $oleh, ?string $ip): void
    {
        if ($harga === []) {
            return;
        }
        $estates = $this->mcp->panggil('list_estates');
        $kebun = array_column($estates['data'], 'id', 'code')[$unit->kebun_kode] ?? null;
        if ($kebun === null || $estates['sumber_basi']) {
            throw new GalatHitung('ERR-IMP-00', 'Referensi kebun belum tersedia atau belum segar.');
        }
        $bahan = DB::table('bahan')->whereIn('id', array_keys($harga))->pluck('satuan_kode', 'id');
        foreach ($harga as $id => $nilai) {
            $kunci = ['tahun_anggaran_id' => $unit->tahun_anggaran_id, 'kebun_ref' => $kebun, 'bahan_id' => $id];
            $q = DB::table('harga_satuan')->where($kunci);
            $lama = $q->first();
            if ($lama && ! $lama->ref_tidak_ditemukan && BigDecimal::of($lama->harga)->isGreaterThanOrEqualTo($nilai)) {
                continue;
            }
            $baru = ['harga' => $nilai, 'satuan_kode' => $bahan[$id], 'sumber' => 'impor_termahal',
                'kebun_kode' => $unit->kebun_kode, 'ref_tidak_ditemukan' => false, 'updated_by' => $oleh, 'updated_at' => now()];
            if ($lama) {
                $q->update($baru);
            } else {
                $identitas = KonteksRkap::kolom($oleh);
                DB::table('harga_satuan')->insert([...$identitas, ...$kunci, ...$baru]);
            }
            AuditLog::append('harga_satuan', $lama->id ?? $identitas['id'], 'impor', $lama ? (array) $lama : null, $baru, $oleh, $ip);
            $this->seragamkanBaris($unit, $id, $nilai, $oleh, $ip);
        }
    }

    private function seragamkanBaris(object $unit, string $bahan, string $tarif, string $oleh, ?string $ip): void
    {
        $rincian = DB::table('baris_rincian as b')->join('kelompok_kegiatan as g', 'g.id', '=', 'b.kelompok_id')
            ->join('pusat_biaya as p', 'p.id', '=', 'g.pusat_biaya_id')->join('rkap_unit as u', 'u.id', '=', 'p.rkap_unit_id')
            ->join('rkap_versi as v', 'v.id', '=', 'u.rkap_versi_id')->where('v.tahun_anggaran_id', $unit->tahun_anggaran_id)
            ->whereIn('v.status', ['draf', 'dikembalikan'])->where('u.kebun_kode', $unit->kebun_kode)
            ->where('b.bahan_id', $bahan)->where('b.jenis', 'hitung')->where('b.tarif_ditimpa', false)->where('b.tarif', '!=', $tarif)
            ->get(['b.*', 'u.id as unit_anggaran']);
        foreach ($rincian as $r) {
            $total = MesinAnggaran::hitung([...((array) $r), 'tarif' => $tarif])['total'];
            $bobot = match ($r->metode_fasing) {
                'rkb' => DB::table('rkb')->where('rkap_unit_id', $r->unit_anggaran)->where('kegiatan_id', $r->kegiatan_id)
                    ->selectRaw('bulan, SUM(volume) as volume')->groupBy('bulan')->pluck('volume', 'bulan')->all(),
                'produksi' => DB::table('produksi_rencana')->where('rkap_unit_id', $r->unit_anggaran)->pluck('kg', 'bulan')->all(),
                default => [],
            };
            $bobot = match ($r->metode_fasing) {
                'rkb', 'produksi' => array_map(fn ($b) => $bobot[$b] ?? 0, range(1, 12)),
                'bulan_tertentu' => json_decode($r->bulan_tertentu ?? '[]', true, flags: JSON_THROW_ON_ERROR),
                default => [],
            };
            $bulan = MesinAnggaran::fasing($total, $r->metode_fasing, $bobot);
            DB::table('baris_rincian')->where('id', $r->id)->update(['total' => $total, 'tarif' => $tarif, 'updated_at' => now(), 'updated_by' => $oleh]);
            $rows = [];
            foreach ($bulan as $i => $nilai) {
                $rows[] = [...KonteksRkap::kolom($oleh), 'baris_id' => $r->id, 'bulan' => $i + 1, 'nilai' => $nilai];
            }
            DB::table('baris_bulan')->upsert($rows, ['baris_id', 'bulan'], ['nilai', 'updated_at', 'updated_by']);
            DB::table('rkap_unit')->where('id', $r->unit_anggaran)->update(['status_siap' => 'draf', 'hasil_validasi' => null]);
            AuditLog::append('baris_rincian', $r->id, 'seragamkan_harga', ['tarif' => $r->tarif, 'total' => $r->total],
                ['tarif' => $tarif, 'total' => $total], $oleh, $ip);
        }
    }

    // Lampiran A PRD: hanya pasangan yang disebut eksplisit; IS-14 tanpa padanan perlu pilihan penyusun.
    private function subkategoriUmum(array $sub, int $nomor, array $data): ?string
    {
        $jabatan = self::normal($data['jabatan'] ?? '');
        $item = self::normal($data['item'] ?? '');
        $kategori = $nomor === 1 && in_array($jabatan, ['ASISTEN', 'KTU', 'KRANI', 'HUMAS', 'CENTENG'], true)
            && ! str_contains($item, 'BPJS') ? 'KARYAWAN' : 'BIAYA UMUM';
        $nama = $kategori === 'KARYAWAN' ? $jabatan : match ($nomor) {
            1, 2 => str_contains($item, 'BPJS') || str_contains($item, 'PEROBATAN') ? 'BANTUAN' : null,
            3 => 'ANGKUTAN, PERJALANAN, DAN PENGINAPAN',
            4 => 'PEMELIHARAAN RUMAH',
            5 => 'PEMELIHARAAN KANTOR & BANGUNAAN',
            8 => 'BANTUAN',
            10 => 'KEAMANAN',
            13 => 'BIAYA TAMU',
            14 => 'RAPAT & KONSUMSI LAINNYA',
            15 => 'LAIN-LAIN',
            default => null,
        };
        foreach ($sub as $r) {
            if (self::normal($r['category']['name'] ?? '') === $kategori
                && str_replace('PEMLIHARAAN', 'PEMELIHARAAN', self::normal($r['name'])) === $nama) {
                return $r['id'];
            }
        }

        return null;
    }

    private static function normal(string $teks): string
    {
        return strtr(mb_strtoupper(trim(preg_replace('/\s+/u', ' ', $teks))), [
            'KETENAGAKERAJAAN' => 'KETENAGAKERJAAN', 'VOODING' => 'FOODING', 'PEMBELIN' => 'PEMBELIAN',
        ]);
    }

    private function indeks(iterable $rows): array
    {
        $hasil = [];
        foreach ($rows as $row) {
            foreach ([$row->kode, $row->nama, ...json_decode($row->sinonim ?? '[]', true)] as $nama) {
                $kunci = self::normal($nama);
                $hasil[$kunci] = ! array_key_exists($kunci, $hasil) || $hasil[$kunci]?->id === $row->id ? $row : null;
            }
        }

        return $hasil;
    }

    private function desimalValid(mixed $nilai): bool
    {
        $nilai = Desimal::aman($nilai);

        return is_numeric($nilai) && BigDecimal::of($nilai)->isGreaterThanOrEqualTo(0)
            && BigDecimal::of($nilai)->isLessThanOrEqualTo('99999999999999');
    }

    private static function angka($nilai, int $skala): string
    {
        return (string) BigDecimal::of(Desimal::aman($nilai))->toScale($skala, RoundingMode::HalfUp);
    }
}
