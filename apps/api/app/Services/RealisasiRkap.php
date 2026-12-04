<?php

namespace App\Services;

use App\Integrasi\GalatMcp;
use App\Integrasi\KontrakPanen;
use App\Integrasi\McpClient;
use App\Integrasi\Mekari;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

// ENT-30, SRS-20/30/31, MCP-04, JOB-06.
final class RealisasiRkap
{
    public function __construct(private McpClient $mcp) {}

    public function ambil(int $tahun, array $unit, int $bulan, array $sumber = ['pdo', 'panen', 'pmo', 'mekari']): array
    {
        $hasil = ['pdo' => [], 'panen' => [], 'pmo' => [], 'mekari' => [], 'mekari_pos' => [], 'meta' => [
            'sumber_basi' => [], 'sumber_tidak_tersedia' => [],
        ], 'rpl_sumber' => Pengaturan::nilai('rpl_sumber_realisasi')];
        $jam = self::waktu();
        $bulan = $tahun < $jam->year ? $bulan : ($tahun === $jam->year ? min($bulan, $jam->month) : 0);
        if ($unit === [] || $bulan < 1) {
            return $hasil;
        }

        $proyek = collect($unit)->where('jenis', 'proyek')->pluck('id')->filter()->values()->all();
        $pengendali = DB::table('proyek_tanam_ulang')->whereIn('rkap_unit_id', $proyek)->whereNotNull('unit_pdo_pengendali_ref')
            ->pluck('unit_pdo_pengendali_ref');
        $unitPdo = collect($unit)->reject(fn ($u) => $u->jenis === 'proyek')->pluck('unit_ref')->merge($hasil['rpl_sumber'] === 'pdo' ? $pengendali : [])
            ->filter(fn ($id) => is_string($id) && Str::isUuid($id))->unique()->values()->all();
        $unitKebun = collect($unit)->where('jenis', 'kebun')->filter(fn ($u) => ! empty($u->unit_ref))->unique('unit_ref')->values()->all();

        if (in_array('pdo', $sumber, true) && $unitPdo !== []) {
            $this->pdo($hasil, $unitPdo, $tahun, $bulan);
        }
        if (in_array('panen', $sumber, true) && $unitKebun !== []) {
            $this->panen($hasil, $unitKebun, $tahun, $bulan);
        }
        if (in_array('pmo', $sumber, true) && $proyek !== [] && $hasil['rpl_sumber'] === 'pmo') {
            foreach (DB::table('proyek_tanam_ulang')->whereIn('rkap_unit_id', $proyek)->get() as $p) {
                $this->pmo($hasil, $p, $tahun, $bulan);
            }
        }
        if (in_array('mekari', $sumber, true)) {
            $semua = collect($unit)->whereIn('jenis', ['kebun', 'ternak', 'ho'])
                ->pluck('unit_ref')->filter(fn ($id) => is_string($id) && Str::isUuid($id))->unique()->values()->all();
            $this->mekari($hasil, array_column($unitKebun, 'unit_ref'), $tahun, $bulan, $semua);
        }

        return $hasil;
    }

    // K-33: jangan melaporkan subtotal parsial sebagai pendapatan seluruh kebun.
    // K-36 / MCP-13: seluruh realisasi pendapatan (TBS, lain-lain, ternak) dan beban bunga dari Mekari.
    private function mekari(array &$hasil, array $unitTbs, int $tahun, int $bulan, array $unitLain = []): void
    {
        $tbs = DB::table('mekari_pemetaan')->whereIn('unit_ref', $unitTbs)
            ->where(['jenis' => 'pendapatan_tbs', 'aktif' => true])->get()->groupBy('unit_ref');
        $hasil['mekari_belum_dipetakan'] = array_values(array_diff($unitTbs, $tbs->keys()->all()));
        $this->mekariJenis($hasil, 'pendapatan_tbs', $tbs, $tahun, $bulan, 'mekari');
        if ($unitLain !== []) {
            foreach (['pendapatan_lain', 'pendapatan_ternak', 'beban_bunga'] as $jenis) {
                $peta = DB::table('mekari_pemetaan')->whereIn('unit_ref', $unitLain)
                    ->where(['jenis' => $jenis, 'aktif' => true])->get()->groupBy('unit_ref');
                $this->mekariJenis($hasil, $jenis, $peta, $tahun, $bulan, 'mekari_pos');
            }
        }
    }

