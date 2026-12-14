<?php

namespace App\Services;

use App\Http\ApiResponse;
use App\Jobs\ProsesImporExcel;
use App\Otorisasi\AksesRkap;
use App\Services\Impor\ParserExcel;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

// ENT-24..26, JOB-01, API-41..44, SRS-07/11/29.
final class AlurImpor
{
    public function __construct(
        private readonly ParserExcel $parser,
        private readonly PengolahanImpor $pengolahan,
    ) {}

    public function unggah(Request $request, string $versi, string $unit): array
    {
        $berkas = $request->file('berkas');
        $key = 'impor/'.Str::orderedUuid().'.xlsx';
        $disk = Storage::disk();
        $ditulis = false;

        try {
            $id = DB::transaction(function () use ($request, $versi, $unit, $berkas, $key, $disk, &$ditulis): string {
                $konteks = KonteksRkap::unit($request, $versi, $unit, true);
                $jenis = $request->input('jenis_templat');
                $this->izinImpor($request, $konteks, $jenis);
                // S2-24, K-41: templat Gaji & Biaya Umum juga berlaku untuk unit ternak.
                // S2-23: begitu pula workbook 2027, yang lembar "Ternak"-nya memetakan ke pusat
                // biaya TRN. Baris lembar kebun yang ikut terbawa tetap tertolak satu per satu
                // oleh ERR-IMP-01 "Pusat biaya tidak sesuai dengan unit tujuan" di
                // `PengolahanImpor::pratinjau`, karena unit ternak tidak punya pusat biaya itu.
                // Templat baku Ternak juga memetakan ke TRN, sehingga unit ternak dapat mengimpor
                // per bagian. Templat teknis lain (tm, tbm, bibitan, …) tetap hanya untuk unit kebun (SRS-09).
                abort_unless($konteks->jenis === 'kebun'
                    || (in_array($jenis, ['biaya_umum', 'ternak', 'excel_kebun_2027'], true) && $konteks->jenis === 'ternak'), 422);
                $oleh = $request->user()->pdo_user_id;
                $kolom = KonteksRkap::kolom($oleh);
                $hash = hash_file('sha256', $berkas->getRealPath());
                if ($hash === false || ! $disk->putFileAs('impor', $berkas, basename($key), 'private')) {
                    throw new RuntimeException('Berkas sumber impor tidak dapat disimpan.');
                }
                $ditulis = true;
                DB::table('impor_batch')->insert($kolom + [
                    'rkap_unit_id' => $konteks->id,
                    'jenis_templat' => $jenis,
                    'nama_berkas' => Str::substr($berkas->getClientOriginalName(), 0, 255),
                    'berkas_s3_key' => $key,
                    'berkas_hash' => $hash,
                    'status' => 'diunggah',
                    'oleh' => $oleh,
                    'oleh_nama' => $request->user()->nama,
                    'pada' => now(),
                ]);
                DB::table('rkap_unit')->where('id', $konteks->id)->update([
                    'status_siap' => 'draf', 'hasil_validasi' => null, 'updated_at' => now(), 'updated_by' => $oleh,
                ]);
                AuditLog::append('impor_batch', $kolom['id'], 'unggah', sesudah: [
                    'rkap_unit_id' => $konteks->id,
                    'jenis_templat' => $jenis,
                    'berkas_hash' => $hash,
                ], oleh: $oleh, ip: $request->ip());

                return $kolom['id'];
            });
        } catch (Throwable $exception) {
            if ($ditulis) {
                $disk->delete($key);
            }

            throw $exception;
        }

        try {
            ProsesImporExcel::dispatch($id);
        } catch (Throwable $exception) {
            $this->catatKegagalan($id);
            report($exception);
        }

        return $this->pratinjau($request, $id);
    }

    public function riwayat(Request $request, string $versi, string $unit): array
    {
        $konteks = KonteksRkap::unit($request, $versi, $unit);

        return DB::table('impor_batch')->where('rkap_unit_id', $konteks->id)
            ->orderByDesc('pada')->orderByDesc('id')->get()
            ->map(fn (object $batch) => $this->respons($konteks, $batch, false))->all();
    }

    public function pratinjau(Request $request, string $id): array
    {
        [$unit, $batch] = $this->konteks($request, $id);

        return $this->respons($unit, $batch);
    }

