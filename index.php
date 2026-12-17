<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/lib.php';
require dirname(__DIR__) . '/auth.php';

function admin_h(string $value): string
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
$isAdmin = (bool)$roleQuery->fetchColumn();

if (!$isAdmin) {
    http_response_code(403);
    exit('Доступ запрещён. Эта страница доступна только администратору.');
}

$section = getString($_GET, 'section', 'rooms');
$allowedSections = ['rooms', 'types', 'services'];
if (!in_array($section, $allowedSections, true)) {
    $section = 'rooms';
}

$message = '';
$error = '';

$requestMethod = getString($_SERVER, 'REQUEST_METHOD', 'GET', false);
if ($requestMethod === 'POST') {
    try {
        $sentToken = getString($_POST, 'csrf', '', false);
        $sessionToken = getString($_SESSION, 'csrf', '', false);
        if ($sessionToken === '' || $sentToken === '' || !hash_equals($sessionToken, $sentToken)) {
            throw new RuntimeException('Форма устарела. Обновите страницу и повторите действие.');
        }

        $action = getString($_POST, 'action', '');

        if ($action === 'save_room') {
            $id = getInt($_POST, 'id', 0, 0);
            $typeId = getInt($_POST, 'type_id', 0, 1);
            $name = getString($_POST, 'name', '');
            $description = getString($_POST, 'description', '');
            $priceRaw = getString($_POST, 'price', '', false);
            $minGuests = getInt($_POST, 'min_guests', 1, 1, 20);
            $maxGuests = getInt($_POST, 'max_guests', 1, 1, 20);
            $extraBed = getString($_POST, 'extra_bed', '', false) !== '' ? 1 : 0;
            $image = getString($_POST, 'image', 'images/room.jpg');
            $imageAlt = getString($_POST, 'image_alt', '');
            $isActive = getString($_POST, 'is_active', '', false) !== '' ? 1 : 0;
            $price = is_numeric($priceRaw) ? (float)$priceRaw : 0.0;

            if ($typeId < 1 || $name === '' || $description === '' || $price <= 0) {
                throw new RuntimeException('Заполните тип, название, описание и положительную цену номера.');
            } elseif ($minGuests < 1 || $maxGuests < $minGuests || $maxGuests > 20) {
                throw new RuntimeException('Проверьте количество гостей: максимум должен быть не меньше минимума.');
            } else {
                if ($image === '') {
                    $image = 'images/room.jpg';
                }

                if ($id > 0) {
                    $query = $pdo->prepare('UPDATE rooms SET type_id=?, name=?, description=?, price=?, min_guests=?, max_guests=?, extra_bed=?, image=?, image_alt=?, is_active=? WHERE id=?');
                    $query->execute([$typeId, $name, $description, $price, $minGuests, $maxGuests, $extraBed, $image, $imageAlt, $isActive, $id]);
                } else {
                    $query = $pdo->prepare('INSERT INTO rooms (type_id, name, description, price, min_guests, max_guests, extra_bed, image, image_alt, is_active) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)');
                    $query->execute([$typeId, $name, $description, $price, $minGuests, $maxGuests, $extraBed, $image, $imageAlt, $isActive]);
                }

                header('Location: index.php?section=rooms&saved=1');
                exit;
            }
        } elseif ($action === 'delete_room') {
            $id = getInt($_POST, 'id', 0, 1);
            $query = $pdo->prepare('DELETE FROM rooms WHERE id = ?');
            $query->execute([$id]);
            header('Location: index.php?section=rooms&deleted=1');
            exit;
        } elseif ($action === 'save_type') {
            $id = getInt($_POST, 'id', 0, 0);
            $name = getString($_POST, 'name', '');
            if ($name === '') {
                throw new RuntimeException('Введите название типа номера.');
            } elseif ($id > 0) {
                $query = $pdo->prepare('UPDATE room_types SET name = ? WHERE id = ?');
                $query->execute([$name, $id]);
            } else {
                $query = $pdo->prepare('INSERT INTO room_types (name) VALUES (?)');
                $query->execute([$name]);
            }

            header('Location: index.php?section=types&saved=1');
            exit;
        } elseif ($action === 'delete_type') {
            $id = getInt($_POST, 'id', 0, 1);
            $check = $pdo->prepare('SELECT COUNT(*) FROM rooms WHERE type_id = ?');
            $check->execute([$id]);
            if ((int)$check->fetchColumn() > 0) {
                throw new RuntimeException('Нельзя удалить тип, пока к нему привязаны номера. Сначала измените или удалите эти номера.');
            } else {
                $query = $pdo->prepare('DELETE FROM room_types WHERE id = ?');
                $query->execute([$id]);
                header('Location: index.php?section=types&deleted=1');
                exit;
            }
        } elseif ($action === 'save_service') {
            $id = getInt($_POST, 'id', 0, 0);
            $name = getString($_POST, 'name', '');
            $description = getString($_POST, 'description', '');
            $priceRaw = getString($_POST, 'price', '', false);
            $unit = getString($_POST, 'unit', '');
            $isActive = getString($_POST, 'is_active', '', false) !== '' ? 1 : 0;
            $price = is_numeric($priceRaw) ? (float)$priceRaw : -1;

            if ($name === '' || $price < 0) {
                throw new RuntimeException('Введите название услуги и корректную цену.');
            } elseif ($id > 0) {
                $query = $pdo->prepare('UPDATE services SET name=?, description=?, price=?, unit=?, is_active=? WHERE id=?');
                $query->execute([$name, $description, $price, $unit, $isActive, $id]);
            } else {
                $query = $pdo->prepare('INSERT INTO services (name, description, price, unit, is_active) VALUES (?, ?, ?, ?, ?)');
                $query->execute([$name, $description, $price, $unit, $isActive]);
            }

            header('Location: index.php?section=services&saved=1');
            exit;
        } elseif ($action === 'delete_service') {
            $id = getInt($_POST, 'id', 0, 1);
            $query = $pdo->prepare('DELETE FROM services WHERE id = ?');
            $query->execute([$id]);
            header('Location: index.php?section=services&deleted=1');
            exit;
        } else {
            throw new RuntimeException('Неизвестное действие.');
        }
    } catch (Throwable $exception) {
        if ($exception instanceof PDOException) {
            $error = 'Не удалось сохранить данные. Проверьте, не занято ли это название.';
        } else {
            $error = $exception->getMessage();
        }
    }
}

