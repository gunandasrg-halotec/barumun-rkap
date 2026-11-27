<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

// API-43, FR-IMP-06
final class KonfirmasiImporRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'temuan_ids' => ['sometimes', 'array', 'list', 'max:2000', 'required_without:pemetaan'],
            'temuan_ids.*' => ['uuid', 'distinct'],
            'pemetaan' => ['sometimes', 'array', 'list', 'max:1000', 'required_without:temuan_ids'],
            'pemetaan.*' => ['array:impor_baris_id,bahan_id,subkategori_ref'],
            'pemetaan.*.impor_baris_id' => ['required', 'uuid', 'distinct'],
            'pemetaan.*.bahan_id' => ['sometimes', 'uuid', 'exists:bahan,id'],
            'pemetaan.*.subkategori_ref' => ['sometimes', 'uuid'],
        ];
    }
}
