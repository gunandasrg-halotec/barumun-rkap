<?php

namespace App\Auth;

use App\Http\ApiResponse;
use App\Models\PenggunaFake;
use App\Models\PenggunaSesi;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Validator;

// SRS-05/06, PDO-API-01, JOB-03
final class Otentikasi
{
    public static function fakeAktif(): bool
    {
        return config('rkap_auth.driver') === 'fake' && app()->environment(['local', 'testing']);
    }

    public static function namaToken(): string
    {
        return self::fakeAktif() ? 'RKAP fake' : 'RKAP PDO';
    }

    /** @return array{PenggunaSesi, string} */
    public function login(string $email, string $password): array
    {
        $local = DB::table('admin_lokal')->where('email', strtolower($email))->first();
        if ($local && (strlen($password) > 72 || ! Hash::check($password, $local->password_hash))) {
            throw $this->kredensialSalah();
        }
        [$id, $identitas] = match (true) {
            (bool) $local => [$local->id, ['nama' => 'Admin RKAP', 'email' => $local->email, 'peran' => 'ADMIN', 'unit_refs' => []]],
            self::fakeAktif() => $this->loginFake($email, $password),
            config('rkap_auth.driver') === 'pdo' => $this->loginPdo($email, $password),
            default => throw $this->pdoTidakTersedia(),
        };

        return DB::transaction(function () use ($id, $identitas, $local): array {
            $sesi = PenggunaSesi::query()->firstOrCreate(
                ['pdo_user_id' => $id],
                [...$identitas, 'diperbarui_pada' => now()],
            );
            $sesi = PenggunaSesi::query()->lockForUpdate()->findOrFail($sesi->id);

            if ($sesi->cakupanBasi() && ! self::fakeAktif()) {
                // Jangan hidupkan kembali token dari cakupan PDO yang sudah kedaluwarsa.
                $sesi->tokens()->delete();
            }

            $sesi->update([...$identitas, 'diperbarui_pada' => now()]);

            return [$sesi, $sesi->createToken($local ? 'RKAP lokal' : self::namaToken(), expiresAt: now()->addHours(8))->plainTextToken];
        });
    }

    public function segarkan(PenggunaSesi $sesi): bool
    {
        if (! self::fakeAktif()) {
            $token = config('rkap_auth.access_token');
            if (config('rkap_auth.driver') !== 'pdo' || ! is_string($token) || $token === '') {
                return false;
            }
            try {
                $response = $this->klienPdo()->withToken($token)->get('/api/v1/integration/users/'.$sesi->pdo_user_id.'/access');
                if (! $response->successful() || $response->json('success') !== true) {
                    return false;
                }
                [$id, $profil] = $this->identitasPdo($response->json('data'));
                if ($id !== $sesi->pdo_user_id) {
                    return false;
                }
                $sesi->update([...$profil, 'diperbarui_pada' => now()]);

                return true;
            } catch (ConnectionException|HttpResponseException) {
                return false;
            }
        }

        $fake = PenggunaFake::find($sesi->pdo_user_id);
        $identitas = $fake ? self::terapkanPeranRkap($fake->identitas()) : null;
        if ($fake === null || ! $fake->aktif || Peran::tryFrom($identitas['peran']) === null) {
            $sesi->tokens()->delete();

            return false;
        }

        $sesi->update([...$identitas, 'diperbarui_pada' => now()]);

        return true;
    }

    private function loginFake(string $email, string $password): array
    {
        $fake = PenggunaFake::query()->where('email', strtolower($email))->first();
        // Bcrypt membatasi input ke 72 byte. Jangan terima kata sandi hasil truncation.
        if ($fake === null || strlen($password) > 72 || ! Hash::check($password, $fake->kata_sandi)) {
            throw $this->kredensialSalah();
        }
        $identitas = self::terapkanPeranRkap($fake->identitas());
        if (! $fake->aktif || Peran::tryFrom($identitas['peran']) === null) {
            throw $this->aksesDitolak();
        }

        return [$fake->id, $identitas];
    }

    private function klienPdo(): PendingRequest
    {
        $url = rtrim((string) config('rkap_auth.pdo_url'), '/');
        $scheme = parse_url($url, PHP_URL_SCHEME);
        if (! filter_var($url, FILTER_VALIDATE_URL)
            || parse_url($url, PHP_URL_USER) !== null
            || parse_url($url, PHP_URL_QUERY) !== null
            || parse_url($url, PHP_URL_FRAGMENT) !== null
            || ($scheme !== 'https' && ! ($scheme === 'http' && app()->environment(['local', 'testing'])))) {
            throw $this->pdoTidakTersedia();
        }

        return Http::baseUrl($url)->acceptJson()->timeout(8)->connectTimeout(3)->withoutRedirecting();

    }