$types = $pdo->query('SELECT id, name FROM room_types ORDER BY name')->fetchAll();
$rooms = $pdo->query('SELECT r.*, t.name AS type_name FROM rooms r JOIN room_types t ON t.id = r.type_id ORDER BY r.id DESC')->fetchAll();
$services = $pdo->query('SELECT * FROM services ORDER BY id DESC')->fetchAll();

$editingRoom = null;
$editingType = null;
$editingService = null;

$editRoomId = getInt($_GET, 'edit_room', 0, 1);
if ($editRoomId > 0) {
    $query = $pdo->prepare('SELECT * FROM rooms WHERE id = ?');
    $query->execute([$editRoomId]);
    $editingRoom = $query->fetch() ?: null;
}

$editTypeId = getInt($_GET, 'edit_type', 0, 1);
if ($editTypeId > 0) {
    $query = $pdo->prepare('SELECT * FROM room_types WHERE id = ?');
    $query->execute([$editTypeId]);
    $editingType = $query->fetch() ?: null;
}

$editServiceId = getInt($_GET, 'edit_service', 0, 1);
if ($editServiceId > 0) {
    $query = $pdo->prepare('SELECT * FROM services WHERE id = ?');
    $query->execute([$editServiceId]);
    $editingService = $query->fetch() ?: null;
}

if (getString($_GET, 'saved', '') !== '') {
    $message = 'Изменения сохранены.';
} elseif (getString($_GET, 'deleted', '') !== '') {
    $message = 'Запись удалена.';
}

$csrf = csrf_token();
?>
<!DOCTYPE html>
<html lang="ru">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Администрирование — Уютный берег</title>
    <link rel="stylesheet" href="admin.css">
