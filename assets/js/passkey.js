/**
 * Passkeys (WebAuthn) – Anmeldung und Registrierung.
 * Server-Endpunkte liefern/erwarten base64url; hier wird nur umgewandelt.
 */
(function () {
    'use strict';

    function b64uToBuf(s) {
        s = s.replace(/-/g, '+').replace(/_/g, '/');
        while (s.length % 4) s += '=';
        var bin = atob(s), buf = new Uint8Array(bin.length);
        for (var i = 0; i < bin.length; i++) buf[i] = bin.charCodeAt(i);
        return buf.buffer;
    }
    function bufToB64u(buf) {
        var bytes = new Uint8Array(buf), bin = '';
        for (var i = 0; i < bytes.length; i++) bin += String.fromCharCode(bytes[i]);
        return btoa(bin).replace(/\+/g, '-').replace(/\//g, '_').replace(/=+$/, '');
    }
    function post(url, csrf, data) {
        var body = new URLSearchParams();
        body.set('_csrf', csrf);
        if (data) body.set('payload', JSON.stringify(data));
        return fetch(url, { method: 'POST', body: body, credentials: 'same-origin', headers: { 'Accept': 'application/json' } })
            .then(function (r) { return r.json().catch(function () { return { ok: false, error: 'Serverfehler (' + r.status + ')' }; }); });
    }
    function supported() {
        return !!(window.PublicKeyCredential && navigator.credentials && window.isSecureContext);
    }
    function showError(el, msg) {
        if (!el) { alert(msg); return; }
        el.textContent = msg;
        el.hidden = false;
    }
    function errText(e) {
        if (e && e.name === 'NotAllowedError') return 'Vorgang abgebrochen oder Zeit abgelaufen.';
        if (e && e.name === 'InvalidStateError') return 'Dieser Passkey ist bereits registriert.';
        return (e && e.message) || 'Unbekannter Fehler.';
    }

    window.Passkey = {
        supported: supported,

        initLogin: function (o) {
            if (!supported() || !o.button) return;
            if (o.wrap) o.wrap.hidden = false;
            o.button.addEventListener('click', function () {
                if (o.error) o.error.hidden = true;
                o.button.disabled = true;
                post(o.optionsUrl, o.csrf).then(function (res) {
                    if (!res.ok) throw new Error(res.error || 'Fehler');
                    var opt = res.options;
                    opt.challenge = b64uToBuf(opt.challenge);
                    return navigator.credentials.get({ publicKey: opt });
                }).then(function (cred) {
                    return post(o.verifyUrl, o.csrf, {
                        id: cred.id,
                        clientDataJSON: bufToB64u(cred.response.clientDataJSON),
                        authenticatorData: bufToB64u(cred.response.authenticatorData),
                        signature: bufToB64u(cred.response.signature)
                    });
                }).then(function (res) {
                    if (!res.ok) throw new Error(res.error || 'Anmeldung fehlgeschlagen.');
                    window.location.href = res.redirect;
                }).catch(function (e) {
                    showError(o.error, errText(e));
                    o.button.disabled = false;
                });
            });
        },

        initRegister: function (o) {
            if (!o.button) return;
            if (!supported()) {
                o.button.disabled = true;
                showError(o.error, 'Dieser Browser unterstützt keine Passkeys (oder die Seite läuft ohne HTTPS).');
                return;
            }
            o.button.addEventListener('click', function () {
                if (o.error) o.error.hidden = true;
                var name = (o.nameInput && o.nameInput.value.trim()) || 'Passkey';
                o.button.disabled = true;
                post(o.optionsUrl, o.csrf).then(function (res) {
                    if (!res.ok) throw new Error(res.error || 'Fehler');
                    var opt = res.options;
                    opt.challenge = b64uToBuf(opt.challenge);
                    opt.user.id = b64uToBuf(opt.user.id);
                    (opt.excludeCredentials || []).forEach(function (c) { c.id = b64uToBuf(c.id); });
                    return navigator.credentials.create({ publicKey: opt });
                }).then(function (cred) {
                    return post(o.verifyUrl, o.csrf, {
                        name: name,
                        clientDataJSON: bufToB64u(cred.response.clientDataJSON),
                        attestationObject: bufToB64u(cred.response.attestationObject)
                    });
                }).then(function (res) {
                    if (!res.ok) throw new Error(res.error || 'Registrierung fehlgeschlagen.');
                    window.location.reload();
                }).catch(function (e) {
                    showError(o.error, errText(e));
                    o.button.disabled = false;
                });
            });
        }
    };
})();
