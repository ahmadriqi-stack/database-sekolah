/**
 * SMPIT SALSABILA - CSP bootstrap
 * Memanggil fungsi global via data-* attributes
 * (pengganti inline event handler yang diblokir CSP script-src tanpa unsafe-inline)
 */
(function () {
    'use strict';

    function isFn(name) {
        return typeof window[name] === 'function';
    }

    function parseDataArgs(str) {
        var args = [];
        var i = 0, len = str.length;
        while (i < len) {
            while (i < len && /\s/.test(str[i])) i++;
            if (i >= len) break;
            var ch = str.charAt(i);
            if (ch === ',') { i++; continue; }
            if (ch === "'" || ch === '"') {
                var q = ch, buf = '';
                i++;
                while (i < len) {
                    var c = str.charAt(i);
                    if (c === '\\' && i + 1 < len) { buf += str.charAt(i + 1); i += 2; continue; }
                    if (c === q) { i++; break; }
                    buf += c; i++;
                }
                args.push(buf);
                continue;
            }
            if (str.substr(i, 4) === 'null') { args.push(null); i += 4; continue; }
            if (str.substr(i, 4) === 'true') { args.push(true); i += 4; continue; }
            if (str.substr(i, 5) === 'false') { args.push(false); i += 5; continue; }
            if (ch === '-' || (ch >= '0' && ch <= '9')) {
                var num = '';
                while (i < len && /[0-9.\-]/.test(str.charAt(i))) { num += str.charAt(i); i++; }
                args.push(Number(num));
                continue;
            }
            var id = '';
            while (i < len && /[A-Za-z0-9_$]/.test(str.charAt(i))) { id += str.charAt(i); i++; }
            if (id) args.push(id);
            else i++;
        }
        return args;
    }

    function callFn(el, evt) {
        var name = el.getAttribute('data-fn');
        if (!name || !isFn(name)) return false;

        var args = [];
        var has = false;
        for (var i = 1; i <= 12; i++) {
            if (el.hasAttribute('data-arg' + i)) {
                var raw = el.getAttribute('data-arg' + i);
                if (raw !== '' && /^-?\d+(\.\d+)?$/.test(raw)) args[i - 1] = Number(raw);
                else args[i - 1] = raw;
                has = true;
            } else if (el.hasAttribute('data-arg-this') && String(el.getAttribute('data-arg-this')) === String(i)) {
                args[i - 1] = el;
                has = true;
            } else if (el.hasAttribute('data-arg-event') && String(el.getAttribute('data-arg-event')) === String(i)) {
                args[i - 1] = evt || null;
                has = true;
            } else if (el.hasAttribute('data-arg-null') && String(el.getAttribute('data-arg-null')) === String(i)) {
                args[i - 1] = null;
                has = true;
            } else if (el.hasAttribute('data-arg-true') && String(el.getAttribute('data-arg-true')) === String(i)) {
                args[i - 1] = true;
                has = true;
            } else if (el.hasAttribute('data-arg-false') && String(el.getAttribute('data-arg-false')) === String(i)) {
                args[i - 1] = false;
                has = true;
            } else if (el.hasAttribute('data-arg-this-closest')) {
                var tc = el.getAttribute('data-arg-this-closest').split(':');
                if (String(tc[0]) === String(i)) {
                    var sel = tc.slice(1).join(':');
                    args[i - 1] = el.closest(sel);
                    has = true;
                }
            } else if (el.hasAttribute('data-arg-this-value') && String(el.getAttribute('data-arg-this-value')) === String(i)) {
                args[i - 1] = el.value;
                has = true;
            } else {
                break;
            }
        }
        if (!has && el.hasAttribute('data-args')) {
            args = parseDataArgs(el.getAttribute('data-args'));
        }
        args = args.filter(function (a) { return a !== undefined; });
        try {
            window[name].apply(el, args);
        } catch (err) {
            if (window.console && console.error) console.error('[csp-bootstrap]', name, err);
        }
        return true;
    }

    function closestEl(t, sel) {
        return t && t.closest ? t.closest(sel) : null;
    }

    document.addEventListener('click', function (e) {
        var el = closestEl(e.target, '[data-fn],[data-print],[data-submit-form],[data-scroll-top],[data-click-target],[data-confirm]');
        if (!el) return;
        // data-fn/data-confirm di <form> hanya lewat submit/change/input
        // (hindari double-fire + event salah saat klik tombol submit / Enter)
        if (el.tagName === 'FORM') return;

        if (el.hasAttribute('data-confirm')) {
            var msg = el.getAttribute('data-confirm');
            if (msg && !window.confirm(msg)) {
                e.preventDefault();
                return;
            }
        }
        if (el.hasAttribute('data-print')) {
            e.preventDefault();
            window.print();
            return;
        }
        if (el.hasAttribute('data-scroll-top')) {
            e.preventDefault();
            window.scrollTo({ top: 0, behavior: 'smooth' });
            return;
        }
        if (el.hasAttribute('data-click-target')) {
            var target = document.getElementById(el.getAttribute('data-click-target'));
            if (target && target.click) target.click();
            return;
        }
        if (el.hasAttribute('data-submit-form') && el.tagName !== 'SELECT' && el.tagName !== 'INPUT' && el.tagName !== 'TEXTAREA') {
            e.preventDefault();
            var form = el.form || closestEl(el, 'form');
            if (form && form.submit) form.submit();
            return;
        }
        if (el.hasAttribute('data-fn') && !el.hasAttribute('data-oninput')) {
            if (el.hasAttribute('data-prevent-default')) e.preventDefault();
            callFn(el, e);
        }
    }, true);

    document.addEventListener('submit', function (e) {
        var form = e.target;
        if (!form) return;
        if (form.hasAttribute('data-confirm')) {
            var msg = form.getAttribute('data-confirm');
            if (msg && !window.confirm(msg)) {
                e.preventDefault();
                return;
            }
        }
        if (form.hasAttribute('data-fn')) {
            if (form.hasAttribute('data-prevent-default')) e.preventDefault();
            callFn(form, e);
        }
    }, true);

    document.addEventListener('change', function (e) {
        var el = closestEl(e.target, '[data-submit-form],[data-fn],[data-navigate-param]');
        if (!el) return;
        if (el.hasAttribute('data-submit-form')) {
            var form = el.form || closestEl(el, 'form');
            if (form && form.submit) form.submit();
            return;
        }
        if (el.hasAttribute('data-navigate-param')) {
            var target = el.getAttribute('data-navigate-param');
            if (target) {
                var val = el.value !== undefined ? el.value : '';
                if (val !== '') {
                    if (target.indexOf('?') === 0) {
                        var prefix = target.charAt(target.length - 1) === '=' ? target : target + '=';
                        window.location.href = window.location.pathname + prefix + encodeURIComponent(val);
                    } else if (target.indexOf('?') > 0) {
                        var prefix = target.charAt(target.length - 1) === '=' ? target : target + '=';
                        window.location.href = prefix + encodeURIComponent(val);
                    } else {
                        var clean = target.replace(/^[?&=]+|[=]+$/g, '');
                        window.location.href = window.location.pathname + '?' + encodeURIComponent(clean) + '=' + encodeURIComponent(val);
                    }
                } else {
                    if (target.indexOf('?') > 0) {
                        window.location.href = target.split('?')[0];
                    } else {
                        window.location.href = window.location.pathname;
                    }
                }
            }
            return;
        }
        if (el.hasAttribute('data-fn')) callFn(el, e);
    }, true);

    document.addEventListener('input', function (e) {
        var el = closestEl(e.target, '[data-oninput][data-fn]');
        if (!el) return;
        callFn(el, e);
    }, true);

    // Hover style pengganti onmouseover/onmouseout sederhana
    document.addEventListener('mouseover', function (e) {
        var el = closestEl(e.target, '[data-hover-bg],[data-hover-color]');
        if (!el) return;
        if (el.hasAttribute('data-hover-bg')) el.style.background = el.getAttribute('data-hover-bg');
        if (el.hasAttribute('data-hover-color')) el.style.color = el.getAttribute('data-hover-color');
    }, true);
    document.addEventListener('mouseout', function (e) {
        var el = closestEl(e.target, '[data-out-bg],[data-out-color]');
        if (!el) return;
        if (el.hasAttribute('data-out-bg')) el.style.background = el.getAttribute('data-out-bg');
        if (el.hasAttribute('data-out-color')) el.style.color = el.getAttribute('data-out-color');
    }, true);
})();
