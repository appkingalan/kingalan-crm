/*
 * KINGALAN AI OS – Trung tâm điều hành (khuôn viên 3D isometric, vẽ hoàn toàn bằng SVG vector nên sắc nét ở mọi độ phân giải).
 *  - Toà KINGALAN GROUP ở giữa (Phòng CEO, CFO, Chiến lược & Dự án), cánh Q.P Cosmétique (trái), cánh ALAN Farm (phải),
 *    Data & AI, Design, kho vận, khu làm việc chung, khu thư giãn và sân chào cờ ở trung tâm.
 *  - Mỗi nhân sự THẬT (DATA.staff, từ bảng ka_employees) là một nhân vật chibi ngồi ở bàn của phòng ban mình,
 *    thỉnh thoảng đứng dậy đi sang phòng khác (tìm đường A* tránh tường, bàn ghế) rồi quay về chỗ.
 *  - Nhấp nhân vật: thẻ thông tin + Hồ sơ / Nhắn tin / Giao việc / Gọi lại đây. Nhấp phòng: bảng thông tin phòng.
 *  - Nhấp lên sân: nhân vật của bạn đi tới. "Chào cờ · điểm danh": mọi người ra sân chào cờ 30 giây, điểm danh thật (lưu nhật ký).
 * Toạ độ thế giới: x chạy xuống-phải, y chạy xuống-trái, z hướng lên (đơn vị: ô sàn).
 */
