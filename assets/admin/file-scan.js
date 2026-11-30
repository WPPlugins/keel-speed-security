/* Keel: malware scan card. */
(function () {
    'use strict';

    var box = document.querySelector('[data-mw-box]');
    var cfg = window.KeelAdmin || {};
    var t = window.KeelMalware || {};
    if (!box || !cfg.ajax) {
        return;
    }

    function post(action, data) {
        var body = new FormData();
        body.append('action', action);
        body.append('nonce', cfg.nonce);
        Object.keys(data || {}).forEach(function (key) { body.append(key, data[key]); });
        return fetch(cfg.ajax, { method: 'POST', body: body, credentials: 'same-origin' })
            .then(function (r) { return r.text(); })
            .then(function (text) {
                var json;
                try { json = JSON.parse(text); } catch (e) { throw new Error(t.failed || 'Request failed'); }
                if (!json || !json.success) {
                    throw new Error((json && json.data && json.data.message) || 'Request failed');
                }
                return json.data;
            });
    }

    var live = box.querySelector('[data-mw-live]');
    var feed = box.querySelector('[data-mw-feed]');
    var shown = {};
    var running = false;
    var queue = [];
    var ticker = null;

    function setText(sel, value) {
        var el = box.querySelector(sel);
        if (el) { el.textContent = value; }
    }

    // Files arrive in batches; show them one by one so the list keeps moving.
    function pushFile(path) {
        if (!feed) { return; }
        var li = document.createElement('li');
        li.textContent = path;
        feed.insertBefore(li, feed.firstChild);
        while (feed.children.length > 12) { feed.removeChild(feed.lastChild); }
    }

    function drain() {
        if (ticker) { return; }
        ticker = setInterval(function () {
            if (!queue.length) { clearInterval(ticker); ticker = null; return; }
            pushFile(queue.shift());
        }, 90);
    }

    function show(p) {
        if (live) { live.hidden = false; }
        box.classList.remove('st-mwhero--new', 'st-mwhero--ok', 'st-mwhero--warn', 'st-mwhero--bad');
        box.classList.add('st-mwhero--busy');
        var bar = box.querySelector('[data-mw-bar]');
        if (bar) { bar.style.width = p.pct + '%'; }
        setText('[data-mw-pct]', p.pct + '%');
        setText('[data-mw-phase]', p.phase);
        setText('[data-mw-checked]', p.checked);
        setText('[data-mw-total]', p.total);
        setText('[data-mw-threats]', p.threats);
        if (t.scanning) { setText('[data-mw-title]', t.scanning); }
        var threats = box.querySelector('.st-mwhero__threats');
        if (threats) { threats.classList.toggle('is-bad', p.threats > 0); }
        var paused = box.querySelector('[data-mw-paused]');
        if (paused) { paused.hidden = p.status !== 'paused'; }
        (p.recent || []).forEach(function (path) {
            if (shown[path]) { return; }
            shown[path] = 1;
            queue.push(path);
        });
        if (queue.length > 30) { queue = queue.slice(-30); }
        drain();
    }

    function buttons(status) {
        var busy = status === 'running' || status === 'paused';
        box.querySelectorAll('[data-mw="start"], [data-mw-widebox]').forEach(function (b) { b.hidden = busy; });
        box.querySelectorAll('[data-mw="pause"]').forEach(function (b) { b.hidden = status !== 'running'; });
        box.querySelectorAll('[data-mw="resume"]').forEach(function (b) { b.hidden = status !== 'paused'; });
        box.querySelectorAll('[data-mw="cancel"]').forEach(function (b) { b.hidden = !busy; });
    }

    function loop() {
        if (!running) { return; }
        post('keel_malware', { do: 'step' }).then(function (p) {
            show(p);
            buttons(p.status);
            if (p.status === 'running') {
                setTimeout(loop, 150);
            } else {
                running = false;
                setTimeout(function () { window.location.reload(); }, 600);
            }
        }).catch(function () {
            // A slow step or a hiccup: try again, the scan keeps its place.
            setTimeout(loop, 3000);
        });
    }

    function control(what) {
        var data = { do: what };
        var wide = document.querySelector('[data-mw-wide]');
        if (what === 'start' && wide && wide.checked) { data.wide = 1; }
        return post('keel_malware', data).then(function (p) {
            if (what === 'cancel') { window.location.reload(); return; }
            show(p);
            buttons(p.status);
            if (p.status === 'running' && !running) {
                running = true;
                loop();
            } else if (p.status !== 'running') {
                running = false;
            }
        }).catch(function (err) {
            window.alert(err.message);
        });
    }

    document.addEventListener('click', function (e) {
        var b = e.target.closest('[data-mw]');
        if (!b) { return; }
        var what = b.getAttribute('data-mw');
        var ask = b.getAttribute('data-confirm');
        if (what === 'cancel') { ask = t.confirmCancel; }
        if (ask && !window.confirm(ask)) { return; }
        e.preventDefault();
        if (['start', 'pause', 'resume', 'cancel'].indexOf(what) > -1) {
            if (what === 'start') {
                show({ pct: 1, phase: t.starting || '', checked: '0', total: '0', threats: 0, status: 'running', recent: [] });
                buttons('running');
            }
            control(what);
            return;
        }
        if (what === 'check') {
            var out = document.querySelector('[data-mw-check-out]');
            var input = document.querySelector('[data-mw-path]');
            b.disabled = true;
            post('keel_malware', { do: 'check', path: input ? input.value : '' }).then(function (r) {
                b.disabled = false;
                if (out) { out.innerHTML = r.html; }
            }).catch(function (err) { b.disabled = false; window.alert(err.message); });
            return;
        }
        b.disabled = true;
        var req;
        if (what === 'ignore' || what === 'unignore') {
            req = post('keel_malware', { do: what, id: b.getAttribute('data-id') });
        } else {
            req = post('keel_malware_clean', { do: what, id: b.getAttribute('data-id') || '', ids: b.getAttribute('data-ids') || '[]' });
        }
        req.then(function (r) {
            if (r && r.errors && r.errors.length) { window.alert(r.errors.join('\n')); }
            window.location.reload();
        }).catch(function (err) {
            b.disabled = false;
            window.alert(err.message);
        });
    });

    // Threats found: offer help once per scan (per browser).
    (function () {
        var pop = document.querySelector('[data-mw-pop]');
        if (!pop) { return; }
        var key = 'keel_mw_help_' + pop.getAttribute('data-mw-pop');
        try { if (window.localStorage.getItem(key)) { return; } } catch (e) { /* Private mode: show it. */ }
        function hide() {
            pop.hidden = true;
            document.documentElement.classList.remove('st-modal-open');
            try { window.localStorage.setItem(key, '1'); } catch (e) { /* Ignore. */ }
        }
        setTimeout(function () {
            pop.hidden = false;
            document.documentElement.classList.add('st-modal-open');
        }, 700);
        pop.addEventListener('click', function (e) {
            if (e.target === pop || e.target.closest('[data-mw-pop-close]')) { hide(); }
        });
        document.addEventListener('keydown', function (e) { if (e.key === 'Escape' && !pop.hidden) { hide(); } });
    })();

    // A scan that is running when the page opens carries on from here.
    if (box.getAttribute('data-mw-status') === 'running') {
        running = true;
        loop();
    }
})();

