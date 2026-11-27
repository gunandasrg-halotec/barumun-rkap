<?php

namespace App\Services;

use App\Http\ApiResponse;
use App\Jobs\KirimNotifikasiPersetujuan;
use App\Otorisasi\AksesRkap;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

// API-50..53, ENT-27, SRS-25/26, BR-APR-01..05.
final class PersetujuanRkap
{
    private const VERSI = ['id', 'kode', 'tahun', 'status', 'diajukan_oleh', 'diajukan_pada',
        'disahkan_pada', 'induk_versi_id', 'alasan_revisi'];

    public function __construct(private PaguRkap $pagu) {}

    public function daftar(Request $request): array
    {
        $tahun = $request->validate(['tahun' => 'sometimes|required|integer|between:1900,9999'])['tahun']
            ?? DB::table('tahun_anggaran')->where('status', 'dibuka')->max('tahun');
        $query = DB::table('rkap_versi as v')->join('tahun_anggaran as t', 't.id', '=', 'v.tahun_anggaran_id')
            ->where('t.tahun', $tahun)->select('v.*', 't.tahun')->orderByDesc('v.created_at')->orderByDesc('v.id');
        $global = $request->user()->punyaAksesSemuaUnit();
        if (! $global) {
            $query->whereExists(fn ($q) => $q->selectRaw('1')->from('rkap_unit')
                ->whereColumn('rkap_versi_id', 'v.id')->whereIn('unit_ref', $request->user()->unit_refs ?? []));
        }

        return ['versi' => $query->get()->map(function ($v) use ($global): array {
            $data = $this->versi($v);
            if (! $global) {
                unset($data['diajukan_oleh'], $data['alasan_revisi']);
            }

            return $data;
        })->all()];
    }

    public function riwayat(Request $request, string $versi): array
    {
        abort_unless($request->user()->punyaAksesSemuaUnit(), 403);
        $v = KonteksRkap::versi($request, $versi);
        $log = $this->log($v->id)->orderByDesc('pada')->orderByDesc('id')
            ->get(['id', 'putaran', 'aksi', 'peran', 'pengguna_id', 'pengguna_nama', 'alasan', 'pada']);
        $aktif = in_array($v->status, ['disetujui_sebagian', 'disahkan', 'diarsipkan'], true)
            ? $log->where('putaran', $log->max('putaran'))->where('aksi', 'setuju')->pluck('peran')->values()->all()
            : [];

        return ['versi' => $this->versi($v), 'riwayat' => $log->all(), 'peran_menyetujui' => $aktif];
    }

    public function transisi(Request $request, string $versi, string $aksi, ?string $alasan = null): array
    {
        $pengguna = $request->user();
        abort_unless(AksesRkap::boleh($pengguna, $aksi === 'setuju' ? 'setujui' : $aksi), 403);
        $awal = KonteksRkap::versi($request, $versi);

        return DB::transaction(function () use ($request, $awal, $aksi, $alasan, $pengguna): array {
            // Seragam dengan impor/revisi: kunci tahun sebelum versi sehingga pengesahan paralel tidak bertabrakan.
            DB::table('tahun_anggaran')->where('id', $awal->tahun_anggaran_id)->lockForUpdate()->first();
            DB::table('rkap_versi')->where('id', $awal->id)->lockForUpdate()->first();
            $v = KonteksRkap::versi($request, $awal->id);
            $putaran = (int) $this->log($v->id)->max('putaran');
            $perubahan = [];
            if ($aksi === 'ajukan') {
                $this->wajibStatus($v, ['draf', 'dikembalikan']);
                $this->periksaSiap($v);
                $putaran++;
                $status = 'diajukan';
                $perubahan = ['diajukan_oleh' => $pengguna->pdo_user_id, 'diajukan_pada' => now()];
            } elseif ($aksi === 'tolak') {
                $this->wajibStatus($v, ['diajukan', 'disetujui_sebagian']);
                $status = 'dikembalikan';
            } else {
                if (AksesRkap::kodeGalatPersetujuanSendiri($pengguna, $v->diajukan_oleh ?? '') !== null) {
                    $this->galat('ERR-APR-02', 'Pengaju tidak dapat menyetujui versinya sendiri.', 403);
                }
                $persetujuan = $this->log($v->id)->where('putaran', $putaran)->where('aksi', 'setuju')->pluck('peran');
                if (in_array($v->status, ['diajukan', 'disetujui_sebagian', 'disahkan'], true) && $persetujuan->contains($pengguna->peran)) {
                    $this->galat('ERR-APR-03', 'Peran ini sudah menyetujui versi tersebut.', 409);
                }
                $this->wajibStatus($v, ['diajukan', 'disetujui_sebagian']);
                $status = $persetujuan->isEmpty() ? 'disetujui_sebagian' : 'disahkan';
                if ($status === 'disahkan') {
                    $perubahan['disahkan_pada'] = now();
                    $this->arsipkan($request, $v);
                }
            }
            $this->tulisLog($request, $v->id, $putaran, $aksi, $alasan);
            $this->ubahStatus($request, $v, $status, $perubahan);
            $baru = KonteksRkap::versi($request, $v->id);
            if ($status === 'disahkan') {
                $this->tulisLog($request, $v->id, $putaran, 'sahkan');
                $this->pagu->materialisasi($baru, $pengguna->pdo_user_id);
            }
            KirimNotifikasiPersetujuan::catat($v->id, $status);

            return ['versi' => $this->versi($baru)];
        });
    }

