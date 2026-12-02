<?php

namespace App\Services\Impor;

use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;

// API-40, SRS-27/28, FR-IMP-01, IS-08
final class TemplatExcel
{
    public const JENIS_IMPOR = ['areal', 'produksi', 'tm', 'tbm', 'bibitan', 'panen', 'angkutan', 'ternak', 'biaya_umum', 'rkb', 'excel_kebun_2027'];

    public function unduh(string $jenis): BinaryFileResponse|StreamedResponse
    {
        $headers = ['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'];
        if ($jenis === 'biaya_umum') {
            $path = base_path('../../DOCS/data/RENCANA_ANGGARAN_BIAYA_UMUM_BPN_TAHUN_2027.xlsx');
            abort_unless(is_file($path), 404);

            return response()->download($path, 'RKAP_Biaya_Umum.xlsx', $headers);
        }
        abort_unless(isset(ParserExcel::KOLOM[$jenis]), 404);

        return response()->streamDownload(function () use ($jenis): void {
            $workbook = new Spreadsheet;
            $sheet = $workbook->getActiveSheet();
            $sheet->setTitle($jenis);
            $sheet->fromArray([ParserExcel::KOLOM[$jenis]]);
            (new Xlsx($workbook))->save('php://output');
            $workbook->disconnectWorksheets();
        }, "Templat_RKAP_{$jenis}.xlsx", $headers);
    }
}
