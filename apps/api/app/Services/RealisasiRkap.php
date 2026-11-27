<?php

namespace App\Services;

use App\Integrasi\GalatMcp;
use App\Integrasi\McpClient;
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
        $hasil = ['pdo' => [], 'panen' => [], 'pmo' => [], 'mekari' => [], 'meta' => [
            'sumber_basi' => [], 'sumber_tidak_tersedia' => [],
        ], 'rpl_sumber' => config('realisasi.rpl_sumber') === 'pdo' ? 'pdo' : 'pmo'];
        $jam = self::waktu();
        $bulan = $tahun < $jam->year ? $bulan : ($tahun === $jam->year ? min($bulan, $jam->month) : 0);
        if ($unit === [] || $bulan < 1) {
            return $hasil;
        }

        $proyek = collect($unit)->where('jenis', 'proyek')->pluck('id')->filter()->values()->all();
        $pengendali = DB::table('proyek_tanam_ulang')->whereIn('rkap_unit_id', $proyek)->whereNotNull('unit_pdo_pengendali_ref')
            ->pluck('unit_pdo_pengendali_ref');
        $unitPdo = collect($unit)->reject(fn ($u) => $u->jenis === 'proyek')->pluck('unit_ref')->merge($pengendali)
            ->filter(fn ($id) => is_string($id) && Str::isUuid($id))->unique()->values()->all();
        $unitKebun = collect($unit)->where('jenis', 'kebun')->pluck('unit_ref')->filter()->unique()->values()->all();

        if (in_array('pdo', $sumber, true) && $unitPdo !== []) {
            $this->pdo($hasil, $unitPdo, $tahun, $bulan);
        }
        if (in_array('panen', $sumber, true) && $unitKebun !== []) {
            $this->panen($hasil, $unitKebun, $tahun, $bulan);
        }
        if (in_array('pmo', $sumber, true) && $proyek !== [] && $hasil['rpl_sumber'] === 'pmo') {
            $hasil['meta']['sumber_tidak_tersedia'][] = McpClient::SERVER_PMO;
        }
        if (in_array('mekari', $sumber, true)) {
            // IS-11/12: tanpa pemetaan tag/akun, nilai tidak dapat diatribusikan ke unit.
            $hasil['meta']['sumber_tidak_tersedia'][] = 'mekari-jurnal';
        }

        return $hasil;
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
                    'pengajuan' => $row['diajukan'], 'realisasi' => $tutup->has($row['month']) ? null : $row['realisasi']];
            }
            foreach ($snapshot as $row) {
                $i = $row->unit_ref.'/'.$row->subkategori_ref.'/'.$row->bulan;
                if (! $segar || $row->final) {
                    $baris[$i] ??= ['unit_ref' => $row->unit_ref, 'subkategori_ref' => $row->subkategori_ref, 'bulan' => $row->bulan, 'pengajuan' => null];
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

    private function panen(array &$hasil, array $units, int $tahun, int $bulan): void
    {
        // shortcut: skema tool Panen belum diverifikasi; snapshot yang tersedia boleh dibaca, tanpa angka demo.
        $hasil['meta']['sumber_tidak_tersedia'][] = McpClient::SERVER_PANEN;
        $baris = [];
        foreach (['produksi_kg' => 'kg', 'pendapatan_sp' => 'pendapatan_sp'] as $jenis => $nama) {
            foreach ($this->snapshot($tahun, $bulan, $jenis, $units) as $r) {
                $kunci = $r->unit_ref.'/'.$r->bulan;
                $baris[$kunci] ??= ['unit_ref' => $r->unit_ref, 'bulan' => $r->bulan, 'kg' => null, 'tandan' => null,
                    'bjr' => null, 'hari_panen' => null, 'pendapatan_sp' => null, 'harga_tbs' => null];
                $baris[$kunci][$nama] = (int) $r->nilai;
            }
        }
        $hasil['panen'] = array_values($baris);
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
                $this->ambil($tahun, $unit, $bulan, ['pdo']);
            }
        }
        if ($jam->day >= 10) {
            $this->tutup($lalu->year, $lalu->month);
        }
    }

    public function tutup(int $tahun, int $bulan): void
    {
        DB::transaction(function () use ($tahun, $bulan): void {
            $periode = $this->periode($tahun, $bulan);
            if ($periode->ditutup_pada !== null || $periode->dibuka_ulang_pada !== null) {
                return;
            }
            DB::table('realisasi_periode')->where('id', $periode->id)->update(['ditutup_pada' => now(), 'updated_at' => now()]);
            DB::table('realisasi_snapshot')->where('tahun', $tahun)->where('bulan', $bulan)->update(['final' => true, 'updated_at' => now()]);
        });
    }

    public function bukaUlang(int $tahun, int $bulan, string $alasan, string $oleh, ?string $ip): array
    {
        return DB::transaction(function () use ($tahun, $bulan, $alasan, $oleh, $ip): array {
            $periode = $this->periode($tahun, $bulan);
            abort_unless($periode->ditutup_pada !== null, 409);
            $perubahan = ['ditutup_pada' => null, 'dibuka_ulang_pada' => now(), 'updated_at' => now(), 'updated_by' => $oleh];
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
