/* Keel admin page. */
(function () {
    'use strict';

    var cfg = window.KeelAdmin || {};
    var t = cfg.i18n || {};

    /* Dependent fields: show a row only when its parent toggle is on. */
    function refreshDepends() {
        document.querySelectorAll('[data-depends]').forEach(function (row) {
            var parent = document.querySelector('input[data-key="' + row.getAttribute('data-depends') + '"]');
            var parentRow = parent ? parent.closest('.st-item') : null;
            var visible = parent && parent.checked && !(parentRow && parentRow.classList.contains('is-hidden'));
            row.classList.toggle('is-hidden', !visible);
        });
    }

    document.addEventListener('change', function (e) {
        if (e.target.matches('input[data-key]')) {
            refreshDepends();
        }
    });
    refreshDepends();

    /* Sidebar: every menu is loaded; groups open and close without a page load. */
    var nav = document.querySelector('[data-nav]');
    if (nav) {
        var groups = [].slice.call(nav.querySelectorAll('[data-nav-group]'));
        try { window.localStorage.removeItem('keelNavOpen'); } catch (err) { /* Older versions remembered open groups. */ }
        groups.forEach(function (group) {
            group.open = group.hasAttribute('data-nav-active');
        });

        // Filter.
        var search = document.querySelector('[data-nav-search]');
        var empty = nav.querySelector('[data-nav-empty]');
        var searching = false;
        var before = null;
        if (search) {
            search.addEventListener('input', function () {
                var q = search.value.trim().toLowerCase();
                if (q && !searching) {
                    before = groups.map(function (g) { return g.open; });
                }
                searching = !!q;
                var any = false;

                nav.querySelectorAll('[data-nav-item]').forEach(function (item) {
                    var match = !q || item.getAttribute('data-search').indexOf(q) !== -1;
                    item.hidden = !match;
                    any = any || match;
                });
                groups.forEach(function (group, i) {
                    var hits = group.querySelectorAll('[data-nav-item]:not([hidden])').length;
                    group.hidden = q && !hits;
                    group.open = q ? hits > 0 : (before ? before[i] : group.open);
                });
                empty.hidden = any;
                if (!q) { before = null; }
            });
            search.addEventListener('keydown', function (e) {
                if (e.key === 'Enter') {
                    var first = nav.querySelector('a[data-nav-item]:not([hidden])');
                    if (first) { window.location.href = first.href; }
                } else if (e.key === 'Escape') {
                    search.value = '';
                    search.dispatchEvent(new Event('input'));
                }
            });
        }
    }

    /* A little celebration after the welcome tour (?celebrate=1). */
    if (/[?&]celebrate=1\b/.test(window.location.search) && !window.matchMedia('(prefers-reduced-motion: reduce)').matches) {
        (function () {
            var canvas = document.createElement('canvas');
            canvas.className = 'st-confetti';
            document.body.appendChild(canvas);
            var ctx = canvas.getContext('2d');
            var w = canvas.width = window.innerWidth;
            var h = canvas.height = window.innerHeight;
            var colors = ['#4f46e5', '#7c3aed', '#06b6d4', '#22c55e', '#f59e0b', '#ef4444'];
            var pieces = [];
            for (var i = 0; i < 160; i++) {
                pieces.push({
                    x: w / 2 + (Math.random() - 0.5) * 200,
                    y: h * 0.35,
                    vx: (Math.random() - 0.5) * 14,
                    vy: -Math.random() * 14 - 4,
                    r: Math.random() * Math.PI,
                    vr: (Math.random() - 0.5) * 0.3,
                    s: 6 + Math.random() * 6,
                    c: colors[i % colors.length]
                });
            }
            var start = null;
            (function frame(time) {
                start = start || time;
                ctx.clearRect(0, 0, w, h);
                pieces.forEach(function (p) {
                    p.vy += 0.35;
                    p.vx *= 0.99;
                    p.x += p.vx;
                    p.y += p.vy;
                    p.r += p.vr;
                    ctx.save();
                    ctx.translate(p.x, p.y);
                    ctx.rotate(p.r);
                    ctx.fillStyle = p.c;
                    ctx.fillRect(-p.s / 2, -p.s / 4, p.s, p.s / 2);
                    ctx.restore();
                });
                if (time - start < 3500) {
                    window.requestAnimationFrame(frame);
                } else {
                    canvas.remove();
                }
            })(performance.now());
            // Do not celebrate again on reload.
            if (window.history.replaceState) {
                window.history.replaceState(null, '', window.location.href.replace(/([?&])celebrate=1&?/, '$1').replace(/[?&]$/, ''));
            }
        })();
    }

    /* Country picker: search, region "select all", EU, selected tags. */
    document.querySelectorAll('[data-countries]').forEach(function (picker) {
        var boxes = [].slice.call(picker.querySelectorAll('.st-country input'));
        var groups = [].slice.call(picker.querySelectorAll('[data-country-group]'));
        var selected = picker.querySelector('[data-country-selected]');
        var search = picker.querySelector('[data-country-search]');

        function changed() {
            picker.dispatchEvent(new Event('change', { bubbles: true })); // Unsaved-changes hint.
            refresh();
        }

        function refresh() {
            groups.forEach(function (group) {
                var items = [].slice.call(group.querySelectorAll('.st-country input'));
                var on = items.filter(function (b) { return b.checked; }).length;
                var all = group.querySelector('[data-country-all]');
                all.checked = on > 0 && on === items.length;
                all.indeterminate = on > 0 && on < items.length;
                group.querySelector('[data-country-n]').textContent = on ? on + '/' + items.length : '';
            });

            var picked = boxes.filter(function (b) { return b.checked; });
            selected.textContent = '';
            if (!picked.length) {
                var none = document.createElement('span');
                none.className = 'st-muted';
                none.textContent = t.noCountries || 'No countries selected.';
                selected.appendChild(none);
                return;
            }
            var count = document.createElement('span');
            count.className = 'st-muted';
            count.textContent = picked.length + ' ' + (picked.length === 1 ? (t.country || 'country') : (t.countries || 'countries')) + ':';
            selected.appendChild(count);
            picked.slice(0, 40).forEach(function (box) {
                var tag = document.createElement('span');
                tag.className = 'st-countries__tag';
                tag.textContent = box.getAttribute('data-label');
                var remove = document.createElement('button');
                remove.type = 'button';
                remove.setAttribute('aria-label', (t.remove || 'Remove') + ' ' + box.getAttribute('data-label'));
                remove.textContent = '\u00d7';
                remove.addEventListener('click', function () {
                    box.checked = false;
                    changed();
                });
                tag.appendChild(remove);
                selected.appendChild(tag);
            });
            if (picked.length > 40) {
                var more = document.createElement('span');
                more.className = 'st-muted';
                more.textContent = '+' + (picked.length - 40);
                selected.appendChild(more);
            }
        }

        picker.addEventListener('change', function (e) {
            if (e.target.matches('[data-country-all]')) {
                // Only the countries visible under the current search.
                e.target.closest('[data-country-group]').querySelectorAll('.st-country:not([hidden]) input').forEach(function (b) {
                    b.checked = e.target.checked;
                });
                changed();
            } else if (e.target.matches('.st-country input')) {
                refresh();
            }
        });

        search.addEventListener('input', function (e) {
            e.stopPropagation(); // Searching is not an unsaved change.
            var q = search.value.trim().toLowerCase().normalize('NFD').replace(/[\u0300-\u036f]/g, '');
            groups.forEach(function (group) {
                var visible = 0;
                group.querySelectorAll('.st-country').forEach(function (row) {
                    var match = !q || row.getAttribute('data-search').indexOf(q) !== -1;
                    row.hidden = !match;
                    visible += match ? 1 : 0;
                });
                group.hidden = !visible;
            });
        });
        // Enter in the search box must not submit the settings form.
        search.addEventListener('keydown', function (e) {
            if (e.key === 'Enter') {
                e.preventDefault();
            }
        });

        picker.querySelector('[data-country-eu]').addEventListener('click', function () {
            var eu = picker.getAttribute('data-eu').split(' ');
            boxes.forEach(function (b) {
                if (eu.indexOf(b.value) !== -1) {
                    b.checked = true;
                }
            });
            changed();
        });

        picker.querySelector('[data-country-clear]').addEventListener('click', function () {
            boxes.forEach(function (b) { b.checked = false; });
            changed();
        });

        refresh();
    });

    /* Unsaved changes: show a hint in the save bar and warn before leaving. */
    var dirty = false;
    var dirtyForm = null;
    var leaving = false;

    // A form is "changed" only when its values differ from how the page loaded.
    var formState = function (form) {
        var out = [];
        new FormData(form).forEach(function (value, key) {
            if (key !== '_wpnonce' && key !== '_wp_http_referer' && typeof value === 'string') {
                out.push(key + '=' + value);
            }
        });
        return out.join('&');
    };

    document.querySelectorAll('[data-st-form]').forEach(function (form) {
        var hint = form.querySelector('[data-st-dirty]');
        var initial = null;
        var check = function () {
            if (initial === null) { return; }
            var changed = formState(form) !== initial;
            if (hint) { hint.hidden = !changed; }
            form.classList.toggle('is-dirty', changed);
            if (changed) {
                dirty = true;
                dirtyForm = form;
            } else if (dirtyForm === form) {
                dirty = false;
                dirtyForm = null;
            }
        };
        // Take the snapshot after the page's own scripts have set up their fields.
        window.setTimeout(function () { initial = formState(form); check(); }, 400);
        form.addEventListener('input', check);
        form.addEventListener('change', check);
        form.addEventListener('submit', function () { dirty = false; leaving = true; });
    });

    window.addEventListener('beforeunload', function (e) {
        if (dirty && !leaving) {
            e.preventDefault();
            e.returnValue = t.unsaved || '';
        }
    });

    // Links (sidebar, tabs, buttons) ask first: Save, Discard or Stay.
    var askLeave = function (href) {
        var box = document.createElement('div');
        box.className = 'st-leave';
        box.innerHTML = '<div class="st-leave__card" role="alertdialog" aria-modal="true" aria-labelledby="st-leave-title">'
            + '<h3 id="st-leave-title"></h3><p></p>'
            + '<div class="st-leave__actions"><button type="button" class="st-btn" data-stay></button><button type="button" class="st-btn st-btn--danger" data-discard></button><button type="button" class="st-btn st-btn--primary" data-save></button></div></div>';
        box.querySelector('h3').textContent = t.unsavedTitle || 'You have unsaved changes';
        box.querySelector('p').textContent = t.unsavedText || 'Save them before leaving this page, or discard them.';
        box.querySelector('[data-stay]').textContent = t.stay || 'Stay';
        box.querySelector('[data-discard]').textContent = t.discard || 'Discard changes';
        box.querySelector('[data-save]').textContent = t.saveChanges || 'Save changes';
        var close = function () { box.remove(); document.removeEventListener('keydown', esc); };
        var esc = function (e) { if (e.key === 'Escape') { close(); } };
        box.querySelector('[data-stay]').addEventListener('click', close);
        box.addEventListener('click', function (e) { if (e.target === box) { close(); } });
        box.querySelector('[data-discard]').addEventListener('click', function () {
            leaving = true;
            window.location.href = href;
        });
        box.querySelector('[data-save]').addEventListener('click', function () {
            if (dirtyForm) {
                // Come back to where the user wanted to go after saving.
                var ref = dirtyForm.querySelector('input[name="_wp_http_referer"]');
                if (ref && href.indexOf(window.location.origin) === 0) {
                    ref.value = href.replace(window.location.origin, '');
                }
                leaving = true;
                if (dirtyForm.requestSubmit) { dirtyForm.requestSubmit(); } else { dirtyForm.submit(); }
            }
            close();
        });
        document.addEventListener('keydown', esc);
        // Inside the plugin page, so its styles (buttons, colours) apply.
        (document.querySelector('.st-wrap') || document.body).appendChild(box);
        box.querySelector('[data-save]').focus();
    };

    document.addEventListener('click', function (e) {
        if (!dirty || leaving || e.defaultPrevented || e.button !== 0 || e.metaKey || e.ctrlKey || e.shiftKey) { return; }
        var link = e.target.closest('a[href]');
        if (!link || link.target === '_blank' || link.hasAttribute('download')) { return; }
        var href = link.getAttribute('href');
        if (!href || href.charAt(0) === '#' || href.indexOf('javascript:') === 0) { return; }
        if (dirtyForm && dirtyForm.contains(link)) { return; }
        e.preventDefault();
        askLeave(link.href);
    }, true);

    /* Character counters ([data-max] + following .st-count). */
    function countField(field) {
        var label = field.nextElementSibling;
        if (!label || !label.classList.contains('st-count')) { return; }
        var max = parseInt(field.getAttribute('data-max'), 10);
        var length = (field.value || field.placeholder || '').length;
        label.textContent = length + ' / ' + max;
        label.classList.toggle('is-long', length > max);
        label.classList.toggle('is-auto', !field.value);
    }
    document.querySelectorAll('[data-max]').forEach(function (field) {
        countField(field);
        field.addEventListener('input', function () { countField(field); });
    });

    /* Copy buttons. */
    document.querySelectorAll('[data-copy]').forEach(function (btn) {
        btn.addEventListener('click', function () {
            var label = btn.textContent;
            navigator.clipboard.writeText(btn.getAttribute('data-copy')).then(function () {
                btn.textContent = t.copied || 'Copied';
                setTimeout(function () { btn.textContent = label; }, 1500);
            });
        });
    });

    /* SEO audit filter. */
    var auditFilter = function (level, issue, label) {
        var issueChip = document.querySelector('[data-issue-chip]');
        document.querySelectorAll('.st-filter [data-filter]').forEach(function (c) {
            c.classList.toggle('is-active', issue ? c === issueChip : c.getAttribute('data-filter') === level);
        });
        if (issueChip) {
            issueChip.hidden = !issue;
            issueChip.textContent = issue ? label + ' ✕' : '';
        }
        document.querySelectorAll('.st-audit tbody tr').forEach(function (row) {
            var show = issue ? (' ' + row.getAttribute('data-issues') + ' ').indexOf(' ' + issue + ' ') !== -1 : (level === 'all' || row.getAttribute('data-level') === level);
            row.classList.toggle('is-hidden', !show);
        });
    };
    document.querySelectorAll('.st-filter [data-filter]').forEach(function (chip) {
        chip.addEventListener('click', function () {
            var filter = chip.getAttribute('data-filter');
            auditFilter(filter === 'issue' ? 'all' : filter, '', '');
        });
    });
    document.querySelectorAll('[data-audit-level]').forEach(function (b) {
        b.addEventListener('click', function () {
            auditFilter(b.getAttribute('data-audit-level'), '', '');
            var table = document.querySelector('.st-audit');
            if (table) { table.scrollIntoView({ behavior: 'smooth', block: 'start' }); }
        });
    });
    document.querySelectorAll('[data-audit-issue]').forEach(function (b) {
        // Links from the overview open the report on one problem.
        if (window.location.hash === '#issue=' + b.getAttribute('data-audit-issue')) {
            window.setTimeout(function () { b.click(); }, 0);
        }
        b.addEventListener('click', function () {
            auditFilter('all', b.getAttribute('data-audit-issue'), b.querySelector('.st-seoissues__label').textContent);
            var table = document.querySelector('.st-audit');
            if (table) { table.scrollIntoView({ behavior: 'smooth', block: 'start' }); }
        });
    });

    /* Links from the overview open a "Fix" popup. */
    if (/^#keel-fix-[a-z]+$/.test(window.location.hash)) {
        var fix = document.getElementById(window.location.hash.slice(1));
        if (fix && fix.showModal) {
            fix.showModal();
        }
    }

    /* Security health: a public name must not be the login name. */
    document.querySelectorAll('.st-fixnames input[data-login]').forEach(function (input) {
        input.addEventListener('input', function () {
            input.setCustomValidity(input.value.trim().toLowerCase() === input.getAttribute('data-login').toLowerCase() ? input.getAttribute('data-same') : '');
        });
    });

    /* SEO audit: every page with the same title or description, in a popup. */
    document.addEventListener('click', function (e) {
        var opener = e.target.closest('[data-dupes-open]');
        if (!opener) { return; }
        var key = opener.getAttribute('data-dupes-open');
        var isTitle = opener.getAttribute('data-dupes-kind') === 'title';
        var rows = [].slice.call(document.querySelectorAll('.st-audit tbody tr')).filter(function (row) {
            return (' ' + row.getAttribute('data-dupes') + ' ').indexOf(' ' + key + ' ') !== -1;
        });
        document.querySelectorAll('dialog.st-dupes').forEach(function (d) { d.remove(); });
        var dialog = document.createElement('dialog');
        dialog.className = 'st-dupes';
        var head = document.createElement('div');
        head.className = 'st-dupes__head';
        var title = document.createElement('h3');
        title.id = 'st-dupes-title';
        title.textContent = (isTitle ? t.dupTitle : t.dupDesc) + ' (' + rows.length + ')';
        var close = document.createElement('button');
        close.type = 'button';
        close.className = 'st-modal__close';
        close.setAttribute('aria-label', t.close || 'Close');
        close.setAttribute('data-mp-dialog-close', '');
        close.textContent = '×';
        head.append(title, close);
        var text = document.createElement('p');
        text.className = 'st-dupes__text';
        text.textContent = opener.closest('tr').querySelector(isTitle ? '.st-serp__title' : '.st-serp__desc').textContent;
        var list = document.createElement('ul');
        rows.forEach(function (row) {
            var li = document.createElement('li');
            var what = document.createElement('span');
            var name = document.createElement('strong');
            name.textContent = row.querySelector('.st-audit__page strong').textContent;
            var url = document.createElement('span');
            url.className = 'st-muted';
            url.textContent = row.querySelector('.st-serp__url').textContent;
            what.append(name, url);
            li.append(what, row.querySelector('.st-row-actions').cloneNode(true));
            list.append(li);
        });
        dialog.setAttribute('aria-labelledby', 'st-dupes-title');
        dialog.append(head, text, list);
        dialog.addEventListener('close', function () { dialog.remove(); opener.focus(); });
        (document.querySelector('.st-wrap') || document.body).append(dialog);
        dialog.showModal();
    });

    /* Security log: a row per address, opened to show everything it did. */
    document.addEventListener('click', function (e) {
        var row = e.target.closest('tr[data-log-ip]');
        if (!row || (e.target.closest('a, button') && !e.target.closest('[data-log-ip-open]')) || String(window.getSelection())) { return; }
        var button = row.querySelector('[data-log-ip-open]');
        var open = button.getAttribute('aria-expanded') !== 'true';
        button.setAttribute('aria-expanded', open ? 'true' : 'false');
        row.classList.toggle('is-open', open);
        var next = row.nextElementSibling;
        if (next && next.classList.contains('st-logip__more')) {
            next.hidden = !open;
            return;
        }
        var more = document.createElement('tr');
        more.className = 'st-logip__more';
        var cell = document.createElement('td');
        cell.colSpan = row.cells.length;
        cell.textContent = t.loading || 'Loading...';
        more.append(cell);
        row.after(more);

        var page = 0;
        var load = function () {
            var body = new FormData();
            body.append('action', 'keel_log_address');
            body.append('nonce', cfg.nonce);
            body.append('ip', row.getAttribute('data-log-ip'));
            body.append('page', ++page);
            return window.fetch(cfg.ajax, { method: 'POST', credentials: 'same-origin', body: body }).then(function (r) { return r.json(); }).then(function (r) {
                if (!r || !r.success) { throw new Error(); }
                if (page === 1) {
                    cell.innerHTML = r.data.html;
                } else {
                    cell.querySelector('.st-logip__list').insertAdjacentHTML('beforeend', r.data.html);
                }
                var old = cell.querySelector('[data-log-more]');
                if (old) { old.remove(); }
                if (r.data.more) {
                    var again = document.createElement('button');
                    again.type = 'button';
                    again.className = 'st-btn st-btn--small';
                    again.setAttribute('data-log-more', '');
                    again.textContent = t.showMore || 'Show more';
                    again.addEventListener('click', function () {
                        again.disabled = true;
                        load();
                    });
                    cell.append(again);
                }
            }).catch(function () {
                if (page === 1) {
                    // Closed and opened again, it tries once more.
                    more.remove();
                    row.classList.remove('is-open');
                    button.setAttribute('aria-expanded', 'false');
                } else {
                    page--;
                    var retry = cell.querySelector('[data-log-more]');
                    if (retry) { retry.disabled = false; }
                }
            });
        };
        load();
    });

    /* WebP tool. */
    (function () {
        var startBtn = document.getElementById('st-webp-start');
        var stopBtn = document.getElementById('st-webp-stop');
        var deleteBtn = document.getElementById('st-webp-delete');
        var progress = document.getElementById('st-webp-progress');
        var logBox = document.getElementById('st-webp-log');

        if (!startBtn) {
            return;
        }

        var stopRequested = false;

        function post(action, data) {
            var body = new FormData();
            body.append('action', action);
            body.append('nonce', cfg.nonce);
            Object.keys(data || {}).forEach(function (key) { body.append(key, data[key]); });

            return fetch(cfg.ajax, { method: 'POST', body: body, credentials: 'same-origin' })
                .then(function (r) { return r.json(); })
                .then(function (json) {
                    if (!json || !json.success) {
                        throw new Error((json && json.data && json.data.message) || 'Request failed');
                    }
                    return json.data;
                });
        }

        function log(text, cls) {
            logBox.hidden = false;
            var li = document.createElement('li');
            li.textContent = text;
            if (cls) { li.className = cls; }
            logBox.appendChild(li);
            logBox.scrollTop = logBox.scrollHeight;
        }

        function setProgress(done, total) {
            progress.hidden = false;
            var pct = total ? Math.min(100, Math.round(done / total * 100)) : 100;
            progress.querySelector('.st-progress__bar span').style.width = pct + '%';
            progress.querySelector('.st-progress__text').textContent = done + ' / ' + total + ' (' + pct + '%)';
        }

        function formatBytes(bytes) {
            if (!bytes) { return '0 B'; }
            var units = ['B', 'KB', 'MB', 'GB'];
            var i = Math.min(units.length - 1, Math.floor(Math.log(bytes) / Math.log(1024)));
            return (bytes / Math.pow(1024, i)).toFixed(i ? 1 : 0) + ' ' + units[i];
        }

        function updateStats(stats) {
            if (!stats) { return; }
            ['convertible', 'webp', 'originals'].forEach(function (key) {
                var el = document.querySelector('[data-stat="' + key + '"]');
                if (el) { el.textContent = Number(stats[key]).toLocaleString(); }
            });
            var saved = document.querySelector('[data-stat="saved"]');
            if (saved) { saved.textContent = formatBytes(stats.saved); }
            deleteBtn.disabled = !stats.originals;
        }

        function setRunning(running) {
            startBtn.disabled = running;
            deleteBtn.disabled = running;
            stopBtn.hidden = !running;
        }

        startBtn.addEventListener('click', function () {
            var total = parseInt(startBtn.getAttribute('data-total'), 10) || 0;
            var done = 0;
            var after = 0;
            var saved = 0;

            stopRequested = false;
            logBox.innerHTML = '';
            setRunning(true);
            setProgress(0, total);

            (function step() {
                if (stopRequested) {
                    log(t.stopped || 'Stopped.', 'is-skip');
                    setRunning(false);
                    return;
                }

                post('keel_webp_step', { after: after }).then(function (data) {
                    if (data.done) {
                        setProgress(total, total);
                        log((t.done || 'Finished.') + ' ' + formatBytes(saved), 'is-ok');
                        setRunning(false);
                        updateStats(data.stats);
                        startBtn.disabled = !data.stats.convertible;
                        return;
                    }

                    after = data.id;
                    done++;
                    setProgress(done, Math.max(total, done));

                    if (data.converted) {
                        saved += data.saved || 0;
                        log('#' + data.id + ' ' + data.title + ': ' + (t.converted || 'converted') + ' (-' + formatBytes(data.saved) + ')', 'is-ok');
                    } else {
                        log('#' + data.id + ' ' + data.title + ': ' + (t.skipped || 'skipped') + ' - ' + data.reason, 'is-skip');
                    }

                    step();
                }).catch(function (err) {
                    log((t.error || 'Error:') + ' ' + err.message, 'is-err');
                    setRunning(false);
                });
            })();
        });

        stopBtn.addEventListener('click', function () {
            stopRequested = true;
        });

        deleteBtn.addEventListener('click', function () {
            if (!window.confirm(t.confirmDelete)) {
                return;
            }

            var total = 0;
            logBox.innerHTML = '';
            setRunning(true);
            stopBtn.hidden = true;

            (function batch() {
                post('keel_webp_delete_originals').then(function (data) {
                    total += data.deleted;
                    updateStats(data.stats);
                    if (data.done) {
                        log(total + ' ' + (t.deleted || 'files deleted'), 'is-ok');
                        setRunning(false);
                        deleteBtn.disabled = true;
                        return;
                    }
                    batch();
                }).catch(function (err) {
                    log((t.error || 'Error:') + ' ' + err.message, 'is-err');
                    setRunning(false);
                });
            })();
        });
    })();

    /* Step buttons: run a server task one item at a time (data-keel-step = AJAX action). */
    (function () {
        var buttons = document.querySelectorAll('[data-keel-step]');
        if (!buttons.length) {
            return;
        }
        function post(action, data) {
            var body = new FormData();
            body.append('action', action);
            body.append('nonce', cfg.nonce);
            Object.keys(data || {}).forEach(function (key) { body.append(key, data[key]); });
            return fetch(cfg.ajax, { method: 'POST', body: body, credentials: 'same-origin' })
                .then(function (r) { return r.json(); })
                .then(function (json) {
                    if (!json || !json.success) {
                        throw new Error((json && json.data && json.data.message) || 'Request failed');
                    }
                    return json.data;
                });
        }
        buttons.forEach(function (btn) {
            btn.addEventListener('click', function () {
                if (btn.getAttribute('data-confirm') && !window.confirm(btn.getAttribute('data-confirm'))) {
                    return;
                }
                var log = document.getElementById(btn.getAttribute('data-keel-log'));
                var label = btn.querySelector('span') || btn;
                var text = label.textContent;
                var after = 0;
                var count = 0;
                var stop = false;
                var stopBtn = document.createElement('button');
                stopBtn.type = 'button';
                stopBtn.className = 'st-btn';
                stopBtn.textContent = t.stop || 'Stop';
                stopBtn.addEventListener('click', function () { stop = true; });
                btn.after(stopBtn);
                btn.disabled = true;
                if (log) { log.hidden = false; log.innerHTML = ''; }
                function add(line, cls) {
                    if (!log || !line) { return; }
                    var li = document.createElement('li');
                    li.textContent = line;
                    if (cls) { li.className = cls; }
                    log.appendChild(li);
                    log.scrollTop = log.scrollHeight;
                }
                function end(line, cls) {
                    add(line, cls);
                    label.textContent = text;
                    stopBtn.remove();
                    btn.disabled = false;
                }
                (function step() {
                    if (stop) {
                        end(t.stopped || 'Stopped.', 'is-skip');
                        return;
                    }
                    var data = { after: after };
                    if (btn.getAttribute('data-keel-fields')) {
                        document.querySelectorAll(btn.getAttribute('data-keel-fields')).forEach(function (el) {
                            if (!el.name || ((el.type === 'checkbox' || el.type === 'radio') && !el.checked)) {
                                return;
                            }
                            data[el.name] = el.value;
                        });
                    }
                    post(btn.getAttribute('data-keel-step'), data).then(function (d) {
                        (d.lines || (d.line ? [d.line] : [])).forEach(function (line) { add(line, d.cls); });
                        Object.keys(d.stats || {}).forEach(function (key) {
                            document.querySelectorAll('[data-step-stat="' + key + '"]').forEach(function (el) {
                                el.textContent = d.stats[key];
                            });
                        });
                        if (d.done) {
                            end(d.end || t.done || 'Finished.', 'is-ok');
                            if (d.reload) { window.location.reload(); }
                            return;
                        }
                        after = d.after;
                        count += d.count || 1;
                        label.textContent = text + ' (' + count + (d.total ? ' / ' + d.total : '') + ')';
                        step();
                    }).catch(function (err) {
                        end((t.error || 'Error:') + ' ' + err.message, 'is-err');
                    });
                })();
            });
        });
        // A running backup keeps going while its page is open.
        document.querySelectorAll('[data-keel-autostart]').forEach(function (btn) { btn.click(); });
    })();

    /* Backup upload: sent in 2 MB pieces, so PHP's upload limit doesn't matter. */
    (function () {
        var form = document.querySelector('[data-keel-upload]');
        if (!form) {
            return;
        }
        var status = form.querySelector('[data-upload-status]');
        var button = form.querySelector('button');
        form.addEventListener('submit', function (e) {
            e.preventDefault();
            var input = form.querySelector('input[type=file]');
            var file = input.files && input.files[0];
            if (!file) {
                return;
            }
            var size = 2 * 1024 * 1024;
            var total = Math.max(1, Math.ceil(file.size / size));
            var index = 0;
            var token = Math.random().toString(36).slice(2) + Date.now().toString(36);
            button.disabled = true;
            (function next() {
                var body = new FormData();
                body.append('action', 'keel_backup_upload');
                body.append('nonce', cfg.nonce);
                body.append('name', file.name);
                body.append('index', index);
                body.append('total', total);
                body.append('token', token);
                body.append('chunk', file.slice(index * size, (index + 1) * size), 'chunk');
                fetch(cfg.ajax, { method: 'POST', body: body, credentials: 'same-origin' })
                    .then(function (r) { return r.json(); })
                    .then(function (json) {
                        if (!json || !json.success) {
                            throw new Error((json && json.data && json.data.message) || 'Upload failed');
                        }
                        index++;
                        if (json.data.done) {
                            status.textContent = json.data.message;
                            window.location.reload();
                            return;
                        }
                        status.textContent = Math.round(index / total * 100) + '%';
                        next();
                    })
                    .catch(function (err) {
                        status.textContent = err.message;
                        button.disabled = false;
                    });
            })();
        });
    })();

    /* Folder picker: a tree of checkboxes that edits a skip list. */
    (function () {
        var pickers = document.querySelectorAll('[data-picker]');
        if (!pickers.length) {
            return;
        }

        pickers.forEach(function (picker) {
            var field = document.getElementById(picker.getAttribute('data-for'));
            var panel = picker.querySelector('[data-picker-panel]');
            var tree = picker.querySelector('[data-picker-tree]');
            var line = picker.getAttribute('data-sep') !== 'space';
            var loaded = false;
            if (!field) {
                return;
            }

            var read = function () {
                return field.value.split(line ? /[\r\n]+/ : /\s+/).map(function (v) { return v.trim().replace(/^\/+|\/+$/g, ''); }).filter(Boolean);
            };
            var write = function (list) {
                field.value = list.join(line ? '\n' : ' ');
                field.dispatchEvent(new Event('input', { bubbles: true }));
                field.dispatchEvent(new Event('change', { bubbles: true }));
            };
            var covered = function (path, list) {
                return list.some(function (p) { return p !== path && path.indexOf(p + '/') === 0; });
            };
            var sync = function () {
                var list = read();
                tree.querySelectorAll('input[data-path]').forEach(function (box) {
                    var path = box.getAttribute('data-path');
                    var inside = covered(path, list);
                    box.checked = inside || list.indexOf(path) !== -1;
                    box.disabled = inside;
                });
            };

            var load = function (dir, target) {
                target.innerHTML = '<li class="st-picker__msg">' + (t.loading || 'Loading...') + '</li>';
                var body = new FormData();
                body.append('action', 'keel_paths_browse');
                body.append('nonce', cfg.nonce);
                body.append('root', picker.getAttribute('data-root'));
                body.append('ext', picker.getAttribute('data-ext'));
                body.append('dir', dir);
                fetch(cfg.ajax, { method: 'POST', credentials: 'same-origin', body: body }).then(function (r) { return r.json(); }).then(function (res) {
                    target.innerHTML = '';
                    var items = res && res.success ? res.data.items : [];
                    if (!items.length) {
                        target.innerHTML = '<li class="st-picker__msg">' + (t.emptyFolder || 'Empty') + '</li>';
                        return;
                    }
                    items.forEach(function (item) {
                        var li = document.createElement('li');
                        li.className = item.dir ? 'is-dir' : 'is-file';
                        var row = document.createElement('div');
                        row.className = 'st-picker__row';
                        var caret = document.createElement('button');
                        caret.type = 'button';
                        caret.className = 'st-picker__caret';
                        caret.setAttribute('aria-label', item.name);
                        caret.disabled = !item.dir;
                        var label = document.createElement('label');
                        var box = document.createElement('input');
                        box.type = 'checkbox';
                        box.setAttribute('data-path', item.path);
                        var name = document.createElement('span');
                        name.textContent = item.name + (item.dir ? '/' : '');
                        label.appendChild(box);
                        label.appendChild(name);
                        row.appendChild(caret);
                        row.appendChild(label);
                        li.appendChild(row);
                        if (item.dir) {
                            var sub = document.createElement('ul');
                            sub.hidden = true;
                            li.appendChild(sub);
                            caret.addEventListener('click', function () {
                                var open = sub.hidden;
                                sub.hidden = !open;
                                li.classList.toggle('is-open', open);
                                if (open && !sub.hasChildNodes()) {
                                    load(item.path, sub);
                                }
                            });
                        }
                        box.addEventListener('change', function () {
                            var list = read();
                            if (box.checked) {
                                list = list.filter(function (p) { return p.indexOf(item.path + '/') !== 0; });
                                if (list.indexOf(item.path) === -1) {
                                    list.push(item.path);
                                }
                            } else {
                                list = list.filter(function (p) { return p !== item.path; });
                            }
                            write(list);
                            sync();
                        });
                        target.appendChild(li);
                    });
                    sync();
                }).catch(function () {
                    target.innerHTML = '<li class="st-picker__msg">' + (t.loadFailed || 'Could not load the folder.') + '</li>';
                });
            };

            picker.querySelector('[data-picker-open]').addEventListener('click', function () {
                panel.hidden = !panel.hidden;
                if (!panel.hidden && !loaded) {
                    loaded = true;
                    load('', tree);
                }
            });
            field.addEventListener('input', sync);
        });
    })();
})();