    // SRS-35: tautan bertanda tangan tetap memerlukan autentikasi dan cakupan unit.
    public function unduh(Request $request, string $id): StreamedResponse
    {
        [, $batch] = $this->konteks($request, $id);
        $disk = Storage::disk();
        abort_unless($disk->exists($batch->berkas_s3_key), 404);

        return $disk->download($batch->berkas_s3_key, 'RKAP-sumber-impor.xlsx', [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'Cache-Control' => 'private, no-store',
        ]);
    }

    public function konfirmasi(Request $request, string $id, array $input): array
    {
        return DB::transaction(function () use ($request, $id, $input): array {
            [$unit, $batch] = $this->konteks($request, $id, true);
            $this->pastikanTervalidasi($batch);
            $oleh = $request->user()->pdo_user_id;
            $temuan = $this->tabel('impor_temuan', $id);
            foreach ($input['temuan_ids'] ?? [] as $temuanId) {
                $dipilih = $temuan[$temuanId] ?? null;
                if (! $dipilih || $dipilih->tingkat !== 'peringatan' || $dipilih->kode === 'ERR-IMP-10') {
                    throw ValidationException::withMessages(['temuan_ids' => 'Hanya peringatan batch ini yang dapat dikonfirmasi; bahan yang tidak cocok harus dipetakan.']);
                }
                if ($dipilih->dikonfirmasi_pada === null) {
                    DB::table('impor_temuan')->where('id', $temuanId)->update([
                        'dikonfirmasi_oleh' => $oleh,
                        'dikonfirmasi_pada' => now(),
                        'updated_at' => now(),
                        'updated_by' => $oleh,
                    ]);
                }
            }

            if (! empty($input['pemetaan'])) {
                $baris = $this->tabel('impor_baris', $id);
                foreach ($input['pemetaan'] as $peta) {
                    $barisId = $peta['impor_baris_id'];
                    unset($peta['impor_baris_id']);
                    if (! isset($baris[$barisId]) || $peta === []) {
                        throw ValidationException::withMessages(['pemetaan' => 'Pilih bahan atau sub-kategori untuk baris di batch ini.']);
                    }
                    $baris[$barisId]->pemetaan_manual = self::json([
                        ...self::urai($baris[$barisId]->pemetaan_manual),
                        ...$peta,
                    ]);
                }
                $this->hitungUlang($unit, $batch, $baris, $oleh);
            }

            AuditLog::append('impor_batch', $id, 'konfirmasi', sesudah: $input, oleh: $oleh, ip: $request->ip());

            return $this->respons($unit, $this->batch($id));
        });
    }

    public function simpan(Request $request, string $id): array
    {
        [$hasil, $blokir] = DB::transaction(function () use ($request, $id): array {
            [$unit, $batch] = $this->konteks($request, $id);
            $this->izinImpor($request, $unit, $batch->jenis_templat);
            // BR-HRG-02: ambil kunci tahun sebelum versi agar impor lintas draf terserialisasi.
            DB::table('tahun_anggaran')->where('id', $unit->tahun_anggaran_id)->lockForUpdate()->first();
            [$unit, $batch] = $this->konteks($request, $id, true);
            if ($batch->status === 'disimpan') {
                return [$this->respons($unit, $batch), false];
            }
            $this->pastikanTervalidasi($batch);
            $oleh = $request->user()->pdo_user_id;

            $this->hitungUlang($unit, $batch, $this->tabel('impor_baris', $id), $oleh);
            $batch = $this->batch($id);
            $hasil = $this->respons($unit, $batch);
            foreach ($hasil['temuan'] as $temuan) {
                if ($temuan['tingkat'] === 'galat' || $temuan['dikonfirmasi_pada'] === null) {
                    return [$hasil, true];
                }
            }

            $this->pengolahan->simpan($unit, $hasil['baris'], $hasil['ringkasan'], $oleh, $request->ip());
            $this->ubahBatch($batch, ['status' => 'disimpan'], $oleh);
            AuditLog::append('impor_batch', $id, 'simpan', ['status' => $batch->status], [
                'status' => 'disimpan', 'ringkasan' => $hasil['ringkasan'],
            ], $oleh, $request->ip());

            return [$this->respons($unit, $this->batch($id)), false];
        });

        if ($blokir) {
            $this->galat('Selesaikan galat dan konfirmasikan peringatan sebelum menyimpan.', $hasil);
        }

        return $hasil;
    }

