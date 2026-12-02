<?php

namespace App\Http\Requests;

use App\Services\Impor\TemplatExcel;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

// API-41, SRS-27
final class UnggahImporRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'jenis_templat' => ['required', 'string', Rule::in(TemplatExcel::JENIS_IMPOR)],
            'berkas' => ['required', 'file', 'extensions:xlsx', 'mimetypes:application/vnd.openxmlformats-officedocument.spreadsheetml.sheet,application/zip', 'max:10240'],
        ];
    }
}
