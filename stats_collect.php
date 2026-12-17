<?php
declare(strict_types=1);

require_once __DIR__ . '/lib.php';
require_once __DIR__ . '/stats_lib.php';

$configFile = __DIR__ . '/config.php';
$config = require (is_file($configFile) ? $configFile : __DIR__ . '/config.example.php');

ini_set('session.use_strict_mode', '1');
ini_set('session.use_only_cookies', '1');
session_set_cookie_params([
    'lifetime' => 0,
    'path' => '/',
    'secure' => (bool)($config['secure_cookie'] ?? false),
    'httponly' => true,
    'samesite' => 'Lax'
]);
if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
}

header('Content-Type: application/json; charset=utf-8');
header('X-Content-Type-Options: nosniff');
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');

try {
    $pdo = stats_get_pdo($config);
    stats_ensure_table($pdo);

    $requestMethod = getString($_SERVER, 'REQUEST_METHOD', 'GET', false);
    if ($requestMethod !== 'POST') {
        http_response_code(405);
        echo json_encode(['ok' => false, 'message' => 'Метод не поддерживается.'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        exit;
    }

    $eventType = getString($_POST, 'event_type', 'page_view');
    $page = getString($_POST, 'page', '');
    if ($page === '') {
        $page = getString($_SERVER, 'HTTP_REFERER', '');
    }

    $meta = [];
    $metaRaw = getString($_POST, 'meta', '', false);
    if ($metaRaw !== '') {
        $decoded = json_decode($metaRaw, true);
        if (is_array($decoded)) {
            // Ограничиваем размер/тип метаданных.
            foreach ($decoded as $k => $v) {
                if (!is_string($k)) {
                    continue;
                }
                if (is_scalar($v) || $v === null) {
                    $meta[$k] = $v;
                }
                if (count($meta) >= 10) {
                    break;
                }
            }
        }
    }

    // Разрешаем клиенту логировать только безопасные типы событий.
    $clientAllowed = ['page_view', 'catalog_filter', 'contact_submit'];
    if (!in_array($eventType, $clientAllowed, true)) {
        $eventType = 'page_view';
    }

    stats_log_event($pdo, $eventType, $page, $meta);
    echo json_encode(['ok' => true], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
} catch (Throwable $e) {
    http_response_code(200);
    echo json_encode(['ok' => false], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
}