    private function mekariJenis(array &$hasil, string $jenis, Collection $peta, int $tahun, int $bulan, string $tujuan): void
    {
        foreach (range(1, $bulan) as $m) {
            foreach ($peta as $unit => $accounts) {
                $key = ['unit_ref' => $unit, 'tahun' => $tahun, 'bulan' => $m, 'jenis' => Mekari::SNAPSHOT[$jenis], 'subkategori_ref' => null];
                $snap = DB::table('realisasi_snapshot')->where($key);
                $nilai = null;
                if (! (clone $snap)->where('final', true)->exists()) {
                    try {
                        $cents = 0;
                        foreach ($accounts->chunk(100) as $part) {
                            $paket = $this->mcp->mutasiMekari($part->pluck('akun_id')->all(), $tahun, $m);
                            if ($paket['sumber_basi']) {
                                $hasil['meta']['sumber_basi'][] = $paket['sumber_basi'];
                                throw new GalatMcp(503);
                            }
                            $codes = $part->pluck('akun_kode')->all();
                            if (array_diff(array_keys($paket['data']), $codes) || array_diff($codes, array_keys($paket['data']))) {
                                throw new GalatMcp(502);
                            }
                            $cents += array_sum($paket['data']);
                        }
                        // MCP-13: akun pendapatan = kredit − debit; akun beban (B3) dibalik agar bernilai positif.
                        $nilai = (int) round(($jenis === 'beban_bunga' ? -$cents : $cents) / 100);
                        DB::transaction(function () use ($tahun, $m, $snap, $key, $nilai): void {
                            if ($this->periode($tahun, $m)->ditutup_pada !== null) {
                                return;
                            }
                            $data = ['nilai' => $nilai, 'diambil_pada' => now(),
                                'sumber_tool' => 'mekari-jurnal.'.Mekari::MUTASI];
                            if ($snap->exists()) {
                                $snap->where('final', false)->update([...$data, 'updated_at' => now()]);
                            } else {
                                $snap->insert([...KonteksRkap::kolom(), ...$key, ...$data]);
                            }
                        });
                    } catch (GalatMcp) {
                        $hasil['meta']['sumber_tidak_tersedia'][] = 'mekari-jurnal';
                        if ($old = (clone $snap)->first()) {
                            $hasil['meta']['sumber_basi'][] = ['server' => 'mekari-jurnal', 'terakhir_sukses_pada' => Carbon::parse($old->diambil_pada)->toISOString()];
                        }
                    }
                }
                $v = $snap->value('nilai');
                $baris = ['unit_ref' => $unit, 'bulan' => $m, 'nilai' => $v === null ? null : (int) $v];
                $hasil[$tujuan][] = $tujuan === 'mekari' ? $baris
                    : [...$baris, 'jenis' => $jenis, 'pos_anggaran_kode' => Mekari::POS[$jenis]];
            }
        }
    }