    public function batalkan(Request $request, string $id): array
    {
        return DB::transaction(function () use ($request, $id): array {
            [$unit, $batch] = $this->konteks($request, $id, true);
            if ($batch->status === 'disimpan') {
                $this->galat('Impor yang sudah disimpan tidak dapat dibatalkan.');
            }
            if ($batch->status !== 'dibatalkan') {
                $oleh = $request->user()->pdo_user_id;
                $this->ubahBatch($batch, ['status' => 'dibatalkan'], $oleh);
                AuditLog::append('impor_batch', $id, 'batalkan', ['status' => $batch->status], ['status' => 'dibatalkan'], $oleh, $request->ip());
            }

            return $this->respons($unit, $this->batch($id));
        });
    }

    public function proses(string $id): void
    {
        $batch = DB::table('impor_batch')->where('id', $id)->first();
        if ($batch?->status !== 'diunggah') {
            return;
        }

        $path = tempnam(sys_get_temp_dir(), 'rkap-impor-');
        if ($path === false) {
            throw new RuntimeException('Berkas sementara impor tidak dapat dibuat.');
        }
        $sumber = null;
        $tujuan = null;
        try {
            $sumber = Storage::disk()->readStream($batch->berkas_s3_key);
            $tujuan = fopen($path, 'wb');
            if (! is_resource($sumber) || $tujuan === false || stream_copy_to_stream($sumber, $tujuan) === false) {
                throw new RuntimeException('Berkas sumber impor tidak dapat dibaca.');
            }
            fclose($tujuan);
            if (hash_file('sha256', $path) !== $batch->berkas_hash) {
                throw new RuntimeException('Isi berkas sumber impor tidak sesuai hash.');
            }
            $terbaca = $this->parser->baca($path, $batch->jenis_templat);
        } finally {
            if (is_resource($sumber)) {
                fclose($sumber);
            }
            if (is_resource($tujuan)) {
                fclose($tujuan);
            }
            unlink($path);
        }

        DB::transaction(function () use ($id, $terbaca): void {
            $batch = DB::table('impor_batch')->where('id', $id)->lockForUpdate()->first();
            if ($batch?->status !== 'diunggah') {
                return;
            }
            $unit = $this->unitBatch($batch);
            if ($terbaca['baris'] === [] && $terbaca['temuan'] === []) {
                $terbaca['temuan'][] = ['tingkat' => 'galat', 'kode' => 'ERR-IMP-01', 'pesan' => 'Tidak ada baris yang dapat diimpor.'];
            }
            $batch->temuan_parser = self::json($terbaca['temuan']);
            $oleh = $batch->oleh;
            $baris = [];
            foreach ($terbaca['baris'] as $row) {
                $baris[] = (object) (KonteksRkap::kolom($oleh) + [
                    'batch_id' => $id,
                    'lembar' => $row['lembar'],
                    'baris_excel' => $row['baris_excel'],
                    'urutan' => count($baris),
                    'data_mentah' => self::json($row['data_mentah']),
                    'temuan_parser' => self::json($row['temuan'] ?? []),
                    'pemetaan_manual' => self::json([]),
                ]);
            }
            $this->hitungUlang($unit, $batch, $baris, $oleh);
            AuditLog::append('impor_batch', $id, 'validasi', ['status' => 'diunggah'], [
                'status' => 'divalidasi', 'ringkasan' => self::urai($this->batch($id)->ringkasan),
            ], $oleh);
        });
    }

    public function catatKegagalan(string $id): void
    {
        DB::transaction(function () use ($id): void {
            $batch = DB::table('impor_batch')->where('id', $id)->lockForUpdate()->first();
            if ($batch?->status !== 'diunggah') {
                return;
            }
            $temuan = $this->temuan($batch, [
                'tingkat' => 'galat',
                'kode' => 'ERR-IMP-01',
                'pesan' => 'Berkas gagal diproses. Unggah ulang berkas XLSX yang valid.',
            ], null, $batch->oleh);
            DB::table('impor_temuan')->insert($temuan);
            $this->ubahBatch($batch, [
                'status' => 'divalidasi',
                'temuan_parser' => self::json([array_intersect_key($temuan, array_flip(['tingkat', 'kode', 'pesan']))]),
            ], $batch->oleh);
            AuditLog::append('impor_batch', $id, 'validasi_gagal', ['status' => 'diunggah'], ['status' => 'divalidasi'], $batch->oleh);
        });
    }

