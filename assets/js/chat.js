/**
 * Live-Chat (partials/app_shell.php, Endpunkte in ChatController).
 * Ein Verlauf aus Sektor, Allianz, Meta (Allianz + Bündnispartner), Server und Global;
 * geschrieben wird in einen Kanal.
 * Offen: Abfrage alle 3 s, geschlossen alle 30 s (nur für den Ungelesen-Zähler),
 * Tab im Hintergrund: 60 s. Einstellungen je Server im localStorage.
 * Texte werden ausschließlich per textContent ausgegeben.
 */
(function () {
    'use strict';
    const panel = document.getElementById('chat');
    if (!panel) return;

    const $ = (sel, root) => (root || panel).querySelector(sel);
    const $$ = (sel, root) => Array.from((root || panel).querySelectorAll(sel));
    const slug = panel.dataset.slug;
    const key = (k) => 'de-chat:' + slug + ':' + k;
    const store = {
        get(k, d) { try { const v = localStorage.getItem(key(k)); return v === null ? d : JSON.parse(v); } catch (e) { return d; } },
        set(k, v) { try { localStorage.setItem(key(k), JSON.stringify(v)); } catch (e) { /* privat-Modus */ } },
    };

    const LABEL = { sector: 'Sektor', alliance: 'Allianz', meta: 'Meta', server: 'Server', global: 'Global' };
    const SHORT = { sector: 'Sek', alliance: 'All', meta: 'Meta', server: 'Srv', global: 'Glo' };
    const log = $('.chat-log');
    const input = $('.chat-form input');
    const hint = $('.chat-hint');
    const menu = $('.chat-menu');
    const badges = Array.from(document.querySelectorAll('[data-act="toggle-chat"] .app-badge'));

    let lastS = 0, lastG = 0, loaded = false, me = { alliance: true, sector: true, mod: false, ignored: [] };
    // Neue Kanäle (z. B. Meta) sind bei gespeicherten Filtern alter Versionen sichtbar
    let filters = Object.assign({ sector: true, alliance: true, meta: true, server: true, global: true }, store.get('filters', {}));
    let writeTo = store.get('to', 'sector');
    // Erster Besuch: vorhandener Verlauf zählt nicht als ungelesen
    const firstVisit = store.get('seen', null) === null;
    let seen = store.get('seen', { s: 0, g: 0 });
    let unread = 0, timer = null, busy = false, lastDay = '';

    // ─── Öffnen / Schließen ──────────────────────────────────────────────────
    const isOpen = () => !panel.hidden;
    function open() {
        const nav = document.getElementById('game-nav');
        if (nav && nav.classList.contains('open') && typeof window.toggleNav === 'function') window.toggleNav();
        panel.hidden = false;
        document.body.classList.add('chat-open');
        store.set('open', true);
        markSeen();
        scrollDown(true);
        if (window.matchMedia('(min-width: 769px)').matches) input.focus();
        schedule(0);
    }
    function close() {
        panel.hidden = true;
        document.body.classList.remove('chat-open');
        store.set('open', false);
        closeMenu();
        schedule(30000);
    }
    document.addEventListener('click', (e) => {
        const t = e.target.closest('[data-act="toggle-chat"]');
        if (t) { e.preventDefault(); isOpen() ? close() : open(); }
        else if (e.target.closest('[data-nav]') && isOpen()) close();
    });
    $('[data-act="close"]').addEventListener('click', close);
    $('[data-act="settings"]').addEventListener('click', () => {
        const s = $('.chat-settings');
        s.hidden = !s.hidden;
        renderIgnored();
    });
    document.addEventListener('keydown', (e) => { if (e.key === 'Escape' && isOpen()) close(); });

    // ─── Filter & Zielkanal ──────────────────────────────────────────────────
    function applyFilters() {
        $$('.chat-filters .chat-chip').forEach((b) => b.setAttribute('aria-pressed', filters[b.dataset.filter] ? 'true' : 'false'));
        Object.keys(LABEL).forEach((ch) => panel.classList.toggle('hide-' + ch, !filters[ch]));
        scrollDown(true);
    }
    $$('.chat-filters .chat-chip').forEach((b) => b.addEventListener('click', () => {
        filters[b.dataset.filter] = !filters[b.dataset.filter];
        store.set('filters', filters);
        applyFilters();
    }));
    function applyTo() {
        const off = (ch) => ((ch === 'alliance' || ch === 'meta') && !me.alliance) || (ch === 'sector' && !me.sector);
        if (off(writeTo)) writeTo = 'server';
        $$('.chat-to .chat-chip').forEach((b) => {
            const ch = b.dataset.to;
            b.setAttribute('aria-checked', ch === writeTo ? 'true' : 'false');
            b.disabled = off(ch);
            if (ch === 'meta') b.title = me.partners ? 'Eigene Allianz + ' + me.partners + ' Bündnispartner' : 'Eigene Allianz + Bündnispartner (noch keine Bündnisse)';
        });
        $('.chat-form').className = 'chat-form to-' + writeTo;
        input.placeholder = 'Nachricht an ' + LABEL[writeTo] + ' …';
    }
    $$('.chat-to .chat-chip').forEach((b) => b.addEventListener('click', () => {
        writeTo = b.dataset.to;
        store.set('to', writeTo);
        applyTo();
        input.focus();
    }));

    // ─── Ausgabe ─────────────────────────────────────────────────────────────
    function nearBottom() { return log.scrollHeight - log.scrollTop - log.clientHeight < 80; }
    function scrollDown(force) { if (force || nearBottom()) log.scrollTop = log.scrollHeight; }

    function el(tag, cls, text) {
        const n = document.createElement(tag);
        if (cls) n.className = cls;
        if (text !== undefined) n.textContent = text;
        return n;
    }
    // @Erwähnungen hervorheben: bekannte Namen (auch mit Leerzeichen, längster Treffer),
    // sonst @Wort. Der eigene Name wird stärker markiert. Nur Textknoten, kein HTML.
    const knownNames = new Set();
    function mentionText(text) {
        const span = el('span', 'chat-text');
        let buf = '', i = 0, mentionsMe = false;
        const flush = () => { if (buf) { span.appendChild(document.createTextNode(buf)); buf = ''; } };
        const myName = (me.name || '').toLowerCase();
        while (i < text.length) {
            if (text[i] === '@' && (i === 0 || /[\s([]/.test(text[i - 1]))) {
                const rest = text.slice(i + 1), low = rest.toLowerCase();
                let hit = '';
                [me.name, ...knownNames].forEach((n) => {
                    if (!n || n.length <= hit.length || !low.startsWith(n.toLowerCase())) return;
                    const after = rest.charAt(n.length);
                    if (after === '' || /[\s.,:;!?)\]]/.test(after)) hit = rest.slice(0, n.length);
                });
                if (!hit) { const w = rest.match(/^[^\s.,:;!?()[\]@]+/); if (w) hit = w[0]; }
                if (hit) {
                    flush();
                    const isMe = myName !== '' && hit.toLowerCase() === myName;
                    mentionsMe = mentionsMe || isMe;
                    span.appendChild(el('span', 'chat-mention' + (isMe ? ' is-me' : ''), '@' + hit));
                    i += 1 + hit.length;
                    continue;
                }
            }
            buf += text[i++];
        }
        flush();
        return { node: span, mentionsMe };
    }
    // Sektorstatus-Meldung (ChatController::sectorAlert, einzeilig gespeichert:
    // „🚨 Sektorstatus Ziel (s:y): … – ⚔ … | 🛡 …“) mehrzeilig und farbig darstellen
    function sectorAlert(text) {
        if (!text.startsWith('🚨 Sektorstatus')) return null;
        const cut = text.indexOf(' – ');
        const head = cut > 0 ? text.slice(0, cut) : text;
        const box = el('span', 'chat-text chat-alert-body');
        box.appendChild(el('span', 'chat-alert-head', head));
        if (cut > 0) {
            text.slice(cut + 3).split(' | ').forEach((part) => {
                const p = part.trim();
                if (!p) return;
                box.appendChild(el('span', 'chat-alert-row ' + (p.startsWith('⚔') ? 'is-att' : p.startsWith('🛡') ? 'is-def' : ''), p));
            });
        }
        return box;
    }
    function addLine(m) {
        if (m.day !== lastDay) {
            lastDay = m.day;
            log.appendChild(el('div', 'chat-day', m.day));
        }
        const line = el('div', 'chat-line ch-' + m.ch + (m.me ? ' is-me' : ''));
        line.dataset.k = m.k; line.dataset.id = m.id;
        line.appendChild(el('span', 'chat-time', m.time));
        line.appendChild(el('span', 'chat-ch', SHORT[m.ch] || '?'));
        if (m.tag) line.appendChild(el('span', 'chat-tag', m.tag));
        const name = el('button', 'chat-name', m.name);
        name.type = 'button';
        name.dataset.k = m.k; name.dataset.id = m.id; name.dataset.name = m.name; name.dataset.me = m.me ? '1' : '';
        line.appendChild(name);
        knownNames.add(m.name);
        const alert = sectorAlert(m.text);
        if (alert) {
            line.classList.add('chat-alert');
            line.appendChild(alert);
            // Sektorstatus aus dem Allianzchat für die Bündnispartner im Meta-Chat freigeben
            if (m.ch === 'alliance' && m.k === 's') {
                const share = el('button', 'chat-share', '↗ In Meta teilen');
                share.type = 'button';
                share.title = 'Meldung in den Meta-Chat (Allianz + Bündnispartner) stellen';
                share.addEventListener('click', () => doShare(m.id, share));
                alert.appendChild(share);
            }
        } else {
            const text = mentionText(m.text);
            if (text.mentionsMe && !m.me) line.classList.add('mentions-me');
            line.appendChild(text.node);
        }
        line.title = LABEL[m.ch] + (m.tag ? ' · ' + m.tag : '') + ' · ' + m.day + ' ' + m.time;
        log.appendChild(line);
    }
    function render(messages) {
        const stick = nearBottom() || !loaded;
        messages.forEach((m) => {
            addLine(m);
            const isNew = m.k === 'g' ? m.id > seen.g : m.id > seen.s;
            if (isNew && !m.me && filters[m.ch] && !isOpen()) unread++;
        });
        // Verlauf begrenzen
        const lines = log.children;
        while (lines.length > 400) log.removeChild(lines[0]);
        if (isOpen()) markSeen();
        updateBadge();
        if (stick) scrollDown(true);
    }
    function markSeen() {
        seen = { s: Math.max(seen.s, lastS), g: Math.max(seen.g, lastG) };
        store.set('seen', seen);
        unread = 0;
        updateBadge();
    }
    function updateBadge() {
        badges.forEach((b) => { b.hidden = unread === 0; b.textContent = unread >= 10 ? '10+' : String(unread); });
    }
    function showHint(text) {
        hint.textContent = text || '';
        hint.hidden = !text;
        if (text) setTimeout(() => { if (hint.textContent === text) hint.hidden = true; }, 6000);
    }

    // ─── Server ──────────────────────────────────────────────────────────────
    async function call(url, opts) {
        const r = await fetch(url, Object.assign({ credentials: 'same-origin', headers: { 'Accept': 'application/json' } }, opts || {}));
        const ct = r.headers.get('content-type') || '';
        if (!ct.includes('application/json')) throw new Error('Sitzung abgelaufen – bitte Seite neu laden.');
        return r.json();
    }
    function post(url, data) {
        const fd = new FormData();
        fd.append('_csrf', panel.dataset.csrf);
        Object.keys(data).forEach((k) => fd.append(k, data[k]));
        return call(url, { method: 'POST', body: fd });
    }

    async function poll() {
        if (busy) return;
        busy = true;
        try {
            const d = await call(panel.dataset.poll + '?s=' + lastS + '&g=' + lastG);
            if (!d.ok) { showHint(d.error || 'Chat nicht erreichbar.'); return; }
            if (d.me) { me = d.me; applyTo(); renderIgnored(); }
            lastS = Math.max(lastS, d.s || 0);
            lastG = Math.max(lastG, d.g || 0);
            if (firstVisit && !loaded) { seen = { s: lastS, g: lastG }; store.set('seen', seen); }
            render(d.messages || []);
            if (!loaded) {
                loaded = true;
                if (!log.children.length) log.appendChild(el('div', 'chat-empty', 'Noch keine Nachrichten – schreib die erste!'));
            }
        } catch (e) {
            showHint(e.message || 'Chat nicht erreichbar.');
        } finally {
            busy = false;
            schedule();
        }
    }
    function schedule(ms) {
        clearTimeout(timer);
        if (ms === undefined) ms = document.hidden ? 60000 : (isOpen() ? 3000 : 30000);
        timer = setTimeout(poll, ms);
    }
    document.addEventListener('visibilitychange', () => { if (!document.hidden) schedule(isOpen() ? 0 : 3000); });

    $('.chat-form').addEventListener('submit', async (e) => {
        e.preventDefault();
        const text = input.value.trim();
        if (!text) return;
        input.disabled = true;
        try {
            const d = await post(panel.dataset.send, { channel: writeTo, message: text });
            if (d.ok) { input.value = ''; hideSuggest(); const empty = $('.chat-empty'); if (empty) empty.remove(); schedule(0); }
            else showHint(d.error || 'Nicht gesendet.');
        } catch (err) {
            showHint(err.message);
        } finally {
            input.disabled = false;
            input.focus();
        }
    });

    // ─── @-Vervollständigung ─────────────────────────────────────────────────
    // Tippt man „@Na…“, schlägt die Liste über dem Eingabefeld Namen vor: zuerst aus dem
    // Verlauf (auch andere Server im Global-Chat), dann Spieler dieses Servers (chat/names).
    // ↑/↓ wählen, Enter/Tab übernehmen, Esc schließt.
    const sugg = $('.chat-suggest');
    let sugItems = [], sugActive = -1, sugSeq = 0, sugTimer = null, sugCtx = null;
    function mentionCtx() {
        const pos = input.selectionStart === null ? input.value.length : input.selectionStart;
        const before = input.value.slice(0, pos);
        const at = before.lastIndexOf('@');
        if (at < 0 || (at > 0 && !/[\s([]/.test(before[at - 1]))) return null;
        const q = before.slice(at + 1);
        if (q.length > 32 || /[@\n]/.test(q) || /\s\s/.test(q)) return null;
        return { at, pos, q };
    }
    function hideSuggest() {
        sugg.hidden = true; sugg.textContent = ''; sugItems = []; sugActive = -1; sugCtx = null;
        input.setAttribute('aria-expanded', 'false');
        input.removeAttribute('aria-activedescendant');
    }
    function localNames(q) {
        const lq = q.toLowerCase(), my = (me.name || '').toLowerCase();
        const all = Array.from(knownNames).filter((n) => n && n.toLowerCase() !== my);
        const pre = all.filter((n) => n.toLowerCase().startsWith(lq));
        const mid = lq ? all.filter((n) => !n.toLowerCase().startsWith(lq) && n.toLowerCase().includes(lq)) : [];
        return pre.sort((a, b) => a.localeCompare(b)).concat(mid);
    }
    function showSuggest(names) {
        const seenN = new Set();
        sugItems = names.filter((n) => { const l = n.toLowerCase(); if (seenN.has(l)) return false; seenN.add(l); return true; }).slice(0, 8);
        sugg.textContent = '';
        if (!sugItems.length) { hideSuggest(); return; }
        sugItems.forEach((n, i) => {
            const li = el('li', 'chat-suggest-item', '@' + n);
            li.id = 'chat-sug-' + i;
            li.setAttribute('role', 'option');
            li.addEventListener('pointerdown', (e) => { e.preventDefault(); pickSuggest(i); });
            sugg.appendChild(li);
        });
        sugActive = Math.min(Math.max(sugActive, 0), sugItems.length - 1);
        markSuggest();
        sugg.hidden = false;
        input.setAttribute('aria-expanded', 'true');
    }
    function markSuggest() {
        Array.from(sugg.children).forEach((li, i) => li.setAttribute('aria-selected', i === sugActive ? 'true' : 'false'));
        if (sugActive >= 0) input.setAttribute('aria-activedescendant', 'chat-sug-' + sugActive);
    }
    function pickSuggest(i) {
        const ctx = mentionCtx() || sugCtx;
        const name = sugItems[i];
        if (!ctx || !name) return hideSuggest();
        const after = input.value.slice(ctx.pos).replace(/^\S*/, '').replace(/^\s+/, '');
        const head = input.value.slice(0, ctx.at) + '@' + name + ' ';
        input.value = head + after;
        input.setSelectionRange(head.length, head.length);
        hideSuggest();
        input.focus();
    }
    function updateSuggest() {
        const ctx = mentionCtx();
        clearTimeout(sugTimer);
        if (!ctx) { hideSuggest(); return; }
        sugCtx = ctx;
        const local = localNames(ctx.q);
        showSuggest(local);
        if (ctx.q === '' || !panel.dataset.names) return;
        const seq = ++sugSeq;
        sugTimer = setTimeout(async () => {
            try {
                const d = await call(panel.dataset.names + '?q=' + encodeURIComponent(ctx.q));
                if (seq !== sugSeq || !d.ok || !mentionCtx()) return;
                const my = (me.name || '').toLowerCase();
                showSuggest(localNames(mentionCtx().q).concat((d.names || []).filter((n) => n.toLowerCase() !== my)));
            } catch (e) { /* Vorschläge sind optional */ }
        }, 150);
    }
    input.addEventListener('input', updateSuggest);
    input.addEventListener('click', updateSuggest);
    input.addEventListener('blur', () => setTimeout(hideSuggest, 100));
    input.addEventListener('keydown', (e) => {
        if (sugg.hidden || !sugItems.length) return;
        if (e.key === 'ArrowDown' || e.key === 'ArrowUp') {
            e.preventDefault();
            const d = e.key === 'ArrowDown' ? 1 : -1;
            sugActive = (sugActive + d + sugItems.length) % sugItems.length;
            markSuggest();
        } else if (e.key === 'Enter' || e.key === 'Tab') {
            e.preventDefault();
            pickSuggest(Math.max(0, sugActive));
        } else if (e.key === 'Escape') {
            e.preventDefault();
            e.stopPropagation();
            hideSuggest();
        }
    });

    // ─── Namensmenü: erwähnen, ignorieren, löschen ───────────────────────────
    function closeMenu() { menu.hidden = true; menu.textContent = ''; }
    log.addEventListener('click', (e) => {
        const n = e.target.closest('.chat-name');
        if (!n) return;
        menu.textContent = '';
        const add = (label, fn) => { const b = el('button', '', label); b.type = 'button'; b.addEventListener('click', () => { closeMenu(); fn(); }); menu.appendChild(b); };
        add('Erwähnen', () => { input.value = '@' + n.dataset.name + ' ' + input.value; input.focus(); });
        if (!n.dataset.me) add('Ignorieren', () => doIgnore(n.dataset.k, n.dataset.id, n.dataset.name));
        if (me.mod) add('Nachricht löschen', () => doDelete(n.dataset.k, n.dataset.id));
        const r = n.getBoundingClientRect(), p = panel.getBoundingClientRect();
        menu.style.top = (r.bottom - p.top + 4) + 'px';
        menu.style.left = Math.max(8, Math.min(r.left - p.left, p.width - 170)) + 'px';
        menu.hidden = false;
        e.stopPropagation();
    });
    panel.addEventListener('click', (e) => { if (!menu.hidden && !e.target.closest('.chat-menu')) closeMenu(); });

    async function doIgnore(k, id, name) {
        if (!confirm(name + ' ignorieren? Seine Nachrichten im Sektor-, Server- und globalen Chat werden ausgeblendet.')) return;
        const d = await post(panel.dataset.ignore, { kind: k, id: id }).catch((e) => ({ ok: false, error: e.message }));
        if (!d.ok) return showHint(d.error);
        me.ignored = d.ignored || [];
        renderIgnored();
        reload();
    }
    async function doShare(id, btn) {
        btn.disabled = true;
        const d = await post(panel.dataset.share, { id: id }).catch((e) => ({ ok: false, error: e.message }));
        if (!d.ok) { btn.disabled = false; return showHint(d.error || 'Nicht geteilt.'); }
        btn.textContent = '✓ in Meta geteilt';
        schedule(0);
    }
    async function doDelete(k, id) {
        if (!confirm('Nachricht für alle löschen?')) return;
        const d = await post(panel.dataset.delete, { kind: k, id: id }).catch((e) => ({ ok: false, error: e.message }));
        if (!d.ok) return showHint(d.error || 'Nicht gelöscht.');
        const line = log.querySelector('.chat-line[data-k="' + k + '"][data-id="' + id + '"]');
        if (line) line.remove();
    }
    function renderIgnored() {
        const box = $('.chat-ignored');
        box.textContent = '';
        if (!me.ignored || !me.ignored.length) { box.appendChild(el('span', 'chat-muted', 'Niemand.')); return; }
        me.ignored.forEach((i) => {
            const row = el('div', 'chat-ignored-row');
            row.appendChild(el('span', '', i.name || ('#' + i.acc)));
            const b = el('button', 'chat-link', 'aufheben');
            b.type = 'button';
            b.addEventListener('click', async () => {
                const d = await post(panel.dataset.ignore, { undo: 1, acc: i.acc }).catch(() => ({ ok: false }));
                if (d.ok) { me.ignored = d.ignored || []; renderIgnored(); reload(); }
            });
            row.appendChild(b);
            box.appendChild(row);
        });
    }
    /** Verlauf neu laden (nach Ignorieren/Aufheben). */
    function reload() {
        log.textContent = ''; lastS = 0; lastG = 0; lastDay = ''; loaded = false;
        schedule(0);
    }

    // ─── Start ───────────────────────────────────────────────────────────────
    applyFilters();
    applyTo();
    if (store.get('open', false) && window.matchMedia('(min-width: 769px)').matches) open();
    else schedule(0);
})();
