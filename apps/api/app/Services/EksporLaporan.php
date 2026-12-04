<?php

namespace App\Services;

use App\Jobs\BuatEksporLaporan;
use App\Models\PenggunaSesi;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use RuntimeException;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

// API-65, JOB-04, FR-LAP-04/07.
final class EksporLaporan
{
    public function __construct(private readonly LembarEksporRkap $lembar, private readonly TulisEksporRkap $tulis) {}

    public function buat(Request $request, array $input): string
    {
        $param = $input['parameter'];
        $tahun = (int) $param['tahun'];
        $user = $request->user();
        if ($input['laporan'] === 'rkap-unit') {
            $query = Request::create('/', 'GET', ['tahun' => $tahun]);
            $query->setUserResolver(fn () => $user);
            $versi = $param['versi'] ?? DB::table('rkap_versi as v')
                ->join('tahun_anggaran as t', 't.id', '=', 'v.tahun_anggaran_id')
                ->where('t.tahun', $tahun)->where('v.status', 'disahkan')->value('v.id');
            abort_unless($versi, 404);
            $unit = KonteksRkap::unit($query, $versi, $param['unit']);
            abort_unless((int) $unit->tahun === $tahun, 422);
            $param = ['tahun' => $tahun, 'versi' => $unit->rkap_versi_id, 'unit' => $unit->id];
        }
        $identitas = KonteksRkap::kolom($user->pdo_user_id);
        $id = $identitas['id'];
        DB::transaction(function () use ($identitas, $user, $input, $param, $request): void {
            DB::table('ekspor_laporan')->insert([
                ...$identitas, 'cakupan' => $this->cakupan($user), 'laporan' => $input['laporan'],
                'format' => $input['format'], 'parameter' => json_encode($param, JSON_THROW_ON_ERROR), 'status' => 'antre',
            ]);
            AuditLog::append('ekspor_laporan', $identitas['id'], 'ajukan', null,
                ['laporan' => $input['laporan'], 'format' => $input['format'], 'parameter' => $param],
                $user->pdo_user_id, $request->ip());
        });
        try {
            BuatEksporLaporan::dispatch($id);
        } catch (Throwable $e) {
            $this->gagal($id);
            report($e);
        }

        return $id;
    }

    public function proses(string $id): void
    {
        $q = DB::table('ekspor_laporan')->where('id', $id);
        if ((clone $q)->where('status', 'antre')->update(['status' => 'diproses', 'updated_at' => now()]) !== 1) {
            return;
        }
        $job = $q->first();
        $file = tempnam(sys_get_temp_dir(), 'rkap-ekspor-');
        if ($file === false) {
            throw new RuntimeException('Berkas sementara ekspor tidak dapat dibuat.');
        }
        try {
            $user = PenggunaSesi::query()->where('pdo_user_id', $job->created_by)->first();
            abort_unless($user && hash_equals($job->cakupan, $this->cakupan($user)), 403);
            $param = json_decode($job->parameter, true, 512, JSON_THROW_ON_ERROR);
            $request = Request::create('/', 'GET', $param);
            $request->setUserResolver(fn () => $user);
            // SRS-32/SRS-37: susunan lembar mengikuti jenis laporan.
            $data = match ($job->laporan) {
                'rkap-unit' => $this->lembar->unit($request, $param),
                'anggaran-tahunan' => $this->lembar->anggaranTahunan($request, $param),
                default => $this->lembar->arusKas($request, $param),
            };
            $nama = match ($job->laporan) {
                'rkap-unit' => 'Anggaran unit',
                'anggaran-tahunan' => 'Anggaran Tahunan',
                default => 'Arus kas bulanan',
            };
            $this->tulis->buat($file, $job->format, 'RKAP '.$param['tahun'].' - '.$nama, $data);
            $dibaca = fopen($file, 'rb');
            if ($dibaca === false) {
                throw new RuntimeException('Berkas ekspor tidak dapat dibaca.');
            }
            try {
                if (! Storage::disk()->put($this->path($job), $dibaca, 'private')) {
                    throw new RuntimeException('Berkas ekspor tidak dapat disimpan.');
                }
            } finally {
                fclose($dibaca);
            }
            DB::transaction(function () use ($q, $job): void {
                $q->update(['status' => 'selesai', 'kedaluwarsa_pada' => now()->addDay(), 'updated_at' => now()]);
                AuditLog::append('ekspor_laporan', $job->id, 'selesai', null, null, $job->created_by);
            });
        } finally {
            unlink($file);
        }
    }

    public function gagal(string $id): void
    {
        DB::table('ekspor_laporan')->where('id', $id)->whereIn('status', ['antre', 'diproses'])
            ->update(['status' => 'gagal', 'updated_at' => now()]);
    }

    public function status(PenggunaSesi $user, string $id): array
    {
        $job = $this->berkas($user, $id);
        $batas = $job->kedaluwarsa_pada ? CarbonImmutable::parse($job->kedaluwarsa_pada) : null;

        return ['id' => $job->id, 'status' => $job->status, 'format' => $job->format,
            'url_unduh' => $job->status === 'selesai' && $batas?->isFuture()
                ? URL::temporarySignedRoute('rk.ekspor.unduh', $batas, ['id' => $job->id], absolute: false) : null,
            'kedaluwarsa_pada' => $batas?->toIso8601String()];
    }

    public function unduh(PenggunaSesi $user, string $id): StreamedResponse
    {
        $job = $this->berkas($user, $id);
        abort_unless($job->status === 'selesai' && $job->kedaluwarsa_pada && CarbonImmutable::parse($job->kedaluwarsa_pada)->isFuture(), 404);
        $disk = Storage::disk();
        $path = $this->path($job);
        abort_unless($disk->exists($path), 404);
        $mime = $job->format === 'pdf' ? 'application/pdf' : 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet';

        return $disk->download($path, "RKAP-{$job->laporan}.{$job->format}", ['Content-Type' => $mime, 'Cache-Control' => 'private, no-store']);
    }

    private function berkas(PenggunaSesi $user, string $id): object
    {
        $job = DB::table('ekspor_laporan')->where('id', $id)->where('created_by', $user->pdo_user_id)->first();
        abort_unless($job && hash_equals($job->cakupan, $this->cakupan($user)), 404);

        return $job;
    }

    private function cakupan(PenggunaSesi $user): string
    {
        $refs = $user->unit_refs ?? [];
        sort($refs);

        return hash('sha256', json_encode([$user->peran, $refs], JSON_THROW_ON_ERROR));
    }

    private function path(object $job): string
    {
        return "ekspor/{$job->id}.{$job->format}";
    }
}