(() => {
  'use strict';

  const dataEl = document.getElementById('office-data');
  const svg = document.getElementById('office-scene');
  if (!dataEl || !svg) return;

  const DATA = JSON.parse(dataEl.textContent);
  const stage = document.getElementById('office-stage');
  const labelsEl = document.getElementById('office-labels');
  const NS = 'http://www.w3.org/2000/svg';
  const FONT = 'Be Vietnam Pro, system-ui, sans-serif';
  // CEO muốn khuôn viên luôn sống động (nhân vật đi lại, chim, cá) kể cả khi Windows tắt hiệu ứng chuyển động.
  const reduceMotion = false;

  // ---------- Hình học isometric ----------
  const TW = 72, TH = 36, ZH = 34;      // độ rộng/cao 1 ô trên màn hình, chiều cao 1 đơn vị z
  const W = 40, D = 40;                 // khuôn viên 40 x 40 ô
  const iso = (x, y, z = 0) => [(x - y) * TW / 2, (x + y) * TH / 2 - z * ZH];
  const pts = (list) => list.map((p) => iso(p[0], p[1], p[2] || 0).map((n) => n.toFixed(1)).join(',')).join(' ');

  function el(tag, attrs, parent) {
    const n = document.createElementNS(NS, tag);
    if (attrs) for (const k in attrs) n.setAttribute(k, attrs[k]);
    if (parent) parent.appendChild(n);
    return n;
  }
  function txt(parent, x, y, s, attrs = {}) {
    const t = el('text', { x, y, 'font-family': FONT, ...attrs }, parent);
    t.textContent = s;
    return t;
  }
  function shade(hex, f) {
    const n = parseInt(hex.slice(1), 16);
    const ch = [n >> 16, (n >> 8) & 255, n & 255].map((v) => Math.round(Math.max(0, Math.min(255, f >= 1 ? v + (255 - v) * (f - 1) : v * f))));
    return `rgb(${ch[0]},${ch[1]},${ch[2]})`;
  }
  const poly = (g, list, fill, extra = {}) => el('polygon', { points: pts(list), fill, ...extra }, g);
  let seed = 11;
  const rnd = () => ((seed = (seed * 9301 + 49297) % 233280) / 233280);

  /** Hộp chữ nhật: vẽ 3 mặt nhìn thấy (trái = mặt y+d, phải = mặt x+w, trên). */
  function box(g, x, y, z, w, d, h, color, opt = {}) {
    const grp = el('g', opt.cls ? { class: opt.cls } : {}, g);
    const st = opt.stroke ? { stroke: opt.stroke, 'stroke-width': opt.sw || 0.6, 'stroke-linejoin': 'round' } : {};
    poly(grp, [[x, y + d, z], [x + w, y + d, z], [x + w, y + d, z + h], [x, y + d, z + h]], opt.left || shade(color, 0.86), st);
    poly(grp, [[x + w, y, z], [x + w, y + d, z], [x + w, y + d, z + h], [x + w, y, z + h]], opt.right || shade(color, 0.66), st);
    poly(grp, [[x, y, z + h], [x + w, y, z + h], [x + w, y + d, z + h], [x, y + d, z + h]], opt.top || shade(color, 1.12), st);
    if (opt.solid !== false && z < 1) block(x, y, x + w, y + d);
    return grp;
  }
  /* Ma trận để vẽ phẳng lên một mặt (chữ, logo, màn hình). Đơn vị cục bộ: 1/100 ô. */
  const S = 0.01;
  function planeY(g, x, y, zTop) { // mặt y = const (nhìn từ phía +y), u theo +x, v hướng xuống
    const [ex, ey] = iso(x, y, zTop);
    return el('g', { transform: `matrix(${TW / 2 * S},${TH / 2 * S},0,${ZH * S},${ex},${ey})` }, g);
  }
  function planeX(g, x, y, zTop) { // mặt x = const (nhìn từ phía +x), u theo -y
    const [ex, ey] = iso(x, y, zTop);
    return el('g', { transform: `matrix(${TW / 2 * S},${-TH / 2 * S},0,${ZH * S},${ex},${ey})` }, g);
  }
  function planeZ(g, x, y, z) { // mặt sàn, u theo +x, v theo +y
    const [ex, ey] = iso(x, y, z);
    return el('g', { transform: `matrix(${TW / 2 * S},${TH / 2 * S},${-TW / 2 * S},${TH / 2 * S},${ex},${ey})` }, g);
  }

  // ---------- Lưới tìm đường (A*) ----------
  const CELL = 0.5, GW = W / CELL, GD = D / CELL;
  const blocked = new Uint8Array(GW * GD);
  function block(x0, y0, x1, y1) {
    const i0 = Math.max(0, Math.floor(x0 / CELL)), i1 = Math.min(GW - 1, Math.ceil(x1 / CELL) - 1);
    const j0 = Math.max(0, Math.floor(y0 / CELL)), j1 = Math.min(GD - 1, Math.ceil(y1 / CELL) - 1);
    for (let i = i0; i <= i1; i++) for (let j = j0; j <= j1; j++) blocked[j * GW + i] = 1;
  }
  function unblock(x0, y0, x1, y1) {
    const i0 = Math.max(0, Math.floor(x0 / CELL)), i1 = Math.min(GW - 1, Math.ceil(x1 / CELL) - 1);
    const j0 = Math.max(0, Math.floor(y0 / CELL)), j1 = Math.min(GD - 1, Math.ceil(y1 / CELL) - 1);
    for (let i = i0; i <= i1; i++) for (let j = j0; j <= j1; j++) blocked[j * GW + i] = 0;
  }
  const free = (i, j) => i >= 0 && j >= 0 && i < GW && j < GD && !blocked[j * GW + i];
  const clampI = (v, n) => Math.max(0, Math.min(n - 1, v));
  function nearestFree(i, j) {
    for (let r = 1; r < 14; r++) for (let dx = -r; dx <= r; dx++) for (let dy = -r; dy <= r; dy++) if (free(i + dx, j + dy)) return [i + dx, j + dy];
    return null;
  }
  function findPath(sx, sy, tx, ty) {
    const si = clampI(Math.floor(sx / CELL), GW), sj = clampI(Math.floor(sy / CELL), GD);
    let ti = clampI(Math.floor(tx / CELL), GW), tj = clampI(Math.floor(ty / CELL), GD);
    const exact = free(ti, tj);
    if (!exact) { const n = nearestFree(ti, tj); if (!n) return null; [ti, tj] = n; }
    const N = GW * GD, start = sj * GW + si, goal = tj * GW + ti;
    const g = new Float32Array(N).fill(Infinity), f = new Float32Array(N).fill(Infinity);
    const from = new Int32Array(N).fill(-1), closed = new Uint8Array(N);
    const h = (k) => { const dx = Math.abs(k % GW - ti), dy = Math.abs(((k / GW) | 0) - tj); return Math.max(dx, dy) + 0.414 * Math.min(dx, dy); };
    const open = [start]; g[start] = 0; f[start] = h(start);
    while (open.length) {
      let bi = 0; for (let k = 1; k < open.length; k++) if (f[open[k]] < f[open[bi]]) bi = k;
      const cur = open[bi]; open[bi] = open[open.length - 1]; open.pop();
      if (cur === goal) break;
      if (closed[cur]) continue; closed[cur] = 1;
      const ci = cur % GW, cj = (cur / GW) | 0, startBlocked = cur === start && !free(ci, cj);
      for (let dx = -1; dx <= 1; dx++) for (let dy = -1; dy <= 1; dy++) {
        if (!dx && !dy) continue;
        const ni = ci + dx, nj = cj + dy;
        if (!free(ni, nj)) continue;
        if (dx && dy && !startBlocked && (!free(ci + dx, cj) || !free(ci, cj + dy))) continue; // không cắt góc tường
        const nk = nj * GW + ni, cost = g[cur] + (dx && dy ? 1.414 : 1);
        if (cost < g[nk]) { g[nk] = cost; f[nk] = cost + h(nk); from[nk] = cur; open.push(nk); }
      }
    }
    if (from[goal] === -1 && goal !== start) return null;
    const path = [];
    for (let k = goal; k !== -1; k = from[k]) path.unshift([(k % GW + 0.5) * CELL, (((k / GW) | 0) + 0.5) * CELL]);
    path[0] = [sx, sy];
    if (exact) path[path.length - 1] = [tx, ty];
    return smooth(path);
  }
  function lineFree(a, b) {
    const n = Math.ceil(Math.hypot(b[0] - a[0], b[1] - a[1]) / (CELL / 3));
    for (let k = 1; k < n; k++) {
      const x = a[0] + (b[0] - a[0]) * k / n, y = a[1] + (b[1] - a[1]) * k / n;
      if (!free(Math.floor(x / CELL), Math.floor(y / CELL))) return false;
    }
    return true;
  }
  function smooth(path) {
    if (path.length < 3) return path;
    const out = [path[0]]; let k = 0;
    while (k < path.length - 1) {
      let far = k + 1;
      for (let m = path.length - 1; m > k + 1; m--) if (lineFree(path[k], path[m])) { far = m; break; }
      out.push(path[far]); k = far;
    }
    return out;
  }

  // ---------- Khung SVG + màu ----------
  svg.setAttribute('xmlns', NS);
  svg.setAttribute('shape-rendering', 'geometricPrecision');
  const defs = el('defs', {}, svg);
  defs.innerHTML = `
    <linearGradient id="g-sky" x1="0" y1="0" x2="0" y2="1"><stop offset="0" stop-color="#040916"/><stop offset=".45" stop-color="#0d1d40"/><stop offset=".8" stop-color="#26386b"/><stop offset="1" stop-color="#4a3f6e"/></linearGradient>
    <linearGradient id="g-mtn1" x1="0" y1="0" x2="0" y2="1"><stop offset="0" stop-color="#7d97c6"/><stop offset=".35" stop-color="#3c5583"/><stop offset="1" stop-color="#14203a"/></linearGradient>
    <linearGradient id="g-mtn2" x1="0" y1="0" x2="0" y2="1"><stop offset="0" stop-color="#2c4166"/><stop offset="1" stop-color="#0d1629"/></linearGradient>
    <linearGradient id="g-water" x1="0" y1="0" x2="0" y2="1"><stop offset="0" stop-color="#123c5e"/><stop offset=".5" stop-color="#0a2843"/><stop offset="1" stop-color="#05162a"/></linearGradient>
    <radialGradient id="g-water-glow" cx=".5" cy=".5" r=".5"><stop offset="0" stop-color="#ffcf5a" stop-opacity=".5"/><stop offset="1" stop-color="#ffcf5a" stop-opacity="0"/></radialGradient>
    <linearGradient id="g-ground" x1="0" y1="0" x2="1" y2="1"><stop offset="0" stop-color="#a39072"/><stop offset=".5" stop-color="#c9b490"/><stop offset="1" stop-color="#958267"/></linearGradient>
    <radialGradient id="g-shine" cx=".5" cy=".5" r=".5"><stop offset="0" stop-color="#fff0c4" stop-opacity=".7"/><stop offset="1" stop-color="#ffe2a0" stop-opacity="0"/></radialGradient>
    <linearGradient id="g-wood" x1="0" y1="0" x2="1" y2="1"><stop offset="0" stop-color="#d7b98c"/><stop offset="1" stop-color="#b8926a"/></linearGradient>
    <linearGradient id="g-wall" x1="0" y1="0" x2="0" y2="1"><stop offset="0" stop-color="#1a1d26"/><stop offset="1" stop-color="#2a2e3a"/></linearGradient>
    <linearGradient id="g-win" x1="0" y1="0" x2="0" y2="1"><stop offset="0" stop-color="#ffe7a8"/><stop offset="1" stop-color="#f3b54e"/></linearGradient>
    <linearGradient id="g-gold" x1="0" y1="0" x2="1" y2="1"><stop offset="0" stop-color="#fff1b8"/><stop offset=".45" stop-color="#f2c351"/><stop offset="1" stop-color="#b8862b"/></linearGradient>
    <linearGradient id="g-sign" x1="0" y1="0" x2="0" y2="1"><stop offset="0" stop-color="#20232b"/><stop offset="1" stop-color="#0b0c10"/></linearGradient>
    <linearGradient id="g-screen" x1="0" y1="0" x2="0" y2="1"><stop offset="0" stop-color="#3fb4ff"/><stop offset="1" stop-color="#1557c9"/></linearGradient>
    <linearGradient id="g-glass" x1="0" y1="0" x2="1" y2="1"><stop offset="0" stop-color="#ffe9b8" stop-opacity=".26"/><stop offset=".5" stop-color="#ffd27a" stop-opacity=".10"/><stop offset="1" stop-color="#ffe9b8" stop-opacity=".22"/></linearGradient>
    <linearGradient id="g-flag" x1="0" y1="0" x2="1" y2="0"><stop offset="0" stop-color="#d4161c"/><stop offset=".5" stop-color="#f0272b"/><stop offset="1" stop-color="#c3121a"/></linearGradient>
    <linearGradient id="g-live" x1="0" y1="0" x2="1" y2="1"><stop offset="0" stop-color="#b14bff"/><stop offset="1" stop-color="#ff4fd8"/></linearGradient>
    <radialGradient id="g-aura" cx=".5" cy=".5" r=".5"><stop offset="0" stop-color="#ffd27a" stop-opacity=".45"/><stop offset=".5" stop-color="#ff9f43" stop-opacity=".12"/><stop offset="1" stop-color="#ff9f43" stop-opacity="0"/></radialGradient>
    <radialGradient id="g-lamp" cx=".5" cy=".5" r=".5"><stop offset="0" stop-color="#ffd56b" stop-opacity=".8"/><stop offset="1" stop-color="#ffd56b" stop-opacity="0"/></radialGradient>
    <filter id="f-glow" x="-50%" y="-50%" width="200%" height="200%"><feGaussianBlur stdDeviation="3"/></filter>
    <filter id="f-soft" x="-50%" y="-50%" width="200%" height="200%"><feGaussianBlur stdDeviation="10"/></filter>
    <symbol id="star5" viewBox="-1 -1 2 2"><polygon fill="#ffde00" points="0,-1 .2245,-.309 .951,-.309 .363,.118 .588,.809 0,.382 -.588,.809 -.363,.118 -.951,-.309 -.2245,-.309"/></symbol>
  `;
  const world = el('g', { class: 'world' }, svg);
  const layerBack = el('g', { 'pointer-events': 'none' }, world); // trời, núi, nước
  const layerBase = el('g', {}, world);                            // nền khuôn viên
  const layerObj = el('g', {}, world);                             // vật thể sắp theo chiều sâu
  const layerFx = el('g', { 'pointer-events': 'none' }, world);
  const tint = el('rect', { x: -6000, y: -2500, width: 12000, height: 6000, fill: '#0a1430', opacity: 0, class: 'daylight-tint', 'pointer-events': 'none' }, layerFx);
  const layerLife = el('g', { 'pointer-events': 'none' }, world); // chim bay, cá nhảy


  // Hào quang mềm bằng gradient thay cho bộ lọc làm mờ (feGaussianBlur rất nặng khi vẽ lại)
  const defsEl = svg.querySelector('defs') || el('defs', {}, svg);
  const glowGrads = {};
  function glowFill(color, solid) {
    const id = 'gg-' + color.replace('#', '') + '-' + Math.round(solid * 100);
    if (!glowGrads[id]) {
      const g = el('radialGradient', { id, cx: '.5', cy: '.5', r: '.5' }, defsEl);
      el('stop', { offset: 0, 'stop-color': color }, g);
      el('stop', { offset: solid.toFixed(3), 'stop-color': color }, g);
      el('stop', { offset: 1, 'stop-color': color, 'stop-opacity': 0 }, g);
      glowGrads[id] = 1;
    }
    return `url(#${id})`;
  }
  /** Hình tròn/elip phát sáng: blur = độ mờ cũ (px). */
  function softBlob(tag, a, blur, parent) {
    const grow = blur * 2;
    const at = { ...a };
    const r0 = tag === 'circle' ? a.r : Math.min(a.rx, a.ry);
    if (tag === 'circle') at.r = a.r + grow; else { at.rx = a.rx + grow; at.ry = a.ry + grow; }
    at.fill = glowFill(a.fill, Math.max(0, (r0 - blur) / (r0 + grow)));
    return el(tag, at, parent);
  }
  /** Nét phát sáng: 3 nét chồng, rộng dần, mờ dần. */
  function softStroke(tag, a, parent) {
    const w = +a['stroke-width'], o = +(a.opacity ?? 1);
    [[1.9, 0.2], [1.4, 0.3], [1, 0.45]].forEach(([k, op]) => el(tag, { ...a, opacity: (o * op).toFixed(3), 'stroke-width': (w * k).toFixed(1) }, parent));
  }

  const C = {
    skin: '#f9dcc4', hair: '#231b17', shirt: '#f7f8fb', pants: '#1b1e27', suit: '#191d29',
    green1: '#2f6f3b', green2: '#3f8a46', green3: '#56a85a', green4: '#7cc66a', pink1: '#ff9ec7', pink2: '#ffc2dc', pink3: '#f27aae',
  };

  /** Danh sách vật thể toàn cảnh, sắp theo khoá độ sâu (x + y). */
  const drawables = [];
  const SKY = {};
  function drawable(key, cls) {
    const g = el('g', cls ? { class: cls } : {});
    g.dataset.key = key;
    drawables.push({ key, g });
    return g;
  }

  // =====================================================================
  // NỀN: trời đêm, núi, thác nước, mặt hồ
  // =====================================================================
  (function backdrop() {
    const g = layerBack;
    el('rect', { x: -5200, y: -1800, width: 10400, height: 2400, fill: 'url(#g-sky)' }, g);
    SKY.stars = el('g', {}, g);
    { // 260 ngôi sao gộp thành 4 nét theo độ sáng (nhẹ hơn 260 hình tròn riêng)
      const buckets = [[], [], [], []];
      for (let k = 0; k < 260; k++) {
        const cx = -4200 + rnd() * 8400, cy = -1500 + rnd() * 1650, r = 0.8 + rnd() * 2.2, o = rnd();
        buckets[Math.min(3, Math.floor(o * 4))].push(`M${(cx - r).toFixed(1)} ${cy.toFixed(1)}a${r.toFixed(2)} ${r.toFixed(2)} 0 1 0 ${(2 * r).toFixed(2)} 0a${r.toFixed(2)} ${r.toFixed(2)} 0 1 0 ${(-2 * r).toFixed(2)} 0Z`);
      }
      buckets.forEach((b, i) => b.length && el('path', { d: b.join(''), fill: '#fff', opacity: (0.25 + (i + 0.5) * 0.15).toFixed(3) }, SKY.stars));
    }
    SKY.moon = el('g', { transform: 'translate(-1050,-150)' }, g);
    softBlob('circle', { cx: 0, cy: 0, r: 120, fill: '#fff1c4', opacity: 0.12 }, 10, SKY.moon);
    el('circle', { cx: 0, cy: 0, r: 40, fill: '#fff6dc', opacity: 0.95 }, SKY.moon);
    SKY.sun = el('g', { transform: 'translate(900,-200)', opacity: 0 }, g);
    softBlob('circle', { cx: 0, cy: 0, r: 190, fill: '#ffd36b', opacity: 0.25 }, 10, SKY.sun);
    el('circle', { cx: 0, cy: 0, r: 56, fill: '#fff3c4' }, SKY.sun);
    el('circle', { cx: 0, cy: 0, r: 46, fill: '#ffe08a' }, SKY.sun);
    SKY.clouds = el('g', { opacity: 0 }, g);
    [[-2200, -260, 1.4], [-700, -330, 1], [600, -120, 1.2], [2000, -300, 1.5], [-1500, 40, 0.8], [1400, 60, 0.9]].forEach(([x, y, k]) => {
      const c = el('g', { transform: `translate(${x},${y}) scale(${k})`, class: 'cloud' }, SKY.clouds);
      [[0, 0, 90, 36], [70, -18, 70, 40], [140, 0, 80, 32], [-70, 6, 60, 26]].forEach(([cx, cy, rx, ry]) => el('ellipse', { cx, cy, rx, ry, fill: '#ffffff', opacity: 0.85 }, c));
    });
    // hai lớp núi
    const ridge = (y0, amp, step, fill, rim) => {
      let d = `M-5200,${y0 + 700} L-5200,${y0}`;
      let x = -5200;
      const tops = [];
      while (x < 5200) {
        const w = step * (0.7 + rnd() * 0.8), h = amp * (0.45 + rnd() * 0.55);
        const px = x + w * (0.4 + rnd() * 0.2), py = y0 - h;
        d += ` Q${(x + px) / 2},${(y0 + py) / 2 + h * 0.18} ${px.toFixed(0)},${py.toFixed(0)} Q${((px + x + w) / 2).toFixed(0)},${((y0 + py) / 2 + h * 0.22).toFixed(0)} ${(x + w).toFixed(0)},${(y0 - amp * 0.08 * rnd()).toFixed(0)}`;
        tops.push([px, py, w, h]);
        x += w;
      }
      d += ` L5200,${y0 + 700} Z`;
      el('path', { d, fill }, g);
      if (rim) tops.forEach(([px, py, w, h]) => el('path', { d: `M${px},${py} Q${px - w * 0.12},${py + h * 0.2} ${px - w * 0.2},${py + h * 0.36} Q${px - w * 0.05},${py + h * 0.22} ${px + w * 0.02},${py + h * 0.3} Q${px + w * 0.06},${py + h * 0.12} ${px},${py} Z`, fill: '#dfeaff', opacity: 0.55 }, g));
    };
    ridge(250, 430, 760, 'url(#g-mtn1)', true);
    // quầng sáng vàng sau toà KINGALAN
    el('ellipse', { cx: 0, cy: 120, rx: 1600, ry: 520, fill: 'url(#g-aura)' }, g);
    ridge(330, 210, 520, 'url(#g-mtn2)', false);
    // đèn thành phố xa xa dưới chân núi
    for (let k = 0; k < 90; k++) el('circle', { cx: -3600 + rnd() * 7200, cy: 330 + rnd() * 50, r: 1.2 + rnd() * 1.6, fill: '#ffd98a', opacity: 0.35 + rnd() * 0.5 }, g);
    // vách đá + thác nước + chùa (góc phải phía sau)
    el('path', { d: 'M1040,420 L1100,90 L1230,10 L1420,40 L1540,160 L1600,420 Z', fill: '#16233a' }, g);
    el('path', { d: 'M1100,90 L1230,10 L1420,40 L1360,80 L1230,60 Z', fill: '#2a3d5e' }, g);
    const fall = el('g', { class: 'waterfall' }, g);
    [[1270, 18], [1318, 14], [1360, 10]].forEach(([x, w]) => el('rect', { x, y: 60, width: w, height: 360, fill: '#cfe9ff', opacity: 0.75 }, fall));
    softBlob('ellipse', { cx: 1320, cy: 420, rx: 120, ry: 26, fill: '#e6f4ff', opacity: 0.35 }, 3, g);
    // chùa
    const pg = el('g', { transform: 'translate(1470,40)' }, g);
    [[0, 70, 46], [-26, 54, 36], [-48, 40, 26]].forEach(([y, w, h]) => {
      el('rect', { x: -w * 0.42, y: y - h * 0.55, width: w * 0.84, height: h * 0.55, fill: '#3a1d14' }, pg);
      el('rect', { x: -w * 0.32, y: y - h * 0.5, width: w * 0.64, height: h * 0.35, fill: '#ffcf6a', opacity: 0.85 }, pg);
      el('path', { d: `M${-w * 0.7},${y - h * 0.55} Q0,${y - h * 1.05} ${w * 0.7},${y - h * 0.55} L${w * 0.5},${y - h * 0.62} Q0,${y - h * 0.95} ${-w * 0.5},${y - h * 0.62} Z`, fill: '#b8862b' }, pg);
    });
    // mặt hồ phủ quanh khuôn viên
    el('rect', { x: -5200, y: 300, width: 10400, height: 3200, fill: 'url(#g-water)' }, g);
    const ripples = el('g', { stroke: '#7fb6e6', 'stroke-width': 1.4, opacity: 0.18, 'stroke-linecap': 'round' }, g);
    for (let k = 0; k < 120; k++) { const x = -3600 + rnd() * 7200, y = 360 + rnd() * 1900, w = 20 + rnd() * 60; el('line', { x1: x, y1: y, x2: x + w, y2: y }, ripples); }
    // ánh vàng phản chiếu dưới nước quanh mép khuôn viên
    [[-1440, 760], [1440, 760], [0, 1480], [-720, 1120], [720, 1120]].forEach(([x, y]) => el('ellipse', { cx: x, cy: y + 40, rx: 520, ry: 120, fill: 'url(#g-water-glow)' }, g));
  })();

  // =====================================================================
  // NỀN KHUÔN VIÊN
  // =====================================================================
  (function ground() {
    const g = layerBase;
    { const sh = pts([[0, 0, -0.9], [W, 0, -0.9], [W, D, -0.9], [0, D, -0.9]]); [[14, 0.2], [24, 0.2], [34, 0.16], [44, 0.1]].forEach(([dy, o]) => el('polygon', { points: sh, fill: '#000', opacity: o, transform: `translate(0,${dy})` }, g)); }
    box(g, 0, 0, -0.7, W, D, 0.7, '#b9a37f', { top: 'url(#g-ground)', left: '#6d5b43', right: '#54452f', solid: false });
    // gạch lát
    const lines = el('g', { stroke: '#a8916c', 'stroke-width': 1.2, opacity: 0.35 }, g);
    for (let x = 2; x < W; x += 2) { const [a, b] = iso(x, 0), [c, d] = iso(x, D); el('line', { x1: a, y1: b, x2: c, y2: d }, lines); }
    for (let y = 2; y < D; y += 2) { const [a, b] = iso(0, y), [c, d] = iso(W, y); el('line', { x1: a, y1: b, x2: c, y2: d }, lines); }
    // ánh đèn ấm hắt lên sân
    [[23, 23, 12], [12, 12, 7], [6, 27, 6], [27, 6, 6], [34, 20, 6], [20, 34, 6], [35, 34, 5], [16, 30, 4], [30, 16, 4]].forEach(([x, y, r]) => {
      const [cx, cy] = iso(x, y);
      el('ellipse', { cx, cy, rx: r * TW / 2, ry: r * TH / 2, fill: 'url(#g-shine)' }, g);
    });
    // viền vàng mép khuôn viên
    goldLine(g, [[0, D, 0], [W, D, 0], [W, 0, 0]], 2.2);
    goldLine(g, [[0, D, -0.7], [W, D, -0.7], [W, 0, -0.7]], 1.2);
    // lối đi phát sáng nối các khu
    goldLine(g, [[16, 1], [16, 16], [1, 16]], 1);
    goldLine(g, [[30, 11.5], [30, 30], [11.5, 30]], 1);
  })();

  function goldLine(parent, list, width = 3) {
    const p = list.map((q) => iso(q[0], q[1], q[2] || 0).map((n) => n.toFixed(1)).join(',')).join(' ');
    softStroke('polyline', { points: p, fill: 'none', stroke: '#ffcf5a', 'stroke-width': width * 2.6, opacity: 0.42, 'stroke-linejoin': 'round' }, parent);
    el('polyline', { points: p, fill: 'none', stroke: '#ffe7a3', 'stroke-width': width * 0.7, 'stroke-linejoin': 'round' }, parent);
  }

  // =====================================================================
  // ĐỒ VẬT
  // =====================================================================
  function plant(parent, x, y, size = 1, opt = {}) {
    const g = el('g', { class: 'plant' }, parent);
    const ps = 0.26 * size;
    box(g, x - ps, y - ps, 0, ps * 2, ps * 2, 0.4 * size, opt.pot || '#1b1d22', { top: '#3b2a1e', solid: opt.solid !== false });
    const [cx, cy] = iso(x, y, 0.4 * size);
    const r = 10 * size;
    const leaves = el('g', { class: 'leaves' }, g);
    leaves.style.animationDelay = (-(x + y) % 4).toFixed(2) + 's';
    const blobs = [[0, -1.1, 0.9], [-0.75, -0.6, 0.75], [0.75, -0.6, 0.75], [0, -0.2, 0.7], [-0.4, -1.6, 0.6], [0.45, -1.55, 0.6]];
    const cols = [C.green1, C.green2, C.green3, C.green2, C.green4, C.green3];
    blobs.forEach(([dx, dy, rr], k) => el('circle', { cx: cx + dx * r, cy: cy + dy * r, r: rr * r, fill: cols[k] }, leaves));
    el('circle', { cx: cx - r * 0.3, cy: cy - r * 1.3, r: r * 0.35, fill: '#fff', opacity: 0.12 }, leaves);
    return g;
  }
  /** Cây hoa anh đào (mai/đào) màu hồng như mockup. */
  function cherry(parent, x, y, size = 1) {
    const g = el('g', { class: 'plant' }, parent);
    const [bx, by] = iso(x, y, 0);
    const r = 26 * size;
    el('ellipse', { cx: bx, cy: by, rx: r * 0.9, ry: r * 0.42, fill: '#000', opacity: 0.25 }, g);
    el('path', { d: `M${bx - 4 * size},${by} C${bx - 6 * size},${by - 40 * size} ${bx + 10 * size},${by - 50 * size} ${bx + 2 * size},${by - 78 * size} L${bx + 8 * size},${by - 78 * size} C${bx + 16 * size},${by - 48 * size} ${bx + 4 * size},${by - 36 * size} ${bx + 5 * size},${by} Z`, fill: '#4a2c22' }, g);
    const leaves = el('g', { class: 'leaves' }, g);
    leaves.style.animationDelay = (-(x * 3 + y) % 5).toFixed(2) + 's';
    const cy = by - 92 * size;
    [[0, 0, 1], [-0.85, 0.25, 0.75], [0.85, 0.2, 0.8], [-0.4, -0.55, 0.7], [0.45, -0.5, 0.72], [0, 0.55, 0.7], [-1.2, 0.7, 0.5], [1.25, 0.7, 0.52]].forEach(([dx, dy, rr], k) => {
      el('circle', { cx: bx + dx * r, cy: cy + dy * r, r: rr * r, fill: [C.pink1, C.pink2, C.pink3, C.pink2, C.pink1, C.pink3, C.pink2, C.pink1][k] }, leaves);
    });
    for (let k = 0; k < 14; k++) el('circle', { cx: bx + (rnd() - 0.5) * r * 2.4, cy: cy + (rnd() - 0.5) * r * 1.6, r: 2.2 * size, fill: '#fff', opacity: 0.8 }, leaves);
    block(x - 0.3, y - 0.3, x + 0.3, y + 0.3);
    return g;
  }
  function bonsai(parent, x, y, size = 1) {
    const g = el('g', { class: 'plant' }, parent);
    box(g, x - 0.35 * size, y - 0.35 * size, 0, 0.7 * size, 0.7 * size, 0.25, '#2a2d35', { top: '#3b2a1e' });
    const [bx, by] = iso(x, y, 0.25);
    el('path', { d: `M${bx - 2},${by} C${bx - 10},${by - 18} ${bx + 12},${by - 22} ${bx + 2},${by - 38} L${bx + 6},${by - 38} C${bx + 16},${by - 22} ${bx - 4},${by - 18} ${bx + 3},${by} Z`, fill: '#4a3226' }, g);
    [[-12, -36, 12], [10, -44, 11], [-2, -54, 10], [14, -28, 8]].forEach(([dx, dy, rr]) => el('ellipse', { cx: bx + dx * size, cy: by + dy * size, rx: rr * size * 1.4, ry: rr * size * 0.7, fill: C.green2 }, g));
    return g;
  }
  function chair(parent, x, y, color = '#22252e', facing = 'front') {
    const g = el('g', {}, parent);
    box(g, x - 0.22, y - 0.22, 0.32, 0.44, 0.44, 0.1, color, { solid: false });
    if (facing === 'front') box(g, x - 0.22, y - 0.3, 0.42, 0.44, 0.08, 0.45, color, { solid: false });
    else box(g, x - 0.22, y + 0.18, 0.42, 0.44, 0.08, 0.45, color, { solid: false });
    return g;
  }
  /** Bàn làm việc nhìn từ phía người xem: màn hình quay về phía người ngồi sau bàn. */
  function desk(parent, x, y, opt = {}) {
    const g = el('g', {}, parent);
    const w = opt.w || 1.4;
    box(g, x - w / 2, y, 0, w, 0.72, 0.68, opt.color || '#f2f0ec', { top: opt.top || '#e6d4b4' });
    // màn hình (mặt sau quay về người xem) + ánh xanh
    box(g, x - 0.05, y + 0.22, 0.68, 0.1, 0.08, 0.16, '#2a2d35', { solid: false });
    box(g, x - 0.33, y + 0.2, 0.82, 0.66, 0.06, 0.42, '#20232b', { solid: false, top: '#2b2f38' });
    const [gx, gy] = iso(x, y + 0.2, 1.05);
    softBlob('ellipse', { cx: gx, cy: gy, rx: 16, ry: 8, fill: '#59c3ff', opacity: 0.22 }, 3, g);
    box(g, x + 0.32, y + 0.45, 0.68, 0.26, 0.16, 0.02, '#cfd3da', { solid: false });
    if (opt.lamp) { const [lx, ly] = iso(x - w / 2 + 0.2, y + 0.3, 0.68); el('rect', { x: lx - 1, y: ly - 14, width: 2, height: 14, fill: '#e7b64a' }, g); el('circle', { cx: lx, cy: ly - 15, r: 4, fill: '#ffe08a' }, g); }
    return g;
  }
  function shelf(parent, x, y, w, d, h, opt = {}) {
    const g = el('g', {}, parent);
    box(g, x, y, 0, w, d, h, opt.color || '#3b2a1e');
    const alongX = w >= d;
    for (let k = 1; k < 4; k++) {
      const z = h * k / 4;
      const a = alongX ? iso(x, y + d, z) : iso(x + w, y, z), b = alongX ? iso(x + w, y + d, z) : iso(x + w, y + d, z);
      el('line', { x1: a[0], y1: a[1], x2: b[0], y2: b[1], stroke: '#c9a25a', 'stroke-width': 1.2, opacity: 0.8 }, g);
      const n = Math.floor((alongX ? w : d) / 0.28);
      for (let i = 0; i < n; i++) {
        const t = (i + 0.3) / n, col = opt.boxes ? ['#c99a5b', '#b5844a', '#d8ae6e'][(i + k) % 3] : ['#d9b45a', '#9b3d3d', '#3d5d9b', '#eaeaea', '#5a8a5a'][(i + k) % 5];
        const [sx, sy] = iso(alongX ? x + t * w : x + w, alongX ? y + d : y + t * d, z);
        if ((i + k) % 3 !== 0 || opt.boxes) el('rect', { x: sx - (opt.boxes ? 4 : 2.5), y: sy - (opt.boxes ? 9 : 11), width: opt.boxes ? 8 : 5, height: opt.boxes ? 8 : 10, fill: col, opacity: 0.95 }, g);
      }
    }
    return g;
  }
  function sofa(parent, x, y, w, d, color = '#d9cbb3', back = 'y0') {
    const g = el('g', {}, parent);
    box(g, x, y, 0, w, d, 0.4, color);
    if (back === 'y0') box(g, x, y, 0.4, w, 0.25, 0.4, shade(color, 0.92));
    if (back === 'x0') box(g, x, y, 0.4, 0.25, d, 0.4, shade(color, 0.92));
    return g;
  }
  function lantern(parent, x, y, h = 0.9) {
    const g = el('g', {}, parent);
    box(g, x - 0.08, y - 0.08, 0, 0.16, 0.16, h, '#2a2d35');
    box(g, x - 0.17, y - 0.17, h, 0.34, 0.34, 0.34, '#f4c45a', { top: '#3a2a12', left: '#ffe3a0', right: '#f0b54a', solid: false });
    const [cx, cy] = iso(x, y, h + 0.17);
    el('circle', { cx, cy, r: 22, fill: 'url(#g-lamp)', class: 'lamp-glow' }, g);
    return g;
  }
  function wallScreen(parent, plane, x, y, z, w, h, kind) {
    const p = plane === 'x' ? planeX(parent, x, y, z) : planeY(parent, x, y, z);
    el('rect', { x: -6, y: -6, width: w * 100 + 12, height: h * 100 + 12, rx: 6, fill: '#101218' }, p);
    el('rect', { x: 0, y: 0, width: w * 100, height: h * 100, rx: 3, fill: kind === 'live' ? 'url(#g-live)' : 'url(#g-screen)' }, p);
    const ww = w * 100, hh = h * 100;
    if (kind === 'chart') { // biểu đồ minh hoạ, không ghi số
      [0.35, 0.5, 0.42, 0.65, 0.58, 0.8].forEach((v, k, a) => el('rect', { x: 10 + k * (ww - 20) / a.length, y: hh - 8 - v * (hh - 24), width: (ww - 20) / a.length - 6, height: v * (hh - 24), fill: k === a.length - 1 ? '#ffd36b' : '#d8f0ff', opacity: 0.9 }, p));
    } else if (kind === 'map') {
      el('circle', { cx: ww * 0.3, cy: hh * 0.5, r: hh * 0.3, fill: 'none', stroke: '#d8f0ff', 'stroke-width': 4 }, p);
      el('path', { d: `M${ww * 0.3},${hh * 0.5} L${ww * 0.3},${hh * 0.2} A${hh * 0.3},${hh * 0.3} 0 0 1 ${ww * 0.3 + hh * 0.28},${hh * 0.6} Z`, fill: '#ffd36b' }, p);
      el('polyline', { points: `${ww * 0.55},${hh * 0.8} ${ww * 0.65},${hh * 0.5} ${ww * 0.75},${hh * 0.62} ${ww * 0.9},${hh * 0.25}`, fill: 'none', stroke: '#9effa8', 'stroke-width': 4 }, p);
    } else if (kind === 'live') {
      el('rect', { x: 10, y: 10, width: 56, height: 24, rx: 4, fill: '#ff2d55' }, p);
      txt(p, 18, 28, 'LIVE', { 'font-size': 17, 'font-weight': 800, fill: '#fff' });
    } else if (kind === 'design') {
      el('circle', { cx: ww * 0.3, cy: hh * 0.5, r: hh * 0.28, fill: '#ffd36b' }, p);
      el('rect', { x: ww * 0.5, y: hh * 0.25, width: ww * 0.35, height: hh * 0.5, rx: 6, fill: '#ff8fb1' }, p);
    }
    return p;
  }
  function glassWall(parent, ax, ay, bx, by, h) {
    const g = el('g', { class: 'glass' }, parent);
    poly(g, [[ax, ay, 0], [bx, by, 0], [bx, by, h], [ax, ay, h]], 'url(#g-glass)', { stroke: 'rgba(255,230,170,.25)', 'stroke-width': 0.6 });
    const len = Math.hypot(bx - ax, by - ay), n = Math.max(1, Math.round(len / 1.6));
    for (let k = 0; k <= n; k++) {
      const t = k / n, px = ax + (bx - ax) * t, py = ay + (by - ay) * t;
      const [x1, y1] = iso(px, py, 0), [x2, y2] = iso(px, py, h);
      el('line', { x1, y1, x2, y2, stroke: '#2d3038', 'stroke-width': 2 }, g);
    }
    const [t1x, t1y] = iso(ax, ay, h), [t2x, t2y] = iso(bx, by, h);
    el('line', { x1: t1x, y1: t1y, x2: t2x, y2: t2y, stroke: '#e7b64a', 'stroke-width': 2.4 }, g);
    const [b1x, b1y] = iso(ax, ay, 0), [b2x, b2y] = iso(bx, by, 0);
    el('line', { x1: b1x, y1: b1y, x2: b2x, y2: b2y, stroke: '#2c313b', 'stroke-width': 3 }, g);
    block(Math.min(ax, bx) - 0.12, Math.min(ay, by) - 0.12, Math.max(ax, bx) + 0.12, Math.max(ay, by) + 0.12);
    return g;
  }
  /** Tường đặc tối có cửa sổ sáng ấm (mặt trong nhìn thấy). side 'y' = tường dọc theo trục x tại y; 'x' = dọc theo trục y tại x. */
  function solidWall(parent, side, a0, a1, at, h) {
    const g = el('g', {}, parent);
    const T = 0.22;
    if (side === 'y') {
      box(g, a0, at - T, 0, a1 - a0, T, h, '#22252f', { left: 'url(#g-wall)', top: '#3a3f4c' });
      const p = planeY(g, a0, at + 0.001, h - 0.35);
      const len = (a1 - a0) * 100, n = Math.max(1, Math.round((a1 - a0) / 1.4));
      for (let k = 0; k < n; k++) {
        const wx = 12 + k * (len - 12) / n, ww = (len - 12) / n - 12;
        el('rect', { x: wx, y: 0, width: ww, height: (h - 1.1) * 100, rx: 3, fill: '#0f1a30' }, p);
        el('rect', { x: wx + 4, y: 4, width: ww - 8, height: (h - 1.1) * 100 - 8, rx: 2, fill: 'url(#g-win)', opacity: 0.22 }, p);
      }
      el('rect', { x: 0, y: -28, width: len, height: 6, fill: '#e7b64a' }, p);
    } else {
      box(g, at - T, a0, 0, T, a1 - a0, h, '#22252f', { right: '#2c303b', top: '#3a3f4c' });
      const p = planeX(g, at + 0.001, a1, h - 0.35);
      const len = (a1 - a0) * 100, n = Math.max(1, Math.round((a1 - a0) / 1.4));
      for (let k = 0; k < n; k++) {
        const wx = 12 + k * (len - 12) / n, ww = (len - 12) / n - 12;
        el('rect', { x: wx, y: 0, width: ww, height: (h - 1.1) * 100, rx: 3, fill: '#0f1a30' }, p);
        el('rect', { x: wx + 4, y: 4, width: ww - 8, height: (h - 1.1) * 100 - 8, rx: 2, fill: 'url(#g-win)', opacity: 0.22 }, p);
      }
      el('rect', { x: 0, y: -28, width: len, height: 6, fill: '#e7b64a' }, p);
    }
    return g;
  }

  // =====================================================================
  // CÁC PHÒNG BAN
  // =====================================================================
  const roomInfo = Object.fromEntries((DATA.rooms || []).map((r) => [r.id, r]));
  // ext: cạnh là tường ngoài (tall = tường cao có cửa sổ, mid = tường vừa). door: cạnh + vị trí cửa. open: khu mở, không tường.
  const ROOMS = [
    { id: 'chienluoc', x: 2, y: 8.5, w: 6.5, d: 6.5, ext: { x0: 'tall' }, door: { side: 'y1', at: 4.6, width: 2 }, floor: '#cfb089' },
    { id: 'ceo', x: 8.5, y: 2, w: 6.5, d: 6.5, ext: { y0: 'tall' }, door: { side: 'x1', at: 4.4, width: 2 }, floor: '#a8835a' },
    { id: 'cfo', x: 8.5, y: 8.5, w: 6.5, d: 6.5, door: { side: 'x1', at: 11.6, width: 2 }, floor: '#c4a47c' },
    { id: 'nhansu', x: 2, y: 17, w: 8, d: 5.5, ext: { x0: 'tall', y0: 'mid' }, door: { side: 'x1', at: 19, width: 2 } },
    { id: 'marketing', x: 2, y: 22.5, w: 8, d: 5.5, ext: { x0: 'tall' }, door: { side: 'x1', at: 24.5, width: 2 } },
    { id: 'kol', x: 2, y: 28, w: 8, d: 5.5, ext: { x0: 'tall' }, door: { side: 'x1', at: 30, width: 2 } },
    { id: 'cskh', x: 2, y: 33.5, w: 8, d: 5.5, ext: { x0: 'tall' }, door: { side: 'x1', at: 35.5, width: 2 } },
    { id: 'tmdt', x: 17, y: 2, w: 5.5, d: 8, ext: { y0: 'tall', x0: 'mid' }, door: { side: 'y1', at: 19, width: 2 } },
    { id: 'media', x: 22.5, y: 2, w: 5.5, d: 8, ext: { y0: 'tall' }, door: { side: 'y1', at: 24.5, width: 2 } },
    { id: 'rd', x: 28, y: 2, w: 5.5, d: 8, ext: { y0: 'tall' }, door: { side: 'y1', at: 30, width: 2 } },
    { id: 'live', x: 33.5, y: 2, w: 5.5, d: 8, ext: { y0: 'tall' }, door: { side: 'y1', at: 35.5, width: 2 }, floor: '#3a2a4f' },
    { id: 'data', x: 31, y: 13, w: 7.5, d: 5, door: { side: 'x0', at: 14.7, width: 2 }, floor: '#2c3a52' },
    { id: 'design', x: 31, y: 18, w: 7.5, d: 5, door: { side: 'x0', at: 19.7, width: 2 } },
    { id: 'khovan', x: 31, y: 25.5, w: 8, d: 6, open: true, floor: '#4b4f58' },
    { id: 'chung', x: 21, y: 32.5, w: 7.5, d: 6, open: true, floor: '#b39a7a' },
    { id: 'thugian', x: 11.5, y: 31.5, w: 7.5, d: 6.5, open: true, floor: '#8a6b4c' },
  ];
  const rooms = [];
  const R = {};
  const roomContains = (d, x, y) => x > d.x && x < d.x + d.w && y > d.y && y < d.y + d.d;
  const shares = (a, b, side) => {
    if (side === 'y0') return Math.abs(b.y + b.d - a.y) < 0.01 && b.x < a.x + a.w - 0.01 && b.x + b.w > a.x + 0.01;
    if (side === 'y1') return Math.abs(a.y + a.d - b.y) < 0.01 && b.x < a.x + a.w - 0.01 && b.x + b.w > a.x + 0.01;
    if (side === 'x0') return Math.abs(b.x + b.w - a.x) < 0.01 && b.y < a.y + a.d - 0.01 && b.y + b.d > a.y + 0.01;
    return Math.abs(a.x + a.w - b.x) < 0.01 && b.y < a.y + a.d - 0.01 && b.y + b.d > a.y + 0.01;
  };

  function buildRoom(def) {
    const key = def.x + def.w / 2 + def.y + def.d / 2;
    const g = drawable(key, 'room');
    g.dataset.room = def.id;
    const room = { def, g, info: roomInfo[def.id] || { name: def.id }, items: [], seats: [] };
    const { x, y, w, d } = def;
    // sàn
    room.floorG = el('g', { class: 'room-floor' }, g);
    box(room.floorG, x, y, 0, w, d, 0.1, def.floor || '#c9ab83', { top: def.floor || 'url(#g-wood)', solid: false });
    const fl = planeZ(room.floorG, x, y, 0.1);
    for (let k = 1; k < w; k++) el('line', { x1: k * 100, y1: 0, x2: k * 100, y2: d * 100, stroke: '#000', 'stroke-width': 1.5, opacity: 0.08 }, fl);
    el('polygon', { class: 'room-outline', points: pts([[x, y, 0.1], [x + w, y, 0.1], [x + w, y + d, 0.1], [x, y + d, 0.1]]), fill: 'none' }, g);
    // tường phía sau (cạnh x0, y0)
    room.back = el('g', {}, g);
    room.content = el('g', {}, g);
    room.front = el('g', {}, g);
    if (!def.open) {
      ['y0', 'x0', 'y1', 'x1'].forEach((side) => {
        const neighbor = ROOMS.some((o) => o !== def && !o.open && shares(def, o, side));
        const front = side === 'x1' || side === 'y1';
        if (front && neighbor) return; // phòng bên cạnh vẽ vách này
        const type = (def.ext || {})[side] || (neighbor ? 'part' : 'glass');
        const parent = front ? room.front : room.back;
        const alongX = side[0] === 'y';
        const at = side === 'y0' ? y : side === 'y1' ? y + d : side === 'x0' ? x : x + w;
        const a0 = alongX ? x : y, a1 = alongX ? x + w : y + d;
        const segs = def.door && def.door.side === side ? [[a0, def.door.at], [def.door.at + def.door.width, a1]] : [[a0, a1]];
        segs.forEach(([s0, s1]) => {
          if (s1 - s0 < 0.05) return;
          if (type === 'tall' || type === 'mid') {
            solidWall(parent, alongX ? 'y' : 'x', s0, s1, at, type === 'tall' ? 3.1 : 2.2);
            if (alongX) block(s0, at - 0.25, s1, at + 0.1); else block(at - 0.25, s0, at + 0.1, s1);
          } else if (alongX) glassWall(parent, s0, at, s1, at, type === 'part' ? 1.35 : 1.05);
          else glassWall(parent, at, s0, at, s1, type === 'part' ? 1.35 : 1.05);
        });
      });
      // cột góc phía trước + dầm vàng
      [[x + w, y + d]].forEach(([px, py]) => box(room.front, px - 0.12, py - 0.12, 0, 0.24, 0.24, 1.3, '#2a2d35', { solid: false, top: '#e7b64a' }));
    } else {
      // khu mở: viền vàng mảnh
      goldLine(room.back, [[x, y, 0.1], [x + w, y, 0.1], [x + w, y + d, 0.1], [x, y + d, 0.1], [x, y, 0.1]], 0.7);
    }
    rooms.push(room);
    R[def.id] = room;
    return room;
  }
  /** Thêm vật vào nội thất phòng (khoá độ sâu = x + y của mép trước). */
  function item(room, key, fn) {
    const g = el('g', {});
    g.dataset.key = key;
    fn(g);
    room.items.push({ key, g });
    return g;
  }
  function flushRoom(room) {
    room.items.sort((a, b) => a.key - b.key).forEach((it) => room.content.appendChild(it.g));
  }
  ROOMS.forEach(buildRoom);

  // số nhân sự thật của từng phòng (để chỉ kê đủ bàn, không bày bàn trống tràn lan)
  const ROOM_COUNT = {};
  (Array.isArray(DATA.staff) ? DATA.staff : []).forEach((s) => { if (s && s.name) { const id = ROOMS.some((r) => r.id === s.room) ? s.room : 'chung'; ROOM_COUNT[id] = (ROOM_COUNT[id] || 0) + 1; } });
  /** Bàn làm việc xếp theo lưới trong phòng; trả về các chỗ ngồi (ghế sau bàn, quay mặt về người xem). */
  function deskGrid(room, cols, rows, opt = {}) {
    const { x, y, w, d } = room.def;
    const used = room.seats.filter((st) => !st.boss).length;
    const need = Math.min(cols * rows, Math.max(opt.min ?? 2, (ROOM_COUNT[room.def.id] || 0) - used - (room.seats.some((st) => st.boss) ? 1 : 0)));
    let made = 0;
    const x0 = opt.x0 ?? x + 1.3, x1 = opt.x1 ?? x + w - 1.6, y0 = opt.y0 ?? y + 1.2, y1 = opt.y1 ?? y + d - 1.4;
    for (let r = 0; r < rows; r++) for (let c = 0; c < cols; c++) {
      if (made++ >= need) return;
      const px = cols === 1 ? (x0 + x1) / 2 : x0 + (x1 - x0) * c / (cols - 1);
      const py = rows === 1 ? (y0 + y1) / 2 : y0 + (y1 - y0) * r / (rows - 1);
      const dy = Math.round(py * 2) / 2 + 0.1; // mép sau bàn
      item(room, px + dy - 0.35, (g) => chair(g, px + 0.1, dy - 0.28, '#22252e', 'front'));
      item(room, px + dy + 0.5, (g) => desk(g, px, dy, opt));
      room.seats.push({ x: px + 0.1, y: dy - 0.22, room: room.def.id });
    }
  }

  // ---- Toà KINGALAN GROUP: khối tháp biển hiệu ----
  (() => {
    const g = drawable(10.5, 'tower');
    box(g, 2, 2, 0, 6.5, 6.5, 4.6, '#1c1f28', { left: 'url(#g-wall)', right: '#262a35', top: '#2d313c' });
    // cửa kính sáng ở hai mặt
    [['y', 2.4, 8.1], ['x', 2.4, 8.1]].forEach(([side, a0, a1]) => {
      const p = side === 'y' ? planeY(g, a0, 8.5 + 0.001, 4.2) : planeX(g, 8.5 + 0.001, a1, 4.2);
      const len = (a1 - a0) * 100;
      for (let k = 0; k < 5; k++) for (let r = 0; r < 3; r++) el('rect', { x: 10 + k * (len - 10) / 5, y: r * 120 + 10, width: (len - 10) / 5 - 12, height: 100, rx: 3, fill: 'url(#g-win)', opacity: 0.55 + ((k + r) % 3) * 0.12 }, p);
      el('rect', { x: 0, y: -8, width: len, height: 8, fill: '#e7b64a' }, p);
    });
    // mái + biển hiệu hình đầu hồi quay về người xem
    goldLine(g, [[2, 8.5, 4.6], [8.5, 8.5, 4.6], [8.5, 2, 4.6]], 1.4);
    const [sx, sy] = iso(8.5, 8.5, 4.4);
    const sg = el('g', { class: 'hq-sign', transform: `translate(${sx},${sy})` }, g);
    el('path', { d: 'M-210,0 L-210,-170 L0,-300 L210,-170 L210,0 Z', fill: 'url(#g-sign)', stroke: '#e7b64a', 'stroke-width': 6, 'stroke-linejoin': 'round' }, sg);
    el('path', { d: 'M-190,-14 L-190,-160 L0,-278 L190,-160 L190,-14 Z', fill: 'none', stroke: '#e7b64a', 'stroke-width': 1.5, opacity: 0.6 }, sg);
    softStroke('path', { d: 'M-210,0 L-210,-170 L0,-300 L210,-170 L210,0 Z', fill: 'none', stroke: '#ffcf5a', 'stroke-width': 16, opacity: 0.35 }, sg);
    // logo chính thức KING ALAN GROUP (bản cho nền tối)
    el('image', { href: DATA.assets.kgLogo || DATA.assets.kaMark, x: -85, y: -208, width: 170, height: 167, preserveAspectRatio: 'xMidYMid meet' }, sg);
  })();

  // ---- Biển hiệu hai cánh nhà (gắn trên đỉnh tường ngoài, quay vào sân) ----
  (() => {
    const g = drawable(2, 'wing-sign');
    const p = planeX(g, 2.001, 23.5, 5.6);
    softStroke('rect', { x: -6, y: -6, width: 532, height: 242, rx: 14, fill: 'none', stroke: '#ffcf5a', 'stroke-width': 18, opacity: 0.35 }, p);
    el('rect', { x: 0, y: 0, width: 520, height: 230, rx: 10, fill: '#fbf8f2', stroke: '#e7b64a', 'stroke-width': 8 }, p);
    el('image', { href: DATA.assets.qpLogo, x: 160, y: 14, width: 200, height: 202, preserveAspectRatio: 'xMidYMid meet' }, p);
    const g2 = drawable(2.1, 'wing-sign');
    const p2 = planeY(g2, 17.8, 2.001, 5.6);
    softStroke('rect', { x: -6, y: -6, width: 652, height: 212, rx: 14, fill: 'none', stroke: '#ffcf5a', 'stroke-width': 18, opacity: 0.35 }, p2);
    el('rect', { x: 0, y: 0, width: 640, height: 200, rx: 10, fill: '#fbf8f2', stroke: '#e7b64a', 'stroke-width': 8 }, p2);
    el('image', { href: DATA.assets.farmLogo, x: 40, y: 58, width: 560, height: 82, preserveAspectRatio: 'xMidYMid meet' }, p2);
    // khung đỡ biển
    [[2, 23.5], [2, 18.3]].forEach(([px, py]) => box(g, px - 0.1, py - 0.1, 3.1, 0.2, 0.2, 0.6, '#2a2d35', { solid: false }));
    [[17.9, 2], [24.1, 2]].forEach(([px, py]) => box(g2, px - 0.1, py - 0.1, 3.1, 0.2, 0.2, 0.6, '#2a2d35', { solid: false }));
  })();

  // ---- Nội thất từng phòng ----
  (() => { // CEO
    const r = R.ceo;
    item(r, 12, (g) => { shelf(g, 9.2, 2.25, 2.8, 0.45, 2.1); shelf(g, 12.4, 2.25, 2.2, 0.45, 2.1); });
    item(r, 0, (g) => { const p = planeZ(g, 9.6, 4.6, 0.11); el('rect', { x: 0, y: 0, width: 420, height: 330, rx: 20, fill: '#7a1f24', opacity: 0.5 }, p); el('rect', { x: 18, y: 18, width: 384, height: 294, rx: 16, fill: 'none', stroke: '#e7b64a', 'stroke-width': 6, opacity: 0.7 }, p); });
    item(r, 11.9 + 3.35, (g) => { chair(g, 11.9, 3.45, '#111318', 'front'); box(g, 11.62, 3.05, 0.42, 0.56, 0.1, 0.8, '#111318', { solid: false }); });
    r.seats.push({ x: 11.9, y: 3.6, room: 'ceo', boss: true });
    item(r, 11.9 + 4.6, (g) => {
      box(g, 10.5, 4.05, 0, 2.9, 1.05, 0.74, '#3d2616', { top: '#6e4a2f', stroke: 'rgba(231,182,74,.6)', sw: 0.8 });
      box(g, 11.55, 4.22, 0.74, 0.66, 0.06, 0.42, '#20232b', { solid: false });
      const [cx, cy] = iso(13, 4.4, 0.74);
      el('ellipse', { cx, cy: cy - 3, rx: 6, ry: 3, fill: '#e7b64a' }, g);
      const [nx, ny] = iso(10.9, 4.6, 0.74);
      el('rect', { x: nx - 9, y: ny - 7, width: 18, height: 6, rx: 1, fill: '#e7b64a' }, g);
    });
    item(r, 9.4 + 7.5, (g) => sofa(g, 9.0, 6.6, 2.4, 1.0, '#e9dcc6', 'y0'));
    item(r, 14.3 + 2.7, (g) => plant(g, 14.3, 2.7, 1.1));
    item(r, 9.1 + 4.4, (g) => { // cờ để bàn
      const [bx, by] = iso(9.1, 4.4, 0); el('rect', { x: bx - 1.2, y: by - 70, width: 2.4, height: 70, fill: 'url(#g-gold)' }, g);
      el('path', { d: `M${bx + 1},${by - 70} l34,4 l0,22 l-34,-4 Z`, fill: 'url(#g-flag)' }, g);
      el('use', { href: '#star5', x: bx + 12, y: by - 64, width: 12, height: 12 }, g);
    });
    flushRoom(r);
  })();
  (() => { // CFO – Tài chính & Kế toán
    const r = R.cfo;
    item(r, 9.4 + 9.6, (g) => shelf(g, 8.85, 8.9, 0.45, 2.6, 2.0, { color: '#2e3442' }));
    item(r, 14.4 + 9.3, (g) => { box(g, 13.9, 8.9, 0, 0.9, 0.8, 1.05, '#3a3f4a', { top: '#4a505c', stroke: 'rgba(231,182,74,.5)', sw: 0.7 }); const [cx, cy] = iso(14.8, 9.3, 0.55); el('circle', { cx, cy, r: 5, fill: 'none', stroke: '#e7b64a', 'stroke-width': 1.8 }, g); });
    item(r, 11.4 + 9.8, (g) => { chair(g, 11.4, 9.85, '#111318', 'front'); box(g, 11.12, 9.45, 0.42, 0.56, 0.1, 0.75, '#111318', { solid: false }); });
    r.seats.push({ x: 11.4, y: 10.0, room: 'cfo', boss: true });
    item(r, 11.4 + 10.9, (g) => desk(g, 11.4, 10.45, { w: 2.2, color: '#3b2a1e', top: '#6e4a2f', lamp: true }));
    deskGrid(r, 2, 1, { x0: 10.3, x1: 12.9, y0: 13, y1: 13, min: 1 });
    item(r, 14.4 + 14.4, (g) => plant(g, 14.4, 14.4, 0.9));
    flushRoom(r);
  })();
  (() => { // Chiến lược & Dự án
    const r = R.chienluoc;
    item(r, 2.3 + 11.6, () => {});
    wallScreen(r.back, 'x', 2.001, 13.8, 2.6, 3.6, 1.4, 'map');
    item(r, 5.2 + 12.2, (g) => { box(g, 3.9, 11.2, 0, 2.6, 1.4, 0.7, '#f2f0ec', { top: '#e6d4b4' }); });
    [[3.6, 11.0], [5.0, 10.9], [6.4, 11.0]].forEach(([cx, cy]) => item(r, cx + cy, (g) => chair(g, cx, cy, '#22252e', 'front')));
    r.seats.push({ x: 3.6, y: 11.05, room: 'chienluoc' }, { x: 5.0, y: 10.95, room: 'chienluoc' }, { x: 6.4, y: 11.05, room: 'chienluoc' });
    item(r, 7.6 + 14.2, (g) => plant(g, 7.6, 14.2, 1));
    flushRoom(r);
  })();
  // Cánh Q.P Cosmétique
  [['nhansu', 3, 2], ['marketing', 3, 2], ['kol', 3, 2], ['cskh', 3, 2]].forEach(([id, cols, rows]) => {
    const r = R[id];
    deskGrid(r, cols, rows);
    item(r, r.def.x + 0.6 + r.def.y + 0.6, (g) => plant(g, r.def.x + 0.6, r.def.y + 0.6, 0.85));
    if (id === 'marketing') wallScreen(r.back, 'x', 2.001, r.def.y + r.def.d - 1, 2.6, 3.4, 1.2, 'chart');
    if (id === 'kol') wallScreen(r.back, 'x', 2.001, r.def.y + r.def.d - 1, 2.6, 3.4, 1.2, 'live');
    if (id === 'nhansu') item(r, 2.6 + 21.6, (g) => shelf(g, 2.3, 18.2, 0.4, 3.0, 1.8));
    flushRoom(r);
  });
  // Cánh ALAN Farm
  [['tmdt', 2, 3], ['media', 2, 3], ['rd', 2, 2]].forEach(([id, cols, rows]) => {
    const r = R[id];
    deskGrid(r, cols, rows, { x0: r.def.x + 1.3, x1: r.def.x + r.def.w - 1.5 });
    if (id === 'tmdt') wallScreen(r.back, 'y', r.def.x + 0.6, 2.001, 2.6, 4.2, 1.3, 'chart');
    if (id === 'media') wallScreen(r.back, 'y', r.def.x + 0.6, 2.001, 2.6, 4.2, 1.3, 'design');
    if (id === 'rd') { // bàn thí nghiệm + lọ mẫu
      item(r, 30.5 + 8.6, (g) => { box(g, 28.6, 8.1, 0, 3.6, 0.8, 0.8, '#e9edf2', { top: '#ffffff' }); for (let k = 0; k < 7; k++) { const [bx, by] = iso(28.9 + k * 0.5, 8.5, 0.8); el('rect', { x: bx - 3, y: by - 14, width: 6, height: 14, rx: 2, fill: ['#9ee6ff', '#ffd36b', '#ff9ec7', '#b4f5a6'][k % 4], opacity: 0.9 }, g); } });
    }
    flushRoom(r);
  });
  (() => { // Studio Livestream
    const r = R.live;
    wallScreen(r.back, 'y', 34, 2.001, 2.7, 4.4, 1.6, 'live');
    item(r, 36 + 5.6, (g) => { box(g, 34.6, 5.2, 0, 2.6, 0.8, 0.75, '#2a1f3a', { top: '#5b3e86', stroke: '#ff4fd8', sw: 1 }); });
    [[35.2, 4.85], [36.6, 4.85]].forEach(([cx, cy]) => { item(r, cx + cy, (g) => chair(g, cx, cy, '#3d2a5a', 'front')); r.seats.push({ x: cx, y: cy + 0.05, room: 'live' }); });
    item(r, 35.9 + 8.4, (g) => { // máy quay + đèn vòng
      const [bx, by] = iso(35.9, 8.4, 0);
      el('line', { x1: bx, y1: by, x2: bx, y2: by - 60, stroke: '#222', 'stroke-width': 3 }, g);
      el('rect', { x: bx - 12, y: by - 74, width: 24, height: 16, rx: 3, fill: '#15171c' }, g);
      const [rx, ry] = iso(38, 7.5, 0);
      el('line', { x1: rx, y1: ry, x2: rx, y2: ry - 70, stroke: '#222', 'stroke-width': 3 }, g);
      el('circle', { cx: rx, cy: ry - 84, r: 16, fill: 'none', stroke: '#fff4f9', 'stroke-width': 5 }, g);
      softBlob('circle', { cx: rx, cy: ry - 84, r: 26, fill: '#ff8fe1', opacity: 0.35 }, 3, g);
    });
    item(r, 0, (g) => { const [cx, cy] = iso(36.2, 6, 0.12); softBlob('ellipse', { cx, cy, rx: 150, ry: 75, fill: '#b14bff', opacity: 0.22 }, 3, g); });
    flushRoom(r);
  })();
  (() => { // Data & AI
    const r = R.data;
    wallScreen(r.back, 'y', 32, 13.001, 2.6, 2.6, 1.2, 'chart');
    wallScreen(r.back, 'y', 34.9, 13.001, 2.6, 2.6, 1.2, 'map');
    deskGrid(r, 3, 1, { x0: 32.6, x1: 37, y0: 15.6, y1: 15.6 });
    item(r, 37.9 + 17.4, (g) => { box(g, 37.6, 16.9, 0, 0.6, 0.6, 1.5, '#1a1d26', { top: '#59c3ff' }); }); // máy chủ
    flushRoom(r);
  })();
  (() => { // Design & Sáng tạo
    const r = R.design;
    deskGrid(r, 3, 1, { x0: 32.6, x1: 37, y0: 20.4, y1: 20.4 });
    item(r, 37.6 + 22.2, (g) => { const [bx, by] = iso(37.6, 22.2, 0); el('path', { d: `M${bx - 14},${by} L${bx},${by - 56} L${bx + 14},${by} M${bx},${by - 56} L${bx},${by}`, stroke: '#7a5a3a', 'stroke-width': 2.5, fill: 'none' }, g); el('rect', { x: bx - 18, y: by - 62, width: 36, height: 28, fill: '#fff', stroke: '#e7b64a' }, g); el('circle', { cx: bx - 4, cy: by - 48, r: 7, fill: '#ff8fb1' }, g); });
    flushRoom(r);
  })();
  (() => { // Kho vận (khu mở)
    const r = R.khovan;
    [[31.6, 26.1], [31.6, 28.1], [31.6, 30.1]].forEach(([sx, sy]) => item(r, sx + 2.4 + sy + 0.5, (g) => shelf(g, sx, sy, 4.6, 0.6, 1.6, { color: '#2e3442', boxes: true })));
    item(r, 37.6 + 27.6, (g) => { // xe nâng
      box(g, 37, 27, 0, 1.1, 0.8, 0.6, '#f2c94c', { top: '#ffd96b' });
      box(g, 37.2, 27.1, 0.6, 0.5, 0.6, 0.6, '#2a2d35', { solid: false, top: '#3a3f4a' });
      box(g, 36.6, 27.1, 0, 0.4, 0.6, 1.2, '#2a2d35', { solid: false });
    });
    [[37.5, 29.6], [36.5, 30.4]].forEach(([bx, by]) => item(r, bx + by, (g) => { box(g, bx, by, 0, 0.7, 0.7, 0.12, '#8a6a44'); box(g, bx + 0.05, by + 0.05, 0.12, 0.6, 0.6, 0.45, '#c99a5b', { top: '#dcb27a' }); }));
    r.seats.push({ x: 37.7, y: 26.2, room: 'khovan', stand: true }, { x: 35.8, y: 31, room: 'khovan', stand: true });
    flushRoom(r);
  })();
  (() => { // Khu làm việc chung
    const r = R.chung;
    deskGrid(r, 3, 2, { x0: 22.4, x1: 26.6, y0: 33.9, y1: 36.6, min: 3 });
    flushRoom(r);
  })();
  (() => { // Khu thư giãn
    const r = R.thugian;
    item(r, 12.3 + 32.6, (g) => sofa(g, 12.2, 32.3, 3.2, 1.0, '#e9dcc6', 'y0'));
    item(r, 13.8 + 34.6, (g) => { box(g, 13.0, 34.0, 0, 1.6, 0.9, 0.4, '#3b2a1e', { top: '#6e4a2f' }); const [cx, cy] = iso(13.8, 34.4, 0.4); el('circle', { cx, cy: cy - 2, r: 4, fill: '#fff' }, g); });
    item(r, 17.4 + 35.2, (g) => { box(g, 16.8, 34.6, 0, 1.2, 1.2, 0.7, '#20232b', { top: '#e7b64a' }); }); // bàn cờ
    item(r, 18.2 + 32.2, (g) => bonsai(g, 18.2, 32.2, 1));
    item(r, 12.2 + 37.3, (g) => plant(g, 12.2, 37.3, 1));
    r.seats.push({ x: 13.0, y: 32.9, room: 'thugian', lounge: true }, { x: 14.6, y: 32.9, room: 'thugian', lounge: true });
    flushRoom(r);
  })();

  // =====================================================================
  // SÂN CHÀO CỜ (trung tâm)
  // =====================================================================
  const PLAZA = { cx: 23, cy: 23, flag: [20.7, 20.7], podium: [22.7, 22.7] };
  const flagParts = {};
  (() => {
    const base = el('g', {}, layerBase);
    // vòng sáng đồng tâm trên nền sân
    const p = planeZ(base, PLAZA.cx - 6.5, PLAZA.cy - 6.5, 0);
    softBlob('circle', { cx: 650, cy: 650, r: 700, fill: '#ffd27a', opacity: 0.18 }, 10, p);
    el('circle', { cx: 650, cy: 650, r: 650, fill: '#f3e7d0', opacity: 0.75 }, p);
    [640, 520, 400, 260].forEach((rr, k) => {
      softStroke('circle', { cx: 650, cy: 650, r: rr, fill: 'none', stroke: '#ffb935', 'stroke-width': 34, opacity: 0.45 }, p);
      el('circle', { cx: 650, cy: 650, r: rr, fill: 'none', stroke: '#ffe7a3', 'stroke-width': k === 0 ? 8 : 5 }, p);
    });
    // bục cột cờ tròn 3 tầng
    const [fx, fy] = PLAZA.flag;
    const g = drawable(fx + fy, 'flag-area');
    [[1.7, 0, '#d8d2c6'], [1.25, 0.16, '#ece6da'], [0.8, 0.32, '#f8f4ec']].forEach(([r, z, col]) => {
      const [cx, cy] = iso(fx, fy, z), [, cy2] = iso(fx, fy, z + 0.16);
      const rx = r * TW / 2 * 1.41, ry = r * TH / 2 * 1.41;
      el('path', { d: `M${cx - rx},${cy2} L${cx - rx},${cy} A${rx},${ry} 0 0 0 ${cx + rx},${cy} L${cx + rx},${cy2} Z`, fill: '#b9b1a3' }, g);
      el('ellipse', { cx, cy: cy2, rx, ry, fill: col, stroke: '#e7b64a', 'stroke-width': 2 }, g);
    });
    block(fx - 1.3, fy - 1.3, fx + 1.3, fy + 1.3);
    const [bx, by] = iso(fx, fy, 0.48), [, ty] = iso(fx, fy, 6.2);
    el('rect', { x: bx - 2.6, y: ty, width: 5.2, height: by - ty, fill: 'url(#g-gold)' }, g);
    el('circle', { cx: bx, cy: ty - 3, r: 5, fill: '#ffe08a' }, g);
    // lá cờ (kéo lên khi chào cờ)
    flagParts.top = ty + 4; flagParts.bottom = by - 70;
    flagParts.g = el('g', { transform: `translate(${bx + 2.6},${flagParts.top})` }, g);
    const wave = el('g', { class: 'flag' }, flagParts.g);
    el('path', { d: 'M0,0 C34,-9 68,9 108,0 L108,70 C68,79 34,61 0,70 Z', fill: 'url(#g-flag)' }, wave);
    el('use', { href: '#star5', x: 34, y: 15, width: 40, height: 40 }, wave);
    // bục phát biểu
    const [px, py] = PLAZA.podium;
    const pg = drawable(px + py + 0.3);
    box(pg, px - 0.35, py - 0.25, 0, 0.7, 0.5, 0.95, '#3b2616', { top: '#6e4a2f', stroke: 'rgba(231,182,74,.7)', sw: 0.8 });
    const pp = planeY(pg, px - 0.25, py + 0.251, 0.85);
    el('circle', { cx: 25, cy: 30, r: 16, fill: '#e7b64a' }, pp);
    txt(pp, 25, 38, 'K', { 'text-anchor': 'middle', 'font-size': 22, 'font-weight': 800, fill: '#2a1c0c' });
  })();

  // ---- Cây, hoa anh đào, đèn lồng, cầu, bậc thềm ----
  [[13.2, 1.2, 1.1], [1.2, 13.5, 1], [16, 13.2, 0.9], [13.3, 16, 0.85], [29.4, 12.2, 0.9], [12.4, 29.4, 0.9], [39, 11.5, 1], [11, 39, 1], [29.6, 30.2, 0.8], [39.2, 33.5, 0.9], [19.6, 39.2, 0.8]].forEach(([x, y, s]) => cherry(drawable(x + y), x, y, s));
  [[28.6, 28.6], [29, 17], [17, 29], [20.2, 30.6], [30.6, 24.5], [16.2, 10.4], [10.4, 16.2]].forEach(([x, y]) => plant(drawable(x + y), x, y, 1.05));
  [[17.6, 17.6], [28.4, 17.6], [17.6, 28.4], [28.4, 28.4], [23, 16.4], [16.4, 23], [29.6, 23], [23, 29.6], [39.4, 24.5], [24.5, 39.4], [39.4, 39.4], [33.6, 38.6], [38.6, 33.6]].forEach(([x, y]) => { const [gx, gy] = iso(x, y); el('ellipse', { cx: gx, cy: gy, rx: 110, ry: 55, fill: 'url(#g-lamp)' }, layerBase); lantern(drawable(x + y), x, y); block(x - 0.15, y - 0.15, x + 0.15, y + 0.15); });
  (() => { // bậc thềm + bảng KINGALAN GROUP ở mũi trước khuôn viên
    const g = drawable(70);
    for (let k = 0; k < 3; k++) box(g, 33 + k * 0.6, 37.4 + k * 0.6 - 0.6, -0.2 - k * 0.2, 4.6 - k * 0.6, 0.6, 0.2, '#b9b1a3', { top: '#d8d2c6', solid: false });
    const p = planeZ(g, 33.6, 34.4, 0.02);
    el('rect', { x: 0, y: 0, width: 300, height: 120, rx: 10, fill: '#0e0f13', stroke: '#e7b64a', 'stroke-width': 6 }, p);
    el('image', { href: DATA.assets.kgLogo || DATA.assets.kaMark, x: 95, y: 6, width: 110, height: 108, preserveAspectRatio: 'xMidYMid meet' }, p);
  })();
  (() => { // cầu gỗ bên trái
    const g = el('g', {}, layerBase);
    const x0 = 4, x1 = 6.2;
    for (let k = 0; k < 10; k++) { const y = 40 + k * 0.6, z = Math.sin(k / 9 * Math.PI) * 0.6 - 0.2; box(g, x0, y, z, x1 - x0, 0.55, 0.1, '#8a5a34', { top: '#b07a48', solid: false }); }
    const rail = (x) => el('polyline', { points: Array.from({ length: 11 }, (_, k) => iso(x, 40 + k * 0.6, Math.sin(k / 10 * Math.PI) * 0.6 + 0.35).map((n) => n.toFixed(1)).join(',')).join(' '), fill: 'none', stroke: '#c48a52', 'stroke-width': 3 }, g);
    rail(x0); rail(x1);
  })();

  // =====================================================================
  // TRANG TRÍ SÂN CHÀO CỜ THEO MÙA / NGÀY: lịch bật tắt nằm ở season.js
  // =====================================================================
  const SEASON = window.KASeason.current();
  window.KASeason.autoRefresh();
  const seasonDecor = { label: null };
  (() => {
    if (!SEASON.kind) return;
    const base = el('g', { class: 'season-base' }, layerBase);
    const ring = planeZ(base, PLAZA.cx - 6.5, PLAZA.cy - 6.5, 0.01);
    const star = (g, cx, cy, r, fill) => el('polygon', { points: Array.from({ length: 10 }, (_, k) => { const a = -Math.PI / 2 + k * Math.PI / 5, rr = k % 2 ? r * 0.45 : r; return `${(cx + Math.cos(a) * rr).toFixed(1)},${(cy + Math.sin(a) * rr).toFixed(1)}`; }).join(' '), fill }, g);
    const bulbs = (cols, n, r) => { for (let k = 0; k < n; k++) { const a = k / n * Math.PI * 2; el('circle', { cx: 650 + Math.cos(a) * r, cy: 650 + Math.sin(a) * r, r: 9, fill: cols[k % cols.length], stroke: '#fff8', 'stroke-width': 2 }, ring); } };
    const gift = (g, x, y, s, col, rib) => {
      box(g, x - 0.2 * s, y - 0.2 * s, 0, 0.4 * s, 0.4 * s, 0.34 * s, col, { solid: false });
      box(g, x - 0.04 * s, y - 0.2 * s, 0.341 * s, 0.08 * s, 0.4 * s, 0.01, rib, { solid: false });
      box(g, x - 0.2 * s, y - 0.04 * s, 0.342 * s, 0.4 * s, 0.08 * s, 0.01, rib, { solid: false });
    };
    const balloons = (cols) => [[19.0, 27.4], [27.6, 27.6]].forEach(([bxw, byw], i) => {
      const bg = drawable(bxw + byw, 'season-balloon');
      const [bx, by] = iso(bxw, byw, 0);
      cols.forEach((c, k) => {
        const dx = (k - 2) * 12, top = by - 110 - (k % 2) * 18;
        el('path', { d: `M${bx},${by} Q${bx + dx * 0.5},${by - 50} ${bx + dx},${top + 18}`, fill: 'none', stroke: '#ffffffaa', 'stroke-width': 1 }, bg);
        el('ellipse', { cx: bx + dx, cy: top, rx: 11, ry: 14, fill: c }, bg);
      });
      gift(bg, bxw + 0.3, byw + 0.3, 0.9, i ? '#2a7bd4' : '#d42a2a', '#ffd34d');
      block(bxw - 0.3, byw - 0.3, bxw + 0.5, byw + 0.5);
    });
    if (SEASON.kind === 'noel') {
      bulbs(['#ff3b3b', '#ffd34d', '#3be37a', '#4db8ff'], 48, 640);
      // tuyết đọng quanh mép sân
      [[0, 0], [1300, 0], [0, 1300], [1300, 1300]].forEach(([cx, cy]) => el('circle', { cx, cy, r: 120, fill: '#ffffff', opacity: 0.85 }, ring));
      const tree = (x, y, sc) => {
        const g = drawable(x + y, 'season-tree');
        const [bx, by] = iso(x, y, 0);
        el('ellipse', { cx: bx, cy: by + 4, rx: 46 * sc, ry: 22 * sc, fill: '#000', opacity: 0.25 }, g);
        box(g, x - 0.28 * sc, y - 0.28 * sc, 0, 0.56 * sc, 0.56 * sc, 0.3 * sc, '#8b1a1a', { top: '#b32626' });
        el('rect', { x: bx - 6 * sc, y: by - 34 * sc, width: 12 * sc, height: 22 * sc, fill: '#5a3a22' }, g);
        const tiers = [[0, 60, 52], [42, 50, 44], [80, 40, 38], [112, 28, 34]];
        tiers.forEach(([dy, w, h], k) => {
          const top = by - 28 * sc - dy * sc - h * sc, bot = by - 28 * sc - dy * sc;
          el('path', { d: `M${bx},${top} L${bx + w * sc},${bot} Q${bx},${bot + 12 * sc} ${bx - w * sc},${bot} Z`, fill: k % 2 ? '#1f7a3a' : '#17652f' }, g);
          el('path', { d: `M${bx},${top} L${bx + w * sc},${bot} Q${bx},${bot + 12 * sc} ${bx},${top} Z`, fill: '#0f4f24', opacity: 0.55 }, g);
          // dây kim tuyến vàng
          el('path', { d: `M${bx - w * sc * 0.82},${bot - h * sc * 0.18} Q${bx},${bot + 4 * sc} ${bx + w * sc * 0.82},${bot - h * sc * 0.18}`, fill: 'none', stroke: '#ffd34d', 'stroke-width': 2.4 * sc }, g);
          // quả châu
          const cols = ['#ff3b3b', '#ffd34d', '#4db8ff', '#ff7ad9', '#ffffff'];
          for (let j = 0; j < 5; j++) {
            const t = (j + 0.5) / 5 - 0.5;
            el('circle', { cx: bx + t * w * sc * 1.6, cy: bot - h * sc * 0.08 + Math.abs(t) * -6 * sc, r: 4.2 * sc, fill: cols[(j + k) % cols.length], stroke: '#0006', 'stroke-width': 0.6 }, g);
          }
        });
        const topY = by - 28 * sc - 112 * sc - 34 * sc;
        el('circle', { cx: bx, cy: topY - 4 * sc, r: 22 * sc, fill: 'url(#g-lamp)' }, g);
        star(g, bx, topY - 4 * sc, 13 * sc, '#ffd34d');
        block(x - 0.5 * sc, y - 0.5 * sc, x + 0.5 * sc, y + 0.5 * sc);
        return { g, topY, bx };
      };
      tree(27.4, 19.0, 1.75);
      tree(19.0, 27.4, 1.4);
      const gg = drawable(27.4 + 19.0 + 0.9);
      gift(gg, 28.5, 20.1, 1.3, '#d42a2a', '#ffd34d'); gift(gg, 27.8, 20.7, 1.1, '#2a7bd4', '#ffffff'); gift(gg, 29.1, 19.4, 1, '#2fa857', '#ff3b3b');
      const gg2 = drawable(19.0 + 27.4 + 0.9);
      gift(gg2, 20.0, 28.4, 1.1, '#ffd34d', '#d42a2a'); gift(gg2, 20.5, 27.7, 1, '#7a3bd4', '#ffd34d');
      // người tuyết
      (() => {
        const x = 27.6, y = 27.6, g = drawable(x + y, 'season-snowman');
        const [bx, by] = iso(x, y, 0);
        el('ellipse', { cx: bx, cy: by + 2, rx: 26, ry: 12, fill: '#000', opacity: 0.2 }, g);
        el('circle', { cx: bx, cy: by - 18, r: 22, fill: '#ffffff', stroke: '#cfe3f5', 'stroke-width': 2 }, g);
        el('circle', { cx: bx, cy: by - 50, r: 15, fill: '#ffffff', stroke: '#cfe3f5', 'stroke-width': 2 }, g);
        el('path', { d: `M${bx - 15},${by - 38} L${bx + 15},${by - 38} L${bx + 12},${by - 32} L${bx - 12},${by - 32} Z`, fill: '#d42a2a' }, g);
        el('rect', { x: bx - 11, y: by - 82, width: 22, height: 18, fill: '#1b1d22' }, g);
        el('rect', { x: bx - 16, y: by - 66, width: 32, height: 4, fill: '#1b1d22' }, g);
        el('circle', { cx: bx - 5, cy: by - 53, r: 1.8, fill: '#1b1d22' }, g); el('circle', { cx: bx + 5, cy: by - 53, r: 1.8, fill: '#1b1d22' }, g);
        el('path', { d: `M${bx},${by - 49} L${bx + 12},${by - 47} L${bx},${by - 46} Z`, fill: '#ff8a1e' }, g);
        [-24, -14].forEach((dy) => el('circle', { cx: bx, cy: by + dy, r: 2.2, fill: '#1b1d22' }, g));
        block(x - 0.35, y - 0.35, x + 0.35, y + 0.35);
      })();
      seasonDecor.label = { at: [30.4, 30.4, 0.1], html: '<span><strong>MERRY CHRISTMAS</strong><small>Giáng sinh an lành · KINGALAN GROUP</small></span>', cls: 'season-label noel' };
      seasonDecor.fall = 'snow';
    } else if (SEASON.kind === 'nam-moi') {
      const year = SEASON.m === 12 ? SEASON.y + 1 : SEASON.y;
      bulbs(['#ffd34d', '#ffffff', '#4db8ff'], 48, 640);
      // bảng năm mới xanh navy, chữ vàng
      const x = 27.4, y = 19.0, g = drawable(x + y, 'season-newyear');
      box(g, x - 0.06, y - 1.9, 0, 0.12, 0.12, 2.6, '#2a2d35', { solid: false });
      box(g, x - 0.06, y + 1.8, 0, 0.12, 0.12, 2.6, '#2a2d35', { solid: false });
      const pb = planeX(g, x + 0.07, y + 2.1, 4.9);
      el('rect', { x: 0, y: 0, width: 420, height: 230, rx: 12, fill: '#0b1f4a', stroke: '#ffd34d', 'stroke-width': 6 }, pb);
      // pháo hoa trên bảng
      [[62, 52, 34, '#ff7ad9'], [362, 56, 38, '#4db8ff'], [212, 30, 20, '#ffd34d']].forEach(([cx, cy, r, c]) => {
        for (let k = 0; k < 12; k++) { const a = k / 12 * Math.PI * 2; el('line', { x1: cx + Math.cos(a) * r * 0.35, y1: cy + Math.sin(a) * r * 0.35, x2: cx + Math.cos(a) * r, y2: cy + Math.sin(a) * r, stroke: c, 'stroke-width': 4, 'stroke-linecap': 'round' }, pb); }
      });
      txt(pb, 210, 150, String(year), { 'text-anchor': 'middle', 'font-size': 116, 'font-weight': 900, fill: '#ffd34d' });
      txt(pb, 210, 202, 'HAPPY NEW YEAR', { 'text-anchor': 'middle', 'font-size': 40, 'font-weight': 800, fill: '#fff' });
      block(x - 0.2, y - 2, x + 0.2, y + 2);
      balloons(['#ffd34d', '#ffffff', '#f5b800', '#4db8ff', '#ffe99a']);
      seasonDecor.label = { at: [30.4, 30.4, 0.1], html: `<span><strong>HAPPY NEW YEAR ${year}</strong><small>Chúc mừng năm mới · KINGALAN GROUP</small></span>`, cls: 'season-label nam-moi' };
      seasonDecor.fall = 'confetti';
    } else if (SEASON.kind === 'tet') {
      bulbs(['#ff2a2a', '#ffd34d'], 40, 640);
      const mai = (x, y, sc, flower) => { // chậu mai vàng / đào hồng
        const g = drawable(x + y, 'season-tree');
        box(g, x - 0.32 * sc, y - 0.32 * sc, 0, 0.64 * sc, 0.64 * sc, 0.42 * sc, '#a3121a', { top: '#5a2a16' });
        const [bx, by] = iso(x, y, 0.42 * sc);
        el('path', { d: `M${bx - 3},${by} C${bx - 16},${by - 30} ${bx + 14},${by - 40} ${bx - 4},${by - 72 * sc} M${bx},${by - 30} C${bx + 18},${by - 40} ${bx + 26},${by - 50} ${bx + 30 * sc},${by - 62 * sc} M${bx - 6},${by - 44} C${bx - 22},${by - 52} ${bx - 30},${by - 58} ${bx - 34 * sc},${by - 70 * sc}`, fill: 'none', stroke: '#4a2c22', 'stroke-width': 4 * sc, 'stroke-linecap': 'round' }, g);
        const pts2 = [[-4, -72], [30, -62], [-34, -70], [12, -52], [-18, -56], [22, -78], [-26, -84], [4, -90], [36, -74], [-40, -60], [-10, -64], [18, -66]];
        pts2.forEach(([dx, dy], k) => {
          const cx = bx + dx * sc, cy = by + dy * sc;
          el('circle', { cx, cy, r: 9 * sc, fill: flower[k % flower.length] }, g);
          el('circle', { cx, cy, r: 2.6 * sc, fill: '#ff8a1e' }, g);
        });
        // bao lì xì treo
        [[-20, -48], [24, -56]].forEach(([dx, dy]) => el('rect', { x: bx + dx * sc - 4, y: by + dy * sc, width: 8 * sc, height: 11 * sc, rx: 1.5, fill: '#e11d2a', stroke: '#ffd34d', 'stroke-width': 1 }, g));
        block(x - 0.45 * sc, y - 0.45 * sc, x + 0.45 * sc, y + 0.45 * sc);
      };
      mai(27.4, 19.0, 1.8, ['#ffd21f', '#ffe066', '#f5b800']);
      mai(19.0, 27.4, 1.5, ['#ff9ec7', '#ffc2dc', '#f27aae']);
      mai(27.6, 27.6, 1.3, ['#ffd21f', '#ffe066', '#f5b800']);
      // đèn lồng đỏ trên cột
      [[17.2, 20.2], [20.2, 17.2], [25.2, 17.4], [17.4, 25.2]].forEach(([x, y]) => {
        const g = drawable(x + y, 'season-lantern');
        box(g, x - 0.05, y - 0.05, 0, 0.1, 0.1, 2.3, '#3a2a12', { solid: false });
        const [cx, cy] = iso(x, y, 2.0);
        el('ellipse', { cx, cy, rx: 15, ry: 18, fill: '#e11d2a', stroke: '#ffd34d', 'stroke-width': 2 }, g);
        el('ellipse', { cx, cy, rx: 6, ry: 18, fill: 'none', stroke: '#ffd34d', 'stroke-width': 1.2, opacity: 0.8 }, g);
        el('rect', { x: cx - 7, y: cy - 21, width: 14, height: 4, fill: '#ffd34d' }, g);
        el('path', { d: `M${cx},${cy + 18} L${cx},${cy + 32}`, stroke: '#ffd34d', 'stroke-width': 2 }, g);
        el('circle', { cx, cy, r: 26, fill: 'url(#g-lamp)' }, g);
        block(x - 0.12, y - 0.12, x + 0.12, y + 0.12);
      });
      seasonDecor.label = { at: [30.4, 30.4, 0.1], html: `<span><strong>CHÚC MỪNG NĂM MỚI</strong><small>An khang thịnh vượng · Xuân ${SEASON.m <= 2 ? SEASON.y : SEASON.y + 1}</small></span>`, cls: 'season-label tet' };
    } else if (SEASON.kind === 'sale') {
      bulbs(['#ff5a1f', '#ffd34d', '#ffffff'], 48, 640);
      const g = drawable(27.4 + 19.0, 'season-sale');
      const x = 27.4, y = 19.0;
      box(g, x - 0.06, y - 1.9, 0, 0.12, 0.12, 2.6, '#2a2d35', { solid: false });
      box(g, x - 0.06, y + 1.8, 0, 0.12, 0.12, 2.6, '#2a2d35', { solid: false });
      const pb = planeX(g, x + 0.07, y + 2.1, 4.9);
      el('rect', { x: 0, y: 0, width: 420, height: 230, rx: 12, fill: '#ff5a1f', stroke: '#ffd34d', 'stroke-width': 6 }, pb);
      txt(pb, 210, 120, `${SEASON.d}.${SEASON.m}`, { 'text-anchor': 'middle', 'font-size': 112, 'font-weight': 900, fill: '#fff' });
      txt(pb, 210, 196, 'SIÊU SALE', { 'text-anchor': 'middle', 'font-size': 56, 'font-weight': 800, fill: '#ffe066' });
      block(x - 0.2, y - 2, x + 0.2, y + 2);
      balloons(['#ff3b3b', '#ffd34d', '#4db8ff', '#ff7ad9', '#3be37a']);
      const big = SEASON.m === 11 || SEASON.m === 12 || SEASON.m === SEASON.d && [6, 9].includes(SEASON.m);
      seasonDecor.label = { at: [30.4, 30.4, 0.1], html: `<span><strong>${SEASON.d}.${SEASON.m} ${big ? 'SIÊU SALE' : 'SALE'} SÀN</strong><small>TikTok Shop · Shopee · Lazada</small></span>`, cls: 'season-label sale' };
    }
  })();
  // cá koi bơi quanh khuôn viên (chỉ là trang trí)
  const kois = [[-2, 18, 1.8, 0], [20, 42.5, 2.2, 1.7], [42.5, 18, 1.6, 3.1], [44, 38, 2.5, 4.2], [-2.5, 34, 1.4, 5]].map(([x, y, r, ph]) => {
    const g = el('g', {}, layerBack);
    el('ellipse', { cx: 0, cy: 0, rx: 16, ry: 6, fill: '#ff7a3d' }, g);
    el('ellipse', { cx: 4, cy: -1, rx: 6, ry: 3, fill: '#fff' }, g);
    el('path', { d: 'M-14,0 L-26,-7 L-24,0 L-26,7 Z', fill: '#ff7a3d' }, g);
    return { g, x, y, r, ph };
  });

  // =====================================================================
  // NHÂN SỰ THẬT -> NHÂN VẬT CHIBI
  // =====================================================================
  const STAFF = Array.isArray(DATA.staff) ? DATA.staff.filter((s) => s && s.name) : [];
  const ME_USER = (DATA.user || {}).username || '';
  let checkins = DATA.checkins && typeof DATA.checkins === 'object' && !Array.isArray(DATA.checkins) ? DATA.checkins : {};
  const isLead = (s) => /trưởng|giám đốc|ceo|cfo|quản lý|leader|director/i.test(s.position || '') || s.code === 'KA000';
  const SHIRTS = ['#f7f8fb', '#f7f8fb', '#eef3ff', '#fff6ea'];
  const HAIRS = ['#231b17', '#2f221b', '#3a2a20', '#1b1716', '#4a3326'];
  const esc = (s) => String(s ?? '').replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
  const hashOf = (s) => { let h = 0; for (const ch of String(s)) h = (h * 31 + ch.charCodeAt(0)) >>> 0; return h; };

  /** Vẽ 1 tư thế chibi. pose: 'stand' | 'back' | 'sit'. */
  function drawPose(parent, pose, look) {
    const g = el('g', { class: 'pose pose-' + pose }, parent);
    const sit = pose === 'sit', back = pose === 'back';
    const top = sit ? -4 : -14;
    if (!sit) {
      el('ellipse', { cx: 0, cy: 0, rx: 9, ry: 3.6, fill: 'rgba(0,0,0,.32)' }, g);
      const legL = el('g', { class: 'leg leg-l' }, g), legR = el('g', { class: 'leg leg-r' }, g);
      el('rect', { x: -5.2, y: -15, width: 4.4, height: 14, rx: 2, fill: look.pants }, legL);
      el('rect', { x: 0.8, y: -15, width: 4.4, height: 14, rx: 2, fill: look.pants }, legR);
      el('ellipse', { cx: -3, cy: -1, rx: 3.2, ry: 1.7, fill: '#0c0c0e' }, legL);
      el('ellipse', { cx: 3, cy: -1, rx: 3.2, ry: 1.7, fill: '#0c0c0e' }, legR);
    } else {
      el('rect', { x: -6, y: -6, width: 12, height: 6, rx: 2.5, fill: look.pants }, g);
    }
    const body = el('g', { class: 'npc-body' }, g);
    const arm = look.suit ? shade(look.suit, 0.85) : shade(look.shirt, 0.88);
    el('rect', { x: -10.6, y: top - 17, width: 4.8, height: 14, rx: 2.4, fill: arm, class: 'arm arm-l' }, body);
    el('rect', { x: 5.8, y: top - 17, width: 4.8, height: 14, rx: 2.4, fill: arm, class: 'arm arm-r' }, body);
    el('circle', { cx: -8.2, cy: top - 3.5, r: 2.2, fill: C.skin }, body);
    el('circle', { cx: 8.2, cy: top - 3.5, r: 2.2, fill: C.skin }, body);
    el('rect', { x: -8.2, y: top - 19, width: 16.4, height: 18.5, rx: 6, fill: look.suit || look.shirt }, body);
    if (!back) {
      if (look.suit) {
        el('polygon', { points: `-3.4,${top - 19} 3.4,${top - 19} 0,${top - 11}`, fill: C.shirt }, body);
        el('polygon', { points: `-1,${top - 17.5} 1,${top - 17.5} 1.4,${top - 11.5} 0,${top - 10} -1.4,${top - 11.5}`, fill: look.tie }, body);
      } else {
        el('path', { d: `M-3.6,${top - 19} L0,${top - 15} L3.6,${top - 19}`, stroke: '#c9ccd4', 'stroke-width': 1, fill: 'none' }, body);
        el('rect', { x: 2.2, y: top - 14, width: 3.6, height: 4.4, rx: 0.8, fill: '#e7b64a' }, body); // thẻ tên vàng
      }
    }
    const hy = top - 30;
    if (look.female) el('path', { d: `M-11.5,${hy - 2} Q-13,${hy + 14} -8,${hy + 15} L8,${hy + 15} Q13,${hy + 14} 11.5,${hy - 2} Z`, fill: look.hair }, body);
    el('circle', { cx: 0, cy: hy, r: 11, fill: C.skin }, body);
    if (back) {
      el('circle', { cx: 0, cy: hy - 0.6, r: 11.3, fill: look.hair }, body);
      if (look.female) el('circle', { cx: 0, cy: hy - 9, r: 4, fill: look.hair }, body);
    } else {
      el('path', { d: `M-11.4,${hy + 1} C-12.4,${hy - 13} 12.4,${hy - 15} 11.4,${hy + 1} C8.6,${hy - 5} 2.4,${hy - 7.4} -3,${hy - 6.2} C-6.4,${hy - 5.2} -9.4,${hy - 3} -11.4,${hy + 1}Z`, fill: look.hair }, body);
      el('ellipse', { cx: -3.8, cy: hy + 1.6, rx: 1.4, ry: 1.7, fill: '#24242c' }, body);
      el('ellipse', { cx: 3.8, cy: hy + 1.6, rx: 1.4, ry: 1.7, fill: '#24242c' }, body);
      el('circle', { cx: -3.4, cy: hy + 1, r: 0.5, fill: '#fff' }, body);
      el('circle', { cx: 4.2, cy: hy + 1, r: 0.5, fill: '#fff' }, body);
      el('ellipse', { cx: -6.4, cy: hy + 4.8, rx: 1.9, ry: 1, fill: '#f3a3a3', opacity: 0.6 }, body);
      el('ellipse', { cx: 6.4, cy: hy + 4.8, rx: 1.9, ry: 1, fill: '#f3a3a3', opacity: 0.6 }, body);
      el('path', { d: `M-1.8,${hy + 5.4} Q0,${hy + 6.9} 1.8,${hy + 5.4}`, stroke: '#9a5a4a', 'stroke-width': 0.9, fill: 'none', 'stroke-linecap': 'round' }, body);
      if (look.glasses) { el('circle', { cx: -3.8, cy: hy + 1.6, r: 2.6, fill: 'none', stroke: '#222', 'stroke-width': 0.8 }, body); el('circle', { cx: 3.8, cy: hy + 1.6, r: 2.6, fill: 'none', stroke: '#222', 'stroke-width': 0.8 }, body); }
    }
    return g;
  }

  function lookOf(s) {
    const h = hashOf(s.code || s.name);
    const female = s.gender ? /nữ|female|^f$/i.test(s.gender) : /thị|thuý|thủy|thùy|linh|nhi|duyên|my|yến|vy|thảo|hương|lan|trang|ngọc/i.test(String(s.name).split(' ').slice(1).join(' '));
    const ceo = s.code === 'KA000' || s.room === 'ceo';
    const lead = isLead(s);
    return {
      female,
      hair: HAIRS[h % HAIRS.length],
      shirt: SHIRTS[h % SHIRTS.length],
      pants: female && h % 2 ? '#1f2a44' : C.pants,
      suit: ceo ? '#14161d' : lead ? ['#1e2d52', '#2b2f3a', '#1f3b37'][h % 3] : null,
      tie: ceo ? '#e7b64a' : '#b0263a',
      glasses: !female && h % 5 === 2,
    };
  }

  const agents = [];
  function makeAgent(s, opt = {}) {
    const g = el('g', { class: 'npc clickable' + (opt.me ? ' me' : '') });
    g.dataset.key = 0;
    if (opt.me) el('ellipse', { cx: 0, cy: 0, rx: 22, ry: 10, fill: 'none', stroke: '#59c3ff', 'stroke-width': 2.4, class: 'me-ring' }, g);
    const flip = el('g', { class: 'npc-flip' }, g);
    const scale = el('g', { transform: 'scale(1.5)' }, flip);
    const look = lookOf(s);
    drawPose(scale, 'stand', look); drawPose(scale, 'back', look); drawPose(scale, 'sit', look);
    const rod = el('g', { class: 'rod' }, scale); // cần câu (hiện khi đang câu cá)
    el('path', { d: 'M8,-22 L30,-52', stroke: '#6b4a2b', 'stroke-width': 1.6, 'stroke-linecap': 'round' }, rod);
    el('path', { d: 'M30,-52 Q40,-30 44,4', stroke: '#e8eef7', 'stroke-width': 0.5, fill: 'none', opacity: 0.85 }, rod);
    el('circle', { cx: 44, cy: 5, r: 2, fill: '#ff4d4d', stroke: '#fff', 'stroke-width': 0.6, class: 'bobber' }, rod);
    const ripple = el('g', { class: 'swim-ripple' }, g); // gợn nước quanh người đang bơi
    el('ellipse', { cx: 0, cy: 0, rx: 20, ry: 8, fill: 'rgba(120,190,240,.35)', stroke: '#cfe9ff', 'stroke-width': 1.4 }, ripple);
    el('ellipse', { cx: 0, cy: 0, rx: 28, ry: 11, fill: 'none', stroke: '#cfe9ff', 'stroke-width': 0.8, opacity: 0.6, class: 'ring2' }, ripple);
    if (s.online) el('circle', { cx: 15, cy: -84, r: 4.2, fill: '#35d07f', stroke: '#fff', 'stroke-width': 1.2, class: 'npc-online' }, g);
    if (opt.me) {
      const tag = el('g', { transform: 'translate(0,-100)' }, g);
      el('rect', { x: -20, y: -10, width: 40, height: 17, rx: 8.5, fill: '#0b1326', stroke: '#59c3ff', 'stroke-width': 1.2 }, tag);
      txt(tag, 0, 2.6, 'Bạn', { 'text-anchor': 'middle', 'font-size': 10.5, 'font-weight': 700, fill: '#9fdcff' });
    }
    const name = el('g', { class: 'npc-name' }, g);
    const short = String(s.name).trim().split(/\s+/).slice(-2).join(' ');
    const tw = Math.max(36, short.length * 5.6 + 12);
    el('rect', { x: -tw / 2, y: -96, width: tw, height: 14, rx: 7, fill: 'rgba(8,10,16,.85)', stroke: '#e7b64a', 'stroke-width': 0.8 }, name);
    txt(name, 0, -86, short, { 'text-anchor': 'middle', 'font-size': 9, 'font-weight': 700, fill: '#ffe7a3' });
    el('title', {}, g).textContent = s.name + (s.position ? ' · ' + s.position : '');
    const a = { s, g, flip, x: 0, y: 0, path: [], speed: 2.6, state: 'sit', pose: '', seat: null, wait: 0, me: !!opt.me, visitor: !!opt.visitor };
    g._agent = a;
    agents.push(a);
    return a;
  }
  function setPose(a, pose) {
    if (a.pose === pose) return;
    a.pose = pose;
    a.g.dataset.pose = pose;
  }

  // xếp chỗ ngồi: trưởng phòng trước, theo mã nhân sự; thiếu chỗ => khu làm việc chung
  const staffByRoom = {};
  STAFF.forEach((s) => { const id = R[s.room] ? s.room : 'chung'; (staffByRoom[id] = staffByRoom[id] || []).push(s); });
  Object.values(staffByRoom).forEach((list) => list.sort((a, b) => (isLead(b) - isLead(a)) || String(a.code || a.name).localeCompare(String(b.code || b.name))));
  const roomOfStaff = (s) => (R[s.room] ? s.room : 'chung');
  const freeSeats = Object.fromEntries(rooms.map((r) => [r.def.id, r.seats.slice().sort((a, b) => (b.boss ? 1 : 0) - (a.boss ? 1 : 0))]));
  function takeSeat(roomId) {
    const list = freeSeats[roomId] || [];
    return list.shift() || null;
  }
  STAFF.forEach((s) => {
    const a = makeAgent(s, { me: !!ME_USER && s.username === ME_USER });
    const home = roomOfStaff(s);
    a.home = home;
    a.seat = takeSeat(home) || takeSeat('chung') || takeSeat('thugian');
    if (!a.seat) { // hết ghế: đứng ở mép sân
      const k = agents.length;
      a.seat = { x: 18 + (k % 6) * 0.9, y: 30.6 + Math.floor(k / 6) * 0.8, room: 'sanco', stand: true };
    }
    a.x = a.seat.x; a.y = a.seat.y;
    a.state = a.seat.stand || a.seat.lounge ? 'idle' : 'sit';
    setPose(a, a.state === 'sit' ? 'sit' : 'stand');
  });
  let ME = agents.find((a) => a.me) || null;
  if (!ME) { // người đăng nhập chưa gắn hồ sơ nhân sự: nhân vật khách mang tên tài khoản (không phải nhân sự giả)
    ME = makeAgent({ name: DATA.user.name || 'Bạn', position: 'Tài khoản đang đăng nhập', username: ME_USER, code: '', online: true, room: 'sanco' }, { me: true, visitor: true });
    ME.x = 16.6; ME.y = 16.6; ME.state = 'idle'; ME.seat = null; setPose(ME, 'stand');
  }
  ME.speed = 4;

  // ---- Sắp xếp độ sâu ----
  drawables.sort((a, b) => a.key - b.key).forEach((d) => layerObj.appendChild(d.g));
  const dk = (n) => { if (n._k === undefined) { const v = parseFloat(n.dataset.key); n._k = Number.isNaN(v) ? -Infinity : v; } return n._k; };
  function placeDynamic(a) {
    const key = a.x + a.y + (a.pose === 'sit' ? 0 : 0.02);
    const inRoom = rooms.find((r) => roomContains(r.def, a.x, a.y));
    const container = inRoom ? inRoom.content : layerObj;
    const node = a.g;
    node._k = key;
    // chỉ di chuyển nút trong DOM khi thứ tự độ sâu thật sự đổi (tránh dựng lại cây mỗi khung hình)
    const prev = node.previousElementSibling, next = node.nextElementSibling;
    const inOrder = node.parentNode === container && (!prev || dk(prev) <= key) && (!next || dk(next) >= key);
    if (!inOrder) {
      let before = null;
      for (const n of container.children) { if (n !== node && dk(n) > key) { before = n; break; } }
      container.insertBefore(node, before);
    }
    const [sx, sy] = iso(a.x, a.y, a.pose === 'sit' ? 0.42 : a.inWater ? -0.7 : 0);
    node.setAttribute('transform', `translate(${sx.toFixed(1)},${sy.toFixed(1)})`);
  }
  agents.forEach(placeDynamic);

  const marker = el('g', { class: 'move-marker', opacity: 0 }, layerFx);
  el('ellipse', { cx: 0, cy: 0, rx: 22, ry: 11, fill: 'rgba(89,195,255,.18)', stroke: '#59c3ff', 'stroke-width': 2 }, marker);
  el('ellipse', { cx: 0, cy: 0, rx: 10, ry: 5, fill: '#59c3ff', opacity: 0.6 }, marker);

  // =====================================================================
  // NHÃN HTML (tên phòng, sự kiện chào cờ)
  // =====================================================================
  const labels = [];
  // desk: vị trí riêng cho máy tính [x, y, z, góc, ô giữa sân cho điện thoại]. Góc = góc của nhãn chạm vào điểm neo, để nhãn nằm hẳn ra ngoài khuôn viên:
  // br/bl: ngồi trên đỉnh tường sau, vươn ra trái/phải · tr/tl: dưới mép sân trước, vươn ra trái/phải · bc: giữa, phía trên điểm neo.
  const CORNER = { br: ['-100%', '-100%', '100% 100%'], bl: ['0%', '-100%', '0% 100%'], tr: ['-100%', '0%', '100% 0%'], tl: ['0%', '0%', '0% 0%'], bc: ['-50%', '-100%', '50% 100%'] };
  function addLabel(wx, wy, wz, html, cls, onClick, desk) {
    const n = document.createElement(onClick ? 'button' : 'div');
    if (onClick) n.type = 'button';
    n.className = 'olabel ' + (cls || '');
    n.innerHTML = html;
    if (onClick) n.addEventListener('click', (e) => { e.stopPropagation(); onClick(); });
    labelsEl.appendChild(n);
    const [x, y] = iso(wx, wy, wz);
    const l = { n, x, y };
    if (desk) { const [dx, dy] = iso(desk[0], desk[1], desk[2]); l.desk = { x: dx, y: dy, c: desk[3], my: desk[4] ? iso(desk[4], desk[4], 0)[1] : dy }; n.classList.add('at-' + desk[3]); }
    labels.push(l);
    return n;
  }
  const LABEL_AT = {
    chienluoc: [5.2, 13.6, 2.6], ceo: [13.6, 5.2, 3.4], cfo: [13.2, 12.6, 2.2], nhansu: [7.6, 19.8, 2.4], marketing: [7.6, 25.3, 2.4], kol: [7.6, 30.8, 2.4], cskh: [7.6, 36.3, 2.4],
    tmdt: [19.8, 7.6, 2.4], media: [25.3, 7.6, 2.4], rd: [30.8, 7.6, 2.4], live: [36.3, 7.6, 2.6], data: [34.8, 16.4, 2.2], design: [34.8, 21.4, 2.2],
    khovan: [35, 30, 1.8], chung: [24.8, 36.6, 1.4], thugian: [15.2, 35.4, 1.4],
  };
  // Máy tính: nhãn xếp quanh viền khuôn viên, không đè lên phòng và nhân vật.
  const LABEL_DESK = {
    chienluoc: [2, 9.6, 3.1, 'br'], nhansu: [2, 20.4, 5.85, 'br'], marketing: [2, 25.25, 3.1, 'br'], kol: [2, 30.75, 3.1, 'br'], cskh: [2, 36.25, 3.1, 'br'],
    ceo: [9.6, 2, 3.1, 'bl'], tmdt: [20.4, 2, 5.85, 'bl'], media: [25.25, 2, 3.1, 'bl'], rd: [30.75, 2, 3.1, 'bl'], live: [36.25, 2, 3.1, 'bl'],
    cfo: [8.7, 8.7, 0, 'bc'], data: [39.6, 16.4, 0, 'tl'], design: [39.6, 21.9, 0, 'tl'], khovan: [39.6, 30, 0, 'tl'],
    thugian: [15.2, 39.6, 0, 'tr'], chung: [24.8, 39.6, 0, 'tr'],
  };
  rooms.forEach((room) => {
    const at = LABEL_AT[room.def.id];
    if (!at) return;
    const sub = room.info.sub ? `<small>${esc(room.info.sub)}</small>` : '';
    room.labelEl = addLabel(at[0], at[1], at[2], `${room.info.iconSvg || ''}<span><b>${esc(room.info.name).replace(/^Phòng /, '<i>Phòng </i>')}</b>${sub}</span>`, 'room-label', () => openRoom(room), LABEL_DESK[room.def.id]);
    room.labelEl.title = room.info.name + (room.info.sub ? ' ' + room.info.sub : '');
    room.labelEl.dataset.room = room.def.id;
  });
  const cer = DATA.ceremony;
  const cerLine = cer ? `${esc(cer.time)} &nbsp;|&nbsp; ${esc(cer.when)}` : 'Chưa đặt lịch · bấm để xem';
  const sanco = { def: { id: 'sanco', x: 17, y: 17, w: 12, d: 12, area: true }, info: roomInfo.sanco || { name: 'Sân chào cờ' }, g: null, seats: [] };
  sanco.labelEl = addLabel(17.4, 17.4, 3.4, `<span class="ev-ico"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="4" width="18" height="18" rx="2"/><path d="M16 2v4M8 2v4M3 10h18M8 14h2M12 14h2M16 14h0M8 18h2M12 18h2"/></svg></span><span><strong>CHÀO CỜ - KHAI TUẦN</strong><small class="ev-time">${cerLine}</small><small class="ev-motto">Đoàn kết - Kỷ luật - Tăng tốc - Bứt phá</small></span>`, 'event-label', () => openRoom(sanco), [29.7, 29.7, 0, 'bc', 26.2]);
  sanco.labelEl.title = 'Chào cờ - Khai tuần: ' + (cer ? `${cer.time} | ${cer.when}` : 'chưa đặt lịch');

  if (seasonDecor.label) { const L = seasonDecor.label; addLabel(L.at[0], L.at[1], L.at[2], L.html, L.cls, null, [33.4, 39.6, 0, 'tr']); }
  if (seasonDecor.fall) { // tuyết / kim tuyến rơi: lớp HTML chạy bằng GPU (không bắt vẽ lại cảnh SVG)
    const sn = document.createElement('div');
    sn.className = 'season-snow ' + seasonDecor.fall;
    sn.setAttribute('aria-hidden', 'true');
    sn.innerHTML = '<i></i><i></i>';
    labelsEl.parentNode.insertBefore(sn, labelsEl);
  }

  // =====================================================================
  // NGÀY / ĐÊM THEO GIỜ THẬT VIỆT NAM + CHIM BAY, CÁ NHẢY
  // =====================================================================
  const hex2rgb = (h) => [1, 3, 5].map((i) => parseInt(h.slice(i, i + 2), 16));
  const mix = (a, b, k) => { const x = hex2rgb(a), y = hex2rgb(b); return '#' + x.map((v, i) => Math.round(v + (y[i] - v) * k).toString(16).padStart(2, '0')).join(''); };
  // giờ: [trời trên, trời giữa, trời gần núi, chân trời, núi xa đỉnh, núi xa chân, núi gần, nước trên, nước giữa, nước dưới, sao, phủ tối]
  const DAY_KEYS = [
    [0, ['#040916', '#0d1d40', '#26386b', '#4a3f6e', '#7d97c6', '#14203a', '#2c4166', '#123c5e', '#0a2843', '#05162a'], 1, 0.22],
    [4.8, ['#040916', '#0d1d40', '#26386b', '#4a3f6e', '#7d97c6', '#14203a', '#2c4166', '#123c5e', '#0a2843', '#05162a'], 1, 0.22],
    [6, ['#2b3f7a', '#6a6fa8', '#f0a37a', '#ffd29a', '#a9b6d8', '#3a4a70', '#4f6188', '#3d6f9a', '#285a86', '#163c63'], 0.25, 0.08],
    [7.5, ['#3d8de8', '#6fb3f5', '#a9d6ff', '#e4f4ff', '#cfdcf2', '#5e7aa8', '#6f8cb5', '#3a9ad8', '#2378b8', '#145a92'], 0, 0],
    [16.3, ['#3d8de8', '#6fb3f5', '#a9d6ff', '#e4f4ff', '#cfdcf2', '#5e7aa8', '#6f8cb5', '#3a9ad8', '#2378b8', '#145a92'], 0, 0],
    [17.6, ['#334f96', '#b0749c', '#ff9a6b', '#ffcf86', '#c9a9b8', '#4a4a72', '#5a5a86', '#4f6e9e', '#2f5384', '#183a63'], 0.15, 0.06],
    [19, ['#0a1530', '#1d2a58', '#3a3f74', '#6a4f78', '#8090bf', '#1a2440', '#33456b', '#16405f', '#0c2b46', '#06182c'], 0.8, 0.18],
    [24, ['#040916', '#0d1d40', '#26386b', '#4a3f6e', '#7d97c6', '#14203a', '#2c4166', '#123c5e', '#0a2843', '#05162a'], 1, 0.22],
  ];
  const vnHour = () => {
    try {
      const p = Object.fromEntries(new Intl.DateTimeFormat('en-GB', { timeZone: 'Asia/Ho_Chi_Minh', hour12: false, hour: '2-digit', minute: '2-digit' }).formatToParts(new Date()).map((x) => [x.type, x.value]));
      return (parseInt(p.hour, 10) % 24) + parseInt(p.minute, 10) / 60;
    } catch (e) { const d = new Date(); return (d.getUTCHours() + 7) % 24 + d.getUTCMinutes() / 60; }
  };
  const stopsOf = (id) => [...svg.querySelectorAll(`#${id} stop`)];
  const STOPS = { sky: stopsOf('g-sky'), m1: stopsOf('g-mtn1'), m2: stopsOf('g-mtn2'), water: stopsOf('g-water') };
  let dayPhase = '';
  function applyDaylight(hOverride) {
    const h = hOverride ?? vnHour();
    let i = 0; while (i < DAY_KEYS.length - 2 && h >= DAY_KEYS[i + 1][0]) i++;
    const [h0, c0, st0, t0] = DAY_KEYS[i], [h1, c1, st1, t1] = DAY_KEYS[i + 1];
    const k = Math.max(0, Math.min(1, (h - h0) / (h1 - h0 || 1)));
    const c = c0.map((v, j) => mix(v, c1[j], k));
    STOPS.sky.forEach((st, j) => st.setAttribute('stop-color', c[j]));
    if (STOPS.m1[0]) { STOPS.m1[0].setAttribute('stop-color', c[4]); STOPS.m1[STOPS.m1.length - 1].setAttribute('stop-color', c[5]); }
    if (STOPS.m1[1]) STOPS.m1[1].setAttribute('stop-color', mix(c[4], c[5], 0.5));
    if (STOPS.m2[0]) { STOPS.m2[0].setAttribute('stop-color', c[6]); STOPS.m2[1].setAttribute('stop-color', c[5]); }
    STOPS.water.forEach((st, j) => st.setAttribute('stop-color', c[7 + Math.min(j, 2)]));
    const stars = st0 + (st1 - st0) * k, dark = t0 + (t1 - t0) * k;
    SKY.stars.setAttribute('opacity', stars.toFixed(2));
    tint.setAttribute('opacity', dark.toFixed(3));
    const sunUp = h > 5.6 && h < 18.4;
    const sp = Math.max(0, Math.min(1, (h - 5.6) / 12.8)); // 0 mọc .. 1 lặn
    SKY.sun.setAttribute('transform', `translate(${(-1700 + sp * 3400).toFixed(0)},${(260 - Math.sin(sp * Math.PI) * 620).toFixed(0)})`);
    SKY.sun.setAttribute('opacity', sunUp ? Math.min(1, Math.sin(sp * Math.PI) * 3).toFixed(2) : 0);
    SKY.moon.setAttribute('opacity', stars.toFixed(2));
    SKY.clouds.setAttribute('opacity', (1 - stars) * 0.9);
    const phase = h >= 5 && h < 7 ? 'dawn' : h >= 7 && h < 17 ? 'day' : h >= 17 && h < 19 ? 'dusk' : 'night';
    if (phase !== dayPhase) { dayPhase = phase; stage.dataset.daylight = phase; }
  }
  applyDaylight();
  setInterval(() => applyDaylight(), 60000);

  // Chim bay ngang trời + cá nhảy khỏi mặt nước (mỗi 2–3 giây)
  const life = [];
  function spawnBird() {
    const fromLeft = Math.random() < 0.5, y = -150 + Math.random() * 330, n = 2 + Math.floor(Math.random() * 3);
    const g = el('g', { class: 'bird-flock' }, layerLife);
    for (let k = 0; k < n; k++) {
      const b = el('g', { transform: `translate(${k * 60 * (fromLeft ? -1 : 1)},${k * 26 - (k % 2) * 16}) scale(${1.8 + Math.random() * 0.8})` }, g);
      el('path', { d: 'M-16,0 Q-8,-9 0,0 Q8,-9 16,0', fill: 'none', stroke: dayPhase === 'day' ? '#1d2433' : '#e8eef8', 'stroke-width': 2.6, 'stroke-linecap': 'round', class: 'wing', style: `animation-delay:${(-Math.random()).toFixed(2)}s` }, b);
    }
    life.push({ kind: 'bird', g, x: fromLeft ? -1800 : 1800, y, vx: (fromLeft ? 1 : -1) * (380 + Math.random() * 160), t: 0, ttl: 11 });
  }
  const JUMP_SPOTS = [[-3, 24], [-3.5, 33], [-2.5, 15], [44, 6], [44.5, 12], [43.5, 20], [43, 30], [8, 43], [14, 42.5], [2, 43.5], [22, 43], [30, 43]];
  function spawnFish() {
    const [wx, wy] = JUMP_SPOTS[Math.floor(Math.random() * JUMP_SPOTS.length)];
    const [x, y] = iso(wx + Math.random() - 0.5, wy + Math.random() - 0.5, -0.7);
    const g = el('g', { transform: `translate(${x.toFixed(1)},${y.toFixed(1)}) scale(2)` }, layerLife);
    const splash = el('g', { class: 'splash' }, g);
    el('ellipse', { cx: 0, cy: 0, rx: 18, ry: 6, fill: 'none', stroke: '#dff1ff', 'stroke-width': 1.6 }, splash);
    el('ellipse', { cx: 0, cy: 0, rx: 30, ry: 10, fill: 'none', stroke: '#dff1ff', 'stroke-width': 1, opacity: 0.6 }, splash);
    const f = el('g', { class: 'jump-fish' }, g);
    const col = ['#ff7a3d', '#ffffff', '#ffb000', '#f2f2f2'][Math.floor(Math.random() * 4)];
    el('ellipse', { cx: 0, cy: 0, rx: 13, ry: 5.5, fill: col }, f);
    el('ellipse', { cx: 4, cy: -1, rx: 4.5, ry: 2.6, fill: col === '#ffffff' ? '#ff7a3d' : '#fff' }, f);
    el('path', { d: 'M-11,0 L-21,-7 L-19,0 L-21,7 Z', fill: col }, f);
    life.push({ kind: 'fish', g, f, splash, t: 0, ttl: 1.6, dir: Math.random() < 0.5 ? 1 : -1 });
  }
  let nextBird = 1.5, nextFish = 2.2;
  function lifeTick(dt) {
    nextBird -= dt; nextFish -= dt;
    if (nextBird <= 0) { spawnBird(); nextBird = 2 + Math.random(); }
    if (nextFish <= 0) { spawnFish(); nextFish = 2 + Math.random(); }
    for (let i = life.length - 1; i >= 0; i--) {
      const o = life[i]; o.t += dt;
      if (o.kind === 'bird') {
        o.x += o.vx * dt;
        o.g.setAttribute('transform', `translate(${o.x.toFixed(1)},${(o.y + Math.sin(o.t * 2) * 12).toFixed(1)})${o.vx < 0 ? ' scale(-1,1)' : ''}`);
      } else {
        const k = Math.min(1, o.t / 1.1);
        const hgt = Math.sin(k * Math.PI) * 70, dx = (k - 0.5) * 60 * o.dir;
        o.f.setAttribute('transform', `translate(${dx.toFixed(1)},${(-hgt).toFixed(1)}) rotate(${((k - 0.5) * 140 * o.dir).toFixed(0)}) scale(${o.dir},1)`);
        o.f.setAttribute('opacity', k >= 1 ? 0 : 1);
        const sk = o.t < 0.25 ? o.t / 0.25 : o.t > 1 ? (o.t - 1) / 0.25 : 0;
        o.splash.setAttribute('opacity', o.t < 0.25 || (o.t > 1 && o.t < 1.5) ? (1 - (o.t > 1 ? o.t - 1 : o.t) * 2).toFixed(2) : 0);
        o.splash.setAttribute('transform', `scale(${(0.6 + sk * 0.8).toFixed(2)})`);
      }
      if (o.t > o.ttl) { o.g.remove(); life.splice(i, 1); }
    }
  }

  // =====================================================================
  // CAMERA: phóng to / kéo / chụm 2 ngón
  // =====================================================================
  const bounds = { x0: iso(0, D)[0] - 60, x1: iso(W, 0)[0] + 60, y0: -300, y1: iso(W, D)[1] + 50 };
  const cam = { s: 1, tx: 0, ty: 0 };
  let fitS = 1, mobile = false, camAnim = null;
  function fitParams() {
    const r = stage.getBoundingClientRect();
    const bw = bounds.x1 - bounds.x0, bh = bounds.y1 - bounds.y0;
    mobile = r.width < 760;
    if (mobile) {
      const s = r.width / bw * 2.1;
      const [cx, cy] = iso(20, 20);
      return { s, tx: r.width / 2 - cx * s, ty: r.height * 0.45 - cy * s, base: s };
    }
    // phủ kín khung: khuôn viên chiếm hết bề ngang, phần thừa là trời/núi/hồ (không còn khoảng trống)
    // Thấy trọn khuôn viên (từ đỉnh biển toà KINGALAN tới mũi bậc thềm), căn giữa, đứng yên.
    // Thế giới: x từ -1440..1440, y từ khoảng -160 (đỉnh biển hiệu) tới 1500 (mũi trước).
    // Như ảnh CEO gửi: khuôn viên chiếm khoảng 2/3 bề ngang, biển bao quanh, không bị thanh dưới che.
    const availH = r.height - 112; // chừa chỗ thanh công cụ dưới
    const s = Math.min(r.width * (r.width < 1300 ? 0.74 : 0.68) / 2880, availH / 1680);
    const [cx] = iso(20, 20);
    return { s, tx: r.width / 2 - cx * s, ty: Math.max(4, (availH - 1680 * s) / 2) + 165 * s, base: s };
  }
  function fit() {
    const p = fitParams();
    fitS = p.base; cam.s = p.s; cam.tx = p.tx; cam.ty = p.ty; camAnim = null;
    document.getElementById('office')?.classList.toggle('cam-fixed', camFixed());
    apply();
    tuckSchedule();
  }
  // Màn thấp / nhiều lịch: khung lịch đè nhãn phòng thì tự thu về nút "Lịch hôm nay" (người dùng mở lại thì giữ nguyên).
  function tuckSchedule() {
    const w = document.getElementById('schedule-widget'), re = document.getElementById('schedule-reopen');
    if (mobile || !w || !re || w.hidden || w.dataset.kept) return;
    const a = w.getBoundingClientRect();
    const hit = labels.some((l) => { const b = l.n.getBoundingClientRect(); return b.width && b.right > a.left - 4 && b.left < a.right && b.bottom > a.top && b.top < a.bottom + 4; });
    if (hit) { w.hidden = true; re.hidden = false; re.addEventListener('click', () => { w.dataset.kept = '1'; }, { once: true }); }
  }
  function apply() {
    world.setAttribute('transform', `translate(${cam.tx.toFixed(2)},${cam.ty.toFixed(2)}) scale(${cam.s.toFixed(5)})`);
    // Máy tính: chữ co giãn theo khuôn viên (2 phòng liền nhau cách 99*s px), màn nhỏ thì nhãn gọn 1 dòng.
    const compact = !mobile && cam.s < 0.36;
    const ls = mobile ? Math.max(0.55, Math.min(1.05, cam.s / fitS * 0.72 + 0.1)) * 0.7
      : compact ? Math.max(0.8, Math.min(1, cam.s * 3.05)) : Math.min(1.7, cam.s * 2.2);
    labelsEl.classList.toggle('desk', !mobile);
    labelsEl.classList.toggle('compact', compact);
    labelsEl.style.setProperty('--ls', ls.toFixed(3));
    for (const l of labels) {
      const d = mobile && l.n.classList.contains('room-label') ? null : l.desk, [ox, oy, org] = CORNER[d ? d.c : 'bc'], at = d || l;
      l.n.style.transformOrigin = org;
      l.n.style.transform = `translate(${(at.x * cam.s + cam.tx).toFixed(1)}px,${((mobile && d ? d.my : at.y) * cam.s + cam.ty).toFixed(1)}px) translate(${ox},${oy}) scale(var(--ls))`;
    }
    stage.classList.toggle('zoomed', cam.s > fitS * 1.5);
    positionPop();
  }
  function clampScale(s) { return Math.max(fitS * 0.6, Math.min(fitS * 4, s)); }
  function zoomAt(f, px, py) {
    camAnim = null;
    const ns = clampScale(cam.s * f), k = ns / cam.s;
    cam.tx = px - (px - cam.tx) * k; cam.ty = py - (py - cam.ty) * k; cam.s = ns;
    apply();
  }
  /** Đưa camera mượt tới điểm thế giới (x, y) với tỉ lệ zoom so với khung vừa màn hình. */
  // Khung nhìn cố định trên máy tính (theo yêu cầu CEO): không kéo / phóng to bản đồ; điện thoại vẫn kéo + chụm để xem.
  const camFixed = () => !mobile;
  function flyTo(wx, wy, zoom, ms = 900, offX = 0) {
    if (camFixed()) return;
    const r = stage.getBoundingClientRect();
    const s = clampScale(fitS * zoom);
    const [sx, sy] = iso(wx, wy);
    const to = { s, tx: r.width * (0.5 + offX) - sx * s, ty: r.height * (mobile ? 0.3 : 0.5) - sy * s };
    camAnim = { from: { ...cam }, to, t0: performance.now(), ms };
  }
  const toWorld = (px, py) => {
    const sx = (px - cam.tx) / cam.s, sy = (py - cam.ty) / cam.s;
    const a = sx / (TW / 2), b = sy / (TH / 2);
    return [(a + b) / 2, (b - a) / 2];
  };
  const pointers = new Map();
  let drag = null, pinch = null;
  svg.addEventListener('pointerdown', (e) => {
    pointers.set(e.pointerId, { x: e.clientX, y: e.clientY });
    if (pointers.size === 2) {
      const [p1, p2] = [...pointers.values()];
      pinch = { d: Math.hypot(p1.x - p2.x, p1.y - p2.y), s: cam.s, cx: (p1.x + p2.x) / 2, cy: (p1.y + p2.y) / 2, tx: cam.tx, ty: cam.ty };
      drag = { moved: true };
      return;
    }
    if (e.button !== 0) return;
    drag = { x: e.clientX, y: e.clientY, tx: cam.tx, ty: cam.ty, moved: false };
  });
  window.addEventListener('pointermove', (e) => {
    if (pointers.has(e.pointerId)) pointers.set(e.pointerId, { x: e.clientX, y: e.clientY });
    if (pinch && pointers.size === 2 && !camFixed()) {
      const [p1, p2] = [...pointers.values()];
      const r = stage.getBoundingClientRect();
      const ns = clampScale(pinch.s * Math.hypot(p1.x - p2.x, p1.y - p2.y) / pinch.d), k = ns / pinch.s;
      const cx = pinch.cx - r.left, cy = pinch.cy - r.top;
      cam.s = ns; cam.tx = cx - (cx - pinch.tx) * k + ((p1.x + p2.x) / 2 - pinch.cx); cam.ty = cy - (cy - pinch.ty) * k + ((p1.y + p2.y) / 2 - pinch.cy);
      camAnim = null; apply();
      return;
    }
    if (!drag || drag.x === undefined) return;
    const dx = e.clientX - drag.x, dy = e.clientY - drag.y;
    if (!drag.moved && Math.hypot(dx, dy) > 6) { drag.moved = true; if (!camFixed()) stage.classList.add('dragging'); camAnim = null; }
    if (drag.moved && !camFixed()) { cam.tx = drag.tx + dx; cam.ty = drag.ty + dy; apply(); }
  });
  const endPointer = (e) => {
    pointers.delete(e.pointerId);
    if (pointers.size < 2) pinch = null;
    setTimeout(() => { if (!pointers.size) drag = null; }, 0);
    stage.classList.remove('dragging');
  };
  window.addEventListener('pointerup', endPointer);
  window.addEventListener('pointercancel', endPointer);
  stage.addEventListener('wheel', (e) => {
    e.preventDefault();
    if (camFixed()) return;
    const r = stage.getBoundingClientRect();
    zoomAt(e.deltaY < 0 ? 1.12 : 1 / 1.12, e.clientX - r.left, e.clientY - r.top);
  }, { passive: false });
  document.querySelectorAll('[data-zoom]').forEach((b) => b.addEventListener('click', () => {
    const r = stage.getBoundingClientRect();
    if (b.dataset.zoom === 'reset') fit();
    else zoomAt(b.dataset.zoom === 'in' ? 1.25 : 1 / 1.25, r.width / 2, r.height / 2);
  }));
  window.addEventListener('resize', fit);

  // =====================================================================
  // TƯƠNG TÁC: bảng phòng + thẻ nhân viên
  // =====================================================================
  const panel = document.getElementById('room-panel');
  const pop = document.getElementById('npc-pop');
  const toast = (msg) => { const t = document.getElementById('toast'); if (!t) return; t.textContent = msg; t.classList.add('show'); clearTimeout(toast._t); toast._t = setTimeout(() => t.classList.remove('show'), 3200); };
  let popAgent = null;
  const peopleIn = (id) => (id === 'sanco' ? STAFF : STAFF.filter((s) => roomOfStaff(s) === id));
  const initial = (n) => String(n).trim().split(/\s+/).pop().charAt(0).toUpperCase();

  function openRoom(room) {
    const info = room.info;
    panel.querySelector('[data-room-name]').textContent = info.name + (info.sub ? ' ' + info.sub : '');
    panel.querySelector('[data-room-icon]').innerHTML = info.iconSvg || '';
    panel.querySelector('[data-room-desc]').textContent = info.desc || '';
    const inside = peopleIn(room.def.id);
    const online = inside.filter((p) => p.online).length;
    panel.querySelector('[data-room-people]').textContent = !STAFF.length ? 'Chưa có dữ liệu nhân sự'
      : room.def.id === 'thugian' ? 'Khu vực dùng chung'
      : inside.length ? `${inside.length} nhân sự · ${online} đang trực tuyến` : 'Chưa có nhân sự thuộc phòng này';
    const av = panel.querySelector('[data-room-avatars]');
    av.innerHTML = inside.slice(0, 8).map((p) => `<button type="button" class="avatar sm${p.online ? ' on' : ''}" data-focus="${esc(p.code || p.name)}" title="${esc(p.name)} · ${esc([p.position, p.department].filter(Boolean).join(' · '))}">${p.avatar ? `<img src="${esc(p.avatar)}" alt="">` : esc(initial(p.name))}</button>`).join('') + (inside.length > 8 ? `<span class="avatar sm more">+${inside.length - 8}</span>` : '');
    const link = panel.querySelector('[data-room-link]');
    if (room.def.id === 'sanco') link.href = cer ? cer.url : DATA.ceremonyNewUrl;
    else link.href = info.url || '#';
    const locked = room.def.id !== 'sanco' && info.allowed === false; // chưa được cấp quyền phân hệ của phòng
    if (locked) { link.removeAttribute('href'); link.setAttribute('data-noperm', ''); link.title = 'Bạn chưa được cấp quyền mở phòng này'; } else { link.removeAttribute('data-noperm'); link.removeAttribute('title'); }
    link.lastChild && link.firstChild && (link.firstChild.textContent = room.def.id === 'sanco' ? (cer ? 'Xem lịch chào cờ ' : 'Đặt lịch chào cờ ') : locked ? 'Chưa được cấp quyền ' : 'Vào phòng ');
    panel.querySelector('[data-room-flag]').hidden = room.def.id !== 'sanco';
    panel.dataset.room = room.def.id;
    panel.classList.add('open');
    panel.setAttribute('aria-hidden', 'false');
    rooms.forEach((r) => { r.g.classList.toggle('selected', r === room); if (r.labelEl) r.labelEl.classList.toggle('selected', r === room); });
    if (sanco.labelEl) sanco.labelEl.classList.toggle('selected', room === sanco);
    hidePop();
  }
  function closeRoom() {
    panel.classList.remove('open');
    panel.setAttribute('aria-hidden', 'true');
    rooms.forEach((r) => { r.g.classList.remove('selected'); if (r.labelEl) r.labelEl.classList.remove('selected'); });
    if (sanco.labelEl) sanco.labelEl.classList.remove('selected');
  }
  panel.querySelector('[data-close-room]').addEventListener('click', closeRoom);
  panel.querySelector('[data-room-chat]').addEventListener('click', () => { window.location.href = DATA.chatUrl; });
  panel.querySelector('[data-room-meet]').addEventListener('click', () => {
    const info = roomInfo[panel.dataset.room] || {};
    const u = new URL(DATA.meetUrl, window.location.href);
    const name = (info.name || '') + (info.sub ? ' ' + info.sub : '');
    u.searchParams.set('title', 'Họp ' + name);
    u.searchParams.set('attendees', name);
    u.searchParams.set('back', window.location.pathname + window.location.search);
    window.location.href = u.toString();
  });
  panel.querySelector('[data-room-go]').addEventListener('click', () => {
    const id = panel.dataset.room;
    const room = id === 'sanco' ? sanco : R[id];
    if (room) goToRoom(ME, room);
  });
  panel.querySelector('[data-room-flag]').addEventListener('click', () => { closeRoom(); startCeremony(); });
  panel.querySelector('[data-room-avatars]').addEventListener('click', (e) => {
    const b = e.target.closest('[data-focus]');
    if (!b) return;
    const a = agents.find((x) => !x.visitor && (x.s.code || x.s.name) === b.dataset.focus);
    if (a) focusAgent(a);
  });

  function roomPoint(room) {
    const d = room.def;
    if (d.id === 'sanco') return [PLAZA.cx + 1.6 + Math.random() * 2, PLAZA.cy + 1.6 + Math.random() * 2];
    // điểm trống ngẫu nhiên trong phòng
    for (let k = 0; k < 30; k++) {
      const x = d.x + 0.8 + Math.random() * (d.w - 1.6), y = d.y + 0.8 + Math.random() * (d.d - 1.6);
      if (free(Math.floor(x / CELL), Math.floor(y / CELL))) return [x, y];
    }
    return [d.x + d.w / 2, d.y + d.d / 2];
  }
  function goToRoom(a, room) {
    const [x, y] = roomPoint(room);
    walk(a, x, y, { stay: a.me ? Infinity : 8 + Math.random() * 6 });
  }

  function statusLine(s) {
    const parts = [];
    parts.push(s.online ? 'Đang trực tuyến' : 'Chưa trực tuyến');
    if (s.code) parts.push('Mã NV ' + s.code);
    if (s.username && checkins[s.username]) parts.push('Đã điểm danh ' + checkins[s.username]);
    return parts.join(' · ');
  }
  function showPop(a) {
    const s = a.s;
    popAgent = a;
    pop.querySelector('[data-npc-name]').textContent = s.name;
    const roomName = a.visitor ? '' : ((roomInfo[roomOfStaff(s)] || {}).name || '');
    pop.querySelector('[data-npc-role]').textContent = [s.position, s.department].filter(Boolean).join(' · ') || roomName;
    const avaEl = pop.querySelector('[data-npc-ava]');
    if (s.avatar) { avaEl.innerHTML = ''; const im = document.createElement('img'); im.src = s.avatar; im.alt = ''; avaEl.appendChild(im); } else avaEl.textContent = initial(s.name);
    pop.querySelector('[data-npc-ava]').classList.toggle('on', !!s.online);
    pop.querySelector('[data-npc-say]').textContent = a.me ? 'Đây là bạn. Nhấp lên sân hoặc vào phòng để di chuyển.' : (roomName ? roomName + ' · ' : '') + statusLine(s);
    const prof = pop.querySelector('[data-npc-profile]');
    prof.hidden = !s.username;
    if (s.username) prof.href = DATA.profileUrl + (DATA.profileUrl.includes('?') ? '&' : '?') + 'u=' + encodeURIComponent(s.username);
    const task = pop.querySelector('[data-npc-task]');
    task.hidden = a.me || !s.username;
    if (s.username) {
      const u = new URL(DATA.taskUrl, window.location.href);
      u.searchParams.set('assignee', s.username);
      if (s.department_id) u.searchParams.set('department_id', s.department_id);
      u.searchParams.set('back', window.location.pathname + window.location.search);
      task.href = u.toString();
    }
    pop.querySelector('[data-npc-chat]').hidden = a.me || !s.username;
    pop.querySelector('[data-npc-call]').hidden = a.me || ceremony.on;
    pop.hidden = false;
    positionPop();
  }
  function hidePop() { pop.hidden = true; popAgent = null; }
  function positionPop() {
    if (!popAgent || pop.hidden) return;
    const r = popAgent.g.getBoundingClientRect(), s = stage.getBoundingClientRect();
    let left = r.left + r.width / 2 - s.left;
    const half = Math.min(150, s.width / 2 - 8);
    left = Math.max(half + 6, Math.min(s.width - half - 6, left));
    pop.style.left = left + 'px';
    pop.style.top = Math.max(pop.offsetHeight + 10, r.top - s.top - 6) + 'px';
  }
  pop.querySelector('[data-npc-close]').addEventListener('click', hidePop);
  pop.querySelector('[data-npc-chat]').addEventListener('click', async () => {
    const s = popAgent && popAgent.s;
    if (!s || !s.username) return;
    if (window.KAChat && KAChat.open(s.username, s.name)) { hidePop(); return; }
    try {
      const fd = new FormData();
      fd.append('a', 'dm'); fd.append('user', s.username);
      fd.append('_csrf', document.querySelector('meta[name="csrf-token"]').content);
      const res = await fetch(DATA.chatApi, { method: 'POST', body: fd, headers: { 'X-CSRF-Token': document.querySelector('meta[name="csrf-token"]').content } });
      const j = await res.json();
      if (j && j.room) { window.location.href = DATA.chatUrl + (DATA.chatUrl.includes('?') ? '&' : '?') + 'room=' + j.room; return; }
      toast(j && j.error ? j.error : 'Chưa mở được cuộc trò chuyện.');
    } catch (err) { window.location.href = DATA.chatUrl; }
  });
  pop.querySelector('[data-npc-call]').addEventListener('click', () => {
    const a = popAgent;
    if (!a || a.me) return;
    const ang = Math.random() * Math.PI * 2;
    walk(a, ME.x + Math.cos(ang) * 0.9, ME.y + Math.sin(ang) * 0.9, { stay: 25, face: ME });
    toast(`${a.s.name} đang đi tới chỗ bạn.`);
    hidePop();
  });

  function focusAgent(a) {
    closeRoom();
    flyTo(a.x, a.y, mobile ? 1.5 : 2.2, 700);
    setTimeout(() => showPop(a), 720);
  }

  svg.addEventListener('click', (e) => {
    if (drag && drag.moved) return;
    const npcG = e.target.closest('.npc');
    if (npcG && npcG._agent) { e.stopPropagation(); showPop(npcG._agent); return; }
    const r = stage.getBoundingClientRect();
    const [wx, wy] = toWorld(e.clientX - r.left, e.clientY - r.top);
    hidePop();
    const roomG = e.target.closest('.room');
    const room = roomG && rooms.find((x) => x.g === roomG);
    if (room && !ceremony.on) openRoom(room);
    if (ceremony.on) return;
    if (wx >= 0 && wy >= 0 && wx <= W && wy <= D) walk(ME, wx, wy, { stay: Infinity, marker: true });
  });
  document.addEventListener('keydown', (e) => { if (e.key === 'Escape') { closeRoom(); hidePop(); } });
  rooms.forEach((room) => {
    room.g.addEventListener('mouseenter', () => room.labelEl && room.labelEl.classList.add('hover'));
    room.g.addEventListener('mouseleave', () => room.labelEl && room.labelEl.classList.remove('hover'));
    if (room.labelEl) {
      room.labelEl.addEventListener('mouseenter', () => room.g.classList.add('hover'));
      room.labelEl.addEventListener('mouseleave', () => room.g.classList.remove('hover'));
    }
  });

  // =====================================================================
  // DI CHUYỂN + HÀNH VI TỰ ĐỘNG
  // =====================================================================
  /** Cho nhân vật đi tới (x, y). opt.stay: số giây đứng lại rồi về chỗ (Infinity = ở lại), opt.then: hàm khi tới nơi. */
  function walk(a, x, y, opt = {}) {
    const path = findPath(a.x, a.y, x, y);
    if (!path) return false;
    a.path = path.slice(1);
    a.state = 'walk';
    a.stay = opt.stay ?? 8;
    a.then = opt.then || null;
    a.face = opt.face || null;
    if (a.pose === 'sit') setPose(a, 'stand');
    a.g.classList.add('walking');
    if (opt.marker) {
      const [mx, my] = iso(path[path.length - 1][0], path[path.length - 1][1]);
      marker.setAttribute('transform', `translate(${mx.toFixed(1)},${my.toFixed(1)})`);
      marker.setAttribute('opacity', 1);
      marker.classList.remove('pulse'); void marker.getBoundingClientRect(); marker.classList.add('pulse');
    }
    if (!a.path.length) arrive(a);
    return true;
  }
  function arrive(a) {
    a.g.classList.remove('walking');
    if (a.me) setTimeout(() => marker.setAttribute('opacity', 0), 400);
    if (a.face) { const dx = a.face.x - a.x, dy = a.face.y - a.y; turn(a, dx, dy); }
    if (a.then) { const f = a.then; a.then = null; f(a); return; }
    if (a.going === 'home') { a.going = null; sitDown(a); return; }
    a.state = 'idle';
    setPose(a, 'stand');
    a.wait = a.stay;
  }
  function sitDown(a) {
    if (!a.seat) { a.state = 'idle'; a.wait = Infinity; return; }
    a.x = a.seat.x; a.y = a.seat.y;
    a.flip.setAttribute('transform', '');
    if (a.seat.stand || a.seat.lounge) { a.state = 'idle'; a.wait = Infinity; setPose(a, 'stand'); }
    else { a.state = 'sit'; setPose(a, 'sit'); }
    placeDynamic(a);
  }
  function goHome(a) {
    if (a.onDone) { const f = a.onDone; a.onDone = null; f(); }
    if (a.swim) { shoreBusy.delete(a.swim.spot); a.x = a.swim.x0; a.y = a.swim.y0; a.swim = null; a.inWater = false; setActivity(a, null); placeDynamic(a); }
    if (!a.seat) { a.state = 'idle'; a.wait = Infinity; return; }
    a.going = 'home';
    if (!walk(a, a.seat.x, a.seat.y, { stay: 0 })) { a.going = null; sitDown(a); }
  }
  function pathLen(a) {
    let len = 0, px = a.x, py = a.y;
    for (const [x, y] of a.path) { len += Math.hypot(x - px, y - py); px = x; py = y; }
    return len;
  }
  function turn(a, dx, dy) {
    const sx = dx - dy;
    if (Math.abs(sx) > 0.01) a.flip.setAttribute('transform', sx < 0 ? 'scale(-1,1)' : '');
  }

  // ---- Ra biển: câu cá ở mép khuôn viên / xuống nước tắm ----
  const SHORE = [];
  // mép trước bên trái (gần cầu gỗ) và mép trước bên phải: phần bờ nhìn thấy rõ trên màn hình
  for (let x = 2.5; x <= 14; x += 2.3) SHORE.push({ x, y: 39.55, dx: 0, dy: 1 });
  for (let y = 2.5; y <= 14; y += 2.3) SHORE.push({ x: 39.55, y, dx: 1, dy: 0 });
  const shoreBusy = new Set();
  function setActivity(a, kind) {
    a.g.classList.toggle('fishing', kind === 'fish');
    a.g.classList.toggle('swimming', kind === 'swim');
  }
  function beachTrip(a, kind) {
    const free = SHORE.filter((p) => !shoreBusy.has(p));
    if (!free.length) return false;
    const spot = free[Math.floor(Math.random() * free.length)];
    shoreBusy.add(spot);
    a.speed = 3.6;
    const ok = walk(a, spot.x, spot.y, { stay: 0, then: (b) => {
      turn(b, spot.dx, spot.dy);
      if (kind === 'fish') {
        setPose(b, 'stand'); setActivity(b, 'fish');
        b.state = 'idle'; b.wait = 14 + Math.random() * 12;
        b.onDone = () => { setActivity(b, null); shoreBusy.delete(spot); };
      } else {
        b.state = 'swim';
        b.swim = { spot, phase: 'out', t: 0, stay: 6 + Math.random() * 8, x0: b.x, y0: b.y };
        setActivity(b, 'swim');
      }
    } });
    if (!ok) shoreBusy.delete(spot);
    return ok;
  }
  function swimStep(a, dt) {
    const w = a.swim, far = 2.6;
    w.t += dt;
    if (w.phase === 'out') {
      const k = Math.min(1, w.t / 2.6);
      a.x = w.x0 + w.spot.dx * far * k; a.y = w.y0 + w.spot.dy * far * k; a.inWater = k > 0.15;
      if (k >= 1) { w.phase = 'stay'; w.t = 0; }
    } else if (w.phase === 'stay') {
      a.x = w.x0 + w.spot.dx * far + Math.sin(w.t * 0.8) * 0.5 * w.spot.dy; a.y = w.y0 + w.spot.dy * far + Math.sin(w.t * 0.8) * 0.5 * w.spot.dx;
      if (w.t >= w.stay) { w.phase = 'back'; w.t = 0; turn(a, -w.spot.dx, -w.spot.dy); setPose(a, 'back'); }
    } else {
      const k = Math.min(1, w.t / 2.6);
      a.x = w.x0 + w.spot.dx * far * (1 - k); a.y = w.y0 + w.spot.dy * far * (1 - k); a.inWater = k < 0.85;
      if (k >= 1) { a.inWater = false; a.swim = null; setActivity(a, null); shoreBusy.delete(w.spot); a.speed = 2.6; goHome(a); return; }
    }
    placeDynamic(a);
  }

  let nextWander = 4;
  // vừa mở trang: 1 người ra câu cá, 1 người xuống biển tắm để thấy ngay
  setTimeout(() => {
    if (ceremony.on || reduceMotion) return;
    const pool = agents.filter((a) => !a.me && !a.visitor && a.state === 'sit').sort(() => Math.random() - 0.5);
    if (pool[0]) beachTrip(pool[0], 'fish');
    if (pool[1]) beachTrip(pool[1], 'swim');
  }, 1500);
  function wander(dt) {
    nextWander -= dt;
    if (nextWander > 0 || ceremony.on) return;
    nextWander = 4 + Math.random() * 6;
    const walking = agents.filter((a) => !a.me && (a.state === 'walk' || a.state === 'swim' || (a.state === 'idle' && a.wait !== Infinity))).length;
    if (walking >= Math.max(3, Math.ceil(agents.length / 3))) return;
    const pool = agents.filter((a) => !a.me && (a.state === 'sit' || (a.state === 'idle' && a.wait === Infinity)));
    if (!pool.length) return;
    const a = pool[Math.floor(Math.random() * pool.length)];
    const roll = Math.random();
    if (roll < 0.25 && beachTrip(a, 'fish')) return;
    if (roll < 0.45 && beachTrip(a, 'swim')) return;
    const options = rooms.filter((r) => r.def.id !== a.home && r.def.id !== 'live');
    goToRoom(a, options[Math.floor(Math.random() * options.length)]);
  }

  // =====================================================================
  // LỄ CHÀO CỜ + ĐIỂM DANH (30 giây)
  // =====================================================================
  // Lễ: 7 giây tập trung, Quốc ca (cờ kéo lên theo nhạc), rồi điểm danh 7 giây. Có thể kết thúc sớm bất cứ lúc nào.
  const GATHER = 7, ROLL = 7;
  const anthem = document.querySelector('[data-cer-anthem]');
  const muteBtn = document.querySelector('[data-cer-mute]');
  let anthemLen = 48;
  let CER_SECONDS = GATHER + anthemLen + ROLL;
  if (anthem) {
    anthem.addEventListener('loadedmetadata', () => { if (isFinite(anthem.duration) && anthem.duration > 5) { anthemLen = anthem.duration; CER_SECONDS = GATHER + anthemLen + ROLL; } });
    anthem.muted = localStorage.getItem('ka-anthem-muted') === '1';
  }
  const syncMute = () => { if (muteBtn && anthem) { muteBtn.classList.toggle('muted', anthem.muted); muteBtn.title = anthem.muted ? 'Bật tiếng Quốc ca' : 'Tắt tiếng Quốc ca'; } };
  syncMute();
  muteBtn?.addEventListener('click', () => { if (!anthem) return; anthem.muted = !anthem.muted; localStorage.setItem('ka-anthem-muted', anthem.muted ? '1' : '0'); syncMute(); });
  let anthemStarted = false;
  const ceremony = { on: false, t: 0, el: document.getElementById('ceremony'), btn: document.getElementById('flag-btn'), called: 0, done: false };
  const cerList = ceremony.el.querySelector('[data-cer-list]');
  function slotsFor(n) {
    // hàng ngang hướng về cột cờ (quay lưng về người xem), bắt đầu phía trước bục
    const cols = Math.max(3, Math.min(7, Math.ceil(Math.sqrt(n * 1.6))));
    const out = [];
    for (let k = 0; k < n; k++) {
      const row = Math.floor(k / cols), col = k % cols;
      const off = (col - (Math.min(cols, n - row * cols) - 1) / 2) * 0.95;
      out.push([25.3 + row * 1.05 + off, 25.3 + row * 1.05 - off]);
    }
    return out;
  }
  function rollStatus(s) {
    if (s.username && checkins[s.username]) return ['ok', 'Đã điểm danh ' + checkins[s.username]];
    if (!s.username) return ['none', 'Chưa có tài khoản'];
    return s.online ? ['on', 'Trực tuyến · chưa điểm danh'] : ['off', 'Chưa điểm danh'];
  }
  function renderRoll() {
    const people = agents.filter((a) => !a.visitor);
    cerList.innerHTML = people.map((a, i) => {
      const [cls, label] = rollStatus(a.s);
      return `<li class="${i < ceremony.called ? 'called' : ''}${a.atPlaza ? ' here' : ''}"><span class="ava${a.s.online ? ' on' : ''}">${a.s.avatar ? `<img src="${esc(a.s.avatar)}" alt="">` : esc(initial(a.s.name))}</span><span class="nm">${esc(a.s.name)}<small>${esc(a.s.code || '')}${a.s.department ? ' · ' + esc(a.s.department) : ''}</small></span><em class="st ${cls}">${esc(label)}</em></li>`;
    }).join('') || '<li class="empty">Chưa có dữ liệu nhân sự để điểm danh.</li>';
    const ok = people.filter((a) => a.s.username && checkins[a.s.username]).length;
    ceremony.el.querySelector('[data-cer-sum]').textContent = people.length ? `Đã điểm danh hôm nay: ${ok}/${people.length} nhân sự` : '';
  }
  async function checkinApi(action) {
    try {
      const fd = new FormData();
      fd.append('action', action);
      fd.append('_csrf', document.querySelector('meta[name="csrf-token"]').content);
      const res = await fetch(DATA.apiUrl, { method: 'POST', body: fd });
      return await res.json();
    } catch (err) { return { ok: false, msg: 'Mất kết nối, chưa lưu được điểm danh.' }; }
  }
  async function startCeremony() {
    if (ceremony.on) return;
    closeRoom(); hidePop();
    ceremony.on = true; ceremony.t = 0; ceremony.called = 0; ceremony.done = false; anthemStarted = false;
    if (anthem) { try { anthem.preload = 'auto'; anthem.load(); } catch (e) { /* bỏ qua */ } }
    agents.forEach((a) => { if (a.onDone || a.swim) { a.state = 'idle'; goHome(a); } });
    ceremony.el.hidden = false;
    ceremony.el.classList.remove('finished');
    ceremony.btn.classList.add('running'); ceremony.btn.querySelector('span').textContent = 'Kết thúc chào cờ';
    stage.classList.add('ceremony-on');
    ceremony.el.querySelector('[data-cer-stop]').textContent = 'Kết thúc chào cờ';
    const meLine = ceremony.el.querySelector('[data-cer-me]');
    meLine.textContent = 'Đang ghi nhận điểm danh của bạn...';
    meLine.className = 'cer-me';
    // xếp đội hình: CEO lên bục, mọi người thành hàng trước cột cờ
    const people = agents.filter((a) => !a.visitor);
    const ceo = people.find((a) => a.s.code === 'KA000') || people.find((a) => a.home === 'ceo');
    const crowd = agents.filter((a) => a !== ceo);
    const slots = slotsFor(crowd.length);
    people.forEach((a) => { a.atPlaza = false; });
    unblock(PLAZA.podium[0] - 0.6, PLAZA.podium[1] - 0.6, PLAZA.podium[0] + 0.1, PLAZA.podium[1] + 0.1);
    if (ceo) walk(ceo, PLAZA.podium[0] - 0.55, PLAZA.podium[1] - 0.55, { stay: Infinity, then: (a) => { a.state = 'cer'; a.atPlaza = true; setPose(a, 'stand'); a.flip.setAttribute('transform', ''); renderRoll(); } });
    crowd.forEach((a, k) => {
      const [sx, sy] = slots[k];
      const ok = walk(a, sx, sy, { stay: Infinity, then: (b) => { b.state = 'cer'; b.atPlaza = true; setPose(b, 'back'); renderRoll(); } });
      if (!ok) { a.x = sx; a.y = sy; a.state = 'cer'; a.atPlaza = true; setPose(a, 'back'); placeDynamic(a); }
    });
    // ai ở xa thì đi nhanh hơn để có mặt đủ trong ~7 giây đầu
    agents.forEach((a) => { if (a.state === 'walk') a.speed = Math.max(3.6, pathLen(a) / 6.5); });
    flyTo(PLAZA.cx + 1.6, PLAZA.cy + 1.6, mobile ? 1.05 : 1.45, 1400, mobile ? 0 : -0.14);
    setFlag(0);
    renderRoll();
    const j = await checkinApi('checkin');
    if (j && j.checkins && typeof j.checkins === 'object') checkins = Array.isArray(j.checkins) ? {} : j.checkins;
    if (j && j.ok) {
      meLine.textContent = j.already ? `Bạn đã điểm danh hôm nay lúc ${j.time}.` : `Đã điểm danh cho bạn lúc ${j.time} (lưu trong Nhật ký thao tác).`;
      meLine.classList.add('ok');
    } else {
      meLine.textContent = (j && j.msg) || 'Chưa lưu được điểm danh.';
      meLine.classList.add('err');
    }
    renderRoll();
  }
  function setFlag(p) {
    const y = flagParts.bottom + (flagParts.top - flagParts.bottom) * p;
    const [fx, fy] = PLAZA.flag;
    const [bx] = iso(fx, fy, 0.48);
    flagParts.g.setAttribute('transform', `translate(${(bx + 2.6).toFixed(1)},${y.toFixed(1)})`);
  }
  function ceremonyTick(dt) {
    if (!ceremony.on) return;
    ceremony.t += dt;
    const t = ceremony.t, left = Math.max(0, Math.ceil(CER_SECONDS - t));
    ceremony.el.querySelector('[data-cer-time]').textContent = left;
    ceremony.el.querySelector('[data-cer-bar]').style.width = Math.min(100, t / CER_SECONDS * 100) + '%';
    const anthemEnd = GATHER + anthemLen;
    if (t >= GATHER && !anthemStarted && anthem) { anthemStarted = true; try { anthem.currentTime = 0; const pr = anthem.play(); if (pr && pr.catch) pr.catch(() => {}); } catch (e) { /* trình duyệt chặn âm thanh */ } }
    const phase = t < GATHER ? 'Tập trung tại sân chào cờ' : t < anthemEnd ? 'Nghiêm! Chào cờ – chào! · Quốc ca' : 'Điểm danh';
    ceremony.el.querySelector('[data-cer-phase]').textContent = phase;
    stage.classList.toggle('salute', t >= GATHER && t < anthemEnd);
    setFlag(Math.max(0, Math.min(1, (t - GATHER) / anthemLen)));
    if (t >= anthemEnd) {
      const people = agents.filter((a) => !a.visitor).length;
      const want = Math.min(people, Math.floor((t - anthemEnd) / (ROLL - 0.5) * people) + 1);
      if (want !== ceremony.called) {
        ceremony.called = want; renderRoll();
        const li = cerList.children[want - 1]; if (li && li.scrollIntoView) li.scrollIntoView({ block: 'nearest' });
      }
    }
    if (t >= CER_SECONDS) finishCeremony();
  }
  function finishCeremony() {
    if (!ceremony.on) return;
    ceremony.on = false; ceremony.done = true;
    if (anthem) { try { anthem.pause(); anthem.currentTime = 0; } catch (e) { /* bỏ qua */ } }
    stage.classList.remove('salute');
    ceremony.btn.classList.remove('running'); ceremony.btn.querySelector('span').textContent = 'Bắt đầu chào cờ';
    stage.classList.remove('ceremony-on');
    ceremony.el.classList.add('finished');
    ceremony.el.querySelector('[data-cer-phase]').textContent = 'Kết thúc lễ chào cờ';
    ceremony.el.querySelector('[data-cer-time]').textContent = '0';
    ceremony.el.querySelector('[data-cer-stop]').textContent = 'Đóng';
    ceremony.called = agents.length; renderRoll();
    setFlag(1);
    block(PLAZA.podium[0] - 0.35, PLAZA.podium[1] - 0.25, PLAZA.podium[0] + 0.35, PLAZA.podium[1] + 0.25);
    agents.forEach((a, k) => {
      a.atPlaza = false;
      a.speed = a.me ? 4 : 2.6;
      if (a.me) { a.state = 'idle'; a.wait = Infinity; setPose(a, 'stand'); return; }
      setTimeout(() => goHome(a), 600 + k * 220);
    });
  }
  ceremony.btn.addEventListener('click', () => (ceremony.on ? finishCeremony() : startCeremony()));
  ceremony.el.querySelector('[data-cer-stop]').addEventListener('click', () => {
    if (ceremony.on) finishCeremony();
    else ceremony.el.hidden = true;
  });

  // =====================================================================
  // VÒNG LẶP HOẠT CẢNH
  // =====================================================================
  let last = performance.now();
  function step(a, dt) {
    if (a.state === 'walk' && a.path.length) {
      const [tx, ty] = a.path[0];
      const dx = tx - a.x, dy = ty - a.y, dist = Math.hypot(dx, dy), st = a.speed * dt;
      if (dist <= st) { a.x = tx; a.y = ty; a.path.shift(); } else { a.x += dx / dist * st; a.y += dy / dist * st; }
      turn(a, dx, dy);
      setPose(a, dx + dy < -0.01 ? 'back' : 'stand');
      placeDynamic(a);
      if (!a.path.length) arrive(a);
    } else if (a.state === 'swim' && a.swim) {
      swimStep(a, dt);
    } else if (a.state === 'idle' && a.wait !== Infinity) {
      a.wait -= dt;
      if (a.wait <= 0) goHome(a);
    }
  }
  function tick(now) {
    const dt = Math.min(0.05, (now - last) / 1000); last = now;
    if (camAnim) {
      const k = Math.min(1, (now - camAnim.t0) / camAnim.ms), e = k < 0.5 ? 2 * k * k : 1 - Math.pow(-2 * k + 2, 2) / 2;
      cam.s = camAnim.from.s + (camAnim.to.s - camAnim.from.s) * e;
      cam.tx = camAnim.from.tx + (camAnim.to.tx - camAnim.from.tx) * e;
      cam.ty = camAnim.from.ty + (camAnim.to.ty - camAnim.from.ty) * e;
      apply();
      if (k >= 1) camAnim = null;
    }
    for (const a of agents) step(a, reduceMotion && !a.me && !ceremony.on ? 0 : dt);
    if (!reduceMotion) wander(dt);
    ceremonyTick(dt);
    if (!reduceMotion) lifeTick(dt);
    if (!reduceMotion) kois.forEach((k) => {
      k.ph += dt * 0.25;
      const x = k.x + Math.cos(k.ph) * k.r, y = k.y + Math.sin(k.ph) * k.r * 0.6;
      const [sx, sy] = iso(x, y, -0.7);
      const ang = Math.atan2(Math.cos(k.ph) * k.r * 0.6 * TH, -Math.sin(k.ph) * k.r * TW) * 180 / Math.PI;
      k.g.setAttribute('transform', `translate(${sx.toFixed(1)},${sy.toFixed(1)}) rotate(${ang.toFixed(1)}) scale(.9,.6)`);
    });
    if (popAgent) positionPop();
    requestAnimationFrame(tick);
  }

  // =====================================================================
  // HIỆU NĂNG: gộp các hình tĩnh liền kề cùng màu thành 1 <path>
  // (hình ảnh y hệt, nhưng trình duyệt có ít mục phải vẽ lại mỗi khung hình hơn nhiều)
  // =====================================================================
  (function mergeStatic() {
    const GEO = { line: ['x1', 'y1', 'x2', 'y2'], circle: ['cx', 'cy', 'r'], ellipse: ['cx', 'cy', 'rx', 'ry'], rect: ['x', 'y', 'width', 'height'], polygon: ['points'], polyline: ['points'], path: ['d'] };
    const SKIP_IN = /\b(npc|waterfall|flag|bird|fish|rod|swim|koi|lamp-glow|move-marker)\b/;
    const n2 = (v) => +(+v).toFixed(2);
    function toD(n) {
      const a = (k) => n2(n.getAttribute(k) || 0);
      switch (n.tagName) {
        case 'line': return `M${a('x1')} ${a('y1')}L${a('x2')} ${a('y2')}`;
        case 'circle': { const r = a('r'); return r > 0 ? `M${n2(a('cx') - r)} ${a('cy')}a${r} ${r} 0 1 0 ${n2(2 * r)} 0a${r} ${r} 0 1 0 ${n2(-2 * r)} 0Z` : ''; }
        case 'ellipse': { const rx = a('rx'), ry = a('ry'); return rx > 0 && ry > 0 ? `M${n2(a('cx') - rx)} ${a('cy')}a${rx} ${ry} 0 1 0 ${n2(2 * rx)} 0a${rx} ${ry} 0 1 0 ${n2(-2 * rx)} 0Z` : ''; }
        case 'rect': { if (n.hasAttribute('rx') || n.hasAttribute('ry')) return null; const w = a('width'), h = a('height'); return `M${a('x')} ${a('y')}h${w}v${h}h${n2(-w)}Z`; }
        case 'polygon': case 'polyline': { const p = (n.getAttribute('points') || '').trim().split(/[\s,]+/).map(Number); if (p.length < 4 || p.length % 2) return null; let d = `M${n2(p[0])} ${n2(p[1])}`; for (let i = 2; i < p.length; i += 2) d += `L${n2(p[i])} ${n2(p[i + 1])}`; return n.tagName === 'polygon' ? d + 'Z' : d; }
        case 'path': { const d = (n.getAttribute('d') || '').trim(); return /^M/.test(d) ? d : null; }
      }
      return null;
    }
    function sig(n) {
      const geo = GEO[n.tagName];
      if (!geo || n.firstElementChild || n.id || n.hasAttribute('class') || n.hasAttribute('transform') || n.hasAttribute('filter') || n.hasAttribute('style') || n.hasAttribute('clip-path') || n.hasAttribute('mask')) return null;
      const at = [];
      for (const x of n.attributes) { if (!geo.includes(x.name)) at.push(x.name + '=' + x.value); }
      const str = at.sort().join(';');
      if (/url\(|data-|marker/.test(str)) return null;
      // hình trong suốt chồng lên nhau sẽ đổi màu khi gộp → chỉ gộp đường kẻ
      const translucent = /(^|;)(opacity|fill-opacity|stroke-opacity)=(0?\.\d|0;)|rgba\(/.test(str + ';');
      if (translucent && n.tagName !== 'line') return null;
      return (n.tagName === 'line' ? 'L|' : 'S|') + str;
    }
    function walk(parent) {
      if (parent.getAttribute && SKIP_IN.test(parent.getAttribute('class') || '')) return;
      let run = [], runSig = null;
      const flush = () => {
        if (run.length > 1) {
          const ds = run.map(toD);
          if (ds.every((d) => d !== null)) {
            const p = document.createElementNS(NS, 'path');
            for (const x of run[0].attributes) if (!GEO[run[0].tagName].includes(x.name)) p.setAttribute(x.name, x.value);
            p.setAttribute('d', ds.join(''));
            parent.insertBefore(p, run[0]);
            run.forEach((n) => n.remove());
          }
        }
        run = []; runSig = null;
      };
      for (const c of [...parent.children]) {
        const sg = sig(c);
        if (sg && sg === runSig) run.push(c);
        else { flush(); if (sg) { run = [c]; runSig = sg; } else if (c.tagName === 'g' || c.tagName === 'svg') walk(c); }
      }
      flush();
    }
    [layerBack, layerBase, layerObj].forEach(walk);
  })();

  // =====================================================================
  // HIỆU NĂNG: mỗi món nội thất / cây / đèn tĩnh → 1 ảnh vector (SVG) duy nhất.
  // Vẫn là vector (nét ở mọi mức zoom) nhưng trình duyệt chỉ phải xử lý ~130 ảnh thay vì ~3.000 hình mỗi khung hình.
  // Nhân vật vẫn chen đúng thứ tự trước/sau đồ vật vì ảnh giữ nguyên khoá độ sâu.
  // =====================================================================
  (function bakeStatic() {
    if (!window.Blob || !window.URL || !URL.createObjectURL || !window.XMLSerializer) return;
    const SKIP = /\b(npc|flag|flag-area|waterfall|koi|hq-sign|wing-sign|tower|room)\b/;
    const defs = new XMLSerializer().serializeToString(defsEl);
    const ser = new XMLSerializer();
    const list = [];
    rooms.forEach((r) => { for (const c of r.content.children) list.push(c); });
    for (const c of layerObj.children) list.push(c);
    list.forEach((g) => {
      if (g.tagName !== 'g' || g.hasAttribute('transform') || SKIP.test(g.getAttribute('class') || '')) return;
      if (g.querySelector('text,image,use,foreignObject,[class~="npc"],[class~="flag"],[class~="waterfall"]')) return;
      if (g.querySelectorAll('*').length < 6) return; // món quá nhỏ: giữ nguyên
      let bb; try { bb = g.getBBox(); } catch (e) { return; }
      if (!bb.width || !bb.height) return;
      const pad = 18, x = Math.floor(bb.x - pad), y = Math.floor(bb.y - pad), w = Math.ceil(bb.width + pad * 2), h = Math.ceil(bb.height + pad * 2);
      const src = `<svg xmlns="${NS}" viewBox="${x} ${y} ${w} ${h}" width="${w}" height="${h}" shape-rendering="geometricPrecision">${defs}${ser.serializeToString(g)}</svg>`;
      const url = URL.createObjectURL(new Blob([src], { type: 'image/svg+xml' }));
      const im = document.createElementNS(NS, 'image');
      im.setAttribute('x', x); im.setAttribute('y', y); im.setAttribute('width', w); im.setAttribute('height', h);
      im.setAttribute('preserveAspectRatio', 'none');
      im.setAttribute('pointer-events', 'none');
      im.setAttribute('class', 'baked');
      if (g.dataset.key !== undefined) im.dataset.key = g.dataset.key;
      im.setAttribute('href', url);
      // chỉ thay khi ảnh đã sẵn sàng → không nháy hình
      const pre = new Image();
      pre.src = url;
      (pre.decode ? pre.decode() : Promise.resolve()).then(() => { if (g.parentNode) g.parentNode.replaceChild(im, g); }).catch(() => URL.revokeObjectURL(url));
    });
  })();

  fit();
  // ?u=<username>: đưa camera tới nhân sự đó (dùng từ trang hồ sơ)
  (() => {
    const u = new URLSearchParams(window.location.search).get('u');
    if (!u) return;
    const a = agents.find((x) => !x.visitor && x.s.username === u);
    if (!a) return;
    a.g.classList.add('focused');
    el('ellipse', { cx: 0, cy: 0, rx: 18, ry: 9, class: 'focus-ring' }, a.g).parentNode.insertBefore(a.g.lastChild, a.g.firstChild);
    if (!camFixed()) {
      const r = stage.getBoundingClientRect();
      cam.s = clampScale(fitS * 1.4);
      const [sx, sy] = iso(a.x, a.y);
      cam.tx = r.width / 2 - sx * cam.s; cam.ty = r.height * 0.6 - sy * cam.s;
      apply();
    }
    setTimeout(() => showPop(a), 50);
  })();
  document.getElementById('office-loading')?.remove();
  stage.classList.add('ready');
  requestAnimationFrame(tick);

  // Đồng hồ trên thanh đầu trang
  (() => {
    const c = document.querySelector('[data-clock]');
    if (!c) return;
    const tz = c.dataset.tz || undefined;
    const days = ['Chủ nhật', 'Thứ Hai', 'Thứ Ba', 'Thứ Tư', 'Thứ Năm', 'Thứ Sáu', 'Thứ Bảy'];
    const upd = () => {
      const now = new Date();
      let parts;
      try { parts = Object.fromEntries(new Intl.DateTimeFormat('en-GB', { timeZone: tz, hour12: false, weekday: 'short', year: 'numeric', month: '2-digit', day: '2-digit', hour: '2-digit', minute: '2-digit', second: '2-digit' }).formatToParts(now).map((p) => [p.type, p.value])); } catch (e) { parts = null; }
      if (!parts) return;
      const wd = { Sun: 0, Mon: 1, Tue: 2, Wed: 3, Thu: 4, Fri: 5, Sat: 6 }[parts.weekday];
      c.querySelector('[data-clock-time]').textContent = `${parts.hour === '24' ? '00' : parts.hour}:${parts.minute}:${parts.second}`;
      c.querySelector('[data-clock-date]').textContent = `${days[wd]}, ${parts.day}/${parts.month}/${parts.year}`;
    };
    upd(); setInterval(upd, 1000);
  })();

  // để kiểm thử / gỡ lỗi
  window.KAOffice = {
    walkTo: (x, y) => walk(ME, x, y, { stay: Infinity, marker: true }),
    openRoom: (id) => { const r = id === 'sanco' ? sanco : R[id]; if (r) openRoom(r); },
    startCeremony, finishCeremony, fit, agents, daylight: applyDaylight, beach: (u, kind) => { const a = agents.find((x) => x.s.username === u || x.s.code === u); return a ? beachTrip(a, kind) : false; }, focus: (u) => { const a = agents.find((x) => x.s.username === u || x.s.code === u); if (a) focusAgent(a); },
    _fp: findPath,
    state: () => ({ staff: STAFF.length, agents: agents.length, ceremony: ceremony.on, t: ceremony.t }),
  };
})();