</head>
<body class="admin-page">
<main class="admin-shell">
    <header class="admin-header">
        <div>
            <p class="admin-muted">Уютный берег · Панель управления</p>
            <h1>Административный раздел</h1>
            <p>Вы вошли как <?= admin_h((string)$user['login']) ?>.</p>
        </div>
        <a class="admin-button secondary" href="../index.html">На сайт</a>
    </header>

    <nav class="admin-nav" aria-label="Разделы управления">
        <a href="?section=rooms" <?= $section === 'rooms' ? 'aria-current="page"' : '' ?>>Номера</a>
        <a href="?section=types" <?= $section === 'types' ? 'aria-current="page"' : '' ?>>Типы номеров</a>
        <a href="?section=services" <?= $section === 'services' ? 'aria-current="page"' : '' ?>>Услуги и цены</a>
        <a href="stats.php">Статистика</a>
    </nav>

    <?php if ($message !== ''): ?><p class="admin-message"><?= admin_h($message) ?></p><?php endif; ?>
    <?php if ($error !== ''): ?><p class="admin-error"><?= admin_h($error) ?></p><?php endif; ?>

    <?php if ($section === 'rooms'): ?>
        <section class="admin-panel">
            <h2><?= $editingRoom ? 'Редактирование номера' : 'Добавить номер' ?></h2>
            <?php if (!$types): ?>
                <p>Сначала добавьте хотя бы один тип номера в разделе «Типы номеров».</p>
            <?php else: ?>
            <form class="admin-form" method="post">
                <input type="hidden" name="csrf" value="<?= admin_h($csrf) ?>">
                <input type="hidden" name="action" value="save_room">
                <input type="hidden" name="id" value="<?= (int)($editingRoom['id'] ?? 0) ?>">
                <label>Тип номера
                    <select name="type_id" required>
                        <?php foreach ($types as $type): ?>
                            <option value="<?= (int)$type['id'] ?>" <?= (int)($editingRoom['type_id'] ?? 0) === (int)$type['id'] ? 'selected' : '' ?>><?= admin_h($type['name']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </label>
                <label>Название номера<input name="name" required maxlength="120" value="<?= admin_h((string)($editingRoom['name'] ?? '')) ?>"></label>
                <label class="wide">Описание<textarea name="description" required><?= admin_h((string)($editingRoom['description'] ?? '')) ?></textarea></label>
                <label>Цена за ночь, ₽<input type="number" name="price" min="1" step="0.01" required value="<?= admin_h((string)($editingRoom['price'] ?? '2500')) ?>"></label>
                <label>Минимум гостей<input type="number" name="min_guests" min="1" max="20" required value="<?= (int)($editingRoom['min_guests'] ?? 1) ?>"></label>
                <label>Максимум гостей<input type="number" name="max_guests" min="1" max="20" required value="<?= (int)($editingRoom['max_guests'] ?? 2) ?>"></label>
                <label>Путь к изображению<input name="image" value="<?= admin_h((string)($editingRoom['image'] ?? 'images/room.jpg')) ?>" placeholder="images/room.jpg"></label>
                <label>Описание изображения<input name="image_alt" maxlength="180" value="<?= admin_h((string)($editingRoom['image_alt'] ?? '')) ?>"></label>
                <label class="admin-check"><input type="checkbox" name="extra_bed" <?= !empty($editingRoom['extra_bed']) ? 'checked' : '' ?>> Дополнительное место доступно</label>
                <label class="admin-check"><input type="checkbox" name="is_active" <?= !isset($editingRoom['is_active']) || !empty($editingRoom['is_active']) ? 'checked' : '' ?>> Показывать на сайте</label>
                <div class="admin-actions wide">
                    <button class="admin-button" type="submit"><?= $editingRoom ? 'Сохранить номер' : 'Добавить номер' ?></button>
                    <?php if ($editingRoom): ?><a class="admin-button secondary" href="?section=rooms">Отмена</a><?php endif; ?>
                </div>
            </form>
            <?php endif; ?>
        </section>

        <section class="admin-panel">
            <h2>Список номеров</h2>
            <div class="admin-table-wrap">
                <table class="admin-table">
                    <thead><tr><th>Название</th><th>Тип</th><th>Вместимость</th><th>Цена</th><th>Статус</th><th>Действия</th></tr></thead>
                    <tbody>
                    <?php foreach ($rooms as $room): ?>
                        <tr>
                            <td><?= admin_h($room['name']) ?></td>
                            <td><?= admin_h($room['type_name']) ?></td>
                            <td><?= (int)$room['min_guests'] ?>–<?= (int)$room['max_guests'] ?></td>
                            <td><?= number_format((float)$room['price'], 0, ',', ' ') ?> ₽</td>
                            <td><?= $room['is_active'] ? 'Опубликован' : 'Скрыт' ?></td>
                            <td>
                                <a class="admin-button secondary" href="?section=rooms&edit_room=<?= (int)$room['id'] ?>">Изменить</a>
                                <form method="post" onsubmit="return confirm('Удалить этот номер?')">
                                    <input type="hidden" name="csrf" value="<?= admin_h($csrf) ?>">
                                    <input type="hidden" name="action" value="delete_room">
                                    <input type="hidden" name="id" value="<?= (int)$room['id'] ?>">
                                    <button class="admin-button danger" type="submit">Удалить</button>
                                </form>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    <?php if (!$rooms): ?><tr><td colspan="6">Номера пока не добавлены.</td></tr><?php endif; ?>
                    </tbody>
                </table>
            </div>
        </section>
    <?php elseif ($section === 'types'): ?>
        <section class="admin-panel">
            <h2><?= $editingType ? 'Изменить тип номера' : 'Добавить тип номера' ?></h2>
            <form class="admin-form" method="post">
                <input type="hidden" name="csrf" value="<?= admin_h($csrf) ?>">
                <input type="hidden" name="action" value="save_type">
                <input type="hidden" name="id" value="<?= (int)($editingType['id'] ?? 0) ?>">
                <label>Название типа<input name="name" required maxlength="80" value="<?= admin_h((string)($editingType['name'] ?? '')) ?>"></label>
                <div class="admin-actions"><button class="admin-button" type="submit"><?= $editingType ? 'Сохранить' : 'Добавить тип' ?></button>
                    <?php if ($editingType): ?><a class="admin-button secondary" href="?section=types">Отмена</a><?php endif; ?>
                </div>
            </form>
        </section>
        <section class="admin-panel">
            <h2>Справочник типов номеров</h2>
            <div class="admin-table-wrap"><table class="admin-table">
                <thead><tr><th>Название</th><th>Действия</th></tr></thead>
                <tbody>
                <?php foreach ($types as $type): ?>
                    <tr><td><?= admin_h($type['name']) ?></td><td>
                        <a class="admin-button secondary" href="?section=types&edit_type=<?= (int)$type['id'] ?>">Изменить</a>
                        <form method="post" onsubmit="return confirm('Удалить тип номера?')">
                            <input type="hidden" name="csrf" value="<?= admin_h($csrf) ?>">
                            <input type="hidden" name="action" value="delete_type">
                            <input type="hidden" name="id" value="<?= (int)$type['id'] ?>">
                            <button class="admin-button danger" type="submit">Удалить</button>
                        </form>
                    </td></tr>
                <?php endforeach; ?>
                <?php if (!$types): ?><tr><td colspan="2">Типы ещё не созданы.</td></tr><?php endif; ?>
                </tbody>
            </table></div>
            <p class="admin-muted">Тип, который используется в карточках номеров, нельзя удалить до удаления или переноса этих номеров.</p>
        </section>
    <?php else: ?>
        <section class="admin-panel">
            <h2><?= $editingService ? 'Редактирование услуги' : 'Добавить услугу' ?></h2>
            <form class="admin-form" method="post">
                <input type="hidden" name="csrf" value="<?= admin_h($csrf) ?>">
                <input type="hidden" name="action" value="save_service">
                <input type="hidden" name="id" value="<?= (int)($editingService['id'] ?? 0) ?>">
                <label>Название услуги<input name="name" required maxlength="120" value="<?= admin_h((string)($editingService['name'] ?? '')) ?>"></label>
                <label>Стоимость, ₽<input type="number" name="price" min="0" step="0.01" required value="<?= admin_h((string)($editingService['price'] ?? '0')) ?>"></label>
                <label>Единица расчёта<input name="unit" maxlength="80" value="<?= admin_h((string)($editingService['unit'] ?? '')) ?>" placeholder="за ночь, на одного гостя"></label>
                <label>Описание<input name="description" maxlength="255" value="<?= admin_h((string)($editingService['description'] ?? '')) ?>"></label>
                <label class="admin-check"><input type="checkbox" name="is_active" <?= !isset($editingService['is_active']) || !empty($editingService['is_active']) ? 'checked' : '' ?>> Показывать на сайте</label>
                <div class="admin-actions"><button class="admin-button" type="submit"><?= $editingService ? 'Сохранить услугу' : 'Добавить услугу' ?></button>
                    <?php if ($editingService): ?><a class="admin-button secondary" href="?section=services">Отмена</a><?php endif; ?>
                </div>
            </form>
        </section>
        <section class="admin-panel">
            <h2>Справочник услуг</h2>
            <div class="admin-table-wrap"><table class="admin-table">
                <thead><tr><th>Услуга</th><th>Описание</th><th>Стоимость</th><th>Статус</th><th>Действия</th></tr></thead>
                <tbody>
                <?php foreach ($services as $service): ?>
                    <tr>
                        <td><?= admin_h($service['name']) ?></td>
                        <td><?= admin_h($service['description']) ?></td>
                        <td><?= number_format((float)$service['price'], 0, ',', ' ') ?> ₽ <?= admin_h($service['unit']) ?></td>
                        <td><?= $service['is_active'] ? 'Опубликована' : 'Скрыта' ?></td>
                        <td>
                            <a class="admin-button secondary" href="?section=services&edit_service=<?= (int)$service['id'] ?>">Изменить</a>
                            <form method="post" onsubmit="return confirm('Удалить услугу?')">
                                <input type="hidden" name="csrf" value="<?= admin_h($csrf) ?>">
                                <input type="hidden" name="action" value="delete_service">
                                <input type="hidden" name="id" value="<?= (int)$service['id'] ?>">
                                <button class="admin-button danger" type="submit">Удалить</button>
                            </form>
                        </td>
                    </tr>
                <?php endforeach; ?>
                <?php if (!$services): ?><tr><td colspan="5">Услуги пока не добавлены.</td></tr><?php endif; ?>
                </tbody>
            </table></div>
        </section>
    <?php endif; ?>
</main>
</body>
</html>

