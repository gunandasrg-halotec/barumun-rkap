<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

// API-65, SRS-32.
final class BuatEksporRequest extends FormRequest
{
    public function rules(): array
    {
        $unit = $this->input('laporan') === 'rkap-unit';
        $arus = $this->input('laporan') === 'arus-kas';
        // API-65, SRS-37: ekspor Anggaran Tahunan hanya memerlukan tahun.
        $tahunan = $this->input('laporan') === 'anggaran-tahunan';

        return [
            'laporan' => ['required', Rule::in(['rkap-unit', 'arus-kas', 'anggaran-tahunan'])],
            'format' => ['required', Rule::in(['xlsx', 'pdf'])],
            'parameter' => ['required', 'array:tahun,unit,versi,filter,bulan_sd,rinci_unit'],
            'parameter.tahun' => ['required', 'integer', 'between:1900,9999'],
            'parameter.unit' => [Rule::requiredIf($unit), Rule::prohibitedIf($arus || $tahunan), 'string', 'max:64'],
            'parameter.versi' => [Rule::prohibitedIf($arus || $tahunan), 'string', 'max:64'],
            'parameter.filter' => [Rule::prohibitedIf($unit || $tahunan), 'string', 'regex:/^(semua|ho|(?:kebun|unit):[A-Za-z0-9_-]{1,40})$/D'],
            'parameter.bulan_sd' => [Rule::prohibitedIf($unit || $tahunan), 'integer', 'between:1,12'],
            'parameter.rinci_unit' => [Rule::prohibitedIf($unit || $tahunan), 'boolean'],
        ];
    }
}