    private function periksaSiap(object $v): void
    {
        $unit = DB::table('rkap_unit')->where('rkap_versi_id', $v->id);
        $belum = (clone $unit)->where('status_siap', '!=', 'siap')->pluck('unit_kode')->all();
        $fasing = DB::table('baris_rincian as b')->join('kelompok_kegiatan as g', 'g.id', '=', 'b.kelompok_id')
            ->join('pusat_biaya as p', 'p.id', '=', 'g.pusat_biaya_id')
            ->join('rkap_unit as u', 'u.id', '=', 'p.rkap_unit_id')
            ->leftJoin('baris_bulan as bb', 'bb.baris_id', '=', 'b.id')->where('u.rkap_versi_id', $v->id)
            ->groupBy('b.id', 'u.unit_kode')
            ->havingRaw('COUNT(bb.bulan) <> 12 OR COALESCE(SUM(bb.nilai), 0) <> ROUND(b.total) OR MIN(bb.bulan) < 1 OR MAX(bb.bulan) > 12')
            ->pluck('u.unit_kode')->unique()->values()->all();
        if ($belum !== [] || $fasing !== [] || ! $unit->exists()) {
            $this->galat('ERR-APR-01', 'Pastikan semua unit siap dan fasingnya lengkap.', 422, ['unit_belum_siap' => $belum, 'fasing_tidak_valid' => $fasing]);
        }

        $tanpaHarga = (clone $unit)->where('jenis', 'kebun')
            ->whereExists(fn ($q) => $q->selectRaw('1')->from('produksi_rencana')
                ->whereColumn('rkap_unit_id', 'rkap_unit.id')->where('kg', '>', 0))
            ->whereNotExists(fn ($q) => $q->selectRaw('1')->from('asumsi_tahunan')->where('tahun_anggaran_id', $v->tahun_anggaran_id)
                ->whereColumn('kebun_kode', 'rkap_unit.kebun_kode')->where('kunci', 'harga_tbs')
                ->where('ref_tidak_ditemukan', false))
            ->distinct()->pluck('kebun_kode')->all();
        if ($tanpaHarga !== []) {
            $this->galat('ERR-PND-01', 'Harga TBS kebun belum ditetapkan.', 422, ['kebun' => $tanpaHarga]);
        }
    }

    private function arsipkan(Request $request, object $v): void
    {
        $lama = DB::table('rkap_versi')->where('tahun_anggaran_id', $v->tahun_anggaran_id)
            ->where('status', 'disahkan')->where('id', '!=', $v->id)->lockForUpdate()->first();
        if ($lama !== null) {
            $putaran = (int) $this->log($lama->id)->max('putaran');
            $this->ubahStatus($request, $lama, 'diarsipkan');
            $this->tulisLog($request, $lama->id, $putaran, 'arsipkan');
        }
    }

    private function ubahStatus(Request $request, object $versi, string $status, array $perubahan = []): void
    {
        $oleh = $request->user()->pdo_user_id;
        DB::table('rkap_versi')->where('id', $versi->id)->update([
            ...$perubahan, 'status' => $status, 'updated_by' => $oleh, 'updated_at' => now(),
        ]);
        AuditLog::append('rkap_versi', $versi->id, $status, ['status' => $versi->status],
            [...$perubahan, 'status' => $status], $oleh, $request->ip());
    }

    private function tulisLog(Request $request, string $id, int $putaran, string $aksi, ?string $alasan = null): void
    {
        $u = $request->user();
        DB::table('persetujuan_log')->insert([...KonteksRkap::kolom($u->pdo_user_id), 'rkap_versi_id' => $id,
            'putaran' => $putaran, 'aksi' => $aksi, 'peran' => $u->peran, 'pengguna_id' => $u->pdo_user_id,
            'pengguna_nama' => $u->nama, 'pada' => now()->format('Y-m-d H:i:s.uP'), 'alasan' => $alasan]);
    }

    private function log(string $id): Builder
    {
        return DB::table('persetujuan_log')->where('rkap_versi_id', $id);
    }

    private function versi(object $versi): array
    {
        return array_intersect_key((array) $versi, array_flip(self::VERSI));
    }

    private function wajibStatus(object $versi, array $status): void
    {
        if (! in_array($versi->status, $status, true)) {
            $this->galat('ERR-RKP-01', 'Status versi tidak mengizinkan tindakan ini.', 409);
        }
    }

    private function galat(string $kode, string $pesan, int $http, array $detail = []): never
    {
        throw new HttpResponseException(ApiResponse::error($kode, $pesan, $http, $detail));
    }
}