    // KD-02: nama proyek berjalan, bukan pmo_proyek_sumber_ref (templat proyek tahun lain).
    private function pmo(array &$hasil, object $proyek, int $tahun, int $bulan): void
    {
        $unit = $proyek->rkap_unit_id;
        $tool = 'get_realisasi_biaya_bulanan';
        $gagal = false;
        try {
            $bulanan = $this->mcp->biayaPmo($tool, $proyek->nama, $tahun);
            $pembanding = $this->mcp->biayaPmo('budget_vs_realization', $proyek->nama, $tahun);
            $basi = $bulanan['sumber_basi'] ?? $pembanding['sumber_basi'];
            if ($basi) {
                $hasil['meta']['sumber_basi'][] = $basi;
            } elseif ($bulanan['data']['proyek'] !== $proyek->nama || $pembanding['data']['proyek'] !== $proyek->nama
                || $bulanan['data']['total'] != $pembanding['data']['total_biaya_realisasi']) {
                throw new GalatMcp(502);
            } else {
                $nilai = array_column($bulanan['data']['bulan'], 'realisasi', 'bulan');
                $waktu = Carbon::parse($bulanan['diambil_pada']);
                DB::transaction(function () use ($tahun, $bulan, $unit, $nilai, $waktu, $tool): void {
                    foreach (range(1, $bulan) as $m) {
                        if ($this->periode($tahun, $m)->ditutup_pada !== null) {
                            continue;
                        }
                        $key = ['unit_ref' => $unit, 'tahun' => $tahun, 'bulan' => $m,
                            'jenis' => 'biaya_pmo', 'subkategori_ref' => null];
                        $q = DB::table('realisasi_snapshot')->where($key);
                        $old = $q->first();
                        if ($old && ($old->final || Carbon::parse($old->diambil_pada)->gt($waktu))) {
                            continue;
                        }
                        $data = ['nilai' => (int) round($nilai[$m] ?? 0), 'diambil_pada' => $waktu,
                            'sumber_tool' => McpClient::SERVER_PMO.'.'.$tool];
                        if ($old) {
                            $q->update([...$data, 'updated_at' => now()]);
                        } else {
                            $q->insert([...KonteksRkap::kolom(), ...$key, ...$data]);
                        }
                    }
                });
            }
        } catch (GalatMcp) {
            $gagal = true;
            $hasil['meta']['sumber_tidak_tersedia'][] = McpClient::SERVER_PMO;
        }
        $rows = $this->snapshot($tahun, $bulan, 'biaya_pmo', [$unit]);
        if ($gagal && $rows->isNotEmpty()) {
            $hasil['meta']['sumber_basi'][] = ['server' => McpClient::SERVER_PMO,
                'terakhir_sukses_pada' => Carbon::parse($rows->max('diambil_pada'))->toISOString()];
        }
        foreach ($rows as $r) {
            $hasil['pmo'][] = ['rkap_unit_id' => $unit, 'bulan' => (int) $r->bulan, 'nilai' => (int) $r->nilai];
        }
    }

    private function pdo(array &$hasil, array $units, int $tahun, int $bulan): void
    {
        foreach (array_chunk($units, 100) as $unit) {
            $segar = false;
            $res = [];
            try {
                $paket = $this->mcp->panggil('budget_usage', ['year' => $tahun, 'units' => $unit, 'month_from' => 1, 'month_to' => $bulan]);
                $res = $paket['data'];
                $segar = ! $paket['sumber_basi'];
                if ($segar) {
                    $this->catatPdo($tahun, $bulan, $unit, $res, Carbon::parse($paket['diambil_pada']));
                } else {
                    $hasil['meta']['sumber_basi'][] = $paket['sumber_basi'];
                }
            } catch (GalatMcp) {
                $hasil['meta']['sumber_tidak_tersedia'][] = McpClient::SERVER;
            }
            $snapshot = $this->snapshot($tahun, $bulan, 'biaya_pdo', $unit);
            $tutup = DB::table('realisasi_periode')->where('tahun', $tahun)->whereNotNull('ditutup_pada')->pluck('bulan')->flip();
            $baris = [];
            foreach ($res as $row) {
                $i = $row['unit_id'].'/'.$row['subcategory_id'].'/'.$row['month'];
                $baris[$i] = ['unit_ref' => $row['unit_id'], 'unit_kode' => $row['unit_code'],
                    'subkategori_ref' => $row['subcategory_id'], 'bulan' => $row['month'],
                    'pengajuan' => $row['diajukan'],
                    // MCP-04 (PDO-MCP-03): `ditransfer` tidak disnapshot — selalu dari PDO (X-01).
                    'ditransfer' => $row['ditransfer'] ?? null,
                    'realisasi' => $tutup->has($row['month']) ? null : $row['realisasi']];
            }
            foreach ($snapshot as $row) {
                $i = $row->unit_ref.'/'.$row->subkategori_ref.'/'.$row->bulan;
                if (! $segar || $row->final) {
                    $baris[$i] ??= ['unit_ref' => $row->unit_ref, 'subkategori_ref' => $row->subkategori_ref,
                        'bulan' => $row->bulan, 'pengajuan' => null, 'ditransfer' => null];
                    $baris[$i]['realisasi'] = (int) $row->nilai;
                }
            }
            if (! $segar && $snapshot->isNotEmpty() && $res === []) {
                $hasil['meta']['sumber_basi'][] = ['server' => McpClient::SERVER,
                    'terakhir_sukses_pada' => Carbon::parse($snapshot->max('diambil_pada'))->toISOString()];
            }
            array_push($hasil['pdo'], ...array_values($baris));
        }
    }

