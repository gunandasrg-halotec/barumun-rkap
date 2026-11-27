<?php

namespace App\Services;

use Dompdf\Dompdf;
use Dompdf\Options;
use Illuminate\Support\Str;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use RuntimeException;

// SRS-32, JOB-04: renderer tanpa perhitungan ulang angka anggaran.
final class TulisEksporRkap
{
    public function buat(string $path, string $format, string $judul, array $lembar): void
    {
        if ($format === 'xlsx') {
            $this->xlsx($path, $lembar);

            return;
        }

        $this->pdf($path, $judul, $lembar);
    }

    private function xlsx(string $path, array $lembar): void
    {
        $buku = new Spreadsheet;
        foreach ($lembar as $nama => $data) {
            $sheet = $nama === array_key_first($lembar) ? $buku->getActiveSheet() : $buku->createSheet();
            $sheet->setTitle($nama);
            foreach ($data as $r => $baris) {
                foreach ($baris as $c => $nilai) {
                    if ($nilai === null) {
                        continue;
                    }
                    $tipe = self::angka($nilai) && strlen(str_replace(['.', '-'], '', (string) $nilai)) <= 15
                        ? DataType::TYPE_NUMERIC : DataType::TYPE_STRING;
                    $sheet->setCellValueExplicit([$c + 1, $r + 1], $nilai, $tipe);
                }
            }
            $judul = $nama === 'Biaya Umum' ? 5 : 1;
            $maks = count($data[$judul - 1]);
            $sheet->freezePane($nama === 'Biaya Umum' ? 'G8' : 'B2');
            for ($c = 1; $c <= $maks; $c++) {
                $utama = $c === 1 || ($nama === 'Biaya Umum' && in_array($c, [4, 5, 6], true));
                $sheet->getColumnDimensionByColumn($c)->setWidth($utama ? 33 : 15);
            }
            $akhir = Coordinate::stringFromColumnIndex($maks);
            $sheet->getStyle("A$judul:{$akhir}$judul")->applyFromArray([
                'font' => ['bold' => true, 'color' => ['rgb' => 'FFFFFF']],
                'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => '17634C']],
            ]);
        }
        (new Xlsx($buku))->save($path);
        $buku->disconnectWorksheets();
    }

    private function pdf(string $path, string $judul, array $lembar): void
    {
        $html = '<!doctype html><html lang="id"><meta charset="utf-8"><style>
            @page { margin: 24px 30px 31px; }
            body { font: 9px DejaVu Sans, sans-serif; color: #21362e; }
            h1 { font-size: 17px; margin: 0 0 6px; }
            h2 { font-size: 12px; color: #17634c; margin: 0 0 10px; }
            table { border-collapse: collapse; table-layout: fixed; width: 100%; }
            th { text-align: left; background: #17634c; color: white; }
            td,th { padding: 5px 4px; border: 1px solid #d8e4de; overflow-wrap: anywhere; }
            tr:nth-child(even) td { background: #f3f8f5; }
            td.n { text-align: right; }
            td.grup { background: #dcefe5; font-weight: bold; }
            tr { page-break-inside: avoid; }
            .tabel { page-break-before: always; }
            </style><body>';
        $bersihkan = fn ($s): string => htmlspecialchars((string) $s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $awal = true;
        foreach ($lembar as $nama => $data) {
            if ($nama === 'Biaya Umum') {
                $data = array_values(array_filter(array_slice($data, 4), static fn ($r) => $r !== []));
                $data = array_map(static fn ($r) => [(($r[3] ?? null) ?: ($r[4] ?? null) ?: ($r[5] ?? null)), ...array_slice($r, 6)], $data);
                $data[0][0] = 'Kelompok / item';
            }
            $kelompok = $nama === 'Arus Kas'
                ? array_chunk(range(2, count($data[0]) - 1), 9)
                : (count($data[0]) > 16 ? array_chunk(range(1, count($data[0]) - 1), 12) : [range(1, count($data[0]) - 1)]);
            foreach ($kelompok as $i => $kolom) {
                $kolom = $nama === 'Arus Kas' ? [0, 1, ...$kolom] : [0, ...$kolom];
                $lebar = count($kolom) < 5 ? 32 : 23;
                $html .= '<section'.($awal ? '' : ' class="tabel"').'><h1>'.$bersihkan($judul).'</h1><h2>'.$bersihkan($nama)
                    .(count($kelompok) > 1 ? ' - '.($i + 1).'/'.count($kelompok) : '').'</h2><table><thead><tr>';
                $awal = false;
                foreach ($kolom as $k) {
                    $html .= '<th'.($k === 0 ? ' style="width:'.$lebar.'%"' : '').'>'.$bersihkan($data[0][$k] ?? '').'</th>';
                }
                $html .= '</tr></thead><tbody>';
                foreach (array_slice($data, 1) as $row) {
                    if (count($row) === 1) {
                        $html .= '<tr><td class="grup" colspan="'.count($kolom).'">'.$bersihkan($row[0]).'</td></tr>';

                        continue;
                    }
                    $html .= '<tr>';
                    foreach ($kolom as $k) {
                        $v = $row[$k] ?? null;
                        $angka = self::angka($v);
                        $html .= '<td'.($angka ? ' class="n"' : '').'>'.$bersihkan($angka ? self::lokal((string) $v) : Str::limit((string) $v, 250)).'</td>';
                    }
                    $html .= '</tr>';
                }
                $html .= '</tbody></table></section>';
            }
        }
        $renderer = new Dompdf(new Options(['isRemoteEnabled' => false, 'isPhpEnabled' => false, 'isJavascriptEnabled' => false]));
        $renderer->loadHtml($html.'</body></html>');
        $renderer->setPaper('A3', 'landscape');
        $renderer->render();
        $font = $renderer->getFontMetrics()->getFont('DejaVu Sans');
        // Dompdf's built-in page text is not executable page script.
        $renderer->getCanvas()->page_text(32, $renderer->getCanvas()->get_height() - 21, 'RKAP | Halaman {PAGE_NUM} / {PAGE_COUNT}', $font, 8, [0.14, 0.30, 0.24]);
        if (file_put_contents($path, $renderer->output()) === false) {
            throw new RuntimeException('Berkas PDF tidak dapat ditulis.');
        }
    }

    private static function angka(mixed $nilai): bool
    {
        return is_int($nilai) || is_float($nilai) || (is_string($nilai) && preg_match('/^-?(?:0|[1-9][0-9]*)(?:\.[0-9]+)?$/D', $nilai) === 1);
    }

    private static function lokal(string $nilai): string
    {
        [$angka, $pecahan] = array_pad(explode('.', $nilai, 2), 2, '');
        $angka = preg_replace('/\B(?=(\d{3})+(?!\d))/', '.', $angka);
        $pecahan = rtrim($pecahan, '0');

        return $angka.($pecahan === '' ? '' : ','.$pecahan);
    }
}
