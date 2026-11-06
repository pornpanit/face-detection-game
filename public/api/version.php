<?php
// GET /api/version.php — which version is deployed?
declare(strict_types=1);

$gitHash = 'unknown';
$gitDate = 'unknown';
$gitMsg = 'unknown';

$dir = dirname(__DIR__, 2);  // repo root
$hash = trim((string) shell_exec("cd {$dir} && git rev-parse --short HEAD 2>/dev/null"));
if ($hash) {
    $gitHash = $hash;
    $gitDate = trim((string) shell_exec("cd {$dir} && git log -1 --format='%ai' 2>/dev/null"));
    $gitMsg = trim((string) shell_exec("cd {$dir} && git log -1 --format='%s' 2>/dev/null"));
}

header('Content-Type: application/json; charset=utf-8');
echo json_encode([
    'ok' => true,
    'version' => $gitHash,
    'deployed_at' => $gitDate,
    'message' => $gitMsg,
    'environment' => ($_SERVER['SERVER_PORT'] ?? '') === '8090' ? 'dev' : 'production',
], JSON_UNESCAPED_UNICODE);