    private function loginPdo(string $email, string $password): array
    {
        $klien = $this->klienPdo();
        try {
            $login = $klien->post('/api/v1/auth/login', ['email' => $email, 'password' => $password]);
            if ($login->status() === 401) {
                throw $this->kredensialSalah();
            }
            $token = $login->json('data.access_token') ?? $login->json('data.token');
            if (! $login->successful() || $login->json('success') !== true
                || ! is_string($token) || ! preg_match('/\A[^\s\x00-\x1f\x7f]+\z/', $token)) {
                throw $this->pdoTidakTersedia();
            }

            $whoami = $klien->withToken($token)->get('/api/v1/integration/whoami');
            $legacy = $whoami->status() === 404;
            if ($legacy) {
                $whoami = $klien->withToken($token)->get('/api/v1/auth/me');
            }
            if (! $whoami->successful() || $whoami->json('success') !== true) {
                throw $this->pdoTidakTersedia();
            }
            $data = $whoami->json('data');
            if ($legacy && is_array($data)) {
                $data['name'] = $data['full_name'] ?? null;
                $data['role_code'] = $data['role']['code'] ?? null;
                $data['unit_ids'] = array_values(array_filter([
                    $data['plantation_unit']['id'] ?? null,
                    $data['linked_plantation_unit']['id'] ?? null,
                ], static fn ($id) => $id !== null));
            }
        } catch (ConnectionException) {
            // Jangan laporkan body/headers yang dapat mengandung kredensial PDO.
            throw $this->pdoTidakTersedia();
        }

        return $this->identitasPdo($data);
    }

    private function identitasPdo(mixed $data): array
    {
        $validator = Validator::make(is_array($data) ? $data : [], [
            'id' => ['required', 'uuid'],
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255'],
            'role_code' => ['required', 'string'],
            'unit_ids' => ['present', 'array', 'list'],
            'unit_ids.*' => ['uuid'],
            'is_active' => ['required', 'boolean:strict'],
        ]);

        if ($validator->fails()) {
            throw $this->pdoTidakTersedia();
        }
        $identitas = self::terapkanPeranRkap([
            'nama' => $data['name'],
            'email' => $data['email'],
            'peran' => $data['role_code'],
            'unit_refs' => array_values(array_unique(array_map('strtolower', $data['unit_ids']))),
        ]);
        if (! $data['is_active'] || Peran::tryFrom($identitas['peran']) === null) {
            throw $this->aksesDitolak();
        }

        return [strtolower($data['id']), $identitas];
    }

    /**
     * Peran tambahan RKAP (Staff Agronomi). Login tetap lewat akun PDO; bila Admin RKAP menetapkan
     * peran tambahan untuk email ini, RKAP memakai peran dan unit dari `peran_rkap`, bukan dari PDO.
     * Akun PDO yang dinonaktifkan tetap ditolak.
     *
     * @param  array{nama: string, email: string, peran: string, unit_refs: list<string>}  $identitas
     * @return array{nama: string, email: string, peran: string, unit_refs: list<string>}
     */
    public static function terapkanPeranRkap(array $identitas): array
    {
        $baris = DB::table('peran_rkap')->where('email', strtolower($identitas['email']))->first();
        if ($baris === null || ! in_array($baris->peran, Peran::PERAN_TAMBAHAN_RKAP, true)) {
            return $identitas;
        }

        return [...$identitas, 'peran' => $baris->peran,
            'unit_refs' => array_values(array_map('strtolower', json_decode($baris->unit_refs, true) ?: []))];
    }

    private function kredensialSalah(): HttpResponseException
    {
        return new HttpResponseException(ApiResponse::error('ERR-AUTH-01', 'Email atau kata sandi salah.', 401));
    }

    private function aksesDitolak(): HttpResponseException
    {
        return new HttpResponseException(ApiResponse::error('ERR-AUTH-02', 'Peran PDO tidak memiliki akses RKAP.', 403));
    }

    private function pdoTidakTersedia(): HttpResponseException
    {
        return new HttpResponseException(ApiResponse::error('ERR-HTTP-503', 'Autentikasi tidak tersedia.', 503));
    }
}
