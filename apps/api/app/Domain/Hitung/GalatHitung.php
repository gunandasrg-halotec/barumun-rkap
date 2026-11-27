<?php

namespace App\Domain\Hitung;

use DomainException;

final class GalatHitung extends DomainException
{
    public function __construct(public readonly string $kode, string $pesan)
    {
        parent::__construct($pesan);
    }
}
