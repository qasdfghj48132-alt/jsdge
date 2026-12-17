document.addEventListener('DOMContentLoaded', async function () {
    const header = document.querySelector('.header-copy');

    if (!header || !window.SiteAPI) {
        return;
    }

    const toolbar = document.getElementById('header-actions') || header;
    let isAuthenticated = false;

    const button = document.createElement('button');
    button.type = 'button';
    button.className = 'button button-light auth-open-button';
    button.textContent = 'Войти / Регистрация';
    toolbar.appendChild(button);

    const overlay = document.createElement('div');
    overlay.className = 'auth-overlay';
    overlay.innerHTML = `
        <section class="auth-dialog" role="dialog" aria-modal="true" aria-labelledby="auth-title">
            <button type="button" class="auth-close" aria-label="Закрыть">×</button>
            <h2 id="auth-title">Личный кабинет</h2>
            <div class="auth-tabs">
                <button type="button" class="button" data-tab="login">Войти</button>
                <button type="button" class="button button-light" data-tab="register">Регистрация</button>
            </div>
            <form class="auth-form" id="auth-login">
                <label>Логин<input name="login" required autocomplete="username"></label>
                <label>Пароль<input name="password" type="password" required autocomplete="current-password"></label>
                <button class="button">Войти</button>
                <button class="auth-link" type="button" data-tab="forgot">Забыли пароль?</button>
            </form>
            <form class="auth-form" id="auth-register" hidden>
                <label>Логин<input name="login" required minlength="3" maxlength="30" pattern="[A-Za-z0-9_]+" autocomplete="username"></label>
                <label>Пароль<input name="password" type="password" required minlength="10" autocomplete="new-password"></label>
                <label>ФИО<input name="full_name" required maxlength="150"></label>
                <label>Электронная почта<input name="email" type="email" required></label>
                <label>Аватар (JPG, PNG или WebP, до 2 МБ)
                    <input name="avatar" type="file" accept="image/jpeg,image/png,image/webp" required>
                </label>
                <button class="button">Зарегистрироваться</button>
            </form>
            <form class="auth-form" id="auth-forgot" hidden>
                <p>Укажите почту, использованную при регистрации. Ссылка будет показана на экране.</p>
                <label>Электронная почта<input name="email" type="email" required></label>
                <button class="button">Создать ссылку</button>
            </form>
            <p class="auth-message" id="auth-message" role="status" aria-live="polite"></p>
        </section>`;
    document.body.appendChild(overlay);

    const dialog = overlay.querySelector('.auth-dialog');
    const message = overlay.querySelector('#auth-message');

    function showForm(name) {
        ['login', 'register', 'forgot'].forEach(function (formName) {
            dialog.querySelector('#auth-' + formName).hidden = formName !== name;
        });

        dialog.querySelectorAll('[data-tab]').forEach(function (tab) {
            tab.classList.toggle('button-light', tab.dataset.tab !== name);
        });

        message.textContent = '';
    }

    function openDialog() {
        overlay.classList.add('is-open');
        showForm('login');
        dialog.querySelector('input').focus();
    }

    function closeDialog() {
        overlay.classList.remove('is-open');
    }

    async function refreshUser() {
        try {
            const data = await window.SiteAPI.getSession();
            isAuthenticated = Boolean(data.user);

            if (isAuthenticated) {
                button.textContent = 'Личный кабинет';
            }
        } catch (error) {
            // На статическом GitHub Pages PHP не исполняется — сайт остаётся доступен.
        }
    }

    async function submitForm(event, action, progressText, successRedirect) {
        event.preventDefault();
        const form = event.currentTarget;
        message.textContent = progressText;

        try {
            const result = await window.SiteAPI.post(action, form);
            message.textContent = result.message || 'Операция выполнена.';

            if (result.ok && successRedirect) {
                window.location.href = successRedirect;
            }

            if (result.reset_url) {
                const link = document.createElement('a');
                link.href = result.reset_url;
                link.textContent = 'Открыть ссылку восстановления пароля';
                link.target = '_blank';
                link.rel = 'noopener';
                message.append(' ', link);
            }
        } catch (error) {
            message.textContent = error.message || 'Сервер авторизации недоступен. Запустите сайт на PHP-сервере.';
        }
    }

    button.addEventListener('click', function () {
        if (isAuthenticated) {
            window.location.href = 'profile.php';
            return;
        }
        openDialog();
    });

    dialog.querySelector('.auth-close').addEventListener('click', closeDialog);
    overlay.addEventListener('click', function (event) {
        if (event.target === overlay) {
            closeDialog();
        }
    });
    document.addEventListener('keydown', function (event) {
        if (event.key === 'Escape') {
            closeDialog();
        }
    });

    dialog.querySelectorAll('[data-tab]').forEach(function (tab) {
        tab.addEventListener('click', function () {
            showForm(tab.dataset.tab);
        });
    });

    dialog.querySelector('#auth-login').addEventListener('submit', function (event) {
        submitForm(event, 'login', 'Проверяем данные…', 'profile.php');
    });
    dialog.querySelector('#auth-register').addEventListener('submit', function (event) {
        submitForm(event, 'register', 'Создаём аккаунт…', 'profile.php');
    });
    dialog.querySelector('#auth-forgot').addEventListener('submit', function (event) {
        submitForm(event, 'reset-request', 'Создаём ссылку…', null);
    });

    await refreshUser();

    if (new URLSearchParams(window.location.search).get('auth') === 'required') {
        openDialog();
    }
});
