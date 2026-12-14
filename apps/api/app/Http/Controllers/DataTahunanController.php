<?php

namespace App\Http\Controllers;

use App\Domain\UnitRkap;
use App\Http\ApiResponse;
use App\Integrasi\GalatMcp;
use App\Integrasi\McpClient;
use App\Models\TahunAnggaran;
use App\Otorisasi\AksesRkap;
use App\Services\PenyimpananDataDasar;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

// ENT-12..14, API-13/14/16, BR-HRG-01/04, BR-PND-01, MCP-07
final class DataTahunanController
{
    private const ANGKA = ['required', 'numeric', 'min:0', 'lt:100000000000000', 'decimal:0,6'];

    /** S2-18, K-43: asumsi yang tidak lagi diisi di RKAP. */
    public const ASUMSI_DIHAPUS = ['umk', 'faktor_upah_mandor', 'kenaikan_upah'];

    public function __construct(
        private readonly PenyimpananDataDasar $storage,
        private readonly McpClient $mcp,
    ) {}

    public function harga(Request $request, int $tahun): JsonResponse
    {
        $input = $request->validate(['kebun' => 'required|string|max:40', 'unit' => 'sometimes|uuid']);
        $tahunId = TahunAnggaran::idUntuk($tahun);
        [$kebun, $basi] = $this->kebun($request, $input['kebun']);
        $tarif = [];
        if (isset($input['unit'])) {
            $unit = collect($kebun['units'])->first(fn (array $row): bool => $row['is_active'] && UnitRkap::dipakaiRkap($row['code']) && strtolower($row['id']) === strtolower($input['unit']));
            if (! $unit || ! AksesRkap::boleh($request->user(), 'baca', strtolower($unit['id']))) {
                $this->tolakUnit();
            }
            $upah = $this->panen('list_tarif_pekerjaan', $unit['code']);
            $tarif = $upah['data'];
            $basi = $this->basi($basi, $upah['sumber_basi']);
        }
        $harga = DB::table('harga_satuan')->where('tahun_anggaran_id', $tahunId)->where('kebun_ref', $kebun['id'])->orderBy('bahan_id')->get();
        $riwayat = DB::table('audit_log')->where('objek_jenis', 'harga_satuan')->whereIn('objek_id', $harga->pluck('id'))
            ->orderByDesc('pada')->orderByDesc('id')->get()->map(fn (object $row): array => [
                'id' => $row->id, 'objek_id' => $row->objek_id, 'aksi' => $row->aksi, 'pada' => $row->pada,
                'sebelum' => $row->sebelum === null ? null : json_decode($row->sebelum, true),
                'sesudah' => $row->sesudah === null ? null : json_decode($row->sesudah, true),
            ]);

        return $this->respons(['harga' => $harga, 'riwayat' => $riwayat, 'tarif_upah' => $tarif], $basi);
    }

    public function simpanHarga(Request $request, int $tahun): JsonResponse
    {
        abort_unless(AksesRkap::boleh($request->user(), 'harga'), 403);
        $input = $request->validate([
            'kebun' => 'required|string|max:40',
            'bahan_id' => ['bail', 'required', 'uuid', Rule::exists('bahan', 'id')],
            'satuan_kode' => ['required', 'string', Rule::exists('satuan', 'kode')],
            'harga' => self::ANGKA,
            'catatan' => 'nullable|string|max:2000',
        ]);
        [$kebun, $basi] = $this->kebun($request, $input['kebun']);
        $tahunId = TahunAnggaran::idUntuk($tahun);
        $kunci = ['tahun_anggaran_id' => $tahunId, 'kebun_ref' => $kebun['id'], 'bahan_id' => $input['bahan_id']];
        $data = [...$kunci, 'kebun_kode' => $kebun['code'], 'satuan_kode' => $input['satuan_kode'],
            'harga' => $input['harga'], 'sumber' => 'manual', 'catatan' => $input['catatan'] ?? null, 'ref_tidak_ditemukan' => false];

        return $this->respons($this->storage->simpan('harga_satuan', DB::table('harga_satuan')->where($kunci), $data, $request), $basi);
    }

    public function norma(Request $request, int $tahun): JsonResponse
    {
        $input = $request->validate(['unit' => 'sometimes|uuid']);
        $query = DB::table('norma_dosis')->where('tahun_anggaran_id', TahunAnggaran::idUntuk($tahun));
        $pengguna = $request->user();
        if (isset($input['unit'])) {
            $unit = strtolower($input['unit']);
            if (! AksesRkap::boleh($pengguna, 'baca', $unit)) {
                $this->tolakUnit();
            }
            $query->where('unit_ref', $unit);
        } elseif (! $pengguna->punyaAksesSemuaUnit()) {
            $query->whereIn('unit_ref', $pengguna->unit_refs);
        }

        return ApiResponse::success($query->orderBy('unit_kode')->orderBy('semester')->orderBy('id')->get());
    }