/* The scan option's info popup: opens on click or tap (and on hover and focus, in CSS). */
(function () {
    document.addEventListener('click', function (e) {
        var btn = e.target.closest ? e.target.closest('[data-mw-info]') : null;
        document.querySelectorAll('.st-mwide').forEach(function (box) {
            var info = box.querySelector('[data-mw-info]');
            var open = info === btn && !box.classList.contains('is-open');
            if (box.contains(e.target) && info !== btn) {
                return;
            }
            box.classList.toggle('is-open', open);
            box.classList.toggle('is-closed', info === btn && !open);
            info.setAttribute('aria-expanded', open ? 'true' : 'false');
        });
    });
    document.addEventListener('keydown', function (e) {
        if (e.key === 'Escape') {
            document.querySelectorAll('.st-mwide').forEach(function (box) {
                box.classList.remove('is-open');
                box.classList.add('is-closed');
                box.querySelector('[data-mw-info]').setAttribute('aria-expanded', 'false');
            });
        }
    });
    document.querySelectorAll('[data-mw-info]').forEach(function (btn) {
        btn.addEventListener('mouseleave', function () { btn.parentNode.classList.remove('is-closed'); });
        btn.addEventListener('blur', function () { btn.parentNode.classList.remove('is-closed'); });
    });
})();
