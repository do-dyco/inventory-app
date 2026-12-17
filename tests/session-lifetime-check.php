<?php

// Run: php tests/session-lifetime-check.php
// Regression: idle session default must be 30 days (43,200 minutes).
$fail = function (string $m) {
    throw new RuntimeException($m);
};
$cfg = file_get_contents(__DIR__.'/../config/session.php');
str_contains($cfg, "env('SESSION_LIFETIME', 43200)")
    || $fail('config/session.php default is not 43200.');
$env = parse_ini_file(__DIR__.'/../.env.example');
(($env['SESSION_LIFETIME'] ?? 0) == 43200)
    || $fail('.env.example SESSION_LIFETIME is not 43200.');
echo "PASS: session lifetime default is 30 days (43,200 minutes).\n";
