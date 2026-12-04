/**
 * XForosh admin SVG chart kit — hand-rolled, no charting library.
 *
 * Every renderer has the signature `function($el, data, opts)` and appends an
 * SVG (plus optional HTML legend) into `$el` — a jQuery object or a plain DOM
 * node. `opts = {height?, rtl?, valueFormat?(n)=>string, emptyMessage?,
 * onPointClick?(point)} | undefined`; empty/missing data renders
 * `<div class="xcrm-chart-empty">` instead of a zeroed chart.
 *
 * Conventions:
 *  - y-down coordinates: y scales map into [plotBottom, plotTop] (y' = height − y).
 *  - RTL: `opts.rtl ?? document.documentElement.dir === 'rtl'` — x-axes and
 *    label sides flip; `math.rtlFlip(x, width, rtl)` mirrors point coordinates.
 *  - Theming: CSS variables only (var(--xcrm-…)) — light-only admin, no JS theme branching.
 *  - Responsive: `viewBox` + `preserveAspectRatio`, width:100%.
 *  - Security: SVG text is set via `textContent` (the DOM's esc()); HTML
 *    strings (legend, tooltip, empty state) interpolate exclusively through
 *    `esc()` — server values never reach innerHTML unescaped.
 *  - Numbers shown to users are rendered through `opts.valueFormat`
 *    (default `formatNumber`) and `toPersianNumber`.
 *
 * The math helpers on `charts.math` are pure (no DOM) and unit-tested by
 * `tests/charts-math-test.js` in node; the module.exports guard at the end of
 * this IIFE exposes them when `module` exists.
 */
