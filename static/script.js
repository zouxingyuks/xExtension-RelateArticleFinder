(function () {
    'use strict';

    function setEmbedStatus(statusElement, type, message) {
        if (!statusElement) {
            return;
        }

        statusElement.className = 'raf-embed-status raf-embed-status--' + type;
        statusElement.textContent = message;
    }

    // Use event delegation so the handler works even when the configure panel
    // is injected into the DOM after initial page load (AJAX slider).
    document.addEventListener('click', function (e) {
        var btn = e.target;
        if (!btn || btn.id !== 'raf-embed-btn') return;

        var url    = btn.getAttribute('data-url');
        var csrf   = btn.getAttribute('data-csrf');
        var status = document.getElementById('raf-embed-status');

        btn.disabled = true;
        setEmbedStatus(status, 'loading', '处理中…');

        var body = new URLSearchParams();
        body.append('_csrf', csrf || '');

        fetch(url, {
            method: 'POST',
            headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
            body: body.toString(),
        })
            .then(function (res) { return res.json(); })
            .then(function (data) {
                if (data && data.error) {
                    setEmbedStatus(status, 'error', '✗ ' + data.error);
                } else {
                    setEmbedStatus(status, 'success', '✓ processed: ' + (data ? data.count : 0));
                }
            })
            .catch(function (err) {
                setEmbedStatus(status, 'error', '✗ ' + (err && err.message ? err.message : 'request_failed'));
            })
            .finally(function () {
                btn.disabled = false;
            });
    });
})();
