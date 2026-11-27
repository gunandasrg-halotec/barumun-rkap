<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

// ENT-31, NFR-10
final class McpCallLog extends Model
{
    use HasUuids;

    protected $table = 'mcp_call_log';

    protected $fillable = ['server', 'tool', 'argumen', 'durasi_ms', 'status', 'pesan_galat', 'pada'];

    protected function casts(): array
    {
        return ['argumen' => 'object', 'pada' => 'immutable_datetime'];
    }

    public function newUniqueId(): string
    {
        return (string) Str::orderedUuid();
    }
}
