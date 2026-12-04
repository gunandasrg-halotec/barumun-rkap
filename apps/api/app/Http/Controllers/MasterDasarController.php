<?php

namespace App\Http\Controllers;

use App\Domain\Hitung\PosAnggaran;
use App\Http\ApiResponse;
use App\Integrasi\GalatMcp;
use App\Integrasi\McpClient;
use App\Otorisasi\AksesRkap;
use App\Services\PenyimpananDataDasar;
use App\Services\PenyusunanRkap;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

// ENT-09..11, API-12, FR-DAT-04/05
final class MasterDasarController
{
    public function __construct(private readonly PenyimpananDataDasar $storage) {}

    public function index(Request $request): JsonResponse
    {
        return ApiResponse::success(DB::table($this->tabel($request))->orderBy('kode')->get()->map($this->storage->baris(...)));
    }

    public function store(Request $request, McpClient $mcp): JsonResponse
    {
        return $this->simpan($request, $mcp, null);
    }

    public function update(Request $request, McpClient $mcp, string $id): JsonResponse
    {
        return $this->simpan($request, $mcp, $id);
    }

    public function destroy(Request $request, string $id): JsonResponse
    {
        abort_unless(AksesRkap::boleh($request->user(), 'satuan'), 403);
        abort_unless(Str::isUuid($id), 404);
        $this->storage->hapus($this->tabel($request), $id, $request);

        return ApiResponse::success(null);
    }

    private function simpan(Request $request, McpClient $mcp, ?string $id): JsonResponse
    {
        abort_unless(AksesRkap::boleh($request->user(), 'satuan'), 403);
        abort_if($id !== null && ! Str::isUuid($id), 404);
        $tabel = $this->tabel($request);
        $kode = Rule::unique($tabel, 'kode');
        if ($id !== null) {
            $kode->ignore($id);
        }

        $data = $request->validate([
            'kode' => ['required', 'string', 'max:40', $kode],
            'nama' => ['required', 'string', 'max:120'],
            ...match ($tabel) {
                'kegiatan' => [
                    'pusat_biaya_kode' => ['required', Rule::in(array_keys(PenyusunanRkap::PUSAT))],
                    'satuan_basis' => ['required', 'string', Rule::exists('satuan', 'kode')],
                    // FR-RKP-16, SRS-09a: pos anggaran default kelompok Pemeliharaan TM berasal dari master kegiatan.
                    'pos_anggaran_default' => ['nullable', Rule::in(PosAnggaran::kode())],
                    'subkategori_ref_default' => ['nullable', 'uuid'],
                    'aktif' => ['sometimes', 'boolean'],
                ],
                'bahan' => [
                    'jenis' => ['required', 'string', 'max:80'],
                    'satuan_kode' => ['required', 'string', Rule::exists('satuan', 'kode')],
                    'isi_kemasan' => ['nullable', 'numeric', 'gt:0', 'lt:100000000000000', 'decimal:0,6'],
                    'subkategori_ref_default' => ['nullable', 'uuid'],
                ],
                default => [],
            },
            ...($tabel !== 'kegiatan' ? [
                'sinonim' => ['sometimes', 'array', 'list', 'max:100'],
                'sinonim.*' => ['required', 'string', 'max:120', 'distinct:ignore_case'],
            ] : []),
        ]);
        if ($tabel !== 'kegiatan') {
            $data['sinonim'] = json_encode($data['sinonim'] ?? [], JSON_THROW_ON_ERROR);
        }
        if ($tabel !== 'satuan') {
            $ref = $data['subkategori_ref_default'] ?? null;
            $data['subkategori_ref_default'] = $ref === null ? null : strtolower($ref);
            $data['subkategori_nama'] = null;
            $data['ref_tidak_ditemukan'] = false;
            if ($ref !== null) {
                try {
                    $hasil = $mcp->panggil('list_subcategories', ['include_inactive' => false]);
                } catch (GalatMcp $e) {
                    return ApiResponse::error($e->http === 502 ? 'ERR-MCP-02' : 'ERR-MCP-01', $e->getMessage(), $e->http);
                }
                $subkategori = collect($hasil['data'])->first(fn (array $row): bool => strtolower($row['id']) === strtolower($ref) && $row['is_active']);
                if (! $subkategori) {
                    throw ValidationException::withMessages(['subkategori_ref_default' => 'Subkategori PDO tidak ditemukan atau tidak aktif.']);
                }
                $data['subkategori_nama'] = $subkategori['name'];
            }
        }

        $query = DB::table($tabel)->where('id', $id);
        $hasil = $this->storage->simpan($tabel, $query, $data, $request, $id !== null);

        return ApiResponse::success($hasil, null, $id === null ? 201 : 200);
    }

    private function tabel(Request $request): string
    {
        $tabel = $request->route('master');
        abort_unless(in_array($tabel, ['satuan', 'bahan', 'kegiatan'], true), 404);

        return $tabel;
    }
}