(function (window) {
    'use strict';

    var SVG_NS = 'http://www.w3.org/2000/svg';
    var CHART_W = 640;           /* viewBox width; CSS scales it responsively */
    var EMPTY_MSG = 'داده‌ای ارائه نشده';

    /* ---------------- lazy shared-runtime access ----------------
     * admin.js assigns window.XCRMAdmin inside jQuery.ready, AFTER footer
     * scripts execute, so nothing may be captured at load time — every helper
     * below reads the namespace when it is actually called. */
    function runtime() {
        return window.XCRMAdmin || {};
    }

    function esc(value) {
        var fn = runtime().esc;
        if (typeof fn === 'function') return fn(value);
        if (value === null || value === undefined) return '';
        return String(value)
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;')
            .replace(/'/g, '&#039;');
    }

    function fallbackFormatNumber(num) {
        num = Number(num) || 0;
        return num.toString().replace(/\B(?=(\d{3})+(?!\d))/g, ',');
    }

    function valueFormatter(opts) {
        if (opts && typeof opts.valueFormat === 'function') return opts.valueFormat;
        var fn = runtime().formatNumber;
        return typeof fn === 'function' ? fn : fallbackFormatNumber;
    }

    /* Persian digits for every number shown to the user. */
    function faNum(str) {
        var fn = runtime().toPersianNumber;
        return typeof fn === 'function' ? fn(String(str)) : String(str);
    }

    function fmtValue(v, opts) {
        return faNum(valueFormatter(opts)(v));
    }

    /* Persian percent: values ≤ 1 are fractions (0.42 → ۴۲٪), larger values
     * are already percentages (85 → ۸۵٪). */
    function pct(v) {
        v = Number(v);
        if (!isFinite(v)) v = 0;
        if (Math.abs(v) <= 1) v = v * 100;
        return faNum(Math.round(v)) + '٪';
    }

    function isRtl(opts) {
        if (opts && opts.rtl !== undefined && opts.rtl !== null) return !!opts.rtl;
        var doc = window.document;
        var dir = doc && doc.documentElement ? doc.documentElement.dir : '';
        return dir === 'rtl';
    }

    /* Path/attribute-safe number: 4-dp rounding, -0 normalized. */
    function num(v) {
        var r = Math.round(v * 10000) / 10000;
        if (r === 0) r = 0;
        return String(r);
    }

    function numOr0(v) {
        v = Number(v);
        return isFinite(v) ? v : 0;
    }

    /* ---------------- pure math (unit-tested in node) ---------------- */
    var math = {
        /**
         * Linear scale: domain [d0,d1] → range [r0,r1]. A degenerate domain
         * (d0 === d1) returns the constant range_min — never divides by zero.
         */
        scale: function (d0, d1, r0, r1) {
            d0 = Number(d0); d1 = Number(d1); r0 = Number(r0); r1 = Number(r1);
            if (d0 === d1) {
                return function () { return r0; };
            }
            var span = d1 - d0;
            return function (v) {
                return r0 + ((Number(v) - d0) / span) * (r1 - r0);
            };
        },

        /**
         * SVG path for a polyline: "M x,y L x,y …". y-down coordinates — the
         * yScale handed in performs y' = height − y. Non-finite coordinates
         * are skipped and never written into the `d` attribute.
         */
        linePath: function (points, xScale, yScale) {
            if (!Array.isArray(points) || !points.length) return '';
            if (typeof xScale !== 'function' || typeof yScale !== 'function') return '';
            var d = '';
            var pen = false;
            for (var i = 0; i < points.length; i++) {
                var p = points[i];
                if (!p) continue;
                var x = xScale(p.x);
                var y = yScale(p.y);
                if (typeof x !== 'number' || typeof y !== 'number') continue;
                if (!isFinite(x) || !isFinite(y)) continue;
                d += (pen ? ' L' : 'M') + num(x) + ',' + num(y);
                pen = true;
            }
            return d;
        },

        /**
         * Axis ticks: even division into `count` points (count−1 intervals),
         * min and max always included. Integer-bounded domains with step ≥ 1
         * snap down to whole numbers so labels stay integral.
         */
        axisTicks: function (min, max, count) {
            min = Number(min); max = Number(max);
            if (!isFinite(min) || !isFinite(max)) return [];
            if (min > max) {
                var swap = min; min = max; max = swap;
            }
            count = Number(count);
            if (!isFinite(count) || count < 2) return [min];
            if (min === max) return [min];
            var intervals = Math.floor(count) - 1;
            var step = (max - min) / intervals;
            var snap = step >= 1 && min % 1 === 0 && max % 1 === 0;
            var out = [];
            for (var i = 0; i <= intervals; i++) {
                var v = min + i * step;
                v = Math.round(v * 1e10) / 1e10;   /* float noise */
                if (snap) v = Math.floor(v);
                if (i > 0 && v <= out[out.length - 1]) continue;   /* dedupe */
                out.push(v);
            }
            var last = out[out.length - 1];
            if (last !== max && max > last) out.push(max);
            return out;
        },

        /**
         * RTL point flip: a left-edge coordinate x inside a `width`-wide
         * container mirrors to width − x (ltr returns x unchanged).
         */
        rtlFlip: function (x, width, rtl) {
            return rtl ? width - x : x;
        },

        /**
         * Center x of grid column j for a plot spanning [plotX, plotX+plotIw].
         * RTL uses the SAME (j+1) flip as the cell rect's left edge, so a
         * column header can never drift off its cell (regression-tested by
         * tests/charts-math-test.js → test_cellCenter).
         */
        cellCenter: function (j, cellW, plotX, plotIw, rtl) {
            return rtl
                ? plotX + math.rtlFlip((j + 1) * cellW, plotIw, true) + cellW / 2
                : plotX + j * cellW + cellW / 2;
        },

        /**
         * Funnel step widths scaled against the largest step: the top step
         * gets the full container width and later (smaller) steps keep their
         * relative share; positive counts never collapse below 1px.
         */
        funnelWidths: function (counts, containerWidth) {
            if (!Array.isArray(counts) || !counts.length) return [];
            containerWidth = Number(containerWidth);
            if (!isFinite(containerWidth) || containerWidth < 0) containerWidth = 0;
            var clean = [];
            var max = 0;
            for (var i = 0; i < counts.length; i++) {
                var c = Number(counts[i]);
                if (!isFinite(c) || c < 0) c = 0;
                clean.push(c);
                if (c > max) max = c;
            }
            if (max <= 0 || containerWidth <= 0) {
                return clean.map(function () { return 0; });
            }
            return clean.map(function (c) {
                if (c <= 0) return 0;
                var w = (c / max) * containerWidth;
                if (w < 1) w = 1;
                return w;
            });
        },

        /**
         * 0→1 heat ramp as a light→dark blue hex color. t is clamped to
         * [0,1]; null/undefined/NaN floor to 0.
         */
        heatmapColor: function (t) {
            t = Number(t);
            if (!isFinite(t)) t = 0;
            if (t < 0) t = 0;
            else if (t > 1) t = 1;
            var from = [232, 241, 255];   /* #E8F1FF */
            var to = [29, 78, 216];       /* #1D4ED8 */
            var hex = '#';
            for (var i = 0; i < 3; i++) {
                var ch = Math.round(from[i] + (to[i] - from[i]) * t);
                hex += (ch < 16 ? '0' : '') + ch.toString(16);
            }
            return hex;
        }
    };

    /* ---------------- DOM / SVG helpers (render time only) ---------------- */
    function clearEl($el) {
        if (!$el) return;
        if (typeof $el.empty === 'function') { $el.empty(); return; }   /* jQuery */
        while ($el.firstChild) $el.removeChild($el.firstChild);
    }

    function appendNode($el, node) {
        if (!$el || !node) return;
        if (typeof $el.append === 'function') { $el.append(node); return; }
        $el.appendChild(node);
    }

    function setHtml($el, html) {
        if (!$el) return;
        if (typeof $el.html === 'function') { $el.html(html); return; }
        $el.innerHTML = html;
    }

    function appendHtml($el, html) {
        if (!$el) return;
        if (typeof $el.append === 'function') { $el.append(html); return; }
        var tmp = window.document.createElement('div');
        tmp.innerHTML = html;
        while (tmp.firstChild) $el.appendChild(tmp.firstChild);
    }

    function svg(tag, attrs) {
        var node = window.document.createElementNS(SVG_NS, tag);
        if (attrs) {
            for (var k in attrs) {
                if (Object.prototype.hasOwnProperty.call(attrs, k)) {
                    node.setAttribute(k, attrs[k]);
                }
            }
        }
        return node;
    }

    /* SVG text goes through textContent — the DOM's built-in esc(). */
    function svgText(parent, x, y, str, attrs) {
        if (!isFinite(x) || !isFinite(y)) return null;
        var t = svg('text', attrs || {});
        t.setAttribute('x', num(x));
        t.setAttribute('y', num(y));
        t.textContent = str === null || str === undefined ? '' : String(str);
        parent.appendChild(t);
        return t;
    }

    function renderEmpty($el, opts) {
        var msg = (opts && opts.emptyMessage) || EMPTY_MSG;
        setHtml($el, '<div class="xcrm-chart-empty">' + esc(msg) + '</div>');
        return $el;
    }

    function seriesColor(i) {
        return 'var(--xcrm-chart-' + ((i % 5) + 1) + ')';
    }

    /* ---------------- shared tooltip (single .xcrm-chart-tip div) -------- */
    var tipNode = null;

    function chartTip() {
        if (tipNode) return tipNode;
        var doc = window.document;
        if (!doc || !doc.body) return null;
        tipNode = doc.createElement('div');
        tipNode.className = 'xcrm-chart-tip';
        tipNode.style.display = 'none';
        doc.body.appendChild(tipNode);
        return tipNode;
    }

    function showTip(evt, html) {
        var t = chartTip();
        if (!t) return;
        t.innerHTML = html;   /* built exclusively through tipLine()/esc() */
        t.style.display = 'block';
        var x = evt && typeof evt.clientX === 'number' ? evt.clientX : 0;
        var y = evt && typeof evt.clientY === 'number' ? evt.clientY : 0;
        var left = x + 14;
        var top = y + 14;
        /* Clamp inside the viewport: CSS caps the box's size (max-width/
         * max-height), this caps its POSITION — near the right/bottom edge
         * the tip flips back over the cursor instead of overflowing. */
        var vw = window.innerWidth || document.documentElement.clientWidth || 0;
        var vh = window.innerHeight || document.documentElement.clientHeight || 0;
        if (left + t.offsetWidth > vw) left = Math.max(0, x - 14 - t.offsetWidth);
        if (top + t.offsetHeight > vh) top = Math.max(0, y - 14 - t.offsetHeight);
        t.style.left = left + 'px';
        t.style.top = top + 'px';
    }

    function hideTip() {
        if (tipNode) tipNode.style.display = 'none';
    }

    function tipLine(label, value) {
        return '<div class="xcrm-chart-tip-row">' +
            '<span class="xcrm-chart-tip-label">' + esc(label) + '</span>' +
            '<span class="xcrm-chart-tip-value">' + esc(value) + '</span>' +
            '</div>';
    }

    function bindTip(node, htmlFn) {
        if (!node || !node.addEventListener) return;
        node.addEventListener('pointermove', function (e) { showTip(e, htmlFn()); });
        node.addEventListener('pointerleave', hideTip);
    }

    function bindClick(node, opts, point) {
        if (!opts || typeof opts.onPointClick !== 'function') return;
        if (!node || !node.addEventListener) return;
        node.style.cursor = 'pointer';
        node.addEventListener('click', function () { opts.onPointClick(point); });
    }

    /* ---------------- shared data/geometry helpers ---------------- */
    /* Non-numeric x (ISO dates etc.) scales by index. */
    function xValue(x, i) {
        if (typeof x === 'number' && isFinite(x)) return x;
        if (typeof x === 'string' && x.trim() !== '' && isFinite(Number(x))) return Number(x);
        return i;
    }

    /* Normalize [{label, points:[{x,y,label?}]}] — keeps raw point for clicks. */
    function cartesianSeries(data) {
        if (!Array.isArray(data)) return [];
        var out = [];
        data.forEach(function (s) {
            if (!s || !Array.isArray(s.points) || !s.points.length) return;
            var pts = [];
            s.points.forEach(function (p, i) {
                if (!p) return;
                var xv = xValue(p.x, i);
                var text = null;
                if (p.label !== undefined && p.label !== null && String(p.label) !== '') {
                    text = String(p.label);
                } else if (typeof p.x === 'string' && p.x.trim() !== '' && !isFinite(Number(p.x))) {
                    text = p.x;                       /* raw ISO date */
                } else {
                    text = faNum(String(xv));
                }
                pts.push({ x: xv, y: Number(p.y), text: text, src: p });
            });
            if (pts.length) {
                out.push({
                    label: s.label === null || s.label === undefined ? '' : String(s.label),
                    points: pts
                });
            }
        });
        return out;
    }

    /* y domain; includeZero pins the baseline to 0 (bars/areas). */
    function yDomain(series, includeZero) {
        var min = Infinity;
        var max = -Infinity;
        series.forEach(function (s) {
            s.points.forEach(function (p) {
                if (!isFinite(p.y)) return;
                if (p.y < min) min = p.y;
                if (p.y > max) max = p.y;
            });
        });
        if (min === Infinity) return [0, 1];
        if (includeZero) {
            if (min > 0) min = 0;
            if (max < 0) max = 0;
        }
        if (min === max) {
            if (includeZero) max = min + 1;
            else { min -= 1; max += 1; }
        }
        return [min, max];
    }

    function centerScale(cx) {
        return function () { return cx; };
    }

    /* ≤ maxLabels evenly spaced indexes, always including the last. */
    function labelIndices(n, maxLabels) {
        var idxs = [];
        if (n <= 0) return idxs;
        if (n <= maxLabels) {
            for (var i = 0; i < n; i++) idxs.push(i);
            return idxs;
        }
        var step = Math.ceil((n - 1) / (maxLabels - 1));
        for (var j = 0; j < n; j += step) idxs.push(j);
        if (idxs[idxs.length - 1] !== n - 1) idxs.push(n - 1);
        return idxs;
    }

    /* Horizontal gridlines + y tick labels (rtl moves labels to the right). */
    function drawYAxis(svgEl, plot, ticks, yScale, fmt, rtl) {
        ticks.forEach(function (t) {
            var y = yScale(t);
            if (!isFinite(y)) return;
            var line = svg('line', {
                x1: num(plot.x), x2: num(plot.x + plot.iw),
                y1: num(y), y2: num(y)
            });
            line.style.stroke = 'var(--xcrm-border)';
            line.style.strokeWidth = '1';
            svgEl.appendChild(line);
            var label = svgText(
                svgEl,
                rtl ? plot.x + plot.iw + 6 : plot.x - 6,
                y + 3,
                fmt(t),
                { 'text-anchor': rtl ? 'start' : 'end', 'font-size': '10' }
            );
            if (label) label.style.fill = 'var(--xcrm-text-muted)';
        });
    }

    /* Vertical gridlines + value labels along the bottom (hbar). */
    function drawValueAxis(svgEl, plot, ticks, xScale, fmt) {
        ticks.forEach(function (t) {
            var x = xScale(t);
            if (!isFinite(x)) return;
            var line = svg('line', {
                x1: num(x), x2: num(x),
                y1: num(plot.y), y2: num(plot.y + plot.ih)
            });
            line.style.stroke = 'var(--xcrm-border)';
            line.style.strokeWidth = '1';
            svgEl.appendChild(line);
            var label = svgText(svgEl, x, plot.y + plot.ih + 16, fmt(t), {
                'text-anchor': 'middle', 'font-size': '10'
            });
            if (label) label.style.fill = 'var(--xcrm-text-muted)';
        });
    }

    function legendHtml(items) {
        var html = '<div class="xcrm-chart-legend">';
        items.forEach(function (it) {
            html += '<span class="xcrm-chart-legend-item">' +
                '<span class="xcrm-chart-legend-swatch" style="background:' + it.color + '"></span>' +
                esc(it.label) + '</span>';
        });
        return html + '</div>';
    }

    /* Close a line path down to the zero/edge baseline for area fills. */
    function closeArea(d, points, xScale, yScale, y0) {
        var fx = null;
        var lx = null;
        for (var i = 0; i < points.length; i++) {
            var x = xScale(points[i].x);
            var y = yScale(points[i].y);
            if (!isFinite(x) || !isFinite(y)) continue;
            if (fx === null) fx = x;
            lx = x;
        }
        if (fx === null || !isFinite(y0)) return d;
        return d + ' L' + num(lx) + ',' + num(y0) + ' L' + num(fx) + ',' + num(y0) + ' Z';
    }

    /* Donut arc between two angles (radians), 12 o'clock = −π/2. */
    function arcPath(cx, cy, r0, r1, a0, a1, sweep) {
        var large = a1 - a0 > Math.PI ? 1 : 0;
        return 'M' + num(cx + r1 * Math.cos(a0)) + ',' + num(cy + r1 * Math.sin(a0)) +
            ' A' + num(r1) + ',' + num(r1) + ' 0 ' + large + ' ' + sweep + ' ' +
            num(cx + r1 * Math.cos(a1)) + ',' + num(cy + r1 * Math.sin(a1)) +
            ' L' + num(cx + r0 * Math.cos(a1)) + ',' + num(cy + r0 * Math.sin(a1)) +
            ' A' + num(r0) + ',' + num(r0) + ' 0 ' + large + ' ' + (sweep ? 0 : 1) + ' ' +
            num(cx + r0 * Math.cos(a0)) + ',' + num(cy + r0 * Math.sin(a0)) + ' Z';
    }

    /* Full ring (single 100% slice), fill-rule evenodd. */
    function ringPath(cx, cy, r0, r1) {
        return 'M' + num(cx - r1) + ',' + num(cy) +
            ' a' + num(r1) + ',' + num(r1) + ' 0 1,0 ' + num(r1 * 2) + ',0' +
            ' a' + num(r1) + ',' + num(r1) + ' 0 1,0 ' + num(-r1 * 2) + ',0 Z' +
            ' M' + num(cx - r0) + ',' + num(cy) +
            ' a' + num(r0) + ',' + num(r0) + ' 0 1,1 ' + num(r0 * 2) + ',0' +
            ' a' + num(r0) + ',' + num(r0) + ' 0 1,1 ' + num(-r0 * 2) + ',0 Z';
    }

    function newSvg(width, height, cls) {
        var s = svg('svg', {
            viewBox: '0 0 ' + width + ' ' + height,
            preserveAspectRatio: 'xMidYMid meet',
            'class': 'xcrm-chart ' + cls
        });
        s.style.width = '100%';
        s.style.height = 'auto';
        s.style.display = 'block';
        return s;
    }

    /* ---- line / area: [{label, points:[{x, y, label?}]}] ---- */
    function line($el, data, opts, fillArea) {
        if (!$el) return $el;
        opts = opts || {};
        var series = cartesianSeries(data);
        if (!series.length) return renderEmpty($el, opts);

        var rtl = isRtl(opts);
        var height = Number(opts.height) > 0 ? Number(opts.height) : 260;
        var pad = { left: rtl ? 12 : 46, right: rtl ? 52 : 12, top: 12, bottom: 30 };
        var plot = {
            x: pad.left, y: pad.top,
            iw: CHART_W - pad.left - pad.right,
            ih: height - pad.top - pad.bottom
        };

        var xs = [];
        var ys = [];
        series.forEach(function (s) {
            s.points.forEach(function (p) { xs.push(p.x); ys.push(p.y); });
        });
        var xMin = Math.min.apply(null, xs);
        var xMax = Math.max.apply(null, xs);
        var yD = yDomain(series, !!fillArea);   /* areas pin the baseline to 0 */

        var xScale = xMin === xMax
            ? centerScale(plot.x + plot.iw / 2)
            : math.scale(xMin, xMax, rtl ? plot.x + plot.iw : plot.x, rtl ? plot.x : plot.x + plot.iw);
        var yScale = math.scale(yD[0], yD[1], plot.y + plot.ih, plot.y);   /* y-down */

        clearEl($el);
        if (series.length > 1) {
            appendHtml($el, legendHtml(series.map(function (s, i) {
                return { label: s.label, color: seriesColor(i) };
            })));
        }

        var svgEl = newSvg(CHART_W, height, 'xcrm-chart-line');
        drawYAxis(svgEl, plot, math.axisTicks(yD[0], yD[1], 5), yScale,
            function (t) { return fmtValue(t, opts); }, rtl);

        /* x tick labels: ≤5 representative points of the first series */
        var first = series[0];
        labelIndices(first.points.length, 5).forEach(function (i) {
            var p = first.points[i];
            var x = xScale(p.x);
            if (!isFinite(x)) return;
            var nearStart = x <= plot.x + 16;
            var nearEnd = x >= plot.x + plot.iw - 16;
            var anchor = nearStart ? (rtl ? 'end' : 'start')
                : nearEnd ? (rtl ? 'start' : 'end') : 'middle';
            var t = svgText(svgEl, x, plot.y + plot.ih + 18, p.text, {
                'text-anchor': anchor, 'font-size': '10'
            });
            if (t) t.style.fill = 'var(--xcrm-text-muted)';
        });

        var y0 = yScale(Math.min(Math.max(0, yD[0]), yD[1]));

        series.forEach(function (s, i) {
            var color = seriesColor(i);
            var d = math.linePath(s.points, xScale, yScale);
            if (!d) return;

            if (fillArea) {
                var area = svg('path', {
                    d: closeArea(d, s.points, xScale, yScale, y0),
                    'class': 'xcrm-chart-area'
                });
                area.style.fill = color;
                area.style.fillOpacity = '0.15';
                area.style.stroke = 'none';
                svgEl.appendChild(area);
            }

            var path = svg('path', { d: d, fill: 'none', 'class': 'xcrm-chart-line-path' });
            path.style.stroke = color;
            path.style.strokeWidth = '2';
            path.style.strokeLinejoin = 'round';
            path.style.strokeLinecap = 'round';
            svgEl.appendChild(path);

            s.points.forEach(function (p) {
                var cx = xScale(p.x);
                var cy = yScale(p.y);
                if (!isFinite(cx) || !isFinite(cy)) return;
                var dot = svg('circle', { cx: num(cx), cy: num(cy), r: '3' });
                dot.style.fill = color;
                svgEl.appendChild(dot);
                bindTip(dot, function () {
                    return tipLine(s.label ? s.label + ' · ' + p.text : p.text,
                        fmtValue(p.y, opts));
                });
                bindClick(dot, opts, p.src);
            });
        });

        appendNode($el, svgEl);
        return $el;
    }

    function area($el, data, opts) {
        return line($el, data, opts, true);
    }

    /* ---- bar: [{label, values:[n,…]}] — item = category (label on the
     * x-axis), values = one per series; mode 'grouped'|'stacked' ---- */
    function bar($el, data, opts) {
        if (!$el) return $el;
        opts = opts || {};
        if (!Array.isArray(data) || !data.length) return renderEmpty($el, opts);

        var cats = [];
        data.forEach(function (s, i) {
            if (!s || !Array.isArray(s.values) || !s.values.length) return;
            cats.push({
                label: s.label === null || s.label === undefined ? '' : String(s.label),
                values: s.values.map(numOr0),
                index: i
            });
        });
        if (!cats.length) return renderEmpty($el, opts);

        var mode = opts.mode === 'stacked' ? 'stacked' : 'grouped';
        var nSeries = 1;
        cats.forEach(function (c) {
            if (c.values.length > nSeries) nSeries = c.values.length;
        });

        var yMin = 0;
        var yMax = 0;
        if (mode === 'stacked') {
            cats.forEach(function (c) {
                var pos = 0;
                var neg = 0;
                c.values.forEach(function (v) {
                    if (v >= 0) pos += v; else neg += v;
                });
                if (pos > yMax) yMax = pos;
                if (neg < yMin) yMin = neg;
            });
        } else {
            cats.forEach(function (c) {
                c.values.forEach(function (v) {
                    if (v > yMax) yMax = v;
                    if (v < yMin) yMin = v;
                });
            });
        }
        if (yMin === yMax) yMax = yMin + 1;

        var rtl = isRtl(opts);
        var height = Number(opts.height) > 0 ? Number(opts.height) : 260;
        var pad = { left: rtl ? 12 : 46, right: rtl ? 52 : 12, top: 12, bottom: 30 };
        var plot = {
            x: pad.left, y: pad.top,
            iw: CHART_W - pad.left - pad.right,
            ih: height - pad.top - pad.bottom
        };
        var yScale = math.scale(yMin, yMax, plot.y + plot.ih, plot.y);   /* y-down */
        var bandW = plot.iw / cats.length;

        clearEl($el);
        var svgEl = newSvg(CHART_W, height, 'xcrm-chart-bar');
        drawYAxis(svgEl, plot, math.axisTicks(yMin, yMax, 5), yScale,
            function (t) { return fmtValue(t, opts); }, rtl);

        var zeroY = yScale(Math.min(Math.max(0, yMin), yMax));
        var groupW = bandW * 0.82;
        var colW = groupW / nSeries;

        cats.forEach(function (c, i) {
            var bandStart = rtl
                ? plot.x + plot.iw - (i + 1) * bandW
                : plot.x + i * bandW;
            var center = bandStart + bandW / 2;

            /* category label */
            var nearStart = center <= plot.x + 16;
            var nearEnd = center >= plot.x + plot.iw - 16;
            var anchor = nearStart ? (rtl ? 'end' : 'start')
                : nearEnd ? (rtl ? 'start' : 'end') : 'middle';
            var lbl = svgText(svgEl, center, plot.y + plot.ih + 18, c.label, {
                'text-anchor': anchor, 'font-size': '10'
            });
            if (lbl) lbl.style.fill = 'var(--xcrm-text-muted)';

            var posAcc = 0;
            var negAcc = 0;
            c.values.forEach(function (v, j) {
                var y0v;
                var y1v;
                if (mode === 'stacked') {
                    if (v >= 0) {
                        y0v = yScale(posAcc);
                        y1v = yScale(posAcc + v);
                        posAcc += v;
                    } else {
                        y0v = yScale(negAcc + v);
                        y1v = yScale(negAcc);
                        negAcc += v;
                    }
                } else {
                    y0v = zeroY;
                    y1v = yScale(v);
                }
                var rx = bandStart + (bandW - groupW) / 2;
                rx += (rtl ? (nSeries - 1 - j) : j) * colW;
                var ry = Math.min(y0v, y1v);
                var rh = Math.max(0, Math.abs(y1v - y0v));
                if (!isFinite(rx) || !isFinite(ry)) return;
                var rect = svg('rect', {
                    x: num(rx), y: num(ry),
                    width: num(Math.max(0, colW - 1)), height: num(rh),
                    'class': 'xcrm-chart-bar-rect'
                });
                rect.style.fill = seriesColor(j);
                svgEl.appendChild(rect);
                var vLabel = c.label + (nSeries > 1 ? ' · ' + faNum(j + 1) : '');
                bindTip(rect, function () { return tipLine(vLabel, fmtValue(v, opts)); });
                bindClick(rect, opts, { label: c.label, value: v, index: i, series: j });
            });
        });

        appendNode($el, svgEl);
        return $el;
    }

    /* ---- hbar: [{label, value}] ---- */
    function hbar($el, data, opts) {
        if (!$el) return $el;
        opts = opts || {};
        if (!Array.isArray(data) || !data.length) return renderEmpty($el, opts);
        var rows = [];
        data.forEach(function (item, i) {
            if (!item) return;
            rows.push({
                label: item.label === null || item.label === undefined ? '' : String(item.label),
                value: numOr0(item.value),
                index: i
            });
        });
        if (!rows.length) return renderEmpty($el, opts);

        var vMin = 0;
        var vMax = 0;
        rows.forEach(function (r) {
            if (r.value > vMax) vMax = r.value;
            if (r.value < vMin) vMin = r.value;
        });
        if (vMin === vMax) vMax = vMin + 1;

        var rtl = isRtl(opts);
        var rowH = 28;
        var height = Number(opts.height) > 0 ? Number(opts.height) : rows.length * rowH + 48;
        var labelW = 150;
        var pad = { left: rtl ? 12 : labelW, right: rtl ? labelW : 12, top: 10, bottom: 30 };
        var plot = {
            x: pad.left, y: pad.top,
            iw: CHART_W - pad.left - pad.right,
            ih: height - pad.top - pad.bottom
        };
        var xScale = math.scale(vMin, vMax,
            rtl ? plot.x + plot.iw : plot.x,
            rtl ? plot.x : plot.x + plot.iw);
        var zeroX = xScale(Math.min(Math.max(0, vMin), vMax));

        clearEl($el);
        var svgEl = newSvg(CHART_W, height, 'xcrm-chart-hbar');
        drawValueAxis(svgEl, plot, math.axisTicks(vMin, vMax, 4), xScale,
            function (t) { return fmtValue(t, opts); });

        rows.forEach(function (r, i) {
            var cy = plot.y + (i + 0.5) * (plot.ih / rows.length);
            var endX = xScale(r.value);
            if (!isFinite(endX)) return;

            var rect = svg('rect', {
                x: num(Math.min(zeroX, endX)),
                y: num(cy - 9),
                width: num(Math.abs(endX - zeroX)),
                height: '18',
                rx: '3',
                'class': 'xcrm-chart-bar-rect'
            });
            rect.style.fill = seriesColor(0);
            svgEl.appendChild(rect);
            bindTip(rect, function () { return tipLine(r.label, fmtValue(r.value, opts)); });
            bindClick(rect, opts, { label: r.label, value: r.value, index: i });

            /* row label on the "start" side of the chart */
            var rowLbl = svgText(
                svgEl,
                rtl ? plot.x + plot.iw + 8 : plot.x - 8,
                cy + 4,
                r.label,
                { 'text-anchor': rtl ? 'start' : 'end', 'font-size': '11' }
            );
            if (rowLbl) rowLbl.style.fill = 'var(--xcrm-text)';

            /* value at the bar end */
            var positive = r.value >= 0;
            var afterEnd = rtl ? !positive : positive;
            var valX = afterEnd ? endX + 6 : endX - 6;
            var val = svgText(svgEl, valX, cy + 4, fmtValue(r.value, opts), {
                'text-anchor': afterEnd ? 'start' : 'end', 'font-size': '11'
            });
            if (val) val.style.fill = 'var(--xcrm-text-secondary)';
        });

        appendNode($el, svgEl);
        return $el;
    }

    /* ---- donut: [{label, value}] ---- */
    function donut($el, data, opts) {
        if (!$el) return $el;
        opts = opts || {};
        if (!Array.isArray(data) || !data.length) return renderEmpty($el, opts);

        var slices = [];
        var total = 0;
        data.forEach(function (item, i) {
            if (!item) return;
            var v = numOr0(item.value);
            if (v <= 0) return;
            slices.push({
                label: item.label === null || item.label === undefined ? '' : String(item.label),
                value: v,
                index: i
            });
            total += v;
        });
        if (!slices.length || total <= 0) return renderEmpty($el, opts);

        var rtl = isRtl(opts);
        var height = Number(opts.height) > 0 ? Number(opts.height) : 260;
        var cy = height / 2;
        var cx = CHART_W / 2;
        var r1 = Math.min(height, CHART_W) / 2 - 12;
        var r0 = r1 * 0.62;

        clearEl($el);
        appendHtml($el, legendHtml(slices.map(function (s, i) {
            return { label: s.label + ' — ' + fmtValue(s.value, opts), color: seriesColor(i) };
        })));

        var svgEl = newSvg(CHART_W, height, 'xcrm-chart-donut');
        var angle = -Math.PI / 2;                 /* 12 o'clock */
        var sweep = rtl ? 0 : 1;
        var step = (Math.PI * 2) / total;

        slices.forEach(function (s, i) {
            var a0 = angle;
            var a1 = angle + s.value * step;
            angle = a1;
            var color = seriesColor(i);
            var d;
            if (s.value >= total - 1e-9) {
                d = ringPath(cx, cy, r0, r1);
            } else {
                d = arcPath(cx, cy, r0, r1, a0, Math.min(a1, -Math.PI / 2 + Math.PI * 2 - 1e-9), sweep);
            }
            var path = svg('path', { d: d, 'fill-rule': 'evenodd', 'class': 'xcrm-chart-slice' });
            path.style.fill = color;
            svgEl.appendChild(path);
            bindTip(path, function () {
                return tipLine(s.label,
                    fmtValue(s.value, opts) + ' · ' + pct((s.value / total) * 100));
            });
            bindClick(path, opts, { label: s.label, value: s.value, index: s.index });
        });

        var center = svgText(svgEl, cx, cy + 5, fmtValue(total, opts), {
            'text-anchor': 'middle', 'font-size': '16', 'font-weight': '600'
        });
        if (center) center.style.fill = 'var(--xcrm-text)';

        appendNode($el, svgEl);
        return $el;
    }

    /* ---- histogram: [{bin, count}] ---- */
    function histogram($el, data, opts) {
        if (!$el) return $el;
        opts = opts || {};
        if (!Array.isArray(data) || !data.length) return renderEmpty($el, opts);
        var bins = [];
        data.forEach(function (item, i) {
            if (!item) return;
            bins.push({
                label: item.bin === null || item.bin === undefined ? '' : String(item.bin),
                count: numOr0(item.count),
                index: i
            });
        });
        if (!bins.length) return renderEmpty($el, opts);

        var maxV = 0;
        bins.forEach(function (b) { if (b.count > maxV) maxV = b.count; });
        if (maxV <= 0) maxV = 1;

        var rtl = isRtl(opts);
        var height = Number(opts.height) > 0 ? Number(opts.height) : 240;
        var pad = { left: rtl ? 12 : 46, right: rtl ? 52 : 12, top: 12, bottom: 30 };
        var plot = {
            x: pad.left, y: pad.top,
            iw: CHART_W - pad.left - pad.right,
            ih: height - pad.top - pad.bottom
        };
        var yScale = math.scale(0, maxV, plot.y + plot.ih, plot.y);   /* y-down */
        var bandW = plot.iw / bins.length;
        var colW = bandW * 0.92;                  /* 8% gap between bins */

        clearEl($el);
        var svgEl = newSvg(CHART_W, height, 'xcrm-chart-histogram');
        drawYAxis(svgEl, plot, math.axisTicks(0, maxV, 5), yScale,
            function (t) { return fmtValue(t, opts); }, rtl);

        bins.forEach(function (b, i) {
            var bandStart = rtl
                ? plot.x + plot.iw - (i + 1) * bandW
                : plot.x + i * bandW;
            var top = yScale(b.count);
            var rect = svg('rect', {
                x: num(bandStart + (bandW - colW) / 2),
                y: num(isFinite(top) ? top : plot.y + plot.ih),
                width: num(colW),
                height: num(Math.max(0, plot.y + plot.ih - (isFinite(top) ? top : plot.y + plot.ih))),
                'class': 'xcrm-chart-bar-rect'
            });
            rect.style.fill = seriesColor(0);
            svgEl.appendChild(rect);
            bindTip(rect, function () { return tipLine(b.label, fmtValue(b.count, opts)); });
            bindClick(rect, opts, { label: b.label, value: b.count, index: i });
        });

        labelIndices(bins.length, 5).forEach(function (i) {
            var b = bins[i];
            var center = rtl
                ? plot.x + plot.iw - (i + 0.5) * bandW
                : plot.x + (i + 0.5) * bandW;
            var t = svgText(svgEl, center, plot.y + plot.ih + 18, b.label, {
                'text-anchor': 'middle', 'font-size': '10'
            });
            if (t) t.style.fill = 'var(--xcrm-text-muted)';
        });

        appendNode($el, svgEl);
        return $el;
    }

    /* ---- compareCurves: {a:{label,points}, b:{label,points}, delta:[…]} ----
     * delta entries are numbers (index-aligned) or {x,y} objects, rendered as
     * a small bar strip under the curves. */
    function compareCurves($el, data, opts) {
        if (!$el) return $el;
        opts = opts || {};
        if (!data || typeof data !== 'object') return renderEmpty($el, opts);
        var series = cartesianSeries([data.a, data.b].filter(Boolean));
        if (!series.length) return renderEmpty($el, opts);

        var delta = [];
        if (Array.isArray(data.delta)) {
            data.delta.forEach(function (d, i) {
                if (typeof d === 'number') {
                    delta.push({ x: i, y: d });
                } else if (d && typeof d === 'object') {
                    delta.push({ x: xValue(d.x, i), y: Number(d.y) });
                }
            });
        }
        var hasDelta = delta.length > 0;

        var rtl = isRtl(opts);
        var height = Number(opts.height) > 0 ? Number(opts.height) : (hasDelta ? 300 : 260);
        var pad = {
            left: rtl ? 12 : 46, right: rtl ? 52 : 12, top: 12,
            bottom: hasDelta ? 70 : 30
        };
        var plot = {
            x: pad.left, y: pad.top,
            iw: CHART_W - pad.left - pad.right,
            ih: height - pad.top - pad.bottom
        };

        var xs = [];
        series.forEach(function (s) {
            s.points.forEach(function (p) { xs.push(p.x); });
        });
        delta.forEach(function (d) { xs.push(d.x); });
        var xMin = Math.min.apply(null, xs);
        var xMax = Math.max.apply(null, xs);
        var yD = yDomain(series, false);

        var xScale = xMin === xMax
            ? centerScale(plot.x + plot.iw / 2)
            : math.scale(xMin, xMax, rtl ? plot.x + plot.iw : plot.x, rtl ? plot.x : plot.x + plot.iw);
        var yScale = math.scale(yD[0], yD[1], plot.y + plot.ih, plot.y);

        clearEl($el);
        appendHtml($el, legendHtml(series.map(function (s, i) {
            return { label: s.label, color: seriesColor(i) };
        })));

        var svgEl = newSvg(CHART_W, height, 'xcrm-chart-compare');
        drawYAxis(svgEl, plot, math.axisTicks(yD[0], yD[1], 5), yScale,
            function (t) { return fmtValue(t, opts); }, rtl);

        var first = series[0];
        labelIndices(first.points.length, 5).forEach(function (i) {
            var p = first.points[i];
            var x = xScale(p.x);
            if (!isFinite(x)) return;
            var t = svgText(svgEl, x, plot.y + plot.ih + 18, p.text, {
                'text-anchor': 'middle', 'font-size': '10'
            });
            if (t) t.style.fill = 'var(--xcrm-text-muted)';
        });

        series.forEach(function (s, i) {
            var color = seriesColor(i);
            var d = math.linePath(s.points, xScale, yScale);
            if (!d) return;
            var path = svg('path', { d: d, fill: 'none', 'class': 'xcrm-chart-line-path' });
            path.style.stroke = color;
            path.style.strokeWidth = '2';
            path.style.strokeLinejoin = 'round';
            svgEl.appendChild(path);

            s.points.forEach(function (p) {
                var cx = xScale(p.x);
                var cy = yScale(p.y);
                if (!isFinite(cx) || !isFinite(cy)) return;
                var dot = svg('circle', { cx: num(cx), cy: num(cy), r: '3' });
                dot.style.fill = color;
                svgEl.appendChild(dot);
                bindTip(dot, function () {
                    return tipLine(s.label ? s.label + ' · ' + p.text : p.text,
                        fmtValue(p.y, opts));
                });
                bindClick(dot, opts, p.src);
            });
        });

        /* delta strip: bars around its own zero line, below the x labels */
        if (hasDelta) {
            var stripTop = plot.y + plot.ih + 30;
            var stripH = 26;
            var dMin = 0;
            var dMax = 0;
            delta.forEach(function (d) {
                if (!isFinite(d.y)) return;
                if (d.y > dMax) dMax = d.y;
                if (d.y < dMin) dMin = d.y;
            });
            if (dMin === dMax) dMax = dMin + 1;
            var dScale = math.scale(dMin, dMax, stripTop + stripH, stripTop);
            var zeroDY = dScale(Math.min(Math.max(0, dMin), dMax));
            var dBand = plot.iw / delta.length;
            var dW = Math.max(1, dBand * 0.6);

            delta.forEach(function (d, i) {
                if (!isFinite(d.y)) return;
                var dx = xScale(d.x);
                if (!isFinite(dx)) return;
                var dy = dScale(d.y);
                var rect = svg('rect', {
                    x: num(dx - dW / 2),
                    y: num(Math.min(zeroDY, dy)),
                    width: num(dW),
                    height: num(Math.max(1, Math.abs(dy - zeroDY))),
                    rx: '1'
                });
                rect.style.fill = seriesColor(2);
                rect.style.opacity = '0.65';
                svgEl.appendChild(rect);
                bindTip(rect, function () { return tipLine('تفاوت', fmtValue(d.y, opts)); });
            });
        }

        appendNode($el, svgEl);
        return $el;
    }

    /* ---- heatmap: {periods:[string], cohorts:[{cohort_date, cohort_size,
     * periods:[n|null]}]} — cell color 0→1, null = muted "—" ---- */
    function heatmap($el, data, opts) {
        if (!$el) return $el;
        opts = opts || {};
        if (!data || !Array.isArray(data.periods) || !data.periods.length ||
            !Array.isArray(data.cohorts) || !data.cohorts.length) {
            return renderEmpty($el, opts);
        }
        var periods = data.periods.map(function (p) {
            return p === null || p === undefined ? '' : String(p);
        });
        var cohorts = data.cohorts.filter(Boolean);
        if (!cohorts.length) return renderEmpty($el, opts);

        var maxV = 0;
        cohorts.forEach(function (c) {
            if (!Array.isArray(c.periods)) return;
            c.periods.forEach(function (v) {
                if (v === null || v === undefined || !isFinite(Number(v))) return;
                var n = Number(v);
                if (n > maxV) maxV = n;
            });
        });
        if (maxV <= 0) maxV = 1;

        var rtl = isRtl(opts);
        var rowH = 30;
        var padT = 34;
        var padB = 14;
        var labelW = 120;
        var pad = { left: rtl ? 12 : labelW, right: rtl ? labelW : 12, top: padT, bottom: padB };
        var height = Number(opts.height) > 0
            ? Number(opts.height)
            : cohorts.length * rowH + padT + padB;
        var plot = {
            x: pad.left, y: pad.top,
            iw: CHART_W - pad.left - pad.right,
            ih: cohorts.length * rowH
        };
        var cellW = plot.iw / periods.length;   /* exact — enables rtlFlip */

        clearEl($el);
        var svgEl = newSvg(CHART_W, height, 'xcrm-chart-heatmap');

        /* column labels — center via the shared math.cellCenter helper */
        periods.forEach(function (label, j) {
            var cx = math.cellCenter(j, cellW, plot.x, plot.iw, rtl);
            var t = svgText(svgEl, cx, plot.y - 10, label, {
                'text-anchor': 'middle', 'font-size': '10'
            });
            if (t) t.style.fill = 'var(--xcrm-text-secondary)';
        });

        cohorts.forEach(function (c, i) {
            var rowY = plot.y + i * rowH;
            var date = c.cohort_date === null || c.cohort_date === undefined
                ? '' : String(c.cohort_date);
            var rowLbl = svgText(
                svgEl,
                rtl ? plot.x + plot.iw + 8 : plot.x - 8,
                rowY + rowH / 2 + 4,
                date,
                { 'text-anchor': rtl ? 'start' : 'end', 'font-size': '11' }
            );
            if (rowLbl) rowLbl.style.fill = 'var(--xcrm-text)';

            var cells = Array.isArray(c.periods) ? c.periods : [];
            periods.forEach(function (period, j) {
                var v = cells[j];
                var hasValue = v !== null && v !== undefined && isFinite(Number(v));
                var n = hasValue ? Number(v) : null;
                var x = math.cellCenter(j, cellW, plot.x, plot.iw, rtl) - cellW / 2;
                var rect = svg('rect', {
                    x: num(x), y: num(rowY),
                    width: num(cellW), height: num(rowH - 2),
                    rx: '2', 'class': 'xcrm-chart-cell'
                });
                if (hasValue) {
                    var t01 = n / maxV;
                    rect.style.fill = math.heatmapColor(t01);
                    if (cellW >= 34) {
                        var txt = svgText(svgEl, x + cellW / 2, rowY + rowH / 2 + 2,
                            fmtValue(n, opts), {
                                'text-anchor': 'middle', 'font-size': '10'
                            });
                        if (txt) txt.style.fill = t01 > 0.55 ? '#FFFFFF' : '#0F172A';
                    }
                    bindTip(rect, function () {
                        return tipLine(date + ' · ' + period, fmtValue(n, opts)) +
                            tipLine('اندازه که', fmtValue(c.cohort_size, opts));
                    });
                    bindClick(rect, opts, {
                        cohort_date: date, cohort_size: c.cohort_size,
                        period: period, value: n, row: i, col: j
                    });
                } else {
                    rect.style.fill = 'var(--xcrm-surface-hover)';
                    if (cellW >= 34) {
                        var dash = svgText(svgEl, x + cellW / 2, rowY + rowH / 2 + 2, '—', {
                            'text-anchor': 'middle', 'font-size': '10'
                        });
                        if (dash) dash.style.fill = 'var(--xcrm-text-muted)';
                    }
                    bindTip(rect, function () {
                        return tipLine(date + ' · ' + period, '—');
                    });
                }
                svgEl.appendChild(rect);
            });
        });

        appendNode($el, svgEl);
        return $el;
    }

    /* ---- funnel: [{step:{label}, count, rate, dropoff_rate,
     * cumulative_rate}] ---- */
    function funnel($el, data, opts) {
        if (!$el) return $el;
        opts = opts || {};
        if (!Array.isArray(data) || !data.length) return renderEmpty($el, opts);

        var steps = [];
        var total = 0;
        data.forEach(function (item, i) {
            if (!item) return;
            var st = item.step || {};
            var label = st.label !== undefined && st.label !== null
                ? String(st.label)
                : (item.label !== undefined && item.label !== null ? String(item.label) : '');
            var count = numOr0(item.count);
            if (count > 0) total += count;
            steps.push({
                label: label,
                count: count,
                rate: item.rate,
                dropoff_rate: item.dropoff_rate,
                cumulative_rate: item.cumulative_rate,
                index: i,
                src: item
            });
        });
        if (!steps.length || total <= 0) return renderEmpty($el, opts);

        var rtl = isRtl(opts);
        var rowH = 44;
        var labelW = 150;
        var statsW = 120;
        var height = Number(opts.height) > 0
            ? Number(opts.height)
            : steps.length * rowH + 20;
        var pad = {
            left: rtl ? statsW : labelW,
            right: rtl ? labelW : statsW,
            top: 10, bottom: 10
        };
        var plot = {
            x: pad.left, y: pad.top,
            iw: CHART_W - pad.left - pad.right,
            ih: steps.length * rowH
        };
        var widths = math.funnelWidths(steps.map(function (s) { return s.count; }), plot.iw);

        clearEl($el);
        var svgEl = newSvg(CHART_W, height, 'xcrm-chart-funnel');

        steps.forEach(function (s, i) {
            var w = widths[i] || 0;
            var rowY = plot.y + i * rowH;
            var rect = svg('rect', {
                x: num(plot.x + (plot.iw - w) / 2),
                y: num(rowY + 6),
                width: num(w),
                height: num(rowH - 16),
                rx: '4',
                'class': 'xcrm-chart-funnel-bar'
            });
            rect.style.fill = seriesColor(i);
            rect.style.fillOpacity = '0.9';
            svgEl.appendChild(rect);
            bindTip(rect, function () {
                return tipLine(s.label, fmtValue(s.count, opts)) +
                    tipLine('نرخ گام', pct(s.rate)) +
                    tipLine('ریزش', pct(s.dropoff_rate)) +
                    tipLine('تجمعی', pct(s.cumulative_rate));
            });
            bindClick(rect, opts, s.src);

            /* step label on the start side */
            var lbl = svgText(
                svgEl,
                rtl ? plot.x + plot.iw + 8 : plot.x - 8,
                rowY + rowH / 2 - 1,
                s.label,
                { 'text-anchor': rtl ? 'start' : 'end', 'font-size': '11' }
            );
            if (lbl) lbl.style.fill = 'var(--xcrm-text)';

            /* stats on the far side: count + drop-off */
            var statX = rtl ? plot.x - 8 : plot.x + plot.iw + 8;
            var statAnchor = rtl ? 'end' : 'start';
            var cnt = svgText(svgEl, statX, rowY + rowH / 2 - 2,
                fmtValue(s.count, opts), {
                    'text-anchor': statAnchor, 'font-size': '12', 'font-weight': '600'
                });
            if (cnt) cnt.style.fill = 'var(--xcrm-text)';
            if (i > 0) {
                var drop = svgText(svgEl, statX, rowY + rowH / 2 + 13,
                    'ریزش ' + pct(s.dropoff_rate), {
                        'text-anchor': statAnchor, 'font-size': '9'
                    });
                if (drop) drop.style.fill = 'var(--xcrm-text-muted)';
            }
        });

        appendNode($el, svgEl);
        return $el;
    }

    /* ---- rfmMatrix: {rows:[{r,label?}], cells:[{r,f,m,count,value}]}
     * rows = R levels top→bottom (default: distinct r in cells, desc);
     * columns = distinct f values ascending; cells sharing (r,f) are summed;
     * `m` is informational (pages pre-aggregate before calling). ---- */
    function rfmMatrix($el, data, opts) {
        if (!$el) return $el;
        opts = opts || {};
        if (!data || !Array.isArray(data.cells) || !data.cells.length) {
            return renderEmpty($el, opts);
        }
        var cells = data.cells.filter(function (c) {
            return c && c.r !== undefined && c.f !== undefined;
        });
        if (!cells.length) return renderEmpty($el, opts);

        /* aggregate value/count per (r,f) */
        var agg = {};
        var colKeys = [];
        cells.forEach(function (c) {
            var key = String(c.r) + '|' + String(c.f);
            if (!agg[key]) {
                agg[key] = { value: 0, count: 0, m: c.m, sample: c };
                if (colKeys.indexOf(String(c.f)) === -1) colKeys.push(String(c.f));
            }
            agg[key].value += numOr0(c.value);
            agg[key].count += numOr0(c.count);
        });
        colKeys.sort(function (a, b) { return Number(a) - Number(b); });

        var rowDefs = [];
        if (Array.isArray(data.rows) && data.rows.length) {
            data.rows.forEach(function (r, i) {
                var key = (r && r.r !== undefined && r.r !== null) ? r.r
                    : (typeof r === 'number' || typeof r === 'string' ? r : i);
                rowDefs.push({
                    key: String(key),
                    label: r && r.label !== undefined && r.label !== null
                        ? String(r.label) : faNum(String(key))
                });
            });
        } else {
            var seen = {};
            cells.forEach(function (c) {
                var k = String(c.r);
                if (!seen[k]) {
                    seen[k] = true;
                    rowDefs.push({ key: k, label: faNum(k) });
                }
            });
            rowDefs.sort(function (a, b) { return Number(b.key) - Number(a.key); });
        }
        if (!rowDefs.length || !colKeys.length) return renderEmpty($el, opts);

        var maxV = 0;
        Object.keys(agg).forEach(function (k) {
            if (agg[k].value > maxV) maxV = agg[k].value;
        });
        if (maxV <= 0) maxV = 1;

        var rtl = isRtl(opts);
        var padT = 36;
        var padB = 12;
        var labelW = 74;
        var pad = { left: rtl ? 12 : labelW, right: rtl ? labelW : 12, top: padT, bottom: padB };
        var cellH = 34;
        var height = Number(opts.height) > 0
            ? Number(opts.height)
            : rowDefs.length * cellH + padT + padB;
        var plot = {
            x: pad.left, y: pad.top,
            iw: CHART_W - pad.left - pad.right,
            ih: rowDefs.length * cellH
        };
        var cellW = plot.iw / colKeys.length;

        clearEl($el);
        var svgEl = newSvg(CHART_W, height, 'xcrm-chart-rfm');

        /* column headers — center via the shared math.cellCenter helper */
        colKeys.forEach(function (f, j) {
            var cx = math.cellCenter(j, cellW, plot.x, plot.iw, rtl);
            var t = svgText(svgEl, cx, plot.y - 10, 'F' + faNum(f), {
                'text-anchor': 'middle', 'font-size': '10'
            });
            if (t) t.style.fill = 'var(--xcrm-text-secondary)';
        });

        rowDefs.forEach(function (r, i) {
            var rowY = plot.y + i * cellH;
            var rowLbl = svgText(
                svgEl,
                rtl ? plot.x + plot.iw + 8 : plot.x - 8,
                rowY + cellH / 2 + 4,
                'R' + r.label,
                { 'text-anchor': rtl ? 'start' : 'end', 'font-size': '11' }
            );
            if (rowLbl) rowLbl.style.fill = 'var(--xcrm-text)';

            colKeys.forEach(function (f, j) {
                var x = math.cellCenter(j, cellW, plot.x, plot.iw, rtl) - cellW / 2;
                var cell = agg[r.key + '|' + f];
                var rect = svg('rect', {
                    x: num(x), y: num(rowY),
                    width: num(cellW), height: num(cellH - 2),
                    rx: '2', 'class': 'xcrm-chart-cell'
                });
                if (cell && (cell.value > 0 || cell.count > 0)) {
                    var t01 = cell.value / maxV;
                    rect.style.fill = math.heatmapColor(t01);
                    if (cellW >= 34) {
                        var txt = svgText(svgEl, x + cellW / 2, rowY + cellH / 2 + 2,
                            fmtValue(cell.value, opts), {
                                'text-anchor': 'middle', 'font-size': '10'
                            });
                        if (txt) txt.style.fill = t01 > 0.55 ? '#FFFFFF' : '#0F172A';
                    }
                    bindTip(rect, function () {
                        return tipLine('R' + r.key + ' · F' + f + ' · M' +
                            (cell.sample && cell.sample.m !== undefined ? cell.sample.m : '—'),
                            fmtValue(cell.value, opts)) +
                            tipLine('تعداد', fmtValue(cell.count, opts));
                    });
                    bindClick(rect, opts, {
                        r: Number(r.key), f: Number(f), m: cell.sample ? cell.sample.m : undefined,
                        count: cell.count, value: cell.value
                    });
                } else {
                    rect.style.fill = 'var(--xcrm-surface-hover)';
                    if (cellW >= 34) {
                        var dash = svgText(svgEl, x + cellW / 2, rowY + cellH / 2 + 2, '—', {
                            'text-anchor': 'middle', 'font-size': '10'
                        });
                        if (dash) dash.style.fill = 'var(--xcrm-text-muted)';
                    }
                    bindTip(rect, function () {
                        return tipLine('R' + r.key + ' · F' + f, '—');
                    });
                }
                svgEl.appendChild(rect);
            });
        });

        appendNode($el, svgEl);
        return $el;
    }

    /* ---- pathDiagram: {nodes:[{id,label}], links:[{source,target,value}]}
     * Layered left→right (mirrored in RTL); link width ∝ value. ---- */
    function pathDiagram($el, data, opts) {
        if (!$el) return $el;
        opts = opts || {};
        if (!data || !Array.isArray(data.nodes) || !data.nodes.length ||
            !Array.isArray(data.links) || !data.links.length) {
            return renderEmpty($el, opts);
        }

        var nodes = [];
        var byId = {};
        data.nodes.forEach(function (n, i) {
            if (!n || n.id === undefined || n.id === null) return;
            var id = String(n.id);
            if (byId[id]) return;
            var node = {
                id: id,
                label: n.label !== undefined && n.label !== null ? String(n.label) : id,
                depth: 0,
                index: i,
                out: 0
            };
            byId[id] = node;
            nodes.push(node);
        });
        var links = [];
        data.links.forEach(function (l) {
            if (!l) return;
            var s = byId[String(l.source)];
            var t = byId[String(l.target)];
            if (!s || !t || s === t) return;
            var v = numOr0(l.value);
            links.push({ source: s, target: t, value: v });
            s.out += v;
        });
        if (!nodes.length || !links.length) return renderEmpty($el, opts);

        /* longest-path layering; bounded iterations tolerate cycles */
        for (var pass = 0; pass < nodes.length; pass++) {
            var changed = false;
            links.forEach(function (l) {
                var want = l.source.depth + 1;
                if (want > l.target.depth && want < nodes.length) {
                    l.target.depth = want;
                    changed = true;
                }
            });
            if (!changed) break;
        }
        var cols = 1;
        var colCounts = [];
        nodes.forEach(function (n) {
            if (n.depth + 1 > cols) cols = n.depth + 1;
        });
        for (var c = 0; c < cols; c++) colCounts.push(0);
        nodes.forEach(function (n) { colCounts[n.depth] += 1; });

        var rtl = isRtl(opts);
        var height = Number(opts.height) > 0
            ? Number(opts.height)
            : Math.max(240, Math.max.apply(null, colCounts) * 44 + 40);
        var pad = {
            left: rtl ? 130 : 10, right: rtl ? 10 : 130,
            top: 16, bottom: 16
        };
        var plot = {
            x: pad.left, y: pad.top,
            iw: CHART_W - pad.left - pad.right,
            ih: height - pad.top - pad.bottom
        };
        var colW = plot.iw / cols;
        var nodeW = Math.max(14, Math.min(90, colW * 0.42));
        var nodeH = 22;

        /* y slots per column (original order preserved) */
        var slots = {};
        var seenCols = {};
        nodes.forEach(function (n) {
            seenCols[n.depth] = (seenCols[n.depth] || 0) + 1;
        });
        var used = {};
        nodes.forEach(function (n) {
            used[n.depth] = used[n.depth] || 0;
            var count = seenCols[n.depth] || 1;
            var slotH = plot.ih / count;
            var cy = plot.y + used[n.depth] * slotH + slotH / 2;
            used[n.depth] += 1;
            slots[n.id] = cy;
        });

        function nodeX(depth) {
            var colIndex = rtl ? cols - 1 - depth : depth;
            return plot.x + colIndex * colW + (colW - nodeW) / 2;
        }

        clearEl($el);
        var svgEl = newSvg(CHART_W, height, 'xcrm-chart-path');

        var maxLink = 0;
        links.forEach(function (l) { if (l.value > maxLink) maxLink = l.value; });
        if (maxLink <= 0) maxLink = 1;

        /* links first so nodes sit on top */
        links.forEach(function (l) {
            var sy = slots[l.source.id];
            var ty = slots[l.target.id];
            var sx = nodeX(l.source.depth) + (rtl ? 0 : nodeW);
            var tx = nodeX(l.target.depth) + (rtl ? nodeW : 0);
            if (!isFinite(sx) || !isFinite(tx) || !isFinite(sy) || !isFinite(ty)) return;
            var bend = Math.max(24, Math.abs(tx - sx) * 0.45);
            var c1 = rtl ? sx - bend : sx + bend;
            var c2 = rtl ? tx + bend : tx - bend;
            var d = 'M' + num(sx) + ',' + num(sy) +
                ' C' + num(c1) + ',' + num(sy) + ' ' + num(c2) + ',' + num(ty) +
                ' ' + num(tx) + ',' + num(ty);
            var path = svg('path', { d: d, fill: 'none', 'class': 'xcrm-chart-link' });
            path.style.stroke = seriesColor(1);
            path.style.strokeWidth = num(2 + (l.value / maxLink) * 12);
            path.style.strokeOpacity = '0.35';
            path.style.strokeLinecap = 'round';
            svgEl.appendChild(path);
            bindTip(path, function () {
                return tipLine(l.source.label + ' → ' + l.target.label,
                    fmtValue(l.value, opts));
            });
        });

        nodes.forEach(function (n) {
            var cy = slots[n.id];
            var x = nodeX(n.depth);
            if (!isFinite(x) || !isFinite(cy)) return;
            var rect = svg('rect', {
                x: num(x), y: num(cy - nodeH / 2),
                width: num(nodeW), height: num(nodeH),
                rx: '4', 'class': 'xcrm-chart-node'
            });
            rect.style.fill = seriesColor(n.depth);
            svgEl.appendChild(rect);
            bindTip(rect, function () {
                return tipLine(n.label, fmtValue(n.out, opts));
            });
            bindClick(rect, opts, n);

            var lbl = svgText(
                svgEl,
                rtl ? x - 8 : x + nodeW + 8,
                cy + 4,
                n.label,
                { 'text-anchor': rtl ? 'end' : 'start', 'font-size': '11' }
            );
            if (lbl) lbl.style.fill = 'var(--xcrm-text)';
        });

        appendNode($el, svgEl);
        return $el;
    }

    /* ---- sparkline: [n] ---- */
    function sparkline($el, data, opts) {
        if (!$el) return $el;
        opts = opts || {};
        if (!Array.isArray(data) || !data.length) return renderEmpty($el, opts);
        var pts = [];
        data.forEach(function (v, i) {
            var n = Number(v);
            if (isFinite(n)) pts.push({ x: i, y: n, text: faNum(String(i + 1)), src: { x: i, y: n } });
        });
        if (!pts.length) return renderEmpty($el, opts);

        var height = Number(opts.height) > 0 ? Number(opts.height) : 36;
        var pad = 6;
        var plot = {
            x: pad, y: pad,
            iw: CHART_W - pad * 2,
            ih: height - pad * 2
        };
        var yD = yDomain([{ points: pts }], false);
        var xScale = pts.length === 1
            ? centerScale(plot.x + plot.iw / 2)
            : math.scale(0, pts.length - 1, plot.x, plot.x + plot.iw);
        var yScale = math.scale(yD[0], yD[1], plot.y + plot.ih, plot.y);   /* y-down */

        clearEl($el);
        var svgEl = newSvg(CHART_W, height, 'xcrm-chart-sparkline');

        var d = math.linePath(pts, xScale, yScale);
        if (d) {
            var path = svg('path', { d: d, fill: 'none', 'class': 'xcrm-chart-line-path' });
            path.style.stroke = seriesColor(0);
            path.style.strokeWidth = '1.5';
            path.style.strokeLinejoin = 'round';
            path.style.strokeLinecap = 'round';
            svgEl.appendChild(path);
        }

        pts.forEach(function (p, i) {
            var cx = xScale(p.x);
            var cy = yScale(p.y);
            if (!isFinite(cx) || !isFinite(cy)) return;
            var last = i === pts.length - 1;
            var dot = svg('circle', {
                cx: num(cx), cy: num(cy), r: last ? '3' : '2'
            });
            dot.style.fill = seriesColor(last ? 1 : 0);
            svgEl.appendChild(dot);
            bindTip(dot, function () {
                return tipLine(p.text, fmtValue(p.y, opts));
            });
            bindClick(dot, opts, p.src);
        });

        appendNode($el, svgEl);
        return $el;
    }

    /* ---------------- public surface ---------------- */
    var charts = {
        math: math,
        line: function ($el, data, opts) { return line($el, data, opts, false); },
        area: area,
        bar: bar,
        hbar: hbar,
        donut: donut,
        histogram: histogram,
        compareCurves: compareCurves,
        heatmap: heatmap,
        funnel: funnel,
        rfmMatrix: rfmMatrix,
        pathDiagram: pathDiagram,
        sparkline: sparkline
    };

    /* Attach to the shared runtime. admin.js assigns window.XCRMAdmin inside
     * jQuery.ready — AFTER footer scripts execute — so attach() runs now (node
     * tests + early access) and again on ready. The ready handler is
     * registered after admin.js's own (dependency order: jquery → xcrm-admin
     * → xcrm-charts → xcrm-page), so page scripts always see charts. */
    function attach() {
        var root = window.XCRMAdmin || (window.XCRMAdmin = {});
        root.charts = charts;
        return root;
    }
    attach();
    if (typeof jQuery === 'function') {
        jQuery(function () { attach(); });
    }

    /* node (tests/charts-math-test.js) consumes the pure math helpers. */
    if (typeof module !== 'undefined' && module.exports) {
        module.exports = window.XCRMAdmin.charts.math;
    }
})(typeof window !== 'undefined' ? window : this);
