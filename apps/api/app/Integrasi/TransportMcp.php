<?php

namespace App\Integrasi;

// SRS-20
interface TransportMcp
{
    public function panggil(string $server, string $tool, array $argumen, float $timeout): mixed;
}