/* Popup viewer (emails, file code): opens [data-mp-modal] links over the page. */
(function () {
    'use strict';

    var t = (window.KeelAdmin && window.KeelAdmin.i18n) || {};
    var box = null;
    var lastFocus = null;

    function close() {
        if (!box) { return; }
        box.remove();
        box = null;
        document.documentElement.classList.remove('st-modal-open');
        if (lastFocus) { lastFocus.focus(); }
    }

    function open(link) {
        close();
        lastFocus = link;
        var url = link.href + (link.href.indexOf('?') === -1 ? '?' : '&') + 'embed=1';
        box = document.createElement('div');
        box.className = 'st-modal';
        box.innerHTML = '<div class="st-modal__card" role="dialog" aria-modal="true" aria-label="">'
            + '<div class="st-modal__bar"><span class="st-modal__title"></span>'
            + '<a class="st-btn st-btn--small" target="_blank" rel="noopener" data-newtab></a>'
            + '<button type="button" class="st-modal__close" data-close></button></div>'
            + '<div class="st-modal__body"><span class="st-modal__loading"></span><iframe referrerpolicy="no-referrer"></iframe></div></div>';
        box.querySelector('[data-newtab]').href = link.href;
        box.querySelector('[data-newtab]').textContent = t.newTab || 'Open in a new tab';
        box.querySelector('[data-close]').setAttribute('aria-label', t.close || 'Close');
        box.querySelector('[data-close]').textContent = '×';
        box.querySelector('.st-modal__loading').textContent = t.loading || 'Loading...';
        var frame = box.querySelector('iframe');
        frame.addEventListener('load', function () {
            box && box.querySelector('.st-modal__loading') && box.querySelector('.st-modal__loading').remove();
            try {
                var name = frame.contentDocument && frame.contentDocument.title;
                if (name && box) {
                    box.querySelector('.st-modal__title').textContent = name;
                    box.querySelector('.st-modal__card').setAttribute('aria-label', name);
                }
                if (frame.contentDocument) {
                    frame.contentDocument.addEventListener('keydown', function (e) { if (e.key === 'Escape') { close(); } });
                }
            } catch (err) { /* Another origin: keep the default title. */ }
        });
        frame.src = url;
        box.addEventListener('click', function (e) { if (e.target === box) { close(); } });
        box.querySelector('[data-close]').addEventListener('click', close);
        (document.querySelector('.st-wrap') || document.body).appendChild(box);
        document.documentElement.classList.add('st-modal-open');
        box.querySelector('[data-close]').focus();
    }

    document.addEventListener('click', function (e) {
        var link = e.target.closest('a[data-mp-modal]');
        if (!link || e.ctrlKey || e.metaKey || e.shiftKey || e.button !== 0) {
            return;
        }
        e.preventDefault();
        open(link);
    });
    document.addEventListener('keydown', function (e) {
        if (e.key === 'Escape' && box) { close(); }
    });
})();

