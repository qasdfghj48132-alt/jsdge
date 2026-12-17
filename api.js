(function (window) {
    'use strict';

    // Единая точка работы браузерной части сайта с PHP API.
    const API_URL = 'auth.php?api=';
    let sessionCache = null;
    let sessionRequest = null;
    const formRequests = new WeakMap();

    async function readJson(response) {
        let data;

        try {
            data = await response.json();
        } catch (error) {
            throw new Error('Сервер вернул ответ в неизвестном формате.');
        }

        if (!response.ok) {
            const message = data && data.message
                ? data.message
                : 'Ошибка запроса к серверу (' + response.status + ').';
            throw new Error(message);
        }

        return data;
    }

    function getSession(options) {
        const forceRefresh = Boolean(options && options.force);

        if (!forceRefresh && sessionCache) {
            return Promise.resolve(sessionCache);
        }

        // Если запрос сессии уже выполняется, используем тот же Promise.
        if (sessionRequest) {
            return sessionRequest;
        }

        sessionRequest = fetch(API_URL + 'me', {
            method: 'GET',
            credentials: 'same-origin',
            cache: 'no-store',
            headers: {
                'Accept': 'application/json'
            }
        })
            .then(readJson)
            .then(function (data) {
                sessionCache = data;
                return data;
            })
            .finally(function () {
                sessionRequest = null;
            });

        return sessionRequest;
    }

    async function post(action, formOrData, options) {
        const settings = options || {};
        const form = formOrData instanceof HTMLFormElement ? formOrData : null;

        // Повторная отправка той же формы ждёт уже выполняющийся запрос,
        // а не создаёт второй POST на сервер.
        if (form && formRequests.has(form)) {
            return formRequests.get(form);
        }

        const requestPromise = (async function () {
            const session = await getSession();
            const csrf = settings.csrf || session.csrf || '';
            let body;

            if (form) {
                body = new FormData(form);
            } else if (formOrData instanceof FormData) {
                body = formOrData;
            } else {
                body = new FormData();
                Object.entries(formOrData || {}).forEach(function (entry) {
                    body.append(entry[0], entry[1]);
                });
            }

            body.set('csrf', csrf);

            const response = await fetch(API_URL + encodeURIComponent(action), {
                method: 'POST',
                credentials: 'same-origin',
                headers: {
                    'Accept': 'application/json',
                    'X-CSRF-Token': csrf
                },
                body: body
            });

            const result = await readJson(response);

            // После операций с учётной записью состояние пользователя
            // может измениться, поэтому следующая проверка обновит его.
            if (action === 'login' || action === 'register' || action === 'logout') {
                sessionCache = null;
            }

            return result;
        })();

        if (form) {
            formRequests.set(form, requestPromise);
        }

        try {
            return await requestPromise;
        } finally {
            if (form && formRequests.get(form) === requestPromise) {
                formRequests.delete(form);
            }
        }
    }

    window.SiteAPI = Object.freeze({
        getSession: getSession,
        post: post
    });
})(window);
