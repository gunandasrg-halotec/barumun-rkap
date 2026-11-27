<?php

// SRS-35: IP proxy eksplisit, tanpa wildcard atau jaringan luas.
return [
    'proxy' => array_values(array_filter(
        array_map(trim(...), explode(',', (string) env('RKAP_TRUSTED_PROXIES', ''))),
        fn (string $ip) => filter_var($ip, FILTER_VALIDATE_IP) !== false,
    )),
];
