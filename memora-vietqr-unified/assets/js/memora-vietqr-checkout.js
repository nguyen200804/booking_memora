(function () {
    'use strict';
    if (window.MemoraVietQRCheckout22) return;
    window.MemoraVietQRCheckout22 = true;
    var current = null, priorFocus = null;
    function openModal(modal) {
        if (!modal) return;
        priorFocus = document.activeElement;
        modal.hidden = false;
        current = modal;
        document.body.classList.add('memora-vietqr-modal-open');
        var dialog = modal.querySelector('.memora-vietqr-modal__dialog');
        if (dialog) dialog.focus({ preventScroll: true });
    }
    function closeModal(modal) {
        if (!modal) return;
        modal.hidden = true;
        document.body.classList.remove('memora-vietqr-modal-open');
        if (modal === current) current = null;
        if (priorFocus && document.contains(priorFocus) && priorFocus.focus) priorFocus.focus({ preventScroll: true });
    }
    function copyText(txt, btn) {
        function done() { var old = btn.textContent; btn.textContent = 'Đã sao chép'; setTimeout(function () { if (document.contains(btn)) btn.textContent = old; }, 1600); }
        if (navigator.clipboard && window.isSecureContext) navigator.clipboard.writeText(txt).then(done).catch(function () { });
        else { var t = document.createElement('textarea'); t.value = txt; t.style.position = 'fixed'; t.style.opacity = '0'; document.body.appendChild(t); t.select(); try { if (document.execCommand('copy')) done(); } catch (e) { } document.body.removeChild(t); }
    }
    function updateBank(select) {
        var box = select.closest('.memora-vietqr-mobile-pay');
        if (!box) return;
        var link = box.querySelector('.memora-vietqr-mobile-pay__open');
        if (!link) return;
        var app = select.value, acc = box.dataset.account, bank = box.dataset.bank, amount = box.dataset.amount, memo = box.dataset.memo;
        var valid = Boolean(app && /^[a-z0-9-]{2,24}$/.test(app) && /^[A-Z0-9]{2,12}$/.test(bank || '') && /^[0-9]{5,30}$/.test(acc || '') && /^[1-9][0-9]*$/.test(amount || '') && /^[A-Z0-9]{2,13}$/.test(memo || ''));
        if (!valid) { link.removeAttribute('href'); link.setAttribute('aria-disabled', 'true'); return; }
        var u = new URL('https://dl.vietqr.io/pay');
        u.searchParams.set('app', app); u.searchParams.set('ba', acc + '@' + bank.toLowerCase()); u.searchParams.set('am', amount); u.searchParams.set('tn', memo);
        u.searchParams.set('bn', box.dataset.owner || ''); u.searchParams.set('url', box.dataset.home || location.origin);
        link.href = u.toString(); link.setAttribute('aria-disabled', 'false');
    }
    document.addEventListener('click', function (ev) {
        var target = ev.target;
        if (!(target instanceof Element)) return;
        var opener = target.closest('[data-memora-vietqr-open]');
        if (opener) { ev.preventDefault(); openModal(document.getElementById(opener.getAttribute('data-memora-vietqr-open'))); return; }
        var closer = target.closest('[data-memora-vietqr-close]');
        if (closer) { ev.preventDefault(); closeModal(closer.closest('.memora-vietqr-modal')); return; }
        var copier = target.closest('[data-memora-copy]');
        if (copier) { ev.preventDefault(); copyText(copier.getAttribute('data-memora-copy') || '', copier); return; }
        var link = target.closest('.memora-vietqr-mobile-pay__open');
        if (link && (link.getAttribute('aria-disabled') === 'true' || !link.getAttribute('href'))) { ev.preventDefault(); var bank = link.closest('.memora-vietqr-mobile-pay').querySelector('select'); if (bank) bank.focus(); }
    });
    document.addEventListener('change', function (ev) { var t = ev.target; if (t instanceof Element && t.matches('.memora-vietqr-mobile-pay__select')) updateBank(t); });
    document.addEventListener('keydown', function (ev) {
        if (!current) return;
        if (ev.key === 'Escape') { ev.preventDefault(); closeModal(current); return; }
        if (ev.key === 'Tab') {
            var nodes = Array.from(current.querySelectorAll('button:not([disabled]),a[href],select:not([disabled]),input:not([disabled]),[tabindex="0"]')).filter(function (el) { return el.getClientRects().length > 0 && !el.closest('[hidden]'); });
            if (!nodes.length) return;
            var first = nodes[0], last = nodes[nodes.length - 1];
            if (ev.shiftKey && (document.activeElement === first || document.activeElement === current.querySelector('.memora-vietqr-modal__dialog'))) { ev.preventDefault(); last.focus(); }
            else if (!ev.shiftKey && document.activeElement === last) { ev.preventDefault(); first.focus(); }
        }
    });
    function boot() {
        var modal = document.querySelector('.memora-vietqr-modal[data-vietqr-pending="1"]');
        if (modal && !document.querySelector('.memora-vietqr-paid-banner')) openModal(modal);
    }
    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', boot, { once: true });
    else boot();
})();
