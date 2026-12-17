<?php
declare(strict_types=1);

require_once __DIR__ . '/lib.php';
require __DIR__ . '/auth.php';

function page_h(string $value): string
{
    return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

$roomQuery = $pdo->query(
    "SELECT r.id, r.type_id, r.name, r.description, r.price, r.min_guests, r.max_guests,
            r.extra_bed, r.image, r.image_alt, t.name AS type_name
     FROM rooms r
     JOIN room_types t ON t.id = r.type_id
     WHERE r.is_active = 1
     ORDER BY r.id"
);
$roomRows = $roomQuery->fetchAll();

$roomsForFilter = array_map(static function (array $room): array {
    return [
        'id' => getInt($room, 'id', 0, 0),
        'typeId' => getInt($room, 'type_id', 0, 0),
        'typeName' => getString($room, 'type_name', ''),
        'name' => getString($room, 'name', ''),
        'description' => getString($room, 'description', ''),
        'price' => (float)(is_numeric($room['price'] ?? null) ? $room['price'] : 0),
        'minGuests' => getInt($room, 'min_guests', 1, 1),
        'maxGuests' => getInt($room, 'max_guests', 1, 1),
        'extraBed' => (bool)($room['extra_bed'] ?? false),
        'image' => getString($room, 'image', 'images/room.jpg'),
        'imageAlt' => getString($room, 'image_alt', '')
    ];
}, is_array($roomRows) ? $roomRows : []);

$serviceQuery = $pdo->query('SELECT name, description, price, unit FROM services WHERE is_active = 1 ORDER BY id');
$services = $serviceQuery->fetchAll();
?>
<!DOCTYPE html>
<html lang="ru">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="description" content="Номера и услуги гостевого дома Уютный берег.">
    <title>Номера и услуги — Уютный берег</title>
    <link rel="stylesheet" href="styles.css">
    <link rel="stylesheet" href="accessibility.css">
    <link rel="stylesheet" href="auth.css">
</head>
<body>
<div class="page-shell">
    <header class="site-header">
        <a class="brand" href="index.html" aria-label="Гостевой дом Уютный берег — главная страница">
            <img src="images/logo.svg" alt="Логотип гостевого дома Уютный берег" width="220" height="90">
        </a>
        <div class="header-copy">
            <p class="eyebrow">Тихий отдых в городе</p>
            <h1>Гостевой дом «Уютный берег»</h1>
            <p>Комфортные номера, домашний завтрак и тёплый приём.</p>
            <button type="button" id="print-mode-toggle" class="button button-light print-toggle" aria-pressed="false">Версия для печати</button>
        </div>
    </header>
    <nav class="main-nav" aria-label="Основная навигация">
        <ul>
            <li><a href="index.html">Главная</a></li>
            <li><a href="about.html">О гостевом доме</a></li>
            <li><a href="catalog.php" aria-current="page">Номера и услуги</a></li>
            <li><a href="price.php">Цены</a></li>
            <li><a href="contacts.html">Контакты</a></li>
        </ul>
    </nav>
    <div class="page-layout">
        <aside class="sidebar">
            <section class="side-card">
                <h2>Почему у нас?</h2>
                <ul class="check-list">
                    <li>Тихие и чистые номера</li>
                    <li>Завтрак по-домашнему</li>
                    <li>Бесплатный Wi-Fi</li>
                    <li>Удобное расположение</li>
                </ul>
            </section>
            <section class="side-card side-contact">
                <h2>Бронирование</h2>
                <p>Поможем выбрать номер и ответим на вопросы.</p>
                <a class="button button-light" href="contacts.html">Связаться с нами</a>
            </section>
            <img class="sidebar-photo" src="images/garden.jpg" alt="Гостевой дом среди зелёного сада">
        </aside>
        <main class="main-content">
            <section class="content-section">
                <p class="eyebrow">Размещение</p>
                <h2>Выберите свой вариант отдыха</h2>
                <p class="lead">В каждом номере есть собственная ванная комната, полотенца, шкаф для вещей и доступ к Wi-Fi.</p>
            </section>

            <section class="filter-panel" aria-labelledby="filter-title">
                <div class="filter-heading">
                    <div>
                        <p class="eyebrow">Подбор размещения</p>
                        <h2 id="filter-title">Умный фильтр номеров</h2>
                        <p>Выберите параметры — доступные варианты автоматически обновятся.</p>
                    </div>
                    <button class="button button-light filter-reset" id="reset-filters" type="button">Сбросить фильтры</button>
                </div>
                <div class="filter-controls">
                    <div class="filter-field">
                        <label for="filter-type">Тип номера</label>
                        <select id="filter-type"><option value="all">Любой тип</option></select>
                    </div>
                    <div class="filter-field">
                        <label for="filter-guests">Количество гостей</label>
                        <select id="filter-guests"><option value="all">Не важно</option></select>
                    </div>
                    <div class="filter-field">
                        <label for="filter-price">Максимальная цена за ночь</label>
                        <select id="filter-price"><option value="all">Без ограничения</option></select>
                    </div>
                    <label class="filter-checkbox" for="filter-extra">
                        <input type="checkbox" id="filter-extra">
                        <span>Нужно дополнительное место</span>
                    </label>
                </div>
                <p class="filter-hint">Недоступные значения отключаются автоматически, если по ним не останется подходящих номеров.</p>
                <p class="filter-results" id="filter-results" aria-live="polite">Загружаем варианты…</p>
            </section>

            <section class="room-grid" id="room-grid" aria-live="polite" aria-label="Подходящие номера">
                <p>Загружаем номера…</p>
            </section>

            <section class="content-section" id="breakfast">
                <p class="eyebrow">Дополнительные услуги</p>
                <h2>Услуги гостевого дома</h2>
                <div class="price-list">
                    <?php foreach ($services as $service): ?>
                        <article class="price-item">
                            <span class="price-name"><?= page_h($service['name']) ?></span>
                            <span><?= page_h($service['description']) ?> <?= page_h($service['unit']) ?></span>
                            <strong><?= number_format((float)$service['price'], 0, ',', ' ') ?> ₽</strong>
                        </article>
                    <?php endforeach; ?>
                    <?php if (!$services): ?><p class="filter-empty">Дополнительные услуги пока не опубликованы.</p><?php endif; ?>
                </div>
            </section>
        </main>
    </div>
    <footer class="site-footer">
        <p><strong>Гостевой дом «Уютный берег»</strong></p>
        <p>Москва, ул. Тверская, д. 7</p>
        <p>Телефон: <a href="tel:+74950000000">+7 (495) 000-00-00</a> · Почта: <a href="mailto:info@uyutbereg.example">info@uyutbereg.example</a></p>
        <p class="copyright">Учебный проект · Данные загружаются из базы данных</p>
    </footer>
</div>
<script>
window.ROOMS_DATA = <?= json_encode($roomsForFilter, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
</script>
<script src="js/site.js"></script>
<script src="js/smart-filter.js"></script>
<script src="js/accessibility.js"></script>
<script src="js/api.js"></script>
<script src="js/auth.js"></script>
    <script src="js/stats-collector.js"></script>
</body>
</html>

