<?php
declare(strict_types=1);

require_once __DIR__ . '/lib.php';

function stats_get_pdo(array $config): PDO
{
    return new PDO(
        'mysql:host=' . (string)($config['db_host'] ?? '127.0.0.1') . ';dbname=' . (string)($config['db_name'] ?? '') . ';charset=utf8mb4',
        (string)($config['db_user'] ?? ''),
        (string)($config['db_pass'] ?? ''),
        [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false
        ]
    );
}

function stats_client_ip(): string
{
    $ip = getString($_SERVER, 'REMOTE_ADDR', '', false);
    if ($ip === '') {
        return '';
    }
    // Базовая нормализация/проверка типа значения.
    if (filter_var($ip, FILTER_VALIDATE_IP)) {
        return $ip;
    }
    return substr($ip, 0, 45);
}

function stats_user_agent(): string
{
    $ua = getString($_SERVER, 'HTTP_USER_AGENT', '', true);
    if (mb_strlen($ua) > 255) {
        $ua = mb_substr($ua, 0, 255);
    }
    return $ua;
}

function stats_session_id(): string
{
    if (session_status() === PHP_SESSION_ACTIVE) {
        return (string)session_id();
    }
    return '';
}

function stats_ensure_table(PDO $pdo): void
{
    $pdo->exec(
        "CREATE TABLE IF NOT EXISTS site_events (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            event_type VARCHAR(40) NOT NULL,
            page VARCHAR(255) NOT NULL DEFAULT '',
            user_id BIGINT UNSIGNED NULL,
            session_id VARCHAR(128) NOT NULL DEFAULT '',
            ip VARCHAR(45) NOT NULL DEFAULT '',
            user_agent VARCHAR(255) NOT NULL DEFAULT '',
            meta_json TEXT NULL,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            KEY idx_events_created (created_at),
            KEY idx_events_type_created (event_type, created_at),
            KEY idx_events_page_created (page, created_at),
            KEY idx_events_user_created (user_id, created_at)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
    );
}

function stats_log_event(PDO $pdo, string $eventType, string $page = '', array $meta = [], ?int $userId = null): void
{
    try {
        stats_ensure_table($pdo);

        $allowedTypes = [
            'page_view',
            'login',
            'logout',
            'register',
            'profile_update',
            'password_reset_request',
            'password_reset_complete',
            'admin_action',
            'catalog_filter',
            'contact_submit'
        ];

        if (!in_array($eventType, $allowedTypes, true)) {
            $eventType = 'page_view';
        }

        $page = trim($page);
        if (mb_strlen($page) > 255) {
            $page = mb_substr($page, 0, 255);
        }

        if ($userId === null) {
            $sessionUserId = getInt($_SESSION, 'user_id', 0, 1);
            $userId = $sessionUserId > 0 ? $sessionUserId : null;
        }

        $metaJson = null;
        if (!empty($meta)) {
            $metaJson = json_encode($meta, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            if (!is_string($metaJson)) {
                $metaJson = null;
            }
        }

        $stmt = $pdo->prepare(
            'INSERT INTO site_events (event_type, page, user_id, session_id, ip, user_agent, meta_json, created_at)
             VALUES (?, ?, ?, ?, ?, ?, ?, NOW())'
        );
        $stmt->execute([
            $eventType,
            $page,
            $userId,
            stats_session_id(),
            stats_client_ip(),
            stats_user_agent(),
            $metaJson
        ]);
    } catch (Throwable $e) {
        // Сбор статистики не должен ломать работу сайта.
    }
}

function stats_clean_date(string $value): string
{
    $value = trim($value);
    if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $value)) {
        return $value;
    }
    return '';
}