    // MCP-08/09, ENT-30: referensi PDO disimpan di RKAP; Panen mengenal kode unit.
    private function panen(array &$hasil, array $units, int $tahun, int $bulan): void
    {
        foreach ($units as $u) {
            $kode = $u->unit_kode;
            if (! isset(KontrakPanen::UNIT[$kode])) {
                $hasil['meta']['sumber_tidak_tersedia'][] = McpClient::SERVER_PANEN;

                continue;
            }
            $baris = [];
            $terbaca = [];
            $ambil = function (string $tool, array $args) use (&$hasil): array {
                $paket = $this->mcp->panggilPanen($tool, $args);
                if ($paket['sumber_basi']) {
                    $hasil['meta']['sumber_basi'][] = $paket['sumber_basi'];
                }

                return $paket;
            };
            // K-37 (PNN-T-04): kg_kirim dan potongan_kg dari SP PKS — `null` sampai X-02 rilis.
            $buat = fn (int $m): array => ['unit_ref' => $u->unit_ref, 'bulan' => $m, 'kg' => null,
                'tandan' => null, 'bjr' => null, 'hari_panen' => null, 'pendapatan_sp' => null, 'harga_tbs' => null,
                'kg_kirim' => null, 'potongan_kg' => null];
            $simpan = function (int $m, array $nilai, array $paket, string $tool) use ($u, $tahun, &$baris, &$terbaca): void {
                $baris[$m] = $nilai;
                if ($paket['sumber_basi']) {
                    return;
                }
                $terbaca[$m] = true;
                DB::transaction(function () use ($u, $tahun, $m, $nilai, $paket, $tool, &$baris): void {
                    $periode = $this->periode($tahun, $m);
                    foreach (['produksi_kg' => 'kg', 'pendapatan_sp' => 'pendapatan_sp'] as $jenis => $k) {
                        $kunci = ['tahun' => $tahun, 'bulan' => $m, 'unit_ref' => $u->unit_ref, 'jenis' => $jenis, 'subkategori_ref' => null];
                        $q = DB::table('realisasi_snapshot')->where($kunci);
                        $lama = $q->first();
                        $waktu = Carbon::parse($paket['diambil_pada']);
                        if ($periode->ditutup_pada !== null || ($lama && Carbon::parse($lama->diambil_pada)->gt($waktu))) {
                            $baris[$m][$k] = $lama ? (int) $lama->nilai : null;
                        } elseif ($nilai[$k] === null) {
                            $q->delete();
                        } else {
                            $kolom = ['nilai' => $nilai[$k], 'sumber_tool' => 'barumun-panen.'.$tool, 'diambil_pada' => $waktu];
                            if ($lama) {
                                $q->update([...$kolom, 'updated_at' => now()]);
                            } else {
                                DB::table('realisasi_snapshot')->insert([...KonteksRkap::kolom(), ...$kunci, ...$kolom]);
                            }
                        }
                    }
                });
            };
            try {
                $tool = 'get_realisasi_bulanan';
                $paket = $ambil($tool, ['unit' => $kode, 'tahun' => $tahun]);
                $perBulan = array_column($paket['data'], null, 'bulan');
                foreach (range(1, $bulan) as $m) {
                    $r = $perBulan[$m] ?? [];
                    $simpan($m, array_replace($buat($m), ['kg' => $r['kg_netto'] ?? null, 'tandan' => $r['janjang'] ?? null,
                        'bjr' => $r['bjr'] ?? null, 'hari_panen' => $r['hari_panen'] ?? null, 'pendapatan_sp' => $r['pendapatan_sp'] ?? null,
                        'harga_tbs' => $r['harga_rata_kg'] ?? null,
                        'kg_kirim' => $r['kg_kirim'] ?? null, 'potongan_kg' => $r['potongan_kg'] ?? null]), $paket, $tool);
                }
            } catch (GalatMcp $e) {
                if ($e->toolTidakAda) {
                    foreach (range(1, $bulan) as $m) {
                        $awal = Carbon::create($tahun, $m, 1);
                        try {
                            $tool = 'get_production_summary';
                            $paket = $ambil($tool, ['kebun' => $kode, 'start_date' => $awal->toDateString(), 'end_date' => $awal->endOfMonth()->toDateString()]);
                            $r = $paket['data'][0] ?? [];
                            $simpan($m, array_replace($buat($m), ['kg' => isset($r['total_ton']) ? (int) round($r['total_ton'] * 1000) : null,
                                'tandan' => $r['total_janjang'] ?? null, 'bjr' => $r['avg_kg_per_tandan'] ?? null, 'hari_panen' => $r['hari_panen'] ?? null,
                                'pendapatan_sp' => $r['pendapatan_tbs_rp'] ?? null]), $paket, $tool);
                        } catch (GalatMcp) {
                            $hasil['meta']['sumber_tidak_tersedia'][] = McpClient::SERVER_PANEN;
                            break;
                        }
                    }
                } else {
                    $hasil['meta']['sumber_tidak_tersedia'][] = McpClient::SERVER_PANEN;
                }
            }
            try {
                $akhir = Carbon::create($tahun, $bulan, 1)->endOfMonth()->toDateString();
                foreach ($ambil('get_harga_tbs_trend', ['kebun' => $kode, 'start_date' => $tahun.'-01-01', 'end_date' => $akhir, 'granularity' => 'month'])['data'] as $r) {
                    $m = (int) substr($r['periode'], 5, 2);
                    $baris[$m] ??= $buat($m);
                    $baris[$m]['harga_tbs'] = $r['harga_rata2_kg'];
                }
            } catch (GalatMcp) {
                $hasil['meta']['sumber_tidak_tersedia'][] = McpClient::SERVER_PANEN;
            }
            foreach (['produksi_kg' => 'kg', 'pendapatan_sp' => 'pendapatan_sp'] as $jenis => $k) {
                foreach ($this->snapshot($tahun, $bulan, $jenis, [$u->unit_ref]) as $snap) {
                    if (! isset($terbaca[$snap->bulan])) {
                        $baris[$snap->bulan] ??= $buat($snap->bulan);
                        $baris[$snap->bulan][$k] = (int) $snap->nilai;
                        if (! $snap->final) {
                            $hasil['meta']['sumber_basi'][] = ['server' => McpClient::SERVER_PANEN, 'terakhir_sukses_pada' => Carbon::parse($snap->diambil_pada)->toISOString()];
                        }
                    }
                }
            }
            ksort($baris);
            array_push($hasil['panen'], ...array_values($baris));
        }
    }

