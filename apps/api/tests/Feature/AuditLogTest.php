<?php

namespace Tests\Feature;

use App\Services\AuditLog;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

// ENT-34, NFR-04
final class AuditLogTest extends TestCase
{
    use DatabaseMigrations;

    protected function beforeRefreshingDatabase(): void
    {
        $this->withoutMockingConsoleOutput();
    }

    public function test_ent34_append_records_before_after_and_actor(): void
    {
        $objekId = (string) Str::orderedUuid();
        $oleh = (string) Str::orderedUuid();

        $id = AuditLog::append('contoh', $objekId, 'ubah', ['nama' => 'Lama'], ['nama' => 'Baru'], $oleh, '127.0.0.1');
        $log = DB::table('audit_log')->find($id);

        self::assertTrue(Str::isUuid($log->id));
        self::assertSame($objekId, $log->objek_id);
        self::assertSame('ubah', $log->aksi);
        self::assertSame(['nama' => 'Lama'], json_decode($log->sebelum, true, flags: JSON_THROW_ON_ERROR));
        self::assertSame(['nama' => 'Baru'], json_decode($log->sesudah, true, flags: JSON_THROW_ON_ERROR));
        self::assertSame($oleh, $log->oleh);
        self::assertSame('127.0.0.1', $log->ip);
        self::assertNotNull($log->pada);
    }

    #[DataProvider('mutasi')]
    public function test_ent34_postgresql_refuses_mutation(string $sql): void
    {
        AuditLog::append('contoh', (string) Str::orderedUuid(), 'buat');

        $this->expectException(QueryException::class);
        $this->expectExceptionCode('55000');

        DB::statement($sql);
    }

    public static function mutasi(): array
    {
        return [
            'ubah' => ["UPDATE audit_log SET aksi = 'ubah'"],
            'hapus' => ['DELETE FROM audit_log'],
            'truncate' => ['TRUNCATE TABLE audit_log'],
        ];
    }
}
