<?php

return [
    'token' => env('RKAP_INTERNAL_TOKEN'),
    'whatsapp' => [
        'url' => env('RKAP_WA_URL'),
        'username' => env('RKAP_WA_USERNAME'),
        'password' => env('RKAP_WA_PASSWORD'),
        'device_id' => env('RKAP_WA_DEVICE_ID'),
        'direktur_operasional' => env('RKAP_WA_DIREKTUR_OPERASIONAL'),
        'direktur_keuangan' => env('RKAP_WA_DIREKTUR_KEUANGAN'),
        'manajer_keuangan' => env('RKAP_WA_MANAJER_KEUANGAN'),
    ],
];
