<?php

namespace App\Integrasi;

use Illuminate\Support\Facades\Validator;

// SRS Lampiran B-5, MCP-10
final class ValidasiWbd
{
    public static function hasil(mixed $data): array
    {
        $validasi = Validator::make(is_array($data) ? $data : [], [
            'proyek.id' => 'required|string|max:255',
            'proyek.nama' => 'required|string|max:255',
            'versi.version_number' => 'required|integer|min:1',
            'versi.status' => 'required|string',
            'versi.is_active' => 'required|boolean',
            'total' => 'required|numeric|min:0',
            'peringatan' => 'sometimes|array|list|max:500',
            'peringatan.*' => 'string',
            'kelompok' => 'present|array|list|max:100',
            'kelompok.*' => 'array:id,kode,nama,biaya,item',
            'kelompok.*.kode' => 'required|string|max:64|distinct',
            'kelompok.*.nama' => 'required|string|max:255',
            'kelompok.*.item' => 'present|array|list|max:500',
            'kelompok.*.item.*' => 'array:id,kode,uraian,satuan,volume,tarif,biaya,mulai,selesai',
            'kelompok.*.item.*.id' => 'required|string|max:255|distinct',
            'kelompok.*.item.*.kode' => 'required|string|max:64|distinct',
            'kelompok.*.item.*.uraian' => 'required|string|max:255',
            'kelompok.*.item.*.satuan' => 'required|string|max:64',
            'kelompok.*.item.*.volume' => 'required|numeric|min:0|max:99999999999999',
            'kelompok.*.item.*.tarif' => 'required|numeric|min:0|max:99999999999999',
            'kelompok.*.item.*.biaya' => 'required|numeric|decimal:0,2|min:0|max:99999999999999',
            'kelompok.*.item.*.mulai' => 'present|nullable|date_format:Y-m-d',
            'kelompok.*.item.*.selesai' => 'present|nullable|date_format:Y-m-d',
        ]);
        if ($validasi->fails()) {
            throw new GalatMcp(502);
        }

        return $validasi->validated();
    }
}
