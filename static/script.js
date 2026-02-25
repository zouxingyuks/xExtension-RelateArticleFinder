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
        setEmbedStatus(status, 'loading', '准备中…');

        var totalProcessed = 0;
        var batchNum       = 0;

        function runNextBatch() {
            batchNum++;
            setEmbedStatus(status, 'loading', '第 ' + batchNum + ' 批处理中… 已处理: ' + totalProcessed);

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
                        btn.disabled = false;
                        return;
                    }

                    totalProcessed += (data ? data.count : 0);

                    if (data && data.done) {
                        // No more entries to process
                        setEmbedStatus(status, 'success', '✓ 全量同步完成，共处理: ' + totalProcessed);
                        btn.disabled = false;
                        return;
                    }

                    if (data && data.deferred) {
                        // Rate limited — wait 5s then retry
                        setEmbedStatus(status, 'loading', '速率限制，5秒后继续… 已处理: ' + totalProcessed);
                        setTimeout(runNextBatch, 5000);
                        return;
                    }

                    // More batches remain — continue immediately
                    setTimeout(runNextBatch, 200);
                })
                .catch(function (err) {
                    setEmbedStatus(status, 'error', '✗ ' + (err && err.message ? err.message : 'request_failed'));
                    btn.disabled = false;
                });
        }

        runNextBatch();
    });
})();
