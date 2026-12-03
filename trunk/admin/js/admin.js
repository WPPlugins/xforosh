/**
 * XForosh admin shared runtime.
 * Toasts, safe HTML helpers and shared renderers used by all
 * page scripts. Loaded on every XForosh admin screen before page JS.
 */
jQuery(document).ready(function ($) {
    'use strict';

    /* ---------------- filter / URL state — pure helpers ---------------- *
     * XCRMAdmin.filters.stateFromUrl/writeUrl/init drive the shared filter
     * bar (admin/views/partials/filter-bar.php). Everything below is
     * DOM-free: stateFromUrl/writeUrl only read window.location /
     * window.history, and the pure pieces are exposed on filters._test for
     * tests/filter-state-test.js (same module.exports guard pattern as
     * charts.js). Conventions are pinned in that test's header comment.
     */
    var RANGE_PRESETS = ['7d', '30d', '90d', '365d', 'custom'];
    var MAX_RANGE_DAYS = 365;
    var RANGE_CAP_MESSAGE = 'بازه نمی‌تواند بیش از ۳۶۵ روز باشد';
    var DATE_INVALID_MESSAGE = 'تاریخ نامعتبر است';
    var BASE_DEFAULTS = { range: '30d', from: '', to: '', compare: false };
    var ISO_DATE_RE = /^\d{4}-\d{2}-\d{2}$/;
    /* Defaults of the last stateFromUrl()/init() call — writeUrl(state) (the
     * pinned single-argument signature) uses them to decide which keys are
     * "equal to default" and may be dropped from the query. */
    var lastFilterDefaults = null;

    function safeDecode(s) {
        try {
            return decodeURIComponent(String(s).replace(/\+/g, ' '));
        } catch (e) {
            return String(s);
        }
    }

    /* '?a=1&b=2' → {a:'1', b:'2'} (leading ?/# stripped, + → space). */
    function parseQuery(qs) {
        var out = {};
        if (!qs) return out;
        String(qs).replace(/^[?#]/, '').split('&').forEach(function (pair) {
            if (!pair) return;
            var i = pair.indexOf('=');
            var k = safeDecode(i < 0 ? pair : pair.slice(0, i));
            var v = safeDecode(i < 0 ? '' : pair.slice(i + 1));
            if (k) out[k] = v;
        });
        return out;
    }

    function buildQuery(obj) {
        var parts = [];
        Object.keys(obj || {}).forEach(function (k) {
            var v = obj[k];
            if (v === undefined || v === null) return;
            parts.push(encodeURIComponent(k) + '=' + encodeURIComponent(String(v)));
        });
        return parts.join('&');
    }

    /* BASE defaults + page-declared defaults (page keys win). */
    function normalizeDefaults(defaults) {
        var d = {};
        Object.keys(BASE_DEFAULTS).forEach(function (k) { d[k] = BASE_DEFAULTS[k]; });
        if (defaults && typeof defaults === 'object') {
            Object.keys(defaults).forEach(function (k) { d[k] = defaults[k]; });
        }
        return d;
    }

    /* Real ISO calendar date (Y-m-d) → Date; anything else → null. */
    function parseIsoDate(s) {
        if (typeof s !== 'string' || !ISO_DATE_RE.test(s.trim())) return null;
        var t = Date.parse(s.trim() + 'T00:00:00Z');
        if (!isFinite(t)) return null;
        var d = new Date(t);
        return d.toISOString().slice(0, 10) === s.trim() ? d : null;
    }

    /* Query value → typed state value; garbage falls back to the default.
     * range must be a preset; from/to must be real ISO dates; booleans accept
     * 1/0/true/false/yes/no/on/off; page keys pass through as trimmed strings. */
    function coerceValue(key, raw, def) {
        if (raw === undefined || raw === null || raw === '') return def;
        if (typeof def === 'boolean') {
            var s = String(raw).toLowerCase();
            if (s === '1' || s === 'true' || s === 'yes' || s === 'on') return true;
            if (s === '0' || s === 'false' || s === 'no' || s === 'off') return false;
            return def;
        }
        if (typeof def === 'number') {
            var n = Number(raw);
            return isFinite(n) ? n : def;
        }
        var v = String(raw).trim();
        if (v === '') return def;
        if (key === 'range') return RANGE_PRESETS.indexOf(v) !== -1 ? v : def;
        if (key === 'from' || key === 'to') return parseIsoDate(v) ? v : def;
        return v;
    }

    /* Pure core of stateFromUrl(): query string → state (defaults applied). */
    function stateFromQuery(qs, defaults) {
        var d = normalizeDefaults(defaults);
        var q = parseQuery(qs);
        var st = {};
        Object.keys(d).forEach(function (k) { st[k] = coerceValue(k, q[k], d[k]); });
        return st;
    }

    /* stateFromUrl core: current query → state (primes lastFilterDefaults). */
    function readStateFromUrl(defaults) {
        var d = normalizeDefaults(defaults);
        lastFilterDefaults = d;
        var search = '';
        if (typeof window !== 'undefined' && window.location) {
            search = window.location.search || '';
        }
        return stateFromQuery(search, d);
    }

    /* writeUrl core: merge state into the current query (foreign params such
     * as WP admin's `page` survive; default-valued keys are removed) and
     * history.replaceState the result. No-op without history support. */
    function writeUrlCore(state, defaults) {
        if (!state || typeof state !== 'object') return;
        var win = typeof window !== 'undefined' ? window : null;
        if (!win || !win.location || !win.history ||
            typeof win.history.replaceState !== 'function') return;
        var d = defaults ? normalizeDefaults(defaults)
            : (lastFilterDefaults || normalizeDefaults(null));
        var loc = win.location;
        var q = parseQuery(loc.search);
        Object.keys(state).forEach(function (k) {
            if (k in d && state[k] === d[k]) delete q[k];
            else q[k] = formatValue(state[k]);
        });
        var qs = buildQuery(q);
        var url = (loc.pathname || '') + (qs ? '?' + qs : '') + (loc.hash || '');
        win.history.replaceState(null, '', url);
    }

    function formatValue(v) {
        if (v === true) return '1';
        if (v === false) return '0';
        if (v === null || v === undefined) return '';
        return String(v);
    }

    /* Pure core of writeUrl(): state → query string, omitting keys equal to
     * their default (keeps URLs clean; foreign params are merged in by
     * writeUrl itself). */
    function serializeState(state, defaults) {
        var d = normalizeDefaults(defaults);
        var parts = [];
        Object.keys(state || {}).forEach(function (k) {
            var v = state[k];
            if (k in d && v === d[k]) return;
            parts.push(encodeURIComponent(k) + '=' + encodeURIComponent(formatValue(v)));
        });
        return parts.join('&');
    }

    /* Shared 365-day cap for custom ranges — used by filters.init() in the
     * UI and by tests/filter-state-test.js (the "shared clampRange helper").
     * → {ok, code:'ok'|'cap'|'invalid', days, message} */
    function clampRange(from, to) {
        var f = parseIsoDate(from);
        var t = parseIsoDate(to);
        if (!f || !t) {
            return { ok: false, code: 'invalid', days: 0, message: DATE_INVALID_MESSAGE };
        }
        if (t.getTime() < f.getTime()) {
            return { ok: false, code: 'invalid', days: 0, message: DATE_INVALID_MESSAGE };
        }
        var days = Math.round((t.getTime() - f.getTime()) / 86400000);
        if (days > MAX_RANGE_DAYS) {
            return { ok: false, code: 'cap', days: days, message: RANGE_CAP_MESSAGE };
        }
        return { ok: true, code: 'ok', days: days, message: '' };
    }

    /* ---------------- CSV (client-side, already-rendered values) -------- */
    /* RFC 4180: quote cells containing " , \r \n; double inner quotes. */
    function csvCell(v) {
        if (v === null || v === undefined) v = '';
        var s = String(v);
        if (/[",\r\n]/.test(s)) s = '"' + s.replace(/"/g, '""') + '"';
        return s;
    }

    /* UTF-8 BOM (Excel/RTL) + CRLF lines. */
    function buildCsv(headers, rows) {
        var lines = [];
        if (headers && headers.length) {
            lines.push(Array.prototype.map.call(headers, csvCell).join(','));
        }
        (rows || []).forEach(function (row) {
            var cells = Array.isArray(row) ? row : [];
            lines.push(cells.map(csvCell).join(','));
        });
        return '\uFEFF' + lines.join('\r\n');
    }

    var XCRMAdmin = {
        /* ---------------- safety ---------------- */
        esc: function (value) {
            if (value === null || value === undefined) return '';
            return String(value)
                .replace(/&/g, '&amp;')
                .replace(/</g, '&lt;')
                .replace(/>/g, '&gt;')
                .replace(/"/g, '&quot;')
                .replace(/'/g, '&#039;');
        },

        /* ---------------- formatting ---------------- */
        formatNumber: function (num) {
            num = Number(num) || 0;
            return num.toString().replace(/\B(?=(\d{3})+(?!\d))/g, ',');
        },

        formatCurrency: function (num) {
            num = Number(num) || 0;
            if (num >= 1000000000) return (num / 1000000000).toFixed(1).replace(/\.0$/, '') + 'B';
            if (num >= 1000000) return (num / 1000000).toFixed(1).replace(/\.0$/, '') + 'M';
            if (num >= 1000) return (num / 1000).toFixed(1).replace(/\.0$/, '') + 'K';
            return num.toString();
        },

        toPersianNumber: function (num) {
            var digits = ['۰', '۱', '۲', '۳', '۴', '۵', '۶', '۷', '۸', '۹'];
            return String(num).replace(/\d/g, function (d) { return digits[d]; });
        },

        /* ---------------- renderers (all values escaped) ---------------- */
        kpi: function (k) {
            var html = '<div class="xcrm-kpi">';
            html += '<div class="xcrm-kpi-label">' + this.esc(k.label) + '</div>';
            html += '<div class="xcrm-kpi-value">' + this.esc(k.value);
            if (k.unit) html += '<span class="xcrm-kpi-unit">' + this.esc(k.unit) + '</span>';
            html += '</div>';
            if (k.trend) {
                html += '<span class="xcrm-kpi-trend xcrm-kpi-trend--' + this.esc(k.trend) + '">' +
                    this.esc(k.trendLabel || '') + '</span>';
            }
            if (k.context) {
                html += '<div class="xcrm-kpi-context">' + this.esc(k.context) + '</div>';
            }
            html += '</div>';
            return html;
        },

        renderKPIs: function ($target, list) {
            var self = this;
            var html = '';
            list.forEach(function (k) { html += self.kpi(k); });
            $target.html(html);
        },

        insight: function (variant, title, body) {
            var html = '<div class="xcrm-insight xcrm-insight--' + this.esc(variant || 'info') + '">';
            html += '<div class="xcrm-insight-header">';
            html += '<div class="xcrm-insight-icon" aria-hidden="true"><svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"/><line x1="12" y1="16" x2="12" y2="12"/><line x1="12" y1="8" x2="12.01" y2="8"/></svg></div>';
            if (title) html += '<div class="xcrm-insight-title">' + this.esc(title) + '</div>';
            html += '</div>';
            html += '<div class="xcrm-insight-body">' + (body === undefined || body === null ? '' : this.esc(body)) + '</div>';
            html += '</div>';
            return html;
        },

        badge: function (variant, text) {
            return '<span class="xcrm-badge xcrm-badge--' + this.esc(variant || 'neutral') + '">' +
                this.esc(text) + '</span>';
        },

        /* ---------------- feedback ---------------- */
        toast: function (type, message) {
            var $container = $('#xcrm-toast-container');
            if (!$container.length) {
                $container = $('<div id="xcrm-toast-container" class="xcrm-toast-container" role="status" aria-live="polite"></div>');
                $('#xcrm-admin-root').append($container);
            }
            var $toast = $('<div class="xcrm-toast xcrm-toast--' + this.esc(type || 'info') + '" role="alert"></div>');
            $toast.append($('<span></span>').text(message));
            $toast.append('<button type="button" class="xcrm-toast-dismiss" aria-label="بستن">&times;</button>');
            $toast.find('.xcrm-toast-dismiss').on('click', function () { $toast.remove(); });
            $container.append($toast);
            setTimeout(function () { $toast.fadeOut(200, function () { $toast.remove(); }); }, 5000);
        },

        /* ---------------- company category picker (shared) ---------------- */

        /**
         * Initialize the server-driven category picker.
         * @param {Object} opts {nonce: string, onSelect: function(sel|null)}
         *   sel = {mainId, mainCode, mainName, subId, subCode, subName, subDescription}
         * @returns {{getSelection: Function, reload: Function, hasSelection: Function}}
         */
        initCategoryPicker: function (opts) {
            var self = this;
            opts = opts || {};
            var $root = $('#xcrm-cat-picker');
            if (!$root.length) {
                return { getSelection: function () { return null; }, reload: function () {}, hasSelection: function () { return false; } };
            }

            var catalog = null;      // normalized mains[]
            var activeMain = null;   // main object
            var selection = null;    // {main, sub}
            var loading = false;

            function show(state) {
                $('#xcrm-cat-loading').toggleClass('xcrm-hidden', state !== 'loading');
                $('#xcrm-cat-error').toggleClass('xcrm-hidden', state !== 'error');
                $('#xcrm-cat-empty').toggleClass('xcrm-hidden', state !== 'empty');
                $('#xcrm-cat-body').toggleClass('xcrm-hidden', state !== 'body');
            }

            function iconSvg(key) {
                // Supports our short keys plus common lucide kebab names the
                // backend may supply (icon column is a lucide name per model).
                var paths = {
                    money: '<path d="M12 2v20M17 5H9.5a3.5 3.5 0 0 0 0 7h5a3.5 3.5 0 0 1 0 7H6"/>',
                    cart: '<circle cx="9" cy="21" r="1"/><circle cx="20" cy="21" r="1"/><path d="M1 1h4l2.68 13.39a2 2 0 0 0 2 1.61h9.72a2 2 0 0 0 2-1.61L23 6H6"/>',
                    target: '<circle cx="12" cy="12" r="10"/><line x1="12" y1="8" x2="12" y2="16"/><line x1="8" y1="12" x2="16" y2="12"/>',
                    users: '<path d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M23 21v-2a4 4 0 0 0-3-3.87"/>',
                    funnel: '<path d="M18 20V10M12 20V4M6 20v-6"/>',
                    activity: '<polyline points="22 12 18 12 15 21 9 3 6 12 2 12"/>',
                    chart: '<line x1="18" y1="20" x2="18" y2="10"/><line x1="12" y1="20" x2="12" y2="4"/><line x1="6" y1="20" x2="6" y2="14"/>'
                };
                var aliases = {
                    'shopping-cart': 'cart', 'shopping-bag': 'cart', store: 'cart',
                    'dollar-sign': 'money', 'banknote': 'money', 'circle-dollar-sign': 'money',
                    'heart-pulse': 'activity', stethoscope: 'activity', activity: 'activity',
                    'graduation-cap': 'chart', 'book-open': 'chart',
                    'building-2': 'target', 'home': 'target', 'building': 'target',
                    'briefcase': 'users', 'handshake': 'users',
                    'megaphone': 'chart', 'target': 'target',
                    'utensils': 'cart', 'hotel': 'target', 'sparkles': 'activity',
                    'dumbbell': 'activity', cpu: 'chart', 'server': 'chart',
                    layout: 'chart', 'layout-grid': 'chart'
                };
                var resolved = paths[key] ? key : (aliases[key] || null);
                var d = resolved ? paths[resolved] :
                    '<rect x="3" y="3" width="7" height="7"/><rect x="14" y="3" width="7" height="7"/><rect x="3" y="14" width="7" height="7"/><rect x="14" y="14" width="7" height="7"/>';
                return '<svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">' + d + '</svg>';
            }

            function matchesMain(main, q) {
                if (!q) return true;
                if ((main.name || '').indexOf(q) !== -1) return true;
                if ((main.name_en || '').toLowerCase().indexOf(q) !== -1) return true;
                if ((main.code || '').toLowerCase().indexOf(q) !== -1) return true;
                // A sub match should surface its main category.
                return (main.subs || []).some(function (sub) {
                    if (!sub.is_active) return false;
                    return (sub.name || '').indexOf(q) !== -1 ||
                        (sub.name_en || '').toLowerCase().indexOf(q) !== -1 ||
                        (sub.code || '').toLowerCase().indexOf(q) !== -1;
                });
            }

            function visibleSubs(main, q) {
                if (!main) return [];
                return (main.subs || []).filter(function (sub) {
                    if (!sub.is_active) return false;
                    if (!q) return true;
                    return (sub.name || '').indexOf(q) !== -1 ||
                        (sub.name_en || '').toLowerCase().indexOf(q) !== -1 ||
                        (sub.code || '').toLowerCase().indexOf(q) !== -1;
                });
            }

            function renderMains() {
                var q = ($('#xcrm-cat-search').val() || '').trim();
                var $grid = $('#xcrm-cat-mains').empty();
                var visible = (catalog || []).filter(function (m) {
                    return m.is_active !== false && matchesMain(m, q);
                });

                $('#xcrm-cat-no-results').toggleClass('xcrm-hidden', visible.length > 0 || !q);

                visible.forEach(function (main) {
                    var isActive = activeMain && activeMain.id === main.id;
                    var $card = $('<button type="button" class="xcrm-cat-card" role="option"></button>');
                    $card.attr('aria-selected', isActive ? 'true' : 'false');
                    if (isActive) $card.addClass('is-active');
                    $card.append($('<span class="xcrm-cat-card-icon"></span>').html(iconSvg(main.icon || '')));
                    var $text = $('<span class="xcrm-cat-card-text"></span>');
                    $text.append($('<span class="xcrm-cat-card-name"></span>').text(main.name || main.code || ''));
                    if (main.name_en) {
                        $text.append($('<span class="xcrm-cat-card-name-en"></span>').text(main.name_en));
                    }
                    $card.append($text);
                    $card.on('click', function () {
                        activeMain = main;
                        // Sub is required — clear any previous sub selection.
                        selection = null;
                        fire();
                        renderMains();
                        renderSubs();
                    });
                    $grid.append($card);
                });
            }

            function renderSubs() {
                var $wrap = $('#xcrm-cat-subs-wrap');
                if (!activeMain) {
                    $wrap.addClass('xcrm-hidden');
                    return;
                }
                $wrap.removeClass('xcrm-hidden');
                $('#xcrm-cat-subs-label').text('زیردسته «' + (activeMain.name || activeMain.code) + '»');

                var q = ($('#xcrm-cat-search').val() || '').trim();
                var subs = visibleSubs(activeMain, q);
                var $row = $('#xcrm-cat-subs').empty();

                subs.forEach(function (sub) {
                    var isSel = selection && selection.sub.id === sub.id;
                    var $chip = $('<button type="button" class="xcrm-cat-chip" role="option"></button>');
                    $chip.attr('aria-selected', isSel ? 'true' : 'false');
                    if (isSel) $chip.addClass('is-active');
                    if (sub.icon) {
                        $chip.append($('<span class="xcrm-cat-chip-icon"></span>').text(sub.icon));
                    }
                    $chip.append($('<span></span>').text(sub.name || sub.code));
                    $chip.on('click', function () {
                        selection = { main: activeMain, sub: sub };
                        fire();
                        renderSubs();
                        renderSelected();
                    });
                    $row.append($chip);
                });

                if (!subs.length) {
                    $row.append($('<p class="xcrm-muted"></p>').text('زیردسته فعالی برای این دسته وجود ندارد'));
                }
            }

            function renderSelected() {
                var $sel = $('#xcrm-cat-selected');
                if (!selection) {
                    $sel.addClass('xcrm-hidden');
                    return;
                }
                $sel.removeClass('xcrm-hidden');
                var label = (selection.sub.name || selection.sub.code) +
                    ' — ' + (selection.main.name || selection.main.code);
                $('#xcrm-cat-selected-label').text(label);
            }

            function fire() {
                if (typeof opts.onSelect === 'function') {
                    opts.onSelect(selection ? pack(selection) : null);
                }
            }

            function pack(sel) {
                return {
                    mainId: sel.main.id,
                    mainCode: sel.main.code,
                    mainName: sel.main.name,
                    subId: sel.sub.id,
                    subCode: sel.sub.code,
                    subName: sel.sub.name,
                    subDescription: sel.sub.description || ''
                };
            }

            function load() {
                if (loading) return;
                loading = true;
                show('loading');
                $.post(ajaxurl, { action: 'xcrm_get_categories', nonce: opts.nonce })
                    .done(function (response) {
                        loading = false;
                        if (!response || !response.success) {
                            $('#xcrm-cat-error-msg').text((response && response.data && response.data.message) || 'خطا در دریافت فهرست');
                            show('error');
                            return;
                        }
                        if (response.data.state === 'ok' && response.data.mains && response.data.mains.length) {
                            catalog = response.data.mains;
                            activeMain = null;
                            selection = null;
                            show('body');
                            renderMains();
                            renderSelected();
                        } else if (response.data.state === 'empty') {
                            show('empty');
                        } else {
                            $('#xcrm-cat-error-msg').text(response.data.message || 'فهرست دسته‌بندی‌ها در دسترس نیست');
                            show('error');
                        }
                    })
                    .fail(function () {
                        loading = false;
                        $('#xcrm-cat-error-msg').text('خطا در ارتباط با سرور');
                        show('error');
                    });
            }

            $('#xcrm-cat-search').on('input', function () {
                renderMains();
                renderSubs();
            });
            $('#xcrm-cat-retry').on('click', load);

            load();

            return {
                getSelection: function () { return selection ? pack(selection) : null; },
                hasSelection: function () { return !!selection; },
                reload: load
            };
        },

        /** Persist the selected category (server-validated, PATCH contract). */
        saveCompanyCategory: function (subId, nonce) {
            return $.post(ajaxurl, {
                action: 'xcrm_set_company_category',
                nonce: nonce,
                sub_category_id: subId
            });
        },

        /* ---------------- shared bindings ---------------- */
        bindDemoToggle: function (nonce) {
            $(document).on('change', '#xcrm-fake-data-toggle', function () {
                var $toggle = $(this);
                $toggle.prop('disabled', true);
                $.post(ajaxurl, { action: 'xcrm_toggle_demo_mode', nonce: nonce }, function (response) {
                    if (response && response.success) {
                        location.reload();
                        return; // page is reloading — keep the toggle as-is
                    }
                    // Server rejected (nonce/capability/backend) — undo the flip.
                    $toggle.prop('checked', !$toggle.prop('checked'));
                    if (window.XCRMAdmin) {
                        XCRMAdmin.toast('error', (response && response.data && response.data.message) || 'تغییر حالت دمو انجام نشد');
                    }
                }).fail(function () {
                    $toggle.prop('checked', !$toggle.prop('checked'));
                    if (window.XCRMAdmin) {
                        XCRMAdmin.toast('error', 'ارتباط با سرور برقرار نشد');
                    }
                }).always(function () {
                    $toggle.prop('disabled', false);
                });
            });
        },

        /**
         * Bind retry buttons (by id or [data-xcrm-retry]) to re-run a loader
         * instead of reloading the whole page.
         */
        bindRetry: function (selector, onRetry) {
            $(document).on('click', selector, function (e) {
                e.preventDefault();
                onRetry();
            });
        },

        /**
         * Standard stats-page state machine: skeletons → content | empty | error.
         */
        showContent: function () {
            $('#xcrm-content').removeClass('xcrm-hidden');
            $('#xcrm-empty-state, #xcrm-error-state').addClass('xcrm-hidden');
        },

        showEmpty: function () {
            $('#xcrm-content, #xcrm-error-state').addClass('xcrm-hidden');
            $('#xcrm-empty-state').removeClass('xcrm-hidden');
        },

        showError: function (message) {
            $('#xcrm-content, #xcrm-empty-state').addClass('xcrm-hidden');
            if (message) {
                $('#xcrm-error-state .xcrm-error-state-description').text(message);
            }
            $('#xcrm-error-state').removeClass('xcrm-hidden');
        },

        hideSkeletons: function (ids) {
            (ids || ['#xcrm-skeleton-kpi', '#xcrm-skeleton-insight', '#xcrm-skeleton-table', '#xcrm-skeleton-funnel'])
                .forEach(function (id) { $(id).remove(); });
        },

        /* ---------------- shared filter bar + URL state ---------------- */
        filters: {
            /**
             * Read filter state from the current query string. Page-declared
             * keys arrive via `defaults` ({range:'30d', from:'', to:'',
             * compare:false, …pageKeys}); garbage values fall back to their
             * default (range=weird → 30d). Also primes the defaults that
             * writeUrl() uses.
             * @param {Object} defaults
             * @returns {Object} state
             */
            stateFromUrl: function (defaults) {
                return readStateFromUrl(defaults);
            },

            /**
             * Mirror state into the URL via history.replaceState (no history
             * entry). Foreign params — WP admin's `page` above all — are
             * preserved; keys equal to their default are removed so the query
             * stays clean. Defaults come from the last stateFromUrl()/init()
             * call, or the optional second argument.
             * @param {Object} state
             * @param {Object} [defaults]
             */
            writeUrl: function (state, defaults) {
                writeUrlCore(state, defaults);
            },

            /**
             * Bind a rendered filter bar (partials/filter-bar.php): sync the
             * controls from URL state, fire onChange initially and on every
             * change (each change is mirrored to the URL). Custom ranges are
             * validated with the shared clampRange() — an over-long span shows
             * the exact cap message and is NOT propagated to onChange.
             *
             * @param {Object} opts {$bar: jQuery, params: [{key,label,type:
             *   'preset'|'select'|'toggle',options?:[{value,label}],default?}],
             *   onChange: function(state)}
             * @returns {{getState: function}}
             */
            init: function (opts) {
                opts = opts || {};
                var $bar = opts.$bar;
                var params = Array.isArray(opts.params) ? opts.params : [];
                var onChange = typeof opts.onChange === 'function'
                    ? opts.onChange : function () {};

                var defaults = { range: '30d', from: '', to: '', compare: false };
                params.forEach(function (p) {
                    if (!p || !p.key) return;
                    if (Object.prototype.hasOwnProperty.call(p, 'default') && p.default !== undefined) {
                        defaults[p.key] = p.default;
                    } else if (p.type === 'preset') {
                        defaults[p.key] = '30d';
                    } else if (p.type === 'toggle') {
                        defaults[p.key] = false;
                    } else {
                        defaults[p.key] = '';
                    }
                });

                var state = readStateFromUrl(defaults); /* primes lastFilterDefaults */

                function fire() { onChange(state); }

                function push() {
                    /* xcrm-hidden is !important — reveal/hide via class only. */
                    writeUrlCore(state);
                    fire();
                }

                if (!$bar || !$bar.length) {
                    fire();
                    return { getState: function () { return state; } };
                }

                var $custom = $bar.find('[data-filter-custom]');
                var $cap = $bar.find('[data-filter-cap]');
                var $range = $bar.find('[data-filter="range"]');

                function showCap(msg) {
                    $cap.text(msg || RANGE_CAP_MESSAGE).removeClass('xcrm-hidden');
                }

                function hideCap() { $cap.addClass('xcrm-hidden'); }

                function syncCustom() {
                    $custom.toggleClass('xcrm-hidden', state.range !== 'custom');
                }

                /* Validate the custom span; shows/hides the cap message.
                 * Returns false while the visible dates exceed 365 days. */
                function validateCustom() {
                    if (state.range !== 'custom' || !state.from || !state.to) {
                        hideCap();
                        return true;
                    }
                    var r = clampRange(state.from, state.to);
                    if (r.ok) { hideCap(); return true; }
                    showCap(r.message);
                    return false;
                }

                /* Preset select (7d|30d|90d|365d|custom) — presets are all
                 * ≤ 365d by construction; the cap gates the custom picker. */
                if ($range.length) {
                    $range.val(state.range);
                    $range.on('change', function () {
                        var v = String($(this).val() || '');
                        if (RANGE_PRESETS.indexOf(v) === -1) v = BASE_DEFAULTS.range;
                        state.range = v;
                        syncCustom();
                        validateCustom();
                        push();
                    });
                }

                /* Custom from/to: an over-long span shows the cap message and
                 * is NOT propagated (state keeps the last valid values while
                 * the inputs keep the candidate so the user can fix either). */
                $bar.find('[data-filter="from"], [data-filter="to"]').on('change', function () {
                    var key = $(this).attr('data-filter');
                    if (key !== 'from' && key !== 'to') return;
                    var candidate = { from: state.from, to: state.to };
                    candidate[key] = String($(this).val() || '');
                    if (state.range === 'custom' && candidate.from && candidate.to) {
                        var r = clampRange(candidate.from, candidate.to);
                        if (!r.ok) {
                            showCap(r.message);
                            return;
                        }
                    }
                    state.from = candidate.from;
                    state.to = candidate.to;
                    hideCap();
                    push();
                });

                /* Page-declared select params (range select excluded above). */
                $bar.find('select[data-filter]').not('[data-filter="range"]').on('change', function () {
                    var key = $(this).attr('data-filter');
                    if (!key) return;
                    var v = $(this).val();
                    state[key] = v === null || v === undefined ? '' : String(v);
                    push();
                });

                /* Page-declared toggle params + the compare toggle. */
                $bar.find('input[type="checkbox"][data-filter]').on('change', function () {
                    var key = $(this).attr('data-filter');
                    if (!key) return;
                    state[key] = !!$(this).prop('checked');
                    push();
                });

                /* Initial control sync from URL state. */
                $bar.find('select[data-filter]').not('[data-filter="range"]').each(function () {
                    var key = $(this).attr('data-filter');
                    if (key && state[key] !== undefined) $(this).val(state[key]);
                });
                $bar.find('input[type="checkbox"][data-filter]').each(function () {
                    var key = $(this).attr('data-filter');
                    if (key) $(this).prop('checked', state[key] === true);
                });
                if ($range.length) $range.val(state.range);
                $bar.find('[data-filter="from"]').val(state.from || '');
                $bar.find('[data-filter="to"]').val(state.to || '');
                syncCustom();
                validateCustom(); /* surface a cap message if the URL carried one */
                fire();

                return { getState: function () { return state; } };
            },

            /* Pure internals for tests/filter-state-test.js (no DOM). */
            _test: {
                RANGE_PRESETS: RANGE_PRESETS,
                MAX_RANGE_DAYS: MAX_RANGE_DAYS,
                RANGE_CAP_MESSAGE: RANGE_CAP_MESSAGE,
                BASE_DEFAULTS: BASE_DEFAULTS,
                parseQuery: parseQuery,
                buildQuery: buildQuery,
                stateFromQuery: stateFromQuery,
                serializeState: serializeState,
                coerceValue: coerceValue,
                parseIsoDate: parseIsoDate,
                clampRange: clampRange
            }
        },

        /* ---------------- report loader (xcrm_run_report) ---------------- */
        reports: {
            /**
             * Run a whitelisted report through the generic AJAX handler.
             * Resolves with `response.data.data` when the handler succeeded
             * and the state is not 'unavailable'; rejects with the server's
             * `response.data.message` otherwise (transport failure rejects
             * with a Persian network message).
             * @param {string} reportId whitelisted report id
             * @param {Object} [params]
             * @returns {Promise} derived from the jqXHR
             */
            load: function (reportId, params) {
                var nonce = (typeof window !== 'undefined' && window.xcrmPage &&
                    window.xcrmPage.statsNonce) || '';
                var xhr = $.post(ajaxurl, {
                    action: 'xcrm_run_report',
                    report: reportId,
                    params: params || {},
                    nonce: nonce
                });
                return xhr.then(function (response) {
                    if (response && response.success && response.data &&
                        response.data.state !== 'unavailable') {
                        return response.data.data;
                    }
                    var msg = (response && response.data && response.data.message) ||
                        'خطا در دریافت گزارش';
                    return $.Deferred().reject(msg).promise();
                }, function () {
                    return $.Deferred().reject('ارتباط با سرور برقرار نشد').promise();
                });
            }
        },

        /**
         * Client-side CSV download from already-rendered values (no extra
         * network — the backend export route is transport-incompatible, see
         * task-3 ruling). UTF-8 BOM for Excel/RTL, RFC-4180 quoting.
         * @param {string} fileName  (.csv appended when missing)
         * @param {Array} headers    column titles (already localized)
         * @param {Array} rows       array of arrays of cell values
         * @returns {boolean} false when Blob/URL are unavailable
         */
        exportCSV: function (fileName, headers, rows) {
            if (typeof Blob === 'undefined' || typeof URL === 'undefined' ||
                typeof URL.createObjectURL !== 'function' ||
                typeof document === 'undefined' || !document.createElement) {
                return false;
            }
            var name = String(fileName || 'export.csv').replace(/[\\/:*?"<>|]+/g, '-');
            if (!/\.csv$/i.test(name)) name += '.csv';
            var blob = new Blob([buildCsv(headers, rows)], {
                type: 'text/csv;charset=utf-8;'
            });
            var url = URL.createObjectURL(blob);
            var a = document.createElement('a');
            a.href = url;
            a.download = name;
            a.style.display = 'none';
            document.body.appendChild(a);
            a.click();
            document.body.removeChild(a);
            setTimeout(function () { URL.revokeObjectURL(url); }, 1000);
            return true;
        }
    };

    /* Pure CSV builder exposed for tests/filter-state-test.js. */
    XCRMAdmin.exportCSV._test = { buildCsv: buildCsv, csvCell: csvCell };

    window.XCRMAdmin = XCRMAdmin;
});

/* node (tests/filter-state-test.js) consumes XCRMAdmin.filters._test and
 * exportCSV._test; in the browser `module` is undefined and this guard never
 * runs. Under the test's jQuery shim the ready callback above has already
 * executed synchronously, so window.XCRMAdmin exists at this point (the
 * same attach timing pattern as charts.js). */
if (typeof module !== 'undefined' && module.exports) {
    module.exports = (typeof window !== 'undefined' && window.XCRMAdmin) || {};
}
