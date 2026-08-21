<?php

// Documentação leiga: documentacao-leiga/laravel/07_CONFIG.md

$projectRoot = dirname(__DIR__, 2);
$developmentEngine = $projectRoot . DIRECTORY_SEPARATOR . 'backend' . DIRECTORY_SEPARATOR . 'app'
    . DIRECTORY_SEPARATOR . 'scanners.py';
$packagedEngine = base_path('extras' . DIRECTORY_SEPARATOR . 'backend' . DIRECTORY_SEPARATOR . 'vulnix-sast.exe');
$bundledPython = $projectRoot . DIRECTORY_SEPARATOR . '.build' . DIRECTORY_SEPARATOR . 'tools'
    . DIRECTORY_SEPARATOR . 'python' . DIRECTORY_SEPARATOR . (PHP_OS_FAMILY === 'Windows' ? 'python.exe' : 'bin/python3');

return [
    'api_url' => env('VULNIX_API_URL', 'http://127.0.0.1:8001'),

    'sast' => [
        // O motor é parte do Vulnix. Overrides existem apenas para desenvolvimento/testes.
        'engine_path' => env(
            'VULNIX_SAST_ENGINE',
            is_file($packagedEngine) ? $packagedEngine : $developmentEngine
        ),
        'python_path' => env('VULNIX_SAST_PYTHON', is_file($bundledPython) ? $bundledPython : 'python'),
        'timeout' => (int) env('VULNIX_SAST_TIMEOUT', 7200),
    ],
];
