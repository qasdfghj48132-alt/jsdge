<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/lib.php';
require_once dirname(__DIR__) . '/stats_lib.php';
require dirname(__DIR__) . '/auth.php';

function stats_h(string $value): string
{
    return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

$user = current_user($pdo);
if (!is_array($user)) {
    header('Location: ../index.html?auth=required');
    exit;
}

$roleQuery = $pdo->prepare('SELECT is_admin FROM users WHERE id = ? LIMIT 1');
$roleQuery->execute([(int)$user['id']]);
$isAdmin = ((int)$roleQuery->fetchColumn() === 1);
if (!$isAdmin) {
    http_response_code(403);
    exit('Доступ запрещён. Эта страница доступна только администратору.');
}

$dateFromDefault = date('Y-m-d', strtotime('-6 days'));
$dateToDefault = date('Y-m-d');
?>
<!DOCTYPE html>
<html lang="ru">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Статистика — Уютный берег</title>
    <link rel="stylesheet" href="admin.css">
    <style>
        .stats-controls { display:grid; grid-template-columns: repeat(auto-fit, minmax(180px, 1fr)); gap: 12px; align-items:end; margin-bottom: 14px; }
        .stats-controls label { display:grid; gap:6px; font-weight:600; }
        .stats-controls input, .stats-controls select { padding:10px 12px; border:1px solid #c9d4cf; border-radius:10px; font:inherit; background:#fff; }
        .stats-cards { display:grid; grid-template-columns: repeat(auto-fit, minmax(180px, 1fr)); gap:12px; margin: 14px 0 18px; }
        .stats-card { background:#f7faf8; border:1px solid #d8e5df; border-radius:12px; padding:14px; }
        .stats-card .label { color:#5b6c67; font-size:0.92rem; margin-bottom:6px; }
        .stats-card .value { font-size:1.8rem; font-weight:700; color:#1f5d52; }
        .stats-meta { color:#5b6c67; margin: 8px 0 0; font-size:0.95rem; }
        .stats-actions { display:flex; gap:10px; flex-wrap:wrap; align-items:center; }
        .stats-status { min-height: 1.2em; margin-top: 10px; color:#5b6c67; }
        .stats-status.error { color:#a33a2b; }
        .stats-grid { display:grid; grid-template-columns: 2fr 1fr; gap:16px; }
        @media (max-width: 980px) { .stats-grid { grid-template-columns: 1fr; } }
    </style>
</head>
<body class="admin-page">
<main class="admin-shell">
    <header class="admin-header">
        <div>
            <p class="admin-muted">Уютный берег · Панель управления</p>
            <h1>Статистика сайта</h1>
            <p>Вы вошли как <?= stats_h((string)$user['login']) ?>. Данные обновляются через AJAX (без перезагрузки страницы).</p>
        </div>
        <div class="stats-actions">
            <a class="admin-button secondary" href="index.php">К управлению</a>
            <a class="admin-button secondary" href="../index.html">На сайт</a>
        </div>
    </header>

    <section class="admin-panel">
        <h2>Фильтры и обновление</h2>
        <div class="stats-controls">
            <label>Дата с
                <input type="date" id="stats-date-from" value="<?= stats_h($dateFromDefault) ?>">
            </label>
            <label>Дата по
                <input type="date" id="stats-date-to" value="<?= stats_h($dateToDefault) ?>">
            </label>
            <label>Группировка
                <select id="stats-group-by">
                    <option value="day" selected>По дням</option>
                    <option value="week">По неделям</option>
                    <option value="month">По месяцам</option>
                    <option value="page">По страницам</option>
                    <option value="event_type">По типам событий</option>
                </select>
            </label>
            <label>Страница (фильтр)
                <input type="text" id="stats-page" placeholder="например /catalog.php">
            </label>
        </div>
        <div class="stats-actions">
            <button type="button" class="admin-button" id="stats-refresh">Обновить</button>
            <button type="button" class="admin-button secondary" id="stats-auto" aria-pressed="true">Автообновление: вкл</button>
            <span class="admin-muted">Интервал: 20 сек.</span>
        </div>
        <p class="stats-status" id="stats-status" aria-live="polite"></p>
        <p class="stats-meta" id="stats-last-updated"></p>
    </section>

    <section class="stats-cards" aria-label="Сводка">
        <div class="stats-card"><div class="label">Всего событий</div><div class="value" id="sum-total">0</div></div>
        <div class="stats-card"><div class="label">Уникальные сессии</div><div class="value" id="sum-sessions">0</div></div>
        <div class="stats-card"><div class="label">Уникальные пользователи</div><div class="value" id="sum-users">0</div></div>
        <div class="stats-card"><div class="label">Уникальные IP</div><div class="value" id="sum-ips">0</div></div>
    </section>

    <div class="stats-grid">
        <section class="admin-panel">
            <h2 id="stats-table-title">Сводная таблица</h2>
            <div class="admin-table-wrap">
                <table class="admin-table">
                    <thead>
                        <tr>
                            <th id="group-col">Группа</th>
                            <th>Событий</th>
                            <th>Уник. сессий</th>
                            <th>Уник. пользователей</th>
                        </tr>
                    </thead>
                    <tbody id="stats-groups-body">
                        <tr><td colspan="4">Загрузка...</td></tr>
                    </tbody>
                </table>
            </div>
        </section>

        <section class="admin-panel">
            <h2>Последние события</h2>
            <div class="admin-table-wrap">
                <table class="admin-table">
                    <thead>
                        <tr>
                            <th>Время</th>
                            <th>Тип</th>
                            <th>Страница</th>
                        </tr>
                    </thead>
                    <tbody id="stats-last-body">
                        <tr><td colspan="3">Загрузка...</td></tr>
                    </tbody>
                </table>
            </div>
        </section>
    </div>
</main>

<script>
(function () {
    'use strict';

    var dateFrom = document.getElementById('stats-date-from');
    var dateTo = document.getElementById('stats-date-to');
    var groupBy = document.getElementById('stats-group-by');
    var pageInput = document.getElementById('stats-page');
    var refreshBtn = document.getElementById('stats-refresh');
    var autoBtn = document.getElementById('stats-auto');
    var statusEl = document.getElementById('stats-status');
    var lastUpdatedEl = document.getElementById('stats-last-updated');
    var groupsBody = document.getElementById('stats-groups-body');
    var lastBody = document.getElementById('stats-last-body');
    var groupCol = document.getElementById('group-col');

    var autoEnabled = true;
    var timerId = null;
    var inFlight = false;

    function setStatus(text, isError) {
        statusEl.textContent = text || '';
        statusEl.className = 'stats-status' + (isError ? ' error' : '');
    }

    function esc(value) {
        return String(value == null ? '' : value)
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;')
            .replace(/'/g, '&#39;');
    }

    function groupLabelName(key) {
        if (key === 'page') return 'Страница';
        if (key === 'event_type') return 'Тип события';
        if (key === 'week') return 'Неделя';
        if (key === 'month') return 'Месяц';
        return 'День';
    }

    function buildUrl() {
        var params = new URLSearchParams();
        if (dateFrom.value) params.set('date_from', dateFrom.value);
        if (dateTo.value) params.set('date_to', dateTo.value);
        params.set('group_by', groupBy.value || 'day');
        if (pageInput.value.trim()) params.set('page', pageInput.value.trim());
        params.set('limit', '50');
        params.set('offset', '0');
        return '../stats_api.php?' + params.toString();
    }

    function renderSummary(summary) {
        document.getElementById('sum-total').textContent = String(summary.total_events || 0);
        document.getElementById('sum-sessions').textContent = String(summary.unique_sessions || 0);
        document.getElementById('sum-users').textContent = String(summary.unique_users || 0);
        document.getElementById('sum-ips').textContent = String(summary.unique_ips || 0);
    }

    function renderGroups(data) {
        groupCol.textContent = groupLabelName(data.group_label);
        var rows = Array.isArray(data.groups) ? data.groups : [];
        if (!rows.length) {
            groupsBody.innerHTML = '<tr><td colspan="4">Нет данных за выбранный период.</td></tr>';
            return;
        }
        groupsBody.innerHTML = rows.map(function (row) {
            return '<tr>' +
                '<td>' + esc(row.group_key) + '</td>' +
                '<td>' + esc(row.events_count) + '</td>' +
                '<td>' + esc(row.unique_sessions) + '</td>' +
                '<td>' + esc(row.unique_users) + '</td>' +
            '</tr>';
        }).join('');
    }

    function renderLastEvents(data) {
        var rows = Array.isArray(data.last_events) ? data.last_events : [];
        if (!rows.length) {
            lastBody.innerHTML = '<tr><td colspan="3">Событий пока нет.</td></tr>';
            return;
        }
        lastBody.innerHTML = rows.map(function (row) {
            var page = row.page || '(без страницы)';
            return '<tr>' +
                '<td>' + esc(row.created_at) + '</td>' +
                '<td>' + esc(row.event_type) + '</td>' +
                '<td title="' + esc(page) + '">' + esc(page) + '</td>' +
            '</tr>';
        }).join('');
    }

    async function loadStats(manual) {
        if (inFlight) {
            return;
        }
        inFlight = true;
        setStatus(manual ? 'Обновляем статистику...' : 'Автообновление...', false);
        refreshBtn.disabled = true;

        try {
            var response = await fetch(buildUrl(), {
                method: 'GET',
                credentials: 'same-origin',
                headers: { 'Accept': 'application/json' },
                cache: 'no-store'
            });
            var data = await response.json();
            if (!response.ok || !data.ok) {
                throw new Error(data && data.message ? data.message : 'Ошибка загрузки статистики.');
            }

            renderSummary(data.summary || {});
            renderGroups(data);
            renderLastEvents(data);
            setStatus('Данные успешно загружены.', false);
            lastUpdatedEl.textContent = 'Последнее обновление: ' + new Date().toLocaleString('ru-RU');
        } catch (error) {
            setStatus(error.message || 'Не удалось загрузить статистику.', true);
        } finally {
            inFlight = false;
            refreshBtn.disabled = false;
        }
    }

    function stopAuto() {
        if (timerId) {
            clearInterval(timerId);
            timerId = null;
        }
    }

    function startAuto() {
        stopAuto();
        if (autoEnabled) {
            timerId = setInterval(function () { loadStats(false); }, 20000);
        }
    }

    refreshBtn.addEventListener('click', function () { loadStats(true); });
    autoBtn.addEventListener('click', function () {
        autoEnabled = !autoEnabled;
        autoBtn.textContent = 'Автообновление: ' + (autoEnabled ? 'вкл' : 'выкл');
        autoBtn.setAttribute('aria-pressed', autoEnabled ? 'true' : 'false');
        if (autoEnabled) {
            startAuto();
            loadStats(true);
        } else {
            stopAuto();
            setStatus('Автообновление выключено.', false);
        }
    });

    [dateFrom, dateTo, groupBy, pageInput].forEach(function (el) {
        el.addEventListener('change', function () { loadStats(true); });
    });

    loadStats(true);
    startAuto();
})();
</script>
</body>
</html>
