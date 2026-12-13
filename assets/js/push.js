/**
 * Angriffswarnungen per Browser-Push: Abo dieses Geräts ein-/ausschalten.
 * Server: /portal/account/push/subscribe|unsubscribe (CSRF), Schlüssel = VAPID public key (base64url).
 */
(function () {
    'use strict';

    function keyToBytes(s) {
        s = s.replace(/-/g, '+').replace(/_/g, '/');
        while (s.length % 4) s += '=';
        var bin = atob(s), out = new Uint8Array(bin.length);
        for (var i = 0; i < bin.length; i++) out[i] = bin.charCodeAt(i);
        return out;
    }
    function post(url, csrf, fields) {
        var body = new URLSearchParams();
        body.set('_csrf', csrf);
        Object.keys(fields || {}).forEach(function (k) { body.set(k, fields[k]); });
        return fetch(url, { method: 'POST', body: body, credentials: 'same-origin', headers: { 'Accept': 'application/json' } })
            .then(function (r) { return r.json().catch(function () { return { ok: false, error: 'Serverfehler (' + r.status + ')' }; }); });
    }

    window.AttackPush = {
        init: function (o) {
            var btn = o.button, status = o.status;
            function say(t, err) { status.textContent = t; status.classList.toggle('text-red', !!err); }
            // .btn setzt display selbst – das hidden-Attribut allein blendet nicht aus
            function show(on) { btn.hidden = !on; btn.style.display = on ? '' : 'none'; }
            show(false);

            if (!('serviceWorker' in navigator) || !('PushManager' in window) || !window.isSecureContext) {
                var ios = /iPad|iPhone|iPod/.test(navigator.userAgent);
                say(ios ? 'Auf iPhone/iPad gehen Push-Warnungen nur, wenn du die Seite über „Teilen → Zum Home-Bildschirm“ als App öffnest.'
                        : 'Dieser Browser unterstützt keine Push-Benachrichtigungen (oder die Seite läuft ohne HTTPS).', true);
                show(false);
                return;
            }
            var reg = null, sub = null;

            function render() {
                show(true);
                btn.disabled = false;
                if (sub) { btn.textContent = '🔕 Auf diesem Gerät ausschalten'; say('Auf diesem Gerät eingeschaltet.'); }
                else if (Notification.permission === 'denied') {
                    show(false);
                    say('Benachrichtigungen sind für diese Seite im Browser blockiert – in den Website-Einstellungen erlauben.', true);
                } else { btn.textContent = '🔔 Auf diesem Gerät einschalten'; say('Auf diesem Gerät aus.'); }
            }

            navigator.serviceWorker.register(o.swUrl, { scope: o.scope }).then(function (r) {
                reg = r;
                return navigator.serviceWorker.ready;
            }).then(function () {
                return reg.pushManager.getSubscription();
            }).then(function (s) { sub = s; render(); })
              .catch(function (e) { say('Service Worker: ' + (e && e.message || e), true); show(false); });

            btn.addEventListener('click', function () {
                btn.disabled = true;
                if (sub) {
                    var ep = sub.endpoint;
                    sub.unsubscribe().then(function () {
                        return post(o.unsubscribeUrl, o.csrf, { endpoint: ep });
                    }).then(function () { location.reload(); })
                      .catch(function (e) { say(e.message || String(e), true); btn.disabled = false; });
                    return;
                }
                Notification.requestPermission().then(function (p) {
                    if (p !== 'granted') throw new Error('Benachrichtigungen wurden nicht erlaubt.');
                    return reg.pushManager.subscribe({ userVisibleOnly: true, applicationServerKey: keyToBytes(o.key) });
                }).then(function (s) {
                    return post(o.subscribeUrl, o.csrf, { payload: JSON.stringify(s.toJSON()) }).then(function (r) {
                        if (!r.ok) { s.unsubscribe(); throw new Error(r.error || 'Speichern fehlgeschlagen.'); }
                        location.reload();
                    });
                }).catch(function (e) { say(e.message || String(e), true); btn.disabled = false; });
            });
        }
    };
})();
