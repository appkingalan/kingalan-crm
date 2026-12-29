/*
 * Biểu đồ KA (Chart.js) theo nhận diện đen – vàng. Mỗi biểu đồ: <canvas id> + <script type="application/json" data-kc="id">{...}</script>
 * do hàm PHP ka_chart() in ra. Cấu hình JSON thuần, thêm vài khoá riêng:
 *   fmt (trên dataset / trục): 'vnd' | 'num' | 'pct'  -> định dạng tooltip và nhãn trục
 *   views: { key: {labels, datasets} }  -> nút [data-kc-view="id:key"] đổi dữ liệu (vd Theo giờ / 7 ngày / 30 ngày)
 *   center: {big, small}  -> chữ giữa biểu đồ vành khuyên
 */
(function () {
    'use strict';
    var GOLD = '#f2c351', MUTED = '#9aa6c2', GRID = 'rgba(255,255,255,.06)';

    function short(v) {
        var a = Math.abs(v);
        if (a >= 1e9) return (v / 1e9).toLocaleString('vi-VN', { maximumFractionDigits: 2 }) + ' tỷ';
        if (a >= 1e6) return (v / 1e6).toLocaleString('vi-VN', { maximumFractionDigits: 1 }) + ' tr';
        if (a >= 1e3) return (v / 1e3).toLocaleString('vi-VN', { maximumFractionDigits: 0 }) + 'k';
        return v.toLocaleString('vi-VN');
    }
    function fmt(kind, v, full) {
        if (v === null || v === undefined || isNaN(v)) return '—';
        if (kind === 'vnd') return full ? Math.round(v).toLocaleString('vi-VN') + ' đ' : short(v);
        if (kind === 'dec') return v.toLocaleString('vi-VN', { maximumFractionDigits: 2 });
        if (kind === 'pct') return v.toLocaleString('vi-VN', { maximumFractionDigits: 1 }) + '%';
        return full ? Math.round(v).toLocaleString('vi-VN') : short(v);
    }

    function theme() {
        var d = Chart.defaults;
        d.font.family = "'Be Vietnam Pro', system-ui, sans-serif";
        d.font.size = 12;
        // Màn lớn trang được phóng bằng CSS zoom (--z, screen.css): vẽ đủ điểm ảnh cho nét, và đổi vị trí chuột về toạ độ biểu đồ
        var z = parseFloat(getComputedStyle(document.documentElement).getPropertyValue('--z')) || 1;
        if (z > 1) d.devicePixelRatio = (window.devicePixelRatio || 1) * z;
        Chart.register({
            id: 'kaZoom',
            beforeEvent: function (chart, args) {
                var e = args.event, n = e.native, r = chart.canvas.getBoundingClientRect();
                if (!n || !r.width || Math.abs(r.width / chart.width - 1) < .01) return;
                var t = n.touches && n.touches[0] || n;
                if (t.clientX === undefined) return;
                e.x = (t.clientX - r.left) * chart.width / r.width;
                e.y = (t.clientY - r.top) * chart.height / r.height;
                args.inChartArea = chart.isPointInArea(e);
            }
        });
        d.color = MUTED;
        d.borderColor = GRID;
        d.maintainAspectRatio = false;
        d.animation.duration = 450;
        d.plugins.legend.labels.usePointStyle = true;
        d.plugins.legend.labels.boxWidth = 8;
        d.plugins.legend.labels.boxHeight = 8;
        d.plugins.legend.labels.padding = 14;
        d.plugins.legend.labels.color = '#cfd6e6';
        var t = d.plugins.tooltip;
        t.backgroundColor = 'rgba(8,14,30,.96)';
        t.borderColor = 'rgba(231,182,74,.55)';
        t.borderWidth = 1;
        t.titleColor = GOLD;
        t.bodyColor = '#e8ecf5';
        t.padding = 10;
        t.cornerRadius = 8;
        t.usePointStyle = true;
        t.boxPadding = 4;
        d.elements.bar.borderRadius = 4;
        d.elements.line.tension = 0.35;
        d.elements.line.cubicInterpolationMode = 'monotone'; // đường cong không vọt xuống dưới 0 / quá đỉnh
        d.elements.point.radius = 0;
        d.elements.point.hoverRadius = 5;
    }

    // Chữ giữa vành khuyên
    var centerText = {
        id: 'kaCenter',
        afterDraw: function (chart) {
            var c = chart.config.options.kaCenter;
            if (!c || !chart.chartArea) return;
            var ctx = chart.ctx, a = chart.chartArea, x = (a.left + a.right) / 2, y = (a.top + a.bottom) / 2;
            ctx.save();
            ctx.textAlign = 'center';
            ctx.fillStyle = '#ffffff';
            ctx.font = '800 ' + Math.max(14, Math.min(24, (a.right - a.left) / 9)) + "px 'Be Vietnam Pro', sans-serif";
            ctx.fillText(c.big || '', x, y + 2);
            ctx.fillStyle = MUTED;
            ctx.font = "600 12px 'Be Vietnam Pro', sans-serif";
            ctx.fillText(c.small || '', x, y + 22);
            ctx.restore();
        }
    };

    function build(cfg) {
        var type = cfg.type || 'bar';
        var opt = cfg.options || {};
        var round = type === 'doughnut' || type === 'pie';
        opt.interaction = opt.interaction || (round ? { mode: 'nearest', intersect: true } : { mode: 'index', intersect: false });
        opt.plugins = opt.plugins || {};
        opt.plugins.legend = Object.assign({ position: round ? 'bottom' : 'top', align: round ? 'center' : 'start' }, opt.plugins.legend || {});
        if (!round) {
            // Chú thích + tooltip theo thứ tự khai báo (khoá "order" chỉ dùng để xếp lớp vẽ)
            opt.plugins.legend.labels = Object.assign({
                sort: function (a, b) { return a.datasetIndex - b.datasetIndex; },
                // Cột tô nhiều màu (vd tháng hiện tại đậm hơn): chú thích lấy màu kaLegend của dataset
                generateLabels: function (chart) {
                    return Chart.defaults.plugins.legend.labels.generateLabels(chart).map(function (it) {
                        var ds = chart.data.datasets[it.datasetIndex];
                        if (ds && ds.kaLegend) { it.fillStyle = ds.kaLegend; it.strokeStyle = ds.kaLegend; }
                        return it;
                    });
                }
            }, opt.plugins.legend.labels || {});
        }
        opt.plugins.tooltip = opt.plugins.tooltip || {};
        if (!round) opt.plugins.tooltip.itemSort = function (a, b) { return a.datasetIndex - b.datasetIndex; };
        opt.plugins.tooltip.callbacks = {
            label: function (ctx) {
                var ds = ctx.dataset, v = round ? ctx.parsed : (ctx.parsed.y !== undefined ? ctx.parsed.y : ctx.parsed);
                var s = ' ' + (round ? ctx.label : ds.label) + ': ' + fmt(ds.fmt || 'num', v, true);
                if (round) {
                    var tot = ds.data.reduce(function (a, b) { return a + (+b || 0); }, 0);
                    if (tot > 0) s += ' (' + fmt('pct', v / tot * 100) + ')';
                }
                return s;
            }
        };
        if (!round) {
            // Cột chồng nhiều phần (vd theo kiểu nội dung): thêm dòng tổng dưới tooltip
            opt.plugins.tooltip.callbacks.footer = function (items) {
                var g = {};
                items.forEach(function (it) {
                    var ds = it.dataset;
                    if ((ds.type || type) !== 'bar' || !ds.stack) return;
                    (g[ds.stack] = g[ds.stack] || { n: 0, sum: 0, fmt: ds.fmt || 'num' });
                    g[ds.stack].n++; g[ds.stack].sum += +it.parsed.y || 0;
                });
                var out = [];
                Object.keys(g).forEach(function (k) { if (g[k].n > 1) out.push('Tổng: ' + fmt(g[k].fmt, g[k].sum, true)); });
                return out;
            };
            opt.plugins.tooltip.footerColor = GOLD;
            opt.scales = opt.scales || {};
            Object.keys(opt.scales).forEach(function (k) {
                var sc = opt.scales[k], f = sc.fmt;
                sc.grid = Object.assign({ color: k === 'x' ? 'transparent' : GRID, drawTicks: false }, sc.grid || {});
                sc.border = Object.assign({ display: false }, sc.border || {});
                sc.ticks = Object.assign({ padding: 8, maxRotation: 0, autoSkipPadding: 12 }, sc.ticks || {});
                if (f) sc.ticks.callback = function (v) { return fmt(f, v, false); };
                if (sc.title && sc.title.text) sc.title = Object.assign({ display: true, color: MUTED, font: { size: 11, weight: '600' } }, sc.title);
            });
        } else {
            opt.cutout = opt.cutout || '72%';
            if (cfg.center) opt.kaCenter = cfg.center;
        }
        return { type: type, data: cfg.data, options: opt, plugins: round ? [centerText] : [] };
    }

    function init() {
        if (!window.Chart) return;
        theme();
        document.querySelectorAll('script[data-kc]').forEach(function (s) {
            var id = s.getAttribute('data-kc'), el = document.getElementById(id);
            if (!el || el._kc) return;
            var cfg;
            try { cfg = JSON.parse(s.textContent); } catch (e) { return; }
            if (cfg.views) {
                var first = cfg.view || Object.keys(cfg.views)[0];
                cfg.data = cfg.views[first];
            }
            var chart = new Chart(el, build(cfg));
            el._kc = chart;
            if (cfg.views) {
                document.querySelectorAll('[data-kc-view^="' + id + ':"]').forEach(function (b) {
                    b.addEventListener('click', function () {
                        var key = b.getAttribute('data-kc-view').split(':')[1], v = cfg.views[key];
                        if (!v) return;
                        document.querySelectorAll('[data-kc-view^="' + id + ':"]').forEach(function (x) { x.classList.toggle('on', x === b); });
                        chart.data.labels = v.labels;
                        chart.data.datasets = v.datasets;
                        if (v.center) chart.options.kaCenter = v.center;
                        chart.update();
                        var note = document.querySelector('[data-kc-note="' + id + '"]');
                        if (note && v.note !== undefined) note.textContent = v.note;
                    });
                });
            }
        });
    }
    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', init); else init();
    // Biểu đồ trong tab đang ẩn: vẽ lại khi tab hiện ra
    document.addEventListener('click', function () {
        setTimeout(function () { document.querySelectorAll('canvas').forEach(function (c) { if (c._kc) c._kc.resize(); }); }, 30);
    });
})();
