(function () {
    'use strict';

    function getEndpoint() {
        var script = document.currentScript;
        if (script && script.src) {
            return new URL('../stats_collect.php', script.src).toString();
        }
        // Fallback для страниц, где currentScript недоступен.
        return 'stats_collect.php';
    }

    function sendStats() {
        try {
            var payload = new URLSearchParams();
            payload.append('event_type', 'page_view');
            payload.append('page', window.location.pathname + window.location.search);
            payload.append('meta', JSON.stringify({
                title: document.title || '',
                referrer: document.referrer || ''
            }));

            fetch(getEndpoint(), {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/x-www-form-urlencoded;charset=UTF-8',
                    'Accept': 'application/json'
                },
                body: payload.toString(),
                credentials: 'same-origin',
                keepalive: true
            }).catch(function () { /* статистика не должна ломать страницу */ });
        } catch (e) {
            // no-op
        }
    }

    if (document.readyState === 'complete') {
        setTimeout(sendStats, 0);
    } else {
        window.addEventListener('load', function () {
            setTimeout(sendStats, 0);
        });
    }
})();
