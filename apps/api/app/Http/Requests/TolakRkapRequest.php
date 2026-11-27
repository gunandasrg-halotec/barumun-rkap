<?php

namespace App\Http\Requests;

use App\Http\ApiResponse;
use App\Otorisasi\AksesRkap;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;

// API-52, BR-APR-03, ERR-APR-04.
final class TolakRkapRequest extends FormRequest
{
    public function authorize(): bool
    {
        return AksesRkap::boleh($this->user(), 'tolak');
    }

    public function rules(): array
    {
        return ['alasan' => 'required|string|max:2000'];
    }

    protected function failedValidation(Validator $validator): never
    {
        if (in_array('Required', array_keys($validator->failed()['alasan'] ?? []), true)) {
            throw new HttpResponseException(ApiResponse::error('ERR-APR-04', 'Alasan pengembalian wajib diisi.', 422));
        }

        parent::failedValidation($validator);
    }
}
