<?php

namespace Tests\Feature;

use App\Models\Concerns\MembatasiUnit;
use App\Models\PenggunaSesi;
use App\Otorisasi\AksesRkap;
use Illuminate\Database\Eloquent\Model;
use Tests\TestCase;

// SRS-06..08, IS-03
final class AksesRkapTest extends TestCase
{
    public function test_srs06_matriks_peran(): void
    {
        // Manajer Kebun berkedudukan di HO dan lintas unit, seperti Manajer Keuangan (X-07):
        // PDO tidak mengirim unit_ids untuk peran HO, jadi cakupannya tidak boleh dibatasi.
        $manajer = $this->pengguna('MANAJER_KEBUN');
        self::assertTrue(AksesRkap::boleh($manajer, 'susun', 'unit-1'));
        self::assertTrue(AksesRkap::boleh($manajer, 'susun', 'unit-2'));
        self::assertTrue(AksesRkap::boleh($manajer, 'areal', 'unit-2'));
        self::assertFalse(AksesRkap::boleh($manajer, 'harga', 'unit-1'));
        self::assertFalse(AksesRkap::boleh($manajer, 'setujui'));

        $keuangan = $this->pengguna('MANAJER_KEUANGAN');
        self::assertTrue(AksesRkap::boleh($keuangan, 'baca', 'unit-2'));
        self::assertTrue(AksesRkap::boleh($keuangan, 'ajukan'));
        self::assertFalse(AksesRkap::boleh($keuangan, 'setujui'));

        $admin = $this->pengguna('ADMIN');
        self::assertTrue(AksesRkap::boleh($admin, 'pengaturan'));
        self::assertFalse(AksesRkap::boleh($admin, 'susun', 'unit-1'));

        // Staff Agronomi (peran tambahan RKAP): wewenang Manajer Kebun pada unitnya, tanpa persetujuan.
        $agronomi = $this->pengguna('STAFF_AGRONOMI');
        foreach (['susun', 'impor', 'usul-revisi', 'areal', 'rkb', 'norma'] as $aksi) {
            self::assertTrue(AksesRkap::boleh($agronomi, $aksi, 'unit-1'), $aksi);
            self::assertFalse(AksesRkap::boleh($agronomi, $aksi, 'unit-2'), $aksi.' di luar unit');
        }
        foreach (['setujui', 'tolak', 'ajukan', 'harga', 'pengguna'] as $aksi) {
            self::assertFalse(AksesRkap::boleh($agronomi, $aksi, 'unit-1'), $aksi);
        }
        self::assertTrue(AksesRkap::boleh($admin, 'pengguna'));
        self::assertFalse(AksesRkap::boleh($keuangan, 'pengguna'));

        foreach (['ASISTEN_KEBUN', 'KERANI', 'STAFF_KEUANGAN', 'STAFF_PURCHASING'] as $peran) {
            $pembaca = $this->pengguna($peran);
            self::assertTrue(AksesRkap::boleh($pembaca, 'baca', 'unit-1'));
            self::assertSame(in_array($peran, ['STAFF_KEUANGAN', 'STAFF_PURCHASING'], true), AksesRkap::boleh($pembaca, 'baca', 'unit-2'));
            self::assertFalse(AksesRkap::boleh($pembaca, 'impor', 'unit-1'));
        }
    }

    public function test_srs07_scope_tanpa_identitas_menolak_dan_scope_unit_diterapkan(): void
    {
        $model = new class extends Model
        {
            use MembatasiUnit;

            protected $table = 'uji_akses_unit';
        };

        self::assertStringContainsString('0 = 1', $model->newQuery()->toSql());
        $this->actingAs($this->pengguna('KERANI'), 'sanctum');
        $query = $model->newQuery();
        self::assertStringContainsString('"uji_akses_unit"."unit_id" in (?)', $query->toSql());
        self::assertSame(['unit-1'], $query->getBindings());

        $this->actingAs($this->pengguna('ADMIN'), 'sanctum');
        self::assertStringNotContainsString('where', $model->newQuery()->toSql());
    }

    public function test_srs08_direktur_tidak_bisa_menyetujui_versi_sendiri(): void
    {
        $direktur = $this->pengguna('DIREKTUR_OPERASIONAL');
        self::assertTrue(AksesRkap::boleh($direktur, 'setujui'));
        self::assertSame('ERR-APR-02', AksesRkap::kodeGalatPersetujuanSendiri($direktur, 'pdo-1'));
        self::assertNull(AksesRkap::kodeGalatPersetujuanSendiri($direktur, 'pdo-2'));
    }

    private function pengguna(string $peran): PenggunaSesi
    {
        return (new PenggunaSesi)->forceFill([
            'pdo_user_id' => 'pdo-1',
            'peran' => $peran,
            'unit_refs' => ['unit-1'],
        ]);
    }
}
