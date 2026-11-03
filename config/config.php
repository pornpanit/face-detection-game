<?php
// Runtime configuration. Credentials come from environment variables in
// production (set in the php-fpm pool); local dev falls back to the machine's
// secrets file (/home/lab/face-detection/secrets/db_credentials.json).
$local = is_file('/home/lab/face-detection/secrets/db_credentials.json')
    ? json_decode((string) file_get_contents('/home/lab/face-detection/secrets/db_credentials.json'), true)
    : [];
return [
    'research' => [
        'dsn'  => 'pgsql:host=127.0.0.1;port=5432;dbname=facedetect',
        'user' => getenv('RESEARCH_DB_USER') ?: ($local['research_db']['user'] ?? 'facedetect'),
        'pass' => getenv('RESEARCH_DB_PASS') ?: ($local['research_db']['password'] ?? ''),
    ],
    'prize' => [
        'dsn'  => 'pgsql:host=127.0.0.1;port=5432;dbname=facedetect_prize',
        'user' => getenv('PRIZE_DB_USER') ?: ($local['prize_db']['user'] ?? 'prize_admin'),
        'pass' => getenv('PRIZE_DB_PASS') ?: ($local['prize_db']['password'] ?? ''),
    ],
    'manifest' => dirname(__DIR__) . '/public/assets/pool_manifest.csv',
    'window_minutes' => 30,
    'admin_pw' => getenv('ADMIN_PW') ?: ($local['admin_pw'] ?? 'adminlocal'),
];
