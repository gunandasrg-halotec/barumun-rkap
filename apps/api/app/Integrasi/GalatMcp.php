<?php

namespace App\Integrasi;

use RuntimeException;

// ERR-MCP-01, ERR-MCP-02
final class GalatMcp extends RuntimeException
{
    public function __construct(public readonly int $http, public readonly bool $waktuHabis = false, public readonly bool $toolTidakAda = false)
    {
        parent::__construct(match (true) {
            $http === 502 => 'Jawaban MCP tidak sesuai skema.',
            $waktuHabis => 'Batas waktu panggilan MCP terlampaui.',
            default => 'MCP sumber tidak tersedia.',
        });
    }
}
