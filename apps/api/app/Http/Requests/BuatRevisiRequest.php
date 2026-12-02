<?php

namespace App\Http\Requests;

use App\Otorisasi\AksesRkap;
use Illuminate\Foundation\Http\FormRequest;

// API-54, BR-REV-01, SRS-06.
final class BuatRevisiRequest extends FormRequest
{
    public function authorize(): bool
    {
        return AksesRkap::boleh($this->user(), 'revisi');
    }

    public function rules(): array
    {
        return ['alasan' => 'required|string|max:2000'];
    }
}
