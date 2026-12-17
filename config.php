<?php
// Скопируйте файл в config.php и укажите параметры своей MySQL-базы.
// Не публикуйте config.php с реальными паролями в открытом репозитории.
return [
    'db_host' => getenv('DB_HOST') ?: 'sql202.infinityfree.com',
    'db_name' => getenv('DB_NAME') ?: 'if0_43535489_234',
    'db_user' => getenv('DB_USER') ?: 'if0_43535489',
    'db_pass' => getenv('DB_PASS') !== false ? getenv('DB_PASS') : 'JcvEADrMwxjU1x',
    'base_url' => getenv('APP_BASE_URL') ?: 'https://websitebesplatniylab.page.gd',
    'upload_dir' => __DIR__ . '/uploads/avatars',
    'upload_url' => 'uploads/avatars',
    'secure_cookie' => (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off'),
];