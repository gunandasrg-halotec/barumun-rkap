<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

// API-55, CALC-09.
final class BandingVersiRequest extends FormRequest
{
    public function rules(): array
    {
        return ['tingkat' => 'sometimes|required|in:baris,kelompok,pusat,subkategori'];
    }
}
