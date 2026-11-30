/* Keel form protection. */
(function () {
    'use strict';

    var c = window.keelForms;
    if (!c || !document.querySelectorAll) {
        return;
    }

    // Forms that known plugins render (always protected when their plugin is on).
    var KNOWN = '#commentform, .comment-form, form.woocommerce-form-login, form.woocommerce-form-register, form.checkout, .wpcf7-form, .wpforms-form, .gform_wrapper form, form[id^="gform_"], .elementor-form, .frm-show-form, form.fluent_form, .fluentform form';
    // Never touched: search, cart, add to cart, admin bar, password-protected posts.
    var SKIP = 'form[role="search"], .search-form, .woocommerce-cart-form, form.cart, .variations_form, #adminbarsearch, .post-password-form, [data-mp-skip]';
    var armed = false;
    var tokens = [];


    function matches(el, selector) {
        var fn = el.matches || el.msMatchesSelector || el.webkitMatchesSelector;
        return fn ? fn.call(el, selector) : false;
    }

    function eligible(form) {
        if (form.getAttribute('data-mp-fp') || matches(form, SKIP)) {
            return false;
        }
        if (matches(form, KNOWN)) {
            return true;
        }
        if (!c.other || (form.getAttribute('method') || 'get').toLowerCase() !== 'post') {
            return false;
        }
        return !!form.querySelector('textarea, input[type="email"], input[type="password"]');
    }

    function hidden(form, name, value) {
        var input = document.createElement('input');
        input.type = 'hidden';
        input.name = name;
        input.value = value;
        form.appendChild(input);
        return input;
    }

    function arm() {
        if (armed) {
            return;
        }
        armed = true;
        tokens.forEach(function (input) { input.value = c.j; });
    }

    function submitButton(form) {
        var buttons = form.querySelectorAll('button[type="submit"], input[type="submit"], button:not([type])');
        return buttons.length ? buttons[buttons.length - 1] : null;
    }


    /* Protect. */

    function protect(form) {
        if (!eligible(form)) {
            return;
        }
        form.setAttribute('data-mp-fp', '1');
        hidden(form, 'keel_fp_t', c.t);
        hidden(form, 'keel_fp_s', c.s);
        var token = hidden(form, 'keel_fp_j', armed ? c.j : '');
        tokens.push(token);

        var trap = document.createElement('div');
        trap.setAttribute('aria-hidden', 'true');
        trap.style.cssText = 'position:absolute!important;left:-10000px!important;top:auto!important;width:1px!important;height:1px!important;overflow:hidden!important;';
        var label = document.createElement('label');
        label.textContent = c.trap;
        var input = document.createElement('input');
        input.type = 'text';
        input.name = 'keel_fp_website';
        input.tabIndex = -1;
        input.autocomplete = 'off';
        label.appendChild(input);
        trap.appendChild(label);
        form.appendChild(trap);


    }

    function scan(root) {
        if (matches(root, 'form')) {
            protect(root);
        }
        [].forEach.call(root.querySelectorAll ? root.querySelectorAll('form') : [], protect);
    }

    ['pointerdown', 'keydown', 'touchstart', 'focusin', 'mousemove'].forEach(function (name) {
        window.addEventListener(name, arm, { passive: true, capture: true });
    });

    scan(document);
    if (window.MutationObserver) {
        new MutationObserver(function (changes) {
            changes.forEach(function (change) {
                [].forEach.call(change.addedNodes, function (node) {
                    if (node.nodeType === 1) {
                        scan(node);
                    }
                });
            });
        }).observe(document.body, { childList: true, subtree: true });
    }
})();
