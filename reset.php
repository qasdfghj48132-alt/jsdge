<?php
declare(strict_types=1);

require_once __DIR__ . '/lib.php';

$token = getString($_GET, 'token', '', false);
if (!preg_match('/^[a-f0-9]{64}$/', $token)) {
    $token = '';
}
?>
<!DOCTYPE html><html lang="ru"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>Восстановление пароля — Уютный берег</title><link rel="stylesheet" href="styles.css"><link rel="stylesheet" href="auth.css"></head>
<body class="profile-page"><main class="profile-card"><a href="index.html">← На главную</a><h1>Новый пароль</h1>
<?php if ($token === ''): ?><p>Ссылка восстановления некорректна.</p><?php else: ?>
<form id="reset-form" class="auth-form"><label>Новый пароль<input type="password" name="password" minlength="10" required autocomplete="new-password"></label><button class="button">Сохранить пароль</button><p id="reset-message" role="status"></p></form>
<script src="js/api.js"></script>
<script>
document.addEventListener('DOMContentLoaded', function () {
    const resetForm = document.getElementById('reset-form');
    const message = document.getElementById('reset-message');
    const resetToken = <?= json_encode($token, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;

    resetForm.addEventListener('submit', async function (event) {
        event.preventDefault();
        message.textContent = 'Сохраняем новый пароль…';

        const data = new FormData(resetForm);
        data.append('token', resetToken);

        try {
            const result = await SiteAPI.post('reset-complete', data);
            message.textContent = result.message || 'Ошибка';

            if (result.ok) {
                window.setTimeout(function () {
                    window.location.href = 'index.html';
                }, 1800);
            }
        } catch (error) {
            message.textContent = error.message || 'Не удалось изменить пароль.';
        }
    });
});
</script>
<?php endif; ?></main></body></html>