    private function hitungUlang(object $unit, object $batch, array $baris, string $oleh): void
    {
        $baris = array_values($baris);
        $mentah = [];
        $peta = [];
        $temuan = array_map(fn (array $t) => [$t, null], self::urai($batch->temuan_parser));
        foreach ($baris as $i => $row) {
            $mentah[$i] = [
                'lembar' => $row->lembar,
                'baris_excel' => $row->baris_excel,
                'data_mentah' => self::urai($row->data_mentah),
            ];
            $peta[$i] = self::urai($row->pemetaan_manual);
            foreach (self::urai($row->temuan_parser) as $t) {
                $temuan[] = [$t, $i];
            }
        }
        $pratinjau = $this->pengolahan->pratinjau($unit, $mentah, $peta);
        foreach ($pratinjau['temuan'] as $t) {
            $temuan[] = [$t, $t['index'] ?? null];
        }
        $lama = $this->tabel('impor_temuan', $batch->id);
        $sidikJari = static fn (array $t): string => self::json([
            $t['impor_baris_id'], $t['tingkat'], $t['kode'], $t['pesan'],
        ]);
        $temuanLama = [];
        foreach ($lama as $old) {
            $temuanLama[$sidikJari((array) $old)] = $old;
        }

        $rows = [];
        $berubah = [];
        foreach ($pratinjau['baris'] as $i => $hasil) {
            $row = $baris[$i];
            $pemetaan = $hasil['hasil_pemetaan'];
            $berubah[$i] = self::urai($row->hasil_pemetaan ?? null) != $pemetaan;
            $rows[] = [
                'id' => $row->id,
                'batch_id' => $row->batch_id,
                'lembar' => $row->lembar,
                'baris_excel' => $row->baris_excel,
                'urutan' => $row->urutan,
                'data_mentah' => $row->data_mentah,
                'temuan_parser' => $row->temuan_parser,
                'pemetaan_manual' => $row->pemetaan_manual,
                'hasil_pemetaan' => self::json($pemetaan),
                'total_excel' => $hasil['total_excel'],
                'total_hitung' => $hasil['total_hitung'],
                'selisih' => $hasil['selisih'],
                'created_at' => $row->created_at,
                'created_by' => $row->created_by,
                'updated_at' => now(),
                'updated_by' => $oleh,
            ];
        }
        foreach (array_chunk($rows, 500) as $potong) {
            DB::table('impor_baris')->upsert($potong, ['id'], [
                'pemetaan_manual', 'hasil_pemetaan', 'total_excel', 'total_hitung', 'selisih', 'updated_at', 'updated_by',
            ]);
        }

        $baru = [];
        $dipertahankan = [];
        foreach ($temuan as [$t, $i]) {
            $record = $this->temuan($batch, $t, $i === null ? null : $baris[$i]->id, $oleh);
            $sidik = $sidikJari($record);
            if (isset($baru[$sidik]) || (isset($temuanLama[$sidik]) && isset($dipertahankan[$temuanLama[$sidik]->id]))) {
                continue;
            }
            $old = $temuanLama[$sidik] ?? null;
            if ($old) {
                $dipertahankan[$old->id] = true;
                if ($i !== null && $berubah[$i] && $old->dikonfirmasi_pada !== null) {
                    DB::table('impor_temuan')->where('id', $old->id)->update([
                        'dikonfirmasi_oleh' => null, 'dikonfirmasi_pada' => null, 'updated_at' => now(), 'updated_by' => $oleh,
                    ]);
                }

                continue;
            }
            $baru[$sidik] = $record;
        }
        DB::table('impor_temuan')->whereIn('id', array_diff(array_keys($lama), array_keys($dipertahankan)))->delete();
        foreach (array_chunk($baru, 500) as $potong) {
            DB::table('impor_temuan')->insert(array_values($potong));
        }
        $this->ubahBatch($batch, [
            'status' => 'divalidasi',
            'temuan_parser' => $batch->temuan_parser,
            'ringkasan' => self::json($pratinjau['ringkasan']),
        ], $oleh);
    }