    public function simpanNorma(Request $request, int $tahun): JsonResponse
    {
        $input = $request->validate([
            'id' => 'sometimes|uuid',
            'unit_ref' => 'required|uuid',
            'blok_ref' => 'nullable|string|max:255',
            'bahan_id' => ['bail', 'nullable', 'required_without:kegiatan_id', 'prohibits:kegiatan_id', 'uuid', Rule::exists('bahan', 'id')],
            'kegiatan_id' => ['bail', 'nullable', 'required_without:bahan_id', 'prohibits:bahan_id', 'uuid', Rule::exists('kegiatan', 'id')],
            'semester' => 'required|integer|in:1,2',
            'dosis' => self::ANGKA,
            'satuan' => 'required|string|max:40',
            'sumber' => 'required|string|in:PPKS,norma',
        ]);
        $unitId = strtolower($input['unit_ref']);
        if (! AksesRkap::boleh($request->user(), 'baca', $unitId)) {
            $this->tolakUnit();
        }
        abort_unless(AksesRkap::boleh($request->user(), 'norma', $unitId), 403);
        $tahunId = TahunAnggaran::idUntuk($tahun);
        $hasil = $this->pdo('list_units');
        $unit = collect($hasil['data'])->first(fn (array $row): bool => strtolower($row['id']) === $unitId);
        if (! $unit || ! $unit['is_active']) {
            throw ValidationException::withMessages(['unit_ref' => 'Unit PDO tidak ditemukan atau tidak aktif.']);
        }
        $basi = $hasil['sumber_basi'];
        $blokRef = $input['blok_ref'] ?? null;
        $blok = null;
        if ($blokRef !== null) {
            $blokPanen = $this->panen('list_blok', $unit['code']);
            $blok = collect($blokPanen['data'])->first(fn (array $row): bool => (string) $row['id'] === $blokRef && $row['aktif']);
            if (! $blok) {
                throw ValidationException::withMessages(['blok_ref' => 'Blok tidak ditemukan atau tidak aktif pada unit ini.']);
            }
            $basi = $this->basi($basi, $blokPanen['sumber_basi']);
        }
        $kunci = ['tahun_anggaran_id' => $tahunId, 'unit_ref' => $unitId, 'blok_ref' => $blokRef,
            'bahan_id' => $input['bahan_id'] ?? null, 'kegiatan_id' => $input['kegiatan_id'] ?? null, 'semester' => $input['semester']];
        $query = DB::table('norma_dosis')->where(isset($input['id'])
            ? ['tahun_anggaran_id' => $tahunId, 'unit_ref' => $unitId, 'id' => $input['id']]
            : $kunci);
        $data = [...$kunci, 'unit_kode' => $unit['code'], 'blok_kode' => $blok['kode_blok'] ?? null,
            'dosis' => $input['dosis'], 'satuan' => $input['satuan'], 'sumber' => $input['sumber'], 'ref_tidak_ditemukan' => false];

        return $this->respons($this->storage->simpan('norma_dosis', $query, $data, $request, isset($input['id'])), $basi);
    }

    public function asumsi(Request $request, int $tahun): JsonResponse
    {
        $query = DB::table('asumsi_tahunan')->where('tahun_anggaran_id', TahunAnggaran::idUntuk($tahun));
        $basi = null;
        if (! $request->user()->punyaAksesSemuaUnit()) {
            $hasil = $this->pdo('list_estates');
            $basi = $hasil['sumber_basi'];
            $kebun = collect($hasil['data'])->filter(fn (array $kebun): bool => $this->bolehBacaKebun($request, $kebun))->pluck('id');
            $query->where(fn ($q) => $q->whereNull('kebun_ref')->orWhereIn('kebun_ref', $kebun));
        }

        return $this->respons($this->jejakPenetapan($query->orderBy('kunci')->orderBy('kebun_kode')->get()->all()), $basi);
    }

