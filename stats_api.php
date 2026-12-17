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
    if ($requestMethod !== 'GET') {
        http_response_code(405);
        echo json_encode(['ok' => false, 'message' => 'Метод не поддерживается.'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        exit;
    }

    $currentUserId = getInt($_SESSION, 'user_id', 0, 1);
    $isAdmin = false;
    if ($currentUserId > 0) {
        $q = $pdo->prepare('SELECT is_admin FROM users WHERE id = ? LIMIT 1');
        $q->execute([$currentUserId]);
        $isAdmin = ((int)$q->fetchColumn() === 1);
    }

    if (!$isAdmin) {
        http_response_code(403);
        echo json_encode(['ok' => false, 'message' => 'Доступ запрещён.'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        exit;
    }

    $dateFrom = stats_clean_date(getString($_GET, 'date_from', ''));
    $dateTo = stats_clean_date(getString($_GET, 'date_to', ''));
    $groupBy = getString($_GET, 'group_by', 'day');
    $pageFilter = getString($_GET, 'page', '');
    $limit = getInt($_GET, 'limit', 30, 1, 200);
    $offset = getInt($_GET, 'offset', 0, 0, 100000);

    $allowedGroupBy = ['day', 'week', 'month', 'page', 'event_type'];
    if (!in_array($groupBy, $allowedGroupBy, true)) {
        $groupBy = 'day';
    }

    $where = [];
    $params = [];

    if ($dateFrom !== '') {
        $where[] = 'created_at >= :date_from';
        $params[':date_from'] = $dateFrom . ' 00:00:00';
    }
    if ($dateTo !== '') {
        $where[] = 'created_at <= :date_to';
        $params[':date_to'] = $dateTo . ' 23:59:59';
    }
    if ($pageFilter !== '') {
        $where[] = 'page = :page';
        $params[':page'] = $pageFilter;
    }

    $whereSql = $where ? ('WHERE ' . implode(' AND ', $where)) : '';

    $totalStmt = $pdo->prepare("SELECT COUNT(*) FROM site_events $whereSql");
    $totalStmt->execute($params);
    $totalEvents = (int)$totalStmt->fetchColumn();

    $summary = [
        'total_events' => $totalEvents,
        'unique_sessions' => 0,
        'unique_users' => 0,
        'unique_ips' => 0
    ];

    $summaryStmt = $pdo->prepare(
        "SELECT
            COUNT(DISTINCT NULLIF(session_id, '')) AS unique_sessions,
            COUNT(DISTINCT user_id) AS unique_users,
            COUNT(DISTINCT NULLIF(ip, '')) AS unique_ips
         FROM site_events $whereSql"
    );
    $summaryStmt->execute($params);
    $summaryRow = $summaryStmt->fetch();
    if (is_array($summaryRow)) {
        $summary['unique_sessions'] = (int)($summaryRow['unique_sessions'] ?? 0);
        $summary['unique_users'] = (int)($summaryRow['unique_users'] ?? 0);
        $summary['unique_ips'] = (int)($summaryRow['unique_ips'] ?? 0);
    }

    if ($groupBy === 'page') {
        $groupExpr = "CASE WHEN page = '' THEN '(без страницы)' ELSE page END";
        $groupLabel = 'page';
        $orderSql = 'events_count DESC, group_key ASC';
    } elseif ($groupBy === 'event_type') {
        $groupExpr = 'event_type';
        $groupLabel = 'event_type';
        $orderSql = 'events_count DESC, group_key ASC';
    } elseif ($groupBy === 'week') {
        $groupExpr = "DATE_FORMAT(created_at, '%x-W%v')";
        $groupLabel = 'week';
        $orderSql = 'group_key DESC';
    } elseif ($groupBy === 'month') {
        $groupExpr = "DATE_FORMAT(created_at, '%Y-%m')";
        $groupLabel = 'month';
        $orderSql = 'group_key DESC';
    } else {
        $groupExpr = 'DATE(created_at)';
        $groupLabel = 'day';
        $orderSql = 'group_key DESC';
    }

    $groupSql =
        "SELECT $groupExpr AS group_key,
                COUNT(*) AS events_count,
                COUNT(DISTINCT NULLIF(session_id, '')) AS unique_sessions,
                COUNT(DISTINCT user_id) AS unique_users
         FROM site_events
         $whereSql
         GROUP BY group_key
         ORDER BY $orderSql
         LIMIT :limit OFFSET :offset";

    $groupStmt = $pdo->prepare($groupSql);
    foreach ($params as $k => $v) {
        $groupStmt->bindValue($k, $v);
    }
    $groupStmt->bindValue(':limit', $limit, PDO::PARAM_INT);
    $groupStmt->bindValue(':offset', $offset, PDO::PARAM_INT);
    $groupStmt->execute();
    $groups = $groupStmt->fetchAll();

    $lastStmt = $pdo->prepare(
        "SELECT id, event_type, page, user_id, session_id, ip, created_at
         FROM site_events
         $whereSql
         ORDER BY id DESC
         LIMIT 10"
    );
    $lastStmt->execute($params);
    $lastEvents = $lastStmt->fetchAll();

    echo json_encode([
        'ok' => true,
        'filters' => [
            'date_from' => $dateFrom,
            'date_to' => $dateTo,
            'group_by' => $groupBy,
            'page' => $pageFilter,
            'limit' => $limit,
            'offset' => $offset
        ],
        'summary' => $summary,
        'group_label' => $groupLabel,
        'groups' => $groups,
        'last_events' => $lastEvents
    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
} catch (Throwable $e) {
    http_response_code(500);
    echo json_encode(['ok' => false, 'message' => 'Не удалось получить статистику.'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
}