    private function snapshot(int $tahun, int $bulan, string $jenis, array $unit): Collection
    {
        return DB::table('realisasi_snapshot')->where('tahun', $tahun)->where('bulan', '<=', $bulan)
            ->where('jenis', $jenis)->whereIn('unit_ref', $unit)->get();
    }

    private function catatPdo(int $tahun, int $bulan, array $unit, array $rows, Carbon $waktu): void
    {
        $perBulan = collect($rows)->whereNotNull('realisasi')->groupBy('month');
        DB::transaction(function () use ($tahun, $bulan, $unit, $perBulan, $waktu): void {
            foreach (range(1, $bulan) as $m) {
                $periode = $this->periode($tahun, $m);
                if ($periode->ditutup_pada !== null) {
                    continue;
                }
                $db = DB::table('realisasi_snapshot')->where('tahun', $tahun)->where('bulan', $m)
                    ->where('jenis', 'biaya_pdo')->whereIn('unit_ref', $unit)->where('final', false);
                // Respons cache lama tidak boleh menimpa snapshot yang lebih baru dari request paralel.
                if ((clone $db)->where('diambil_pada', '>', $waktu)->exists()) {
                    continue;
                }
                $rows = $perBulan->get($m, collect())->map(fn ($r) => [
                    ...KonteksRkap::kolom(), 'tahun' => $tahun, 'bulan' => $m, 'unit_ref' => $r['unit_id'],
                    'jenis' => 'biaya_pdo', 'subkategori_ref' => $r['subcategory_id'], 'nilai' => $r['realisasi'],
                    'sumber_tool' => 'barumun-pdo.budget_usage', 'diambil_pada' => $waktu,
                ])->all();
                $kunci = array_map(fn ($r) => $r['unit_ref'].'/'.$r['subkategori_ref'], $rows);
                foreach ($db->get(['id', 'unit_ref', 'subkategori_ref']) as $lama) {
                    if (! in_array($lama->unit_ref.'/'.$lama->subkategori_ref, $kunci, true)) {
                        DB::table('realisasi_snapshot')->where('id', $lama->id)->delete();
                    }
                }
                foreach (array_chunk($rows, 500) as $potong) {
                    DB::table('realisasi_snapshot')->upsert($potong,
                        ['unit_ref', 'tahun', 'bulan', 'jenis', 'subkategori_ref'], ['nilai', 'diambil_pada', 'updated_at']);
                }
            }
        });
    }