    public function simpanAsumsi(Request $request, int $tahun): JsonResponse
    {
        abort_unless(AksesRkap::boleh($request->user(), 'asumsi'), 403);
        $input = $request->validate([
            // S2-18 (K-43): UMK, faktor upah mandor, dan kenaikan upah dihitung di kertas kerja
            // Excel; yang masuk RKAP hanya angka hasilnya sebagai tarif baris rincian.
            'kunci' => ['required', 'string', 'regex:/^[a-z][a-z0-9_]{0,39}$/D',
                Rule::notIn(self::ASUMSI_DIHAPUS)],
            // ENT-14 (K-37): `harga_tbs` dan `target_potongan_sortasi` ditetapkan per kebun.
            'kebun_kode' => 'required_if:kunci,harga_tbs,target_potongan_sortasi|prohibited_unless:kunci,harga_tbs,target_potongan_sortasi|nullable|string|max:40',
            'nilai' => self::ANGKA,
            'satuan' => ['required', 'string', 'max:40',
                Rule::when($request->input('kunci') === 'harga_tbs', Rule::in(['Rp/kg'])),
                Rule::when($request->input('kunci') === 'target_potongan_sortasi', Rule::in(['%']))],
        ]);
        [$kebun, $basi] = isset($input['kebun_kode']) ? $this->kebun($request, $input['kebun_kode']) : [null, null];
        // S2-15, ENT-14 (K-37): harga TBS dan target potongan sortasi hanya untuk kebun yang
        // punya unit penghasil TBS — bukan HO, bukan unit ternak, bukan proyek tanam ulang.
        if ($kebun !== null && ! UnitRkap::kebunPenghasilTbs($kebun['units'])) {
            throw ValidationException::withMessages([
                'kebun_kode' => "Kebun {$kebun['code']} tidak punya unit penghasil TBS, sehingga {$input['kunci']} tidak berlaku.",
            ]);
        }
        $kunci = ['tahun_anggaran_id' => TahunAnggaran::idUntuk($tahun), 'kunci' => $input['kunci'], 'kebun_ref' => $kebun['id'] ?? null];
        $data = [...$kunci, 'kebun_kode' => $kebun['code'] ?? null, 'nilai' => $input['nilai'], 'satuan' => $input['satuan'], 'ref_tidak_ditemukan' => false];

        return $this->respons($this->storage->simpan('asumsi_tahunan', DB::table('asumsi_tahunan')->where($kunci), $data, $request), $basi);
    }

    /**
     * S2-10, FR-DAT-09, ENT-34 — siapa dan kapan menetapkan tiap asumsi, dibaca dari audit.
     * `audit_log.oleh` berisi `pdo_user_id`, jadi namanya diambil dari sesi pengguna.
     *
     * @param  list<object>  $baris
     * @return list<object>
     */
    private function jejakPenetapan(array $baris): array
    {
        if ($baris === []) {
            return $baris;
        }
        $jejak = DB::table('audit_log as a')
            ->leftJoin('pengguna_sesi as p', 'p.pdo_user_id', '=', 'a.oleh')
            ->where('a.objek_jenis', 'asumsi_tahunan')
            ->whereIn('a.objek_id', array_column($baris, 'id'))
            ->whereIn('a.aksi', ['buat', 'ubah'])
            ->orderBy('a.pada')
            ->get(['a.objek_id', 'a.pada', 'p.nama'])
            ->keyBy('objek_id');

        foreach ($baris as $b) {
            $b->ditetapkan_oleh = $jejak[$b->id]->nama ?? null;
            $b->ditetapkan_pada = $jejak[$b->id]->pada ?? null;
        }

        return $baris;
    }

    private function kebun(Request $request, string $kode): array
    {
        $hasil = $this->pdo('list_estates');
        $kebun = collect($hasil['data'])->firstWhere('code', $kode);
        if (! $kebun || ! $this->bolehBacaKebun($request, $kebun)) {
            $this->tolakUnit();
        }

        return [$kebun, $hasil['sumber_basi']];
    }

    private function bolehBacaKebun(Request $request, array $kebun): bool
    {
        return $request->user()->punyaAksesSemuaUnit()
            || collect($kebun['units'])->contains(fn (array $u): bool => $u['is_active'] && AksesRkap::boleh($request->user(), 'baca', strtolower($u['id'])));
    }

    private function tolakUnit(): never
    {
        throw new HttpResponseException(ApiResponse::error('ERR-AUTH-03', 'Unit di luar cakupan pengguna.', 403));
    }

    private function pdo(string $tool): array
    {
        try {
            return $this->mcp->panggil($tool);
        } catch (GalatMcp $e) {
            $this->galatMcp($e);
        }
    }

    private function panen(string $tool, string $unit): array
    {
        try {
            return $this->mcp->panggilPanen($tool, ['unit' => $unit]);
        } catch (GalatMcp $e) {
            $this->galatMcp($e);
        }
    }

    private function galatMcp(GalatMcp $e): never
    {
        throw new HttpResponseException(ApiResponse::error($e->http === 502 ? 'ERR-MCP-02' : 'ERR-MCP-01', $e->getMessage(), $e->http));
    }

    private function respons(array $data, ?array $basi): JsonResponse
    {
        $response = ApiResponse::success($data);
        if ($basi) {
            $response->setData([...$response->getData(true), 'meta' => ['sumber_basi' => $basi]]);
        }

        return $response;
    }

    private function basi(?array $pertama, ?array $kedua): ?array
    {
        if ($pertama === null || $kedua === null) {
            return $pertama ?? $kedua;
        }

        return $pertama['terakhir_sukses_pada'] <= $kedua['terakhir_sukses_pada'] ? $pertama : $kedua;
    }
}
