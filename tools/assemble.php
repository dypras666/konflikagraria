<?php

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    fwrite(STDERR, "Script ini hanya untuk dijalankan melalui CLI.\n");
    exit(1);
}

require_once dirname(__DIR__) . '/src/bootstrap.php';

use App\Build\StaticAssembler;
use App\Config\AppConfig;

$toolsDir = rtrim($argv[1] ?? __DIR__, '/\\');
$config = new AppConfig(dirname($toolsDir));
$assembler = new StaticAssembler($config, $toolsDir);
$result = $assembler->build();

echo "Build statis PHP selesai (versi {$result['version']}, {$result['buildDate']}).\n";
