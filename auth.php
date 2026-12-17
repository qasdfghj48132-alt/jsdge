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
session_start();

header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: same-origin');
header('X-Frame-Options: DENY');

try {
    $pdo = new PDO(
        'mysql:host=' . (string)($config['db_host'] ?? '127.0.0.1') . ';dbname=' . (string)($config['db_name'] ?? '') . ';charset=utf8mb4',
        (string)($config['db_user'] ?? ''),
        (string)($config['db_pass'] ?? ''),
        [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false
        ]
    );
} catch (Throwable $e) {
    $apiAction = getString($_GET, 'api', '');
    if ($apiAction !== '') {
        json_response(['ok' => false, 'message' => 'Не удалось подключиться к базе данных. Проверьте config.php и импорт database.sql.'], 503);
    } else {
        http_response_code(503);
        exit('Ошибка конфигурации базы: проверьте config.php и базу данных.');
    }
}

try {
    stats_ensure_table($pdo);
} catch (Throwable $e) {
    // Не блокируем работу сайта, если таблицу статистики создать не удалось.
}

function json_response(array $data, int $status = 200)
{
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

function clean_text(string $value): string
{
    return trim($value);
}

function current_user(PDO $pdo): ?array
{
    $sessionUserId = getInt($_SESSION, 'user_id', 0, 1);
    if ($sessionUserId > 0) {
        $q = $pdo->prepare('SELECT id, login, full_name, email, avatar FROM users WHERE id = ?');
        $q->execute([$sessionUserId]);
        $user = $q->fetch();
        return is_array($user) ? $user : null;
    }

    $cookie = getString($_COOKIE, 'ub_remember', '', false);
    if (!preg_match('/^([a-f0-9]{24}):([a-f0-9]{64})$/', $cookie, $m)) {
        return null;
    }

    $q = $pdo->prepare('SELECT r.id AS token_id, r.user_id, r.validator_hash, r.expires_at, u.id, u.login, u.full_name, u.email, u.avatar
                        FROM remember_tokens r JOIN users u ON u.id = r.user_id
                        WHERE r.selector = ? AND r.expires_at > NOW() LIMIT 1');
    $q->execute([$m[1]]);
    $row = $q->fetch();
    if (!is_array($row) || !hash_equals((string)$row['validator_hash'], hash('sha256', $m[2]))) {
        return null;
    }

    session_regenerate_id(true);
    $_SESSION['user_id'] = (int)$row['user_id'];

    return [
        'id' => (int)$row['id'],
        'login' => (string)$row['login'],
        'full_name' => (string)$row['full_name'],
        'email' => (string)$row['email'],
        'avatar' => (string)$row['avatar']
    ];
}

function csrf_token(): string
{
    $existing = getString($_SESSION, 'csrf', '', false);
    if ($existing === '') {
        $existing = bin2hex(random_bytes(32));
        $_SESSION['csrf'] = $existing;
    }

    return $existing;
}

function require_csrf(): void
{
    $sentHeader = getString($_SERVER, 'HTTP_X_CSRF_TOKEN', '', false);
    $sentPost = getString($_POST, 'csrf', '', false);
    $sent = $sentHeader !== '' ? $sentHeader : $sentPost;
    $sessionToken = getString($_SESSION, 'csrf', '', false);

    if ($sent === '' || $sessionToken === '' || !hash_equals($sessionToken, $sent)) {
        json_response(['ok' => false, 'message' => 'Срок действия формы истёк. Обновите страницу и повторите попытку.'], 419);
    }
}

function save_avatar(array $file, array $config): string
{
    $error = isset($file['error']) && is_int($file['error']) ? $file['error'] : UPLOAD_ERR_NO_FILE;
    if ($error !== UPLOAD_ERR_OK) {
        throw new RuntimeException('Загрузите изображение аватара.');
    }

    $size = isset($file['size']) && is_int($file['size']) ? $file['size'] : 0;
    if ($size <= 0 || $size > 2 * 1024 * 1024) {
        throw new RuntimeException('Размер аватара не должен превышать 2 МБ.');
    }

    $tmpName = isset($file['tmp_name']) && is_string($file['tmp_name']) ? $file['tmp_name'] : '';
    if ($tmpName === '' || !is_uploaded_file($tmpName)) {
        throw new RuntimeException('Не удалось обработать загруженный файл.');
    }

    $finfo = new finfo(FILEINFO_MIME_TYPE);
    $mime = $finfo->file($tmpName);
    $extensions = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'];

    if (!is_string($mime) || !isset($extensions[$mime])) {
        throw new RuntimeException('Допустимы только изображения JPG, PNG или WebP.');
    }

    $dir = isset($config['upload_dir']) && is_string($config['upload_dir']) ? $config['upload_dir'] : '';
    $urlBase = isset($config['upload_url']) && is_string($config['upload_url']) ? $config['upload_url'] : 'uploads/avatars';
    if ($dir === '') {
        throw new RuntimeException('Не настроена папка для аватаров.');
    }

    if (!is_dir($dir) && !mkdir($dir, 0755, true) && !is_dir($dir)) {
        throw new RuntimeException('Не удалось создать папку для аватаров.');
    }

    $name = bin2hex(random_bytes(16)) . '.' . $extensions[$mime];
    if (!move_uploaded_file($tmpName, $dir . '/' . $name)) {
        throw new RuntimeException('Не удалось сохранить аватар.');
    }

    return $urlBase . '/' . $name;
}

function set_remember(PDO $pdo, int $userId): void
{
    $selector = bin2hex(random_bytes(12));
    $validator = bin2hex(random_bytes(32));
    $expires = time() + 60 * 60 * 24 * 30;

    $q = $pdo->prepare('INSERT INTO remember_tokens (user_id, selector, validator_hash, expires_at) VALUES (?, ?, ?, FROM_UNIXTIME(?))');
    $q->execute([$userId, $selector, hash('sha256', $validator), $expires]);

    $secureCookie = (bool)($GLOBALS['config']['secure_cookie'] ?? false);
    setcookie('ub_remember', $selector . ':' . $validator, [
        'expires' => $expires,
        'path' => '/',
        'secure' => $secureCookie,
        'httponly' => true,
        'samesite' => 'Lax'
    ]);
}

function user_data(PDO $pdo): ?array
{
    return current_user($pdo);
}

if (isset($_GET['api'])) {
    $action = getString($_GET, 'api', '');
    $requestMethod = getString($_SERVER, 'REQUEST_METHOD', 'GET', false);

    if ($requestMethod === 'GET' && $action === 'me') {
        json_response(['ok' => true, 'user' => user_data($pdo), 'csrf' => csrf_token()]);
    } elseif ($requestMethod !== 'POST') {
        json_response(['ok' => false, 'message' => 'Метод не поддерживается.'], 405);
    } else {
        require_csrf();

        try {
            if ($action === 'register') {
                $login = getString($_POST, 'login', '');
                $password = getString($_POST, 'password', '', false);
                $fullName = getString($_POST, 'full_name', '');
                $email = getString($_POST, 'email', '');

                if (!preg_match('/^[A-Za-z0-9_]{3,30}$/', $login)) {
                    throw new RuntimeException('Логин: 3–30 символов, латинские буквы, цифры и подчёркивание.');
                } elseif (strlen($password) < 10) {
                    throw new RuntimeException('Пароль должен содержать не менее 10 символов.');
                } elseif (mb_strlen($fullName) < 3 || mb_strlen($fullName) > 150) {
                    throw new RuntimeException('Укажите ФИО (до 150 символов).');
                } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
                    throw new RuntimeException('Укажите корректный адрес электронной почты.');
                } else {
                    $avatar = save_avatar(is_array($_FILES['avatar'] ?? null) ? $_FILES['avatar'] : [], $config);
                    $q = $pdo->prepare('INSERT INTO users (login, password_hash, full_name, email, avatar) VALUES (?, ?, ?, ?, ?)');
                    $q->execute([$login, password_hash($password, PASSWORD_DEFAULT), $fullName, $email, $avatar]);
                    session_regenerate_id(true);
                    $_SESSION['user_id'] = (int)$pdo->lastInsertId();
                    set_remember($pdo, (int)$_SESSION['user_id']);
                    stats_log_event($pdo, 'register', '/auth.php?api=register', ['login' => $login], (int)$_SESSION['user_id']);
                    json_response(['ok' => true, 'message' => 'Регистрация завершена.', 'user' => user_data($pdo)]);
                }
            } elseif ($action === 'login') {
                $login = getString($_POST, 'login', '');
                $password = getString($_POST, 'password', '', false);
                $q = $pdo->prepare('SELECT id, password_hash FROM users WHERE login = ? LIMIT 1');
                $q->execute([$login]);
                $row = $q->fetch();

                if (!is_array($row) || !password_verify($password, (string)$row['password_hash'])) {
                    throw new RuntimeException('Неверный логин или пароль.');
                } else {
                    session_regenerate_id(true);
                    $_SESSION['user_id'] = (int)$row['id'];
                    set_remember($pdo, (int)$row['id']);
                    stats_log_event($pdo, 'login', '/auth.php?api=login', ['login' => $login], (int)$row['id']);
                    json_response(['ok' => true, 'message' => 'Вы успешно вошли.', 'user' => user_data($pdo)]);
                }
            } elseif ($action === 'logout') {
                $cookie = getString($_COOKIE, 'ub_remember', '', false);
                $userIdBeforeLogout = getInt($_SESSION, 'user_id', 0, 1);
                if (preg_match('/^([a-f0-9]{24}):/', $cookie, $m)) {
                    $q = $pdo->prepare('DELETE FROM remember_tokens WHERE selector = ?');
                    $q->execute([$m[1]]);
                }

                setcookie('ub_remember', '', [
                    'expires' => time() - 3600,
                    'path' => '/',
                    'secure' => (bool)($config['secure_cookie'] ?? false),
                    'httponly' => true,
                    'samesite' => 'Lax'
                ]);
                $_SESSION = [];
                session_regenerate_id(true);
                $_SESSION['csrf'] = bin2hex(random_bytes(32));
                stats_log_event($pdo, 'logout', '/auth.php?api=logout', [], $userIdBeforeLogout > 0 ? $userIdBeforeLogout : null);
                json_response(['ok' => true, 'message' => 'Вы вышли из аккаунта.']);
            } elseif ($action === 'profile') {
                $user = user_data($pdo);
                if (!is_array($user)) {
                    json_response(['ok' => false, 'message' => 'Сначала войдите в аккаунт.'], 401);
                } else {
                    $fullName = getString($_POST, 'full_name', '');
                    $email = getString($_POST, 'email', '');
                    $password = getString($_POST, 'password', '', false);

                    if (mb_strlen($fullName) < 3 || mb_strlen($fullName) > 150) {
                        throw new RuntimeException('Проверьте ФИО.');
                    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
                        throw new RuntimeException('Проверьте адрес электронной почты.');
                    } elseif ($password !== '' && strlen($password) < 10) {
                        throw new RuntimeException('Новый пароль должен содержать не менее 10 символов.');
                    } else {
                        $avatar = is_string($user['avatar'] ?? null) ? (string)$user['avatar'] : '';
                        $avatarFile = $_FILES['avatar'] ?? null;
                        if (is_array($avatarFile) && getString($avatarFile, 'name', '') !== '') {
                            $avatar = save_avatar($avatarFile, $config);
                        }

                        if ($password !== '') {
                            $q = $pdo->prepare('UPDATE users SET full_name=?, email=?, avatar=?, password_hash=? WHERE id=?');
                            $q->execute([$fullName, $email, $avatar, password_hash($password, PASSWORD_DEFAULT), (int)$user['id']]);
                        } else {
                            $q = $pdo->prepare('UPDATE users SET full_name=?, email=?, avatar=? WHERE id=?');
                            $q->execute([$fullName, $email, $avatar, (int)$user['id']]);
                        }

                        stats_log_event($pdo, 'profile_update', '/auth.php?api=profile', ['password_changed' => $password !== ''], (int)$user['id']);
                        json_response(['ok' => true, 'message' => 'Данные профиля обновлены.', 'user' => user_data($pdo)]);
                    }
                }
            } elseif ($action === 'reset-request') {
                $email = getString($_POST, 'email', '');
                if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
                    throw new RuntimeException('Укажите корректную почту.');
                } else {
                    $q = $pdo->prepare('SELECT id FROM users WHERE email = ? LIMIT 1');
                    $q->execute([$email]);
                    $row = $q->fetch();
                    $result = ['ok' => true, 'message' => 'Если аккаунт с такой почтой существует, ссылка восстановления создана.'];

                    if (is_array($row)) {
                        $token = bin2hex(random_bytes(32));
                        $q = $pdo->prepare('DELETE FROM password_resets WHERE user_id = ?');
                        $q->execute([(int)$row['id']]);
                        $q = $pdo->prepare('INSERT INTO password_resets (user_id, token_hash, expires_at) VALUES (?, ?, DATE_ADD(NOW(), INTERVAL 1 HOUR))');
                        $q->execute([(int)$row['id'], hash('sha256', $token)]);

                        $base = getString($config, 'base_url', '');
                        $base = rtrim($base, '/');
                        if ($base === '') {
                            $https = getString($_SERVER, 'HTTPS', '', false);
                            $scheme = ($https !== '' && strtolower($https) !== 'off') ? 'https://' : 'http://';
                            $host = getString($_SERVER, 'HTTP_HOST', 'localhost', false);
                            $scriptName = getString($_SERVER, 'SCRIPT_NAME', '/', false);
                            $base = $scheme . $host . rtrim(dirname($scriptName), '/\\');
                        }
                        $result['reset_url'] = $base . '/reset.php?token=' . urlencode($token);
                    }

                    stats_log_event($pdo, 'password_reset_request', '/auth.php?api=reset-request', ['email_requested' => $email !== '']);
                    json_response($result);
                }
            } elseif ($action === 'reset-complete') {
                $token = getString($_POST, 'token', '', false);
                $password = getString($_POST, 'password', '', false);

                if (!preg_match('/^[a-f0-9]{64}$/', $token)) {
                    throw new RuntimeException('Ссылка восстановления недействительна.');
                } elseif (strlen($password) < 10) {
                    throw new RuntimeException('Пароль должен содержать не менее 10 символов.');
                } else {
                    $q = $pdo->prepare('SELECT id, user_id FROM password_resets WHERE token_hash = ? AND expires_at > NOW() LIMIT 1');
                    $q->execute([hash('sha256', $token)]);
                    $reset = $q->fetch();

                    if (!is_array($reset)) {
                        throw new RuntimeException('Ссылка истекла или уже использована. Запросите новую.');
                    } else {
                        $pdo->beginTransaction();
                        $q = $pdo->prepare('UPDATE users SET password_hash = ? WHERE id = ?');
                        $q->execute([password_hash($password, PASSWORD_DEFAULT), (int)$reset['user_id']]);
                        $q = $pdo->prepare('DELETE FROM password_resets WHERE user_id = ?');
                        $q->execute([(int)$reset['user_id']]);
                        $q = $pdo->prepare('DELETE FROM remember_tokens WHERE user_id = ?');
                        $q->execute([(int)$reset['user_id']]);
                        $pdo->commit();
                        stats_log_event($pdo, 'password_reset_complete', '/auth.php?api=reset-complete', [], (int)$reset['user_id']);
                        json_response(['ok' => true, 'message' => 'Пароль изменён. Теперь можно войти.']);
                    }
                }
            } else {
                json_response(['ok' => false, 'message' => 'Неизвестная операция.'], 404);
            }
        } catch (PDOException $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            if ((string)$e->getCode() === '23000') {
                json_response(['ok' => false, 'message' => 'Такой логин или адрес почты уже зарегистрирован.'], 409);
            } else {
                json_response(['ok' => false, 'message' => 'Ошибка обработки запроса. Проверьте введённые данные.'], 400);
            }
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            json_response(['ok' => false, 'message' => $e->getMessage()], 400);
        }
    }
}