/* Popups made with <dialog> (Simple mode "Adjust settings"). */
(function () {
    'use strict';
    document.addEventListener('click', function (e) {
        var opener = e.target.closest('[data-mp-dialog]');
        if (opener) {
            var dialog = document.getElementById(opener.getAttribute('data-mp-dialog'));
            if (dialog && typeof dialog.showModal === 'function') {
                dialog.showModal();
            }
            return;
        }
        var closer = e.target.closest('[data-mp-dialog-close]');
        if (closer) {
            var open = closer.closest('dialog');
            if (open) {
                open.close();
            }
            return;
        }
        // A click on the dark area around the popup closes it.
        if (e.target.tagName === 'DIALOG' && e.target.open) {
            var box = e.target.getBoundingClientRect();
            if (e.clientX < box.left || e.clientX > box.right || e.clientY < box.top || e.clientY > box.bottom) {
                e.target.close();
            }
        }
    });
    /* Theme switch (bottom right), score rings, chart tooltips. */
    (function () {
        var wrap = document.querySelector('.st-wrap');
        if (!wrap || !document.body.classList.contains('st-ui')) {
            return;
        }
        var sun = '<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><circle cx="12" cy="12" r="4"/><path d="M12 2v2M12 20v2M4.9 4.9l1.4 1.4M17.7 17.7l1.4 1.4M2 12h2M20 12h2M4.9 19.1l1.4-1.4M17.7 6.3l1.4-1.4"/></svg>';
        var moon = '<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M21 12.8A9 9 0 1 1 11.2 3a7 7 0 0 0 9.8 9.8z"/></svg>';
        var box = document.createElement('div');
        box.className = 'st-theme-toggle';
        box.setAttribute('role', 'group');
        box.setAttribute('aria-label', 'Light or dark');
        box.innerHTML = '<button type="button" data-theme-set="light" aria-label="Light" title="Light">' + sun + '</button><button type="button" data-theme-set="dark" aria-label="Dark" title="Dark">' + moon + '</button>';
        wrap.appendChild(box);
        function paint() {
            var dark = document.body.classList.contains('st-dark');
            box.querySelectorAll('button').forEach(function (b) {
                b.setAttribute('aria-pressed', String((b.getAttribute('data-theme-set') === 'dark') === dark));
            });
        }
        paint();
        box.addEventListener('click', function (e) {
            var b = e.target.closest('[data-theme-set]');
            if (!b) { return; }
            var theme = b.getAttribute('data-theme-set');
            document.body.classList.toggle('st-dark', theme === 'dark');
            paint();
            if (window.KeelAdmin && window.fetch) {
                var body = new FormData();
                body.append('action', 'keel_ui_theme');
                body.append('nonce', window.KeelAdmin.nonce);
                body.append('theme', theme);
                fetch(window.KeelAdmin.ajax, { method: 'POST', credentials: 'same-origin', body: body });
            }
        });

        // Rings and the area chart draw themselves when they come into view.
        var drawn = document.querySelectorAll('[data-ring], [data-area]');
        if ('IntersectionObserver' in window) {
            var io = new IntersectionObserver(function (entries) {
                entries.forEach(function (en) {
                    if (en.isIntersecting) {
                        en.target.classList.add('is-in');
                        io.unobserve(en.target);
                    }
                });
            }, { threshold: 0.2 });
            drawn.forEach(function (el) { io.observe(el); });
        } else {
            drawn.forEach(function (el) { el.classList.add('is-in'); });
        }

        // Chart tooltip.
        document.querySelectorAll('[data-area]').forEach(function (area) {
            var tip = area.querySelector('[data-area-tip]');
            area.addEventListener('mousemove', function (e) {
                var hit = e.target.closest('.hit');
                if (!hit) { tip.classList.remove('is-on'); return; }
                var r = area.getBoundingClientRect();
                tip.textContent = hit.getAttribute('data-tip');
                tip.style.left = (e.clientX - r.left) + 'px';
                tip.style.top = (e.clientY - r.top) + 'px';
                tip.classList.add('is-on');
            });
            area.addEventListener('mouseleave', function () { tip.classList.remove('is-on'); });
        });
    })();
})();
