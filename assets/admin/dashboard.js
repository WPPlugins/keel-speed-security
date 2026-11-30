/* Keel overview: customize widgets (drag, resize, remove, add). */
(function () {
    'use strict';

    var root = document.querySelector('[data-dashboard]');
    if (!root) {
        return;
    }

    var cfg = window.KeelAdmin || {};
    var t = cfg.i18n || {};
    var grid = root.querySelector('[data-widgets]');
    var library = root.querySelector('[data-library]');
    var dragging = null;
    var saveTimer = null;

    function widgets() {
        return [].slice.call(grid.querySelectorAll('[data-widget]'));
    }

    function post(data) {
        var body = new FormData();
        body.append('nonce', cfg.nonce);
        Object.keys(data).forEach(function (key) { body.append(key, data[key]); });
        return fetch(cfg.ajax, { method: 'POST', credentials: 'same-origin', body: body }).then(function (r) { return r.json(); });
    }

    function layout() {
        return widgets().map(function (w) {
            return [w.getAttribute('data-widget'), parseInt(w.getAttribute('data-width'), 10) || 1];
        });
    }

    function save() {
        window.clearTimeout(saveTimer);
        saveTimer = window.setTimeout(function () {
            post({ action: 'keel_dashboard_save', layout: JSON.stringify(layout()) });
        }, 300);
        refreshLibrary();
    }

    function refreshLibrary() {
        var placed = layout().map(function (item) { return item[0]; });
        library.querySelectorAll('[data-library-item]').forEach(function (item) {
            item.classList.toggle('is-added', placed.indexOf(item.getAttribute('data-library-item')) !== -1);
        });
        grid.classList.toggle('is-empty', !placed.length);
    }

    function setEditing(on) {
        root.classList.toggle('is-editing', on);
        widgets().forEach(function (w) { w.draggable = on; });
    }

    /* Toolbar. */

    root.querySelector('[data-dashboard-edit]').addEventListener('click', function () { setEditing(true); });
    root.querySelector('[data-dashboard-done]').addEventListener('click', function () { setEditing(false); });
    root.querySelector('[data-dashboard-add]').addEventListener('click', function () {
        refreshLibrary();
        if (library.showModal) { library.showModal(); } else { library.setAttribute('open', ''); }
        var search = library.querySelector('[data-library-search]');
        if (search) { search.focus(); }
    });
    root.querySelector('[data-dashboard-reset]').addEventListener('click', function () {
        if (window.confirm(t.dashReset || 'Go back to the default overview?')) {
            post({ action: 'keel_dashboard_save', reset: 1 }).then(function () { window.location.reload(); });
        }
    });

    /* Widget controls. */

    grid.addEventListener('click', function (e) {
        var widget = e.target.closest('[data-widget]');
        if (!widget || !root.classList.contains('is-editing')) {
            return;
        }
        var size = e.target.closest('[data-widget-size]');
        var move = e.target.closest('[data-widget-move]');

        if (size) {
            widget.setAttribute('data-width', size.getAttribute('data-widget-size'));
            widget.querySelectorAll('[data-widget-size]').forEach(function (b) {
                b.setAttribute('aria-pressed', b === size ? 'true' : 'false');
            });
            save();
        } else if (move) {
            var list = widgets();
            var index = list.indexOf(widget) + parseInt(move.getAttribute('data-widget-move'), 10);
            if (index >= 0 && index < list.length) {
                var target = list[index];
                grid.insertBefore(widget, index > list.indexOf(widget) ? target.nextSibling : target);
                move.focus();
                save();
            }
        } else if (e.target.closest('[data-widget-remove]')) {
            widget.classList.add('is-leaving');
            window.setTimeout(function () {
                widget.remove();
                save();
            }, 180);
        }
    });

    /* Drag and drop. */

    grid.addEventListener('dragstart', function (e) {
        var widget = e.target.closest && e.target.closest('[data-widget]');
        if (!widget || !root.classList.contains('is-editing')) {
            e.preventDefault();
            return;
        }
        dragging = widget;
        widget.classList.add('is-dragging');
        e.dataTransfer.effectAllowed = 'move';
        e.dataTransfer.setData('text/plain', widget.getAttribute('data-widget'));
    });

    grid.addEventListener('dragover', function (e) {
        if (!dragging) {
            return;
        }
        e.preventDefault();
        var over = e.target.closest('[data-widget]');
        if (!over || over === dragging) {
            return;
        }
        var box = over.getBoundingClientRect();
        // Same row: left/right half decides; otherwise top/bottom half.
        var after = (e.clientY > box.top + box.height * 0.75) || (e.clientY > box.top + box.height * 0.25 && e.clientX > box.left + box.width / 2);
        grid.insertBefore(dragging, after ? over.nextSibling : over);
    });

    grid.addEventListener('drop', function (e) {
        if (dragging) {
            e.preventDefault();
        }
    });

    grid.addEventListener('dragend', function () {
        if (dragging) {
            dragging.classList.remove('is-dragging');
            dragging = null;
            save();
        }
    });

    /* Library. */

    library.addEventListener('click', function (e) {
        var add = e.target.closest('[data-library-add]');
        if (e.target === library) {
            library.close();
            return;
        }
        if (!add || add.closest('.is-added')) {
            return;
        }
        var id = add.getAttribute('data-library-add');
        add.disabled = true;
        post({ action: 'keel_dashboard_widget', id: id }).then(function (res) {
            add.disabled = false;
            if (!res || !res.success) {
                return;
            }
            var holder = document.createElement('div');
            holder.innerHTML = res.data.html;
            var widget = holder.querySelector('[data-widget]');
            grid.insertBefore(widget, grid.querySelector('.st-widgets__empty'));
            widget.draggable = true;
            widget.classList.add('is-new');
            save();
        }).catch(function () { add.disabled = false; });
    });

    var librarySearch = library.querySelector('[data-library-search]');
    if (librarySearch) {
        librarySearch.addEventListener('input', function () {
            var q = librarySearch.value.trim().toLowerCase();
            library.querySelectorAll('[data-library-group]').forEach(function (group) {
                var visible = 0;
                group.querySelectorAll('[data-library-item]').forEach(function (item) {
                    var match = !q || item.getAttribute('data-search').indexOf(q) !== -1;
                    item.hidden = !match;
                    visible += match ? 1 : 0;
                });
                group.hidden = !visible;
            });
        });
        librarySearch.addEventListener('keydown', function (e) {
            if (e.key === 'Enter') { e.preventDefault(); }
        });
    }

    /* Notes widget. */

    var noteTimer = null;
    grid.addEventListener('input', function (e) {
        if (!e.target.matches('[data-dashboard-note]')) {
            return;
        }
        var status = e.target.parentNode.querySelector('[data-note-status]');
        if (status) { status.textContent = t.dashSaving || 'Saving...'; }
        window.clearTimeout(noteTimer);
        noteTimer = window.setTimeout(function () {
            post({ action: 'keel_dashboard_note', note: e.target.value }).then(function () {
                if (status) { status.textContent = t.dashSaved || 'Saved automatically.'; }
            });
        }, 600);
    });

    /* Share site stats. */

    var share = root.querySelector('[data-telemetry]');
    var shareStatus = root.querySelector('[data-telemetry-status]');
    var shareSend = root.querySelector('[data-telemetry-send]');
    var shareFail = function (res) {
        // A crash on the server returns HTML, not JSON: say so instead of failing silently.
        if (shareStatus) {
            shareStatus.textContent = res && res.data && res.data.status ? res.data.status : (t.shareCrash || 'The server hit an error while building the report. Check the PHP error log (wp-content/debug.log).');
            shareStatus.classList.add('is-error');
        }
    };
    var shareDone = function (res) {
        if (shareStatus) {
            shareStatus.textContent = res.data.status;
            shareStatus.classList.toggle('is-error', /fail|could not/i.test(res.data.status));
        }
    };
    if (share) {
        share.addEventListener('change', function () {
            share.disabled = true;
            if (shareStatus) { shareStatus.textContent = share.checked ? (t.shareSending || 'Sending...') : ''; }
            post({ action: 'keel_telemetry_toggle', enabled: share.checked ? 1 : 0 }).then(function (res) {
                share.disabled = false;
                if (res && res.success) {
                    shareDone(res);
                    if (shareSend) { shareSend.hidden = !share.checked; }
                } else {
                    share.checked = !share.checked;
                    shareFail(res);
                }
            }).catch(function () {
                share.disabled = false;
                shareFail(null);
            });
        });
    }
    if (shareSend) {
        shareSend.addEventListener('click', function () {
            shareSend.disabled = true;
            if (shareStatus) { shareStatus.textContent = t.shareSending || 'Sending...'; shareStatus.classList.remove('is-error'); }
            post({ action: 'keel_telemetry_send_now' }).then(function (res) {
                shareSend.disabled = false;
                if (res && res.data && res.data.status) {
                    shareDone(res);
                } else {
                    shareFail(res);
                }
            }).catch(function () {
                shareSend.disabled = false;
                shareFail(null);
            });
        });
    }

    refreshLibrary();
})();
