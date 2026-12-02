<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

// API-11, ENT-15/16
final class SimpanArealRequest extends FormRequest
{
    public const FASE = ['TM', 'TBM1', 'TBM2', 'TBM3', 'BIBITAN', 'TANAM_ULANG'];

    public const JENIS = ['kantor', 'perumahan', 'bibitan', 'jalan', 'lain'];

    public function rules(): array
    {
        return [
            'blok' => 'present|array|list|max:2000',
            'blok.*' => 'array:blok_ref,fase',
            'blok.*.blok_ref' => 'required|string|max:255|distinct',
            'blok.*.fase' => 'required|in:'.implode(',', self::FASE),
            'luas_non_tanaman' => 'present|array|list|max:5',
            'luas_non_tanaman.*' => 'array:jenis,luas_ha',
            'luas_non_tanaman.*.jenis' => 'required|distinct|in:'.implode(',', self::JENIS),
            'luas_non_tanaman.*.luas_ha' => 'required|numeric|decimal:0,6|min:0|max:99999999999999',
        ];
    }
}