    public function segarkan(): void
    {
        $jam = self::waktu();
        $lalu = $jam->copy()->startOfMonth()->subMonth();
        $pasang = [[$jam->year, $jam->month]];
        if ($lalu->year !== $jam->year || $jam->day <= 10) {
            $pasang[] = [$lalu->year, $lalu->month];
        }
        foreach ($pasang as [$tahun, $bulan]) {
            $versi = PublikasiRkap::berlaku($tahun);
            if ($versi !== null) {
                $unit = DB::table('rkap_unit')->where('rkap_versi_id', $versi->id)->get()->all();
                $this->ambil($tahun, $unit, $bulan, ['pdo', 'panen', 'pmo', 'mekari']);
            }
        }
        if ($jam->day >= 10) {
            $this->tutup($lalu->year, $lalu->month);
        }
    }

    public function tutup(int $tahun, int $bulan, ?string $oleh = null, ?string $ip = null): void
    {
        DB::transaction(function () use ($tahun, $bulan, $oleh, $ip): void {
            $periode = $this->periode($tahun, $bulan);
            if ($oleh !== null) {
                abort_unless($periode->dibuka_manual && $periode->ditutup_pada === null, 409);
                AuditLog::append('realisasi_periode', $periode->id, 'tutup', ['final' => false],
                    ['tahun' => $tahun, 'bulan' => $bulan, 'final' => true], $oleh, $ip);
            } elseif ($periode->ditutup_pada !== null || $periode->dibuka_manual) {
                return;
            }
            DB::table('realisasi_periode')->where('id', $periode->id)->update(['ditutup_pada' => now(), 'dibuka_manual' => false, 'updated_at' => now(), 'updated_by' => $oleh]);
            DB::table('realisasi_snapshot')->where('tahun', $tahun)->where('bulan', $bulan)->update(['final' => true, 'updated_at' => now()]);
        });
    }

    public function bukaUlang(int $tahun, int $bulan, string $alasan, string $oleh, ?string $ip): array
    {
        return DB::transaction(function () use ($tahun, $bulan, $alasan, $oleh, $ip): array {
            $periode = $this->periode($tahun, $bulan);
            abort_unless($periode->ditutup_pada !== null, 409);
            $perubahan = ['ditutup_pada' => null, 'dibuka_manual' => true, 'dibuka_ulang_pada' => now(), 'updated_at' => now(), 'updated_by' => $oleh];
            DB::table('realisasi_periode')->where('id', $periode->id)->update($perubahan);
            DB::table('realisasi_snapshot')->where('tahun', $tahun)->where('bulan', $bulan)
                ->update(['final' => false, 'updated_by' => $oleh, 'updated_at' => now()]);
            $hasil = ['tahun' => $tahun, 'bulan' => $bulan, 'final' => false];
            AuditLog::append('realisasi_periode', $periode->id, 'buka_ulang', ['final' => true],
                [...$hasil, 'alasan' => $alasan], $oleh, $ip);

            return $hasil;
        });
    }

    private function periode(int $tahun, int $bulan): object
    {
        $kunci = ['tahun' => $tahun, 'bulan' => $bulan];
        DB::table('realisasi_periode')->insertOrIgnore([...KonteksRkap::kolom(), ...$kunci]);

        return DB::table('realisasi_periode')->where($kunci)->lockForUpdate()->first();
    }

    private static function waktu(): Carbon
    {
        return now(config('realisasi.zona_waktu'));
    }
}
