(function () {
    'use strict';
    function boot() {
        document.querySelectorAll('.memora-vietqr-code[data-qr]').forEach(function (el) {
            if (el.dataset.rendered === 'yes') return;
            try { el.innerHTML = window.MemoraQRCode(el.getAttribute('data-qr')); el.dataset.rendered = 'yes'; }
            catch (e) { el.textContent = 'Không thể hiển thị QR. Vui lòng mở liên kết VietQR chính thức bên dưới.'; }
        });
        // Countdown follows server-side QR creation timestamp; reloading cannot restart it.
        document.querySelectorAll('.memora-vietqr-modal[data-vietqr-expiry]').forEach(function (modal) {
            var expiry = Number(modal.dataset.vietqrExpiry || 0) * 1000;
            var label = modal.querySelector('.memora-vietqr-countdown');
            var expired = false;
            if (!expiry || !label) return;
            function tick() {
                var remaining = Math.max(0, Math.ceil((expiry - Date.now()) / 1000));
                var minutes = String(Math.floor(remaining / 60)).padStart(2, '0');
                var seconds = String(remaining % 60).padStart(2, '0');
                label.textContent = minutes + ':' + seconds;
                if (remaining === 0 && !expired) {
                    expired = true;
                    modal.classList.add('memora-vietqr-expired');
                    label.textContent = '00:00';
                }
            }
            tick(); window.setInterval(tick, 1000);
        });
        document.querySelectorAll('.memora-vietqr-status[data-url]').forEach(function (el) {
            if (el.dataset.polling === 'yes') return;
            el.dataset.polling = 'yes';
            var url = el.dataset.url, key = el.dataset.key, waiting = el.closest('.memora-vietqr-payment')?.querySelector('.memora-vietqr-wait');
            var done = false, busy = false, timer = null, delay = 5000;
            if (!url || !key) return;
            function schedule(ms) { if (done) return; if (timer !== null) window.clearTimeout(timer); timer = window.setTimeout(check, ms); }
            function finish() {
                if (done) return; done = true;
                if (timer !== null) window.clearTimeout(timer);
                if (waiting) waiting.textContent = 'Đã nhận thanh toán thành công!';
                document.querySelectorAll('.memora-vietqr-modal').forEach(function (m) { m.hidden = true; });
                document.body.classList.remove('memora-vietqr-modal-open');
                document.querySelectorAll('.memora-vietqr-compact').forEach(function (card) {
                    card.innerHTML = '<div class="memora-vietqr-paid-success" role="status" aria-live="assertive"><span class="memora-vietqr-success-icon" aria-hidden="true">✓</span><strong>Thanh toán thành công</strong><p>Đã nhận tiền chuyển khoản. Đang cập nhật trạng thái đơn hàng...</p></div>';
                });
                var banner = document.createElement('div'); banner.className = 'memora-vietqr-paid-banner'; banner.setAttribute('role', 'status');
                banner.innerHTML = '<span aria-hidden="true">✓</span> Thanh toán thành công. Đã nhận chuyển khoản.';
                document.body.appendChild(banner);
                window.setTimeout(function () {
                    // Reload the existing order/thank-you page, where the theme renders paid status.
                    // Cache busting avoids showing the previous pending-payment HTML from a proxy.
                    try { var u = new URL(window.location.href); u.searchParams.set('memora_paid', String(Date.now())); window.location.replace(u.toString()); }
                    catch (e) { window.location.reload(); }
                }, 1800);
            }
            function check() {
                if (done || busy) return;
                // A tab may become hidden while the customer switches to a banking app.
                // Keep a retry scheduled, and also check immediately when they return.
                if (document.hidden) { schedule(delay); return; }
                busy = true;
                var endpoint = url + (url.indexOf('?') < 0 ? '?' : '&') + 'key=' + encodeURIComponent(key);
                fetch(endpoint, { cache: 'no-store', credentials: 'omit', headers: { 'Accept': 'application/json' } })
                    .then(function (res) { if (!res.ok) throw new Error('status unavailable'); return res.json(); })
                    .then(function (d) {
                        if (d && d.paid === true) { finish(); return; }
                        schedule(delay);
                    }).catch(function () { schedule(10000); })
                    .finally(function () { busy = false; });
            }
            function onReturn() { if (done) return; if (!document.hidden) { schedule(50); } }
            document.addEventListener('visibilitychange', onReturn);
            window.addEventListener('focus', onReturn);
            window.addEventListener('pageshow', onReturn);
            schedule(2500);
        });
    }
    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', boot);
    else boot();
})();
