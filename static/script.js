(function () {
    'use strict';

    document.addEventListener('DOMContentLoaded', function () {
        var btn = document.getElementById('raf-embed-btn');
        if (!btn) return;

        btn.addEventListener('click', function () {
            var url    = btn.getAttribute('data-url');
            var csrf   = btn.getAttribute('data-csrf');
            var status = document.getElementById('raf-embed-status');

            btn.disabled = true;
            if (status) status.textContent = '…';

            var body = new URLSearchParams();
            body.append('_csrf', csrf);

            fetch(url, {
                method: 'POST',
                headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
                body: body.toString(),
            })
                .then(function (res) { return res.json(); })
                .then(function (data) {
                    if (data.error) {
                        if (status) status.textContent = '✗ ' + data.error;
                    } else {
                        if (status) status.textContent = '✓ processed: ' + data.count;
                    }
                })
                .catch(function (err) {
                    if (status) status.textContent = '✗ ' + err.message;
                })
                .finally(function () {
                    btn.disabled = false;
                });
        });
    });
})();