    private function temuan(object $batch, array $temuan, ?string $baris, string $oleh): array
    {
        return KonteksRkap::kolom($oleh) + [
            'batch_id' => $batch->id,
            'impor_baris_id' => $baris,
            'tingkat' => $temuan['tingkat'],
            'kode' => $temuan['kode'],
            'pesan' => $temuan['pesan'],
        ];
    }

    private function konteks(Request $request, string $id, bool $ubah = false): array
    {
        $batch = $this->batch($id);
        $unit = $this->unitBatch($batch);
        $unit = KonteksRkap::unit($request, $unit->rkap_versi_id, $unit->id, $ubah);
        if ($ubah) {
            $this->izinImpor($request, $unit, $batch->jenis_templat);
            $batch = $this->batch($id, true);
        }

        return [$unit, $batch];
    }

    private function izinImpor(Request $request, object $unit, string $jenis): void
    {
        abort_unless(AksesRkap::boleh($request->user(), 'impor', $unit->unit_ref), 403);
        if ($jenis === 'biaya_umum') {
            abort_unless(AksesRkap::boleh($request->user(), 'biaya-umum'), 403);
        }
    }

    private function unitBatch(object $batch): object
    {
        return DB::table('rkap_unit as u')->join('rkap_versi as v', 'v.id', '=', 'u.rkap_versi_id')
            ->join('tahun_anggaran as t', 't.id', '=', 'v.tahun_anggaran_id')
            ->select('u.*', 'v.tahun_anggaran_id', 'v.status as status_versi', 't.tahun')
            ->where('u.id', $batch->rkap_unit_id)->first();
    }

    private function batch(string $id, bool $kunci = false): object
    {
        $q = DB::table('impor_batch')->where('id', $id);
        $batch = ($kunci ? $q->lockForUpdate() : $q)->first();
        abort_unless($batch, 404);

        return $batch;
    }

    private function tabel(string $tabel, string $batch): array
    {
        return DB::table($tabel)->where('batch_id', $batch)->orderBy($tabel === 'impor_baris' ? 'urutan' : 'id')->get()->keyBy('id')->all();
    }

    private function ubahBatch(object $batch, array $data, string $oleh): void
    {
        DB::table('impor_batch')->where('id', $batch->id)->update($data + ['updated_at' => now(), 'updated_by' => $oleh]);
    }

    private function respons(object $unit, object $batch, bool $rincian = true): array
    {
        $info = array_intersect_key((array) $batch, array_flip([
            'id', 'rkap_unit_id', 'jenis_templat', 'nama_berkas', 'status', 'oleh', 'oleh_nama', 'pada',
        ])) + [
            'unit_kode' => $unit->unit_kode,
            'kebun_kode' => $unit->kebun_kode,
            'ringkasan' => self::urai($batch->ringkasan),
        ];
        if ($rincian) {
            $info['url_unduh_sumber'] = URL::temporarySignedRoute('rk.impor.unduh', now()->addDay(),
                ['batch' => $batch->id], absolute: false);
            $info['baris'] = array_values(array_map(static function (object $row): array {
                $data = array_intersect_key((array) $row, array_flip([
                    'id', 'lembar', 'baris_excel', 'total_excel', 'total_hitung', 'selisih',
                ]));

                return $data + ['data_mentah' => self::urai($row->data_mentah), 'hasil_pemetaan' => self::urai($row->hasil_pemetaan)];
            }, $this->tabel('impor_baris', $batch->id)));
            $info['temuan'] = array_values(array_map(static fn (object $t) => array_intersect_key((array) $t, array_flip([
                'id', 'impor_baris_id', 'tingkat', 'kode', 'pesan', 'dikonfirmasi_oleh', 'dikonfirmasi_pada',
            ])), $this->tabel('impor_temuan', $batch->id)));
        }

        return $info;
    }

    private function pastikanTervalidasi(object $batch): void
    {
        if ($batch->status !== 'divalidasi') {
            $this->galat('Impor belum tervalidasi atau tidak dapat diubah.');
        }
    }

    private function galat(string $pesan, array $details = []): never
    {
        throw new HttpResponseException(ApiResponse::error('ERR-IMP-00', $pesan, 422, $details));
    }

    private static function json(array $data): string
    {
        return json_encode($data, JSON_THROW_ON_ERROR | JSON_INVALID_UTF8_SUBSTITUTE);
    }

    private static function urai(?string $data): array
    {
        return $data === null ? [] : json_decode($data, true, flags: JSON_THROW_ON_ERROR);
    }
}
