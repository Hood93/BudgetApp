(function () {
    'use strict';
    const script = document.currentScript;
    const token = script.dataset.csrf;
    const base = script.dataset.base;
    const open = XMLHttpRequest.prototype.open;
    let redirected = false;
    XMLHttpRequest.prototype.open = function (method, url) {
        const result = open.apply(this, arguments);
        let target;
        try { target = new URL(url, location.href); } catch (_) { return result; }
        if (target.origin !== location.origin || !target.pathname.startsWith(base + 'php/')) return result;
        if (String(method).toUpperCase() === 'POST') this.setRequestHeader('X-Budget-CSRF', token);
        this.addEventListener('loadend', function () {
            if (this.status === 401 && !redirected) {
                redirected = true;
                const page = location.pathname.split('/').pop();
                location.replace(base + 'Login.php?next=' + encodeURIComponent(page));
            }
        }, {once: true});
        return result;
    };
    window.addEventListener('pageshow', function (event) {
        if (event.persisted) location.reload();
    });
})();
