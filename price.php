<?php
declare(strict_types=1);

require_once __DIR__ . '/lib.php';
require __DIR__ . '/auth.php';

function price_h(string $value): string
{
    return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

$rooms = $pdo->query(
    "SELECT r.name, r.description, r.price, r.max_guests, t.name AS type_name
     FROM rooms r
     JOIN room_types t ON t.id = r.type_id
     WHERE r.is_active = 1
     ORDER BY r.price, r.id"
)->fetchAll();

$services = $pdo->query('SELECT name, description, price, unit FROM services WHERE is_active = 1 ORDER BY id')->fetchAll();
?>
<!DOCTYPE html>
<html lang="ru">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="description" content="Цены на номера и услуги гостевого дома Уютный берег.">
    <title>Цены — Уютный берег</title>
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
            <li><a href="catalog.php">Номера и услуги</a></li>
            <li><a href="price.php" aria-current="page">Цены</a></li>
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
                <p class="eyebrow">Стоимость проживания</p>
                <h2>Понятные цены без скрытых доплат</h2>
                <p class="lead">Итоговая стоимость зависит от даты, количества гостей и продолжительности проживания. Уточните наличие свободных номеров перед поездкой.</p>
            </section>

            <section class="price-list" aria-label="Стоимость номеров">
                <article class="price-item price-heading"><span>Номер</span><span>Описание</span><span>Стоимость</span></article>
                <?php foreach ($rooms as $room): ?>
                    <article class="price-item">
                        <span class="price-name"><?= price_h($room['name']) ?> (<?= price_h($room['type_name']) ?>)</span>
                        <span><?= price_h($room['description']) ?> · до <?= (int)$room['max_guests'] ?> гостей</span>
                        <strong><?= number_format((float)$room['price'], 0, ',', ' ') ?> ₽ / ночь</strong>
                    </article>
                <?php endforeach; ?>
                <?php if (!$rooms): ?><p class="filter-empty">Номера пока не опубликованы.</p><?php endif; ?>
            </section>

            <section class="content-section">
                <h2>Дополнительные услуги</h2>
                <div class="price-list">
                    <?php foreach ($services as $service): ?>
                        <article class="price-item">
                            <span class="price-name"><?= price_h($service['name']) ?></span>
                            <span><?= price_h($service['description']) ?> <?= price_h($service['unit']) ?></span>
                            <strong><?= number_format((float)$service['price'], 0, ',', ' ') ?> ₽</strong>
                        </article>
                    <?php endforeach; ?>
                    <?php if (!$services): ?><p class="filter-empty">Услуги пока не опубликованы.</p><?php endif; ?>
                </div>
            </section>

            <p class="small-note">Цены можно изменить в административном разделе сайта. Финальная стоимость подтверждается при бронировании.</p>
            <section class="notice-panel">
                <div><h2>Хотите забронировать номер?</h2><p>Напишите нам даты поездки и количество гостей.</p></div>
                <a class="button" href="contacts.html">Оставить заявку</a>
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
<script src="js/site.js"></script>
<script src="js/accessibility.js"></script>
<script src="js/api.js"></script>
<script src="js/auth.js"></script>
    <script src="js/stats-collector.js"></script>
</body>
</html>

