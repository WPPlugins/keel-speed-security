/* Keel welcome tour: steps, recommendations, summary. */
(function () {
    'use strict';

    var form = document.querySelector('[data-tour]');
    if (!form) {
        return;
    }

    var t = (window.KeelAdmin && window.KeelAdmin.i18n) || {};
    var steps = [].slice.call(form.querySelectorAll('[data-step]'));
    var back = form.querySelector('[data-tour-back]');
    var next = form.querySelector('[data-tour-next]');
    var nextLabel = form.querySelector('[data-tour-next-label]');
    var finish = form.querySelector('[data-tour-finish]');
    var bar = form.querySelector('[data-tour-bar]');
    var counter = form.querySelector('[data-tour-counter]');
    var dots = form.querySelector('[data-tour-dots]');
    var boxes = [].slice.call(form.querySelectorAll('input[name="sections[]"]'));
    var current = 0;
    var touched = false; // The visitor changed a switch: do not overwrite it silently.

    // Simple view: the area steps are skipped and their recommended choices are used.
    function simple() {
        var picked = form.querySelector('[data-tour-view]:checked');
        return !!picked && picked.value === 'simple';
    }

    function order() {
        return steps.map(function (s, i) { return i; }).filter(function (i) {
            return !(simple() && steps[i].hasAttribute('data-area'));
        });
    }

    function siteType() {
        var picked = form.querySelector('[data-tour-type]:checked');
        return picked ? picked.value : 'business';
    }

    function recommended(box) {
        return (' ' + box.getAttribute('data-rec') + ' ').indexOf(' ' + siteType() + ' ') !== -1;
    }

    /* Recommendations. */

    function markSuggested() {
        boxes.forEach(function (box) {
            var tag = box.closest('label').querySelector('[data-tour-suggested]');
            if (tag) {
                tag.hidden = !recommended(box);
            }
        });
    }

    function applyRecommended(scope) {
        (scope ? [].slice.call(scope.querySelectorAll('input[name="sections[]"]')) : boxes).forEach(function (box) {
            box.checked = recommended(box);
        });
        refreshCounts();
    }

    form.querySelectorAll('[data-tour-type]').forEach(function (radio) {
        radio.addEventListener('change', function () {
            markSuggested();
            if (!touched || window.confirm(t.tourReset || 'Reset your choices to the suggestions for this kind of site?')) {
                applyRecommended();
                touched = false;
            }
        });
    });

    form.querySelectorAll('[data-tour-pick]').forEach(function (button) {
        button.addEventListener('click', function () {
            var step = button.closest('[data-step]');
            var mode = button.getAttribute('data-tour-pick');
            step.querySelectorAll('input[name="sections[]"]').forEach(function (box) {
                box.checked = mode === 'all' || (mode === 'rec' && recommended(box));
            });
            touched = true;
            refreshCounts();
        });
    });

    boxes.forEach(function (box) {
        box.addEventListener('change', function () {
            touched = true;
            refreshCounts();
        });
    });

    function refreshCounts() {
        form.querySelectorAll('[data-area]').forEach(function (step) {
            var all = step.querySelectorAll('input[name="sections[]"]');
            var on = step.querySelectorAll('input[name="sections[]"]:checked').length;
            step.querySelector('[data-tour-count]').textContent = on + ' / ' + all.length + ' ' + (t.tourOn || 'switched on');
        });
    }

    /* Summary. */

    function buildSummary() {
        var box = form.querySelector('[data-tour-summary]');
        var on = 0;
        var off = 0;
        box.textContent = '';

        form.querySelectorAll('[data-area]').forEach(function (step) {
            var group = document.createElement('div');
            group.className = 'st-tour__sum-group';
            var title = document.createElement('strong');
            title.textContent = step.getAttribute('data-name');
            group.appendChild(title);

            var list = document.createElement('div');
            list.className = 'st-tour__sum-list';
            step.querySelectorAll('input[name="sections[]"]').forEach(function (input) {
                var item = document.createElement('span');
                item.className = 'st-tour__sum-item' + (input.checked ? ' is-on' : '');
                item.textContent = input.getAttribute('data-title');
                list.appendChild(item);
                if (input.checked) { on++; } else { off++; }
            });
            group.appendChild(list);
            box.appendChild(group);
        });

        form.querySelector('[data-tour-total-on]').textContent = on;
        form.querySelector('[data-tour-total-off]').textContent = off;
    }

    /* Navigation. */

    steps.forEach(function (step, i) {
        var dot = document.createElement('button');
        dot.type = 'button';
        dot.className = 'st-tour__dot';
        dot.setAttribute('aria-label', step.getAttribute('data-name'));
        dot.title = step.getAttribute('data-name');
        dot.addEventListener('click', function () {
            if (i > current && guard(i) === -1) {
                return;
            }
            show(i);
        });
        dots.appendChild(dot);
    });

    function show(index) {
        var list = order();
        if (list.indexOf(index) === -1) {
            // Jumped onto a skipped step: the nearest visible one in that direction.
            var forward = index > current;
            var near = list.filter(function (i) { return forward ? i > current : i < current; });
            index = near.length ? (forward ? near[0] : near[near.length - 1]) : list[0];
        }
        current = Math.max(0, Math.min(steps.length - 1, index));
        var pos = list.indexOf(current);
        steps.forEach(function (step, i) {
            step.hidden = i !== current;
            if (i === current) {
                step.classList.remove('is-entering');
                void step.offsetWidth; // Restart the animation.
                step.classList.add('is-entering');
            }
        });
        [].slice.call(dots.children).forEach(function (dot, i) {
            dot.hidden = list.indexOf(i) === -1;
            dot.classList.toggle('is-current', i === current);
            dot.classList.toggle('is-done', i < current);
        });

        var last = pos === list.length - 1;
        back.hidden = pos === 0;
        next.hidden = last;
        finish.hidden = !last;
        nextLabel.textContent = pos === 0 ? (t.tourStart || "Let's go") : (pos === list.length - 2 ? (t.tourReview || 'Review') : (t.tourNext || 'Next'));
        bar.style.width = Math.round(pos / Math.max(1, list.length - 1) * 100) + '%';

        var left = Math.max(0, Math.round((list.length - 1 - pos) * 0.35));
        counter.textContent = steps[current].getAttribute('data-name') + (last ? '' : ' · ' + (left > 0 ? '~' + left + ' ' + (t.tourMin || 'min left') : (t.tourAlmost || 'almost done')));

        if (steps[current].hasAttribute('data-summary')) {
            buildSummary();
        }
        window.scrollTo({ top: 0, behavior: 'smooth' });
    }

    // A step with an unticked required box (the safety notice) cannot be passed.
    function blockedAt(target) {
        for (var i = 0; i < steps.length && i < target; i++) {
            var box = steps[i].querySelector('[data-tour-required]');
            if (box && !box.checked) {
                return i;
            }
        }
        return -1;
    }

    function guard(target) {
        var stop = blockedAt(target);
        if (stop === -1) {
            return target;
        }
        var error = steps[stop].querySelector('[data-tour-required-error]');
        if (error) {
            error.hidden = false;
        }
        if (stop !== current) {
            show(stop);
        }
        var box = steps[stop].querySelector('[data-tour-required]');
        box.closest('label').classList.add('is-missing');
        box.focus();
        return -1;
    }

    form.querySelectorAll('[data-tour-required]').forEach(function (box) {
        box.addEventListener('change', function () {
            var error = box.closest('[data-step]').querySelector('[data-tour-required-error]');
            if (error && box.checked) {
                error.hidden = true;
            }
            box.closest('label').classList.toggle('is-missing', !box.checked);
        });
    });

    function step(dir) {
        var list = order();
        var pos = list.indexOf(current);
        var target = list[Math.max(0, Math.min(list.length - 1, pos + dir))];
        if (dir > 0 && guard(target) === -1) {
            return;
        }
        show(target);
    }

    back.addEventListener('click', function () { step(-1); });
    next.addEventListener('click', function () { step(1); });
    form.querySelectorAll('[data-tour-view]').forEach(function (radio) {
        radio.addEventListener('change', function () { show(current); });
    });

    // Enter in a text field must not finish the tour early.
    form.addEventListener('keydown', function (e) {
        if (e.key === 'Enter' && e.target.tagName === 'INPUT' && finish.hidden) {
            e.preventDefault();
        }
    });
    document.addEventListener('keydown', function (e) {
        if (e.target.closest('input, textarea, select')) {
            return;
        }
        if (e.key === 'ArrowRight') { step(1); }
        if (e.key === 'ArrowLeft') { step(-1); }
    });

    /* Keel Pro license (first step). */

    var lic = form.querySelector('[data-tour-license]');
    if (lic) {
        var keyInput = lic.querySelector('[data-tour-license-key]');
        var activate = lic.querySelector('[data-tour-license-activate]');
        var msg = lic.querySelector('[data-tour-license-msg]');
        var cfg = window.KeelAdmin || {};
        var send = function () {
            var key = (keyInput.value || '').trim();
            if (!key) {
                keyInput.focus();
                return;
            }
            activate.disabled = true;
            msg.className = 'st-tour__license-msg';
            msg.textContent = t.licenseChecking || 'Checking the key...';
            var body = new FormData();
            body.append('action', 'keel_license_ajax');
            body.append('nonce', cfg.nonce || '');
            body.append('key', key);
            fetch(cfg.ajax, { method: 'POST', credentials: 'same-origin', body: body })
                .then(function (r) { return r.json(); })
                .then(function (res) {
                    var ok = res && res.success;
                    msg.textContent = (res && res.data && res.data.message) || (t.licenseFailed || 'The key could not be checked.');
                    msg.className = 'st-tour__license-msg ' + (ok ? 'is-ok' : 'is-bad');
                    if (ok) {
                        lic.classList.add('is-active');
                        keyInput.hidden = true;
                        activate.hidden = true;
                    }
                })
                .catch(function () {
                    msg.textContent = t.licenseFailed || 'The key could not be checked.';
                    msg.className = 'st-tour__license-msg is-bad';
                })
                .then(function () { activate.disabled = false; });
        };
        activate.addEventListener('click', send);
        keyInput.addEventListener('keydown', function (e) {
            if (e.key === 'Enter') {
                e.preventDefault();
                send();
            }
        });
    }

    form.addEventListener('submit', function (e) {
        if (guard(steps.length) === -1) {
            e.preventDefault();
            return;
        }
        finish.disabled = true;
        finish.classList.add('is-busy');
    });

    markSuggested();
    refreshCounts();
    show(0);
})();
