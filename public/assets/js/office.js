/*
 * KING ALAN AI OS – Văn phòng ảo 3D (isometric).
 * Vẽ toàn bộ văn phòng bằng SVG (không cần thư viện ngoài), gồm:
 *  - sàn, tường kính, cửa sổ thành phố, tường logo KINGALAN
 *  - các phòng ban bấm được (mở bảng thông tin + nhân vật đi tới cửa phòng)
 *  - nhân vật chibi, cột cờ, cây xanh, đèn
 *  - nhân vật của người dùng đi lại bằng tìm đường A* tránh tường/bàn ghế
 *  - kéo để di chuyển góc nhìn, cuộn chuột / nút +/- để phóng to thu nhỏ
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

  // ---------- Hình học isometric ----------
  const TW = 72, TH = 36, ZH = 34;      // độ rộng/cao 1 ô trên màn hình, chiều cao 1 đơn vị z
  const W = 41, D = 26;                 // kích thước sàn (ô)
  const WALL_H = 4.6;
  const iso = (x, y, z = 0) => [(x - y) * TW / 2, (x + y) * TH / 2 - z * ZH];
  const pts = (list) => list.map((p) => iso(p[0], p[1], p[2] || 0).map((n) => n.toFixed(1)).join(',')).join(' ');

  function el(tag, attrs, parent) {
    const n = document.createElementNS(NS, tag);
    if (attrs) for (const k in attrs) n.setAttribute(k, attrs[k]);
    if (parent) parent.appendChild(n);
    return n;
  }
  function shade(hex, f) {
    const n = parseInt(hex.slice(1), 16);
    const ch = [n >> 16, (n >> 8) & 255, n & 255].map((v) => Math.round(Math.max(0, Math.min(255, f >= 1 ? v + (255 - v) * (f - 1) : v * f))));
    return `rgb(${ch[0]},${ch[1]},${ch[2]})`;
  }
  const poly = (g, list, fill, extra = {}) => el('polygon', { points: pts(list), fill, ...extra }, g);

  /** Hộp chữ nhật: vẽ 3 mặt nhìn thấy (trái, phải, trên). */
  function box(g, x, y, z, w, d, h, color, opt = {}) {
    const grp = el('g', opt.cls ? { class: opt.cls } : {}, g);
    const st = opt.stroke ? { stroke: opt.stroke, 'stroke-width': opt.sw || 0.6, 'stroke-linejoin': 'round' } : {};
    poly(grp, [[x, y + d, z], [x + w, y + d, z], [x + w, y + d, z + h], [x, y + d, z + h]], opt.left || shade(color, 0.88), st);
    poly(grp, [[x + w, y, z], [x + w, y + d, z], [x + w, y + d, z + h], [x + w, y, z + h]], opt.right || shade(color, 0.7), st);
    poly(grp, [[x, y, z + h], [x + w, y, z + h], [x + w, y + d, z + h], [x, y + d, z + h]], opt.top || shade(color, 1.12), st);
    if (opt.solid !== false && z < 1) block(x, y, x + w, y + d);
    return grp;
  }

  /* Ma trận để vẽ phẳng lên một mặt (chữ, logo, màn hình). Đơn vị cục bộ: 1/100 ô. */
  const S = 0.01;
  function planeY(g, x, y, zTop) { // mặt tường y = const, nhìn từ phía +y, u chạy theo +x
    const [ex, ey] = iso(x, y, zTop);
    return el('g', { transform: `matrix(${TW / 2 * S},${TH / 2 * S},0,${ZH * S},${ex},${ey})` }, g);
  }
  function planeX(g, x, y, zTop) { // mặt tường x = const, nhìn từ phía +x, u chạy theo -y
    const [ex, ey] = iso(x, y, zTop);
    return el('g', { transform: `matrix(${TW / 2 * S},${-TH / 2 * S},0,${ZH * S},${ex},${ey})` }, g);
  }
  function planeZ(g, x, y, z) { // mặt sàn/mặt bàn, u theo +x, v theo +y
    const [ex, ey] = iso(x, y, z);
    return el('g', { transform: `matrix(${TW / 2 * S},${TH / 2 * S},${-TW / 2 * S},${TH / 2 * S},${ex},${ey})` }, g);
  }

  // ---------- Lưới tìm đường ----------
  const CELL = 0.5, GW = W / CELL, GD = D / CELL;
  const blocked = new Uint8Array(GW * GD);
  function block(x0, y0, x1, y1) {
    const i0 = Math.max(0, Math.floor(x0 / CELL)), i1 = Math.min(GW - 1, Math.ceil(x1 / CELL) - 1);
    const j0 = Math.max(0, Math.floor(y0 / CELL)), j1 = Math.min(GD - 1, Math.ceil(y1 / CELL) - 1);
    for (let i = i0; i <= i1; i++) for (let j = j0; j <= j1; j++) blocked[j * GW + i] = 1;
  }
  const free = (i, j) => i >= 0 && j >= 0 && i < GW && j < GD && !blocked[j * GW + i];

  function findPath(sx, sy, tx, ty) {
    const si = clampI(Math.floor(sx / CELL), GW), sj = clampI(Math.floor(sy / CELL), GD);
    let ti = clampI(Math.floor(tx / CELL), GW), tj = clampI(Math.floor(ty / CELL), GD);
    if (!free(ti, tj)) { const n = nearestFree(ti, tj); if (!n) return null; [ti, tj] = n; }
    const start = sj * GW + si, goal = tj * GW + ti;
    const g = new Float32Array(GW * GD).fill(Infinity);
    const from = new Int32Array(GW * GD).fill(-1);
    const closed = new Uint8Array(GW * GD);
    const open = [start]; g[start] = 0;
    const h = (k) => { const dx = Math.abs(k % GW - ti), dy = Math.abs(((k / GW) | 0) - tj); return Math.max(dx, dy) + 0.414 * Math.min(dx, dy); };
    const f = new Float32Array(GW * GD).fill(Infinity); f[start] = h(start);
    while (open.length) {
      let bi = 0; for (let k = 1; k < open.length; k++) if (f[open[k]] < f[open[bi]]) bi = k;
      const cur = open[bi]; open[bi] = open[open.length - 1]; open.pop();
      if (cur === goal) break;
      if (closed[cur]) continue; closed[cur] = 1;
      const ci = cur % GW, cj = (cur / GW) | 0;
      for (let dx = -1; dx <= 1; dx++) for (let dy = -1; dy <= 1; dy++) {
        if (!dx && !dy) continue;
        const ni = ci + dx, nj = cj + dy;
        if (!free(ni, nj) && !(nj * GW + ni === start)) continue;
        if (dx && dy && (!free(ci + dx, cj) || !free(ci, cj + dy))) continue; // không cắt góc tường
        const nk = nj * GW + ni, cost = g[cur] + (dx && dy ? 1.414 : 1);
        if (cost < g[nk]) { g[nk] = cost; f[nk] = cost + h(nk); from[nk] = cur; open.push(nk); }
      }
    }
    if (from[goal] === -1 && goal !== start) return null;
    const path = [];
    for (let k = goal; k !== -1; k = from[k]) path.unshift([(k % GW + 0.5) * CELL, (((k / GW) | 0) + 0.5) * CELL]);
    path[path.length - 1] = free(clampI(Math.floor(tx / CELL), GW), clampI(Math.floor(ty / CELL), GD)) ? [tx, ty] : path[path.length - 1];
    return smooth(path);
  }
  const clampI = (v, n) => Math.max(0, Math.min(n - 1, v));
  function nearestFree(i, j) {
    for (let r = 1; r < 12; r++) for (let dx = -r; dx <= r; dx++) for (let dy = -r; dy <= r; dy++) if (free(i + dx, j + dy)) return [i + dx, j + dy];
    return null;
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

  // ---------- Khung SVG ----------
  svg.setAttribute('xmlns', NS);
  const defs = el('defs', {}, svg);
  defs.innerHTML = `
    <linearGradient id="g-floor" x1="0" y1="0" x2="1" y2="1">
      <stop offset="0" stop-color="#e9ecf1"/><stop offset=".55" stop-color="#d3d8df"/><stop offset="1" stop-color="#b9c0ca"/>
    </linearGradient>
    <radialGradient id="g-floor-shine" cx=".5" cy=".5" r=".5">
      <stop offset="0" stop-color="#fff7e0" stop-opacity=".55"/><stop offset="1" stop-color="#fff7e0" stop-opacity="0"/>
    </radialGradient>
    <linearGradient id="g-sky" x1="0" y1="0" x2="0" y2="1">
      <stop offset="0" stop-color="#0b1a3a"/><stop offset=".65" stop-color="#1c3f6e"/><stop offset="1" stop-color="#3f6f99"/>
    </linearGradient>
    <linearGradient id="g-wall" x1="0" y1="0" x2="0" y2="1">
      <stop offset="0" stop-color="#1a2234"/><stop offset="1" stop-color="#2a3246"/>
    </linearGradient>
    <linearGradient id="g-logo-wall" x1="0" y1="0" x2="1" y2="1">
      <stop offset="0" stop-color="#14161c"/><stop offset=".5" stop-color="#262a33"/><stop offset="1" stop-color="#101217"/>
    </linearGradient>
    <linearGradient id="g-gold" x1="0" y1="0" x2="1" y2="1">
      <stop offset="0" stop-color="#fff1b8"/><stop offset=".45" stop-color="#f2c351"/><stop offset="1" stop-color="#b8862b"/>
    </linearGradient>
    <linearGradient id="g-screen" x1="0" y1="0" x2="0" y2="1">
      <stop offset="0" stop-color="#3fb4ff"/><stop offset="1" stop-color="#1557c9"/>
    </linearGradient>
    <linearGradient id="g-glass" x1="0" y1="0" x2="1" y2="1">
      <stop offset="0" stop-color="#cfe6ff" stop-opacity=".28"/><stop offset=".5" stop-color="#9cc3ea" stop-opacity=".12"/><stop offset="1" stop-color="#cfe6ff" stop-opacity=".22"/>
    </linearGradient>
    <linearGradient id="g-flag" x1="0" y1="0" x2="1" y2="0">
      <stop offset="0" stop-color="#d4161c"/><stop offset=".5" stop-color="#f0272b"/><stop offset="1" stop-color="#c3121a"/>
    </linearGradient>
    <filter id="f-glow" x="-50%" y="-50%" width="200%" height="200%"><feGaussianBlur stdDeviation="3"/></filter>
    <filter id="f-soft" x="-50%" y="-50%" width="200%" height="200%"><feGaussianBlur stdDeviation="8"/></filter>
    <symbol id="star5" viewBox="-1 -1 2 2"><polygon fill="#ffde00" points="0,-1 .2245,-.309 .951,-.309 .363,.118 .588,.809 0,.382 -.588,.809 -.363,.118 -.951,-.309 -.2245,-.309"/></symbol>
  `;
  const world = el('g', { class: 'world' }, svg);
  const layerBase = el('g', {}, world);     // sàn, tường ngoài
  const layerObj = el('g', {}, world);      // đồ vật & phòng (sắp xếp theo chiều sâu)
  const layerFx = el('g', { 'pointer-events': 'none' }, world);

  /** Danh sách vật thể sắp xếp theo độ sâu (x + y). */
  const drawables = [];
  function drawable(key, cls) {
    const g = el('g', cls ? { class: cls } : {});
    g.dataset.key = key;
    drawables.push({ key, g });
    return g;
  }

  // ---------- Bảng màu ----------
  const C = {
    skin: '#f7d6bd', hair: '#2a211d', hair2: '#3a2a22', suit: '#1e2d52', suit2: '#25365f', pants: '#1a2440',
    shirt: '#f4f6fa', wood: '#e6d6bb', woodDark: '#5a3a24', metal: '#4b515e', white: '#f3f4f6',
    gold: '#e7b64a', green1: '#2f7a3b', green2: '#3f9a4a', green3: '#5cb85c', green4: '#7fcf6a',
  };

  // ---------- Nhân vật chibi ----------
  function person(parent, x, y, opt = {}) {
    const z = opt.seated ? 0.42 : 0;
    const [sx, sy] = iso(x, y, z);
    const g = el('g', { class: 'npc' + (opt.cls ? ' ' + opt.cls : ''), transform: `translate(${sx.toFixed(1)},${sy.toFixed(1)}) scale(${opt.scale || 0.9})` }, parent);
    const suit = opt.suit || C.suit, hair = opt.hair || C.hair;
    const body = el('g', { class: opt.idle === false ? '' : 'npc-body' }, g);
    if (opt.idle !== false) body.style.animationDelay = (-(x * 7 + y * 3) % 3).toFixed(2) + 's';
    if (!opt.seated) {
      el('ellipse', { cx: 0, cy: 0, rx: 10, ry: 4, fill: 'rgba(10,15,30,.28)' }, g).parentNode.insertBefore(g.lastChild, body);
      el('rect', { x: -5.5, y: -15, width: 4.6, height: 14, rx: 2, fill: opt.pants || C.pants }, body);
      el('rect', { x: 0.9, y: -15, width: 4.6, height: 14, rx: 2, fill: opt.pants || C.pants }, body);
      el('ellipse', { cx: -3.2, cy: -1, rx: 3.4, ry: 1.8, fill: '#111' }, body);
      el('ellipse', { cx: 3.2, cy: -1, rx: 3.4, ry: 1.8, fill: '#111' }, body);
    }
    const top = opt.seated ? -2 : -13;
    // tay
    el('rect', { x: -11, y: top - 17, width: 5, height: 14, rx: 2.5, fill: shade(suit, 0.85) }, body);
    el('rect', { x: 6, y: top - 17, width: 5, height: 14, rx: 2.5, fill: shade(suit, 0.85) }, body);
    // thân
    el('rect', { x: -8.5, y: top - 19, width: 17, height: 19, rx: 6, fill: suit }, body);
    if (!opt.back) {
      if (suit !== C.shirt) {
        el('polygon', { points: `-3.6,${top - 19} 3.6,${top - 19} 0,${top - 11}`, fill: C.shirt }, body);
        el('polygon', { points: `-1,${top - 17} 1,${top - 17} 1.4,${top - 11} 0,${top - 9.5} -1.4,${top - 11}`, fill: opt.tie || '#b0263a' }, body);
      } else {
        el('rect', { x: -1, y: top - 18, width: 2, height: 9, fill: opt.tie || '#1e2d52' }, body);
      }
    }
    // đầu
    const hy = top - 29;
    if (opt.female) el('rect', { x: -11.5, y: hy - 4, width: 23, height: 17, rx: 8, fill: hair }, body);
    el('circle', { cx: 0, cy: hy, r: 10.5, fill: C.skin }, body);
    if (opt.back) {
      el('circle', { cx: 0, cy: hy - 0.5, r: 10.8, fill: hair }, body);
    } else {
      el('path', { d: `M-11,${hy + 1} C-12,${hy - 12} 12,${hy - 14} 11,${hy + 1} C8,${hy - 5} 2,${hy - 7} -3,${hy - 6} C-6,${hy - 5} -9,${hy - 3} -11,${hy + 1}Z`, fill: hair }, body);
      el('circle', { cx: -3.6, cy: hy + 1.5, r: 1.35, fill: '#2b2b33' }, body);
      el('circle', { cx: 3.6, cy: hy + 1.5, r: 1.35, fill: '#2b2b33' }, body);
      el('ellipse', { cx: -6, cy: hy + 4.6, rx: 1.8, ry: 1, fill: '#f3a3a3', opacity: 0.6 }, body);
      el('ellipse', { cx: 6, cy: hy + 4.6, rx: 1.8, ry: 1, fill: '#f3a3a3', opacity: 0.6 }, body);
      el('path', { d: `M-1.8,${hy + 5.2} Q0,${hy + 6.6} 1.8,${hy + 5.2}`, stroke: '#9a5a4a', 'stroke-width': 0.9, fill: 'none', 'stroke-linecap': 'round' }, body);
    }
    if (opt.name) {
      g.classList.add('clickable');
      g.dataset.name = opt.name;
      g.dataset.role = opt.role || '';
      g.dataset.say = opt.say || 'Chào anh! Em đang xử lý công việc, anh cần gì cứ nhắn em nhé.';
      if (opt.room) g.dataset.room = opt.room;
      if (opt.code) g.dataset.code = opt.code;
      if (opt.username) g.dataset.username = opt.username;
      g.dataset.wx = x; g.dataset.wy = y;
      if (opt.online) el('circle', { cx: 9.5, cy: hy - 9.5, r: 3.4, fill: '#35d07f', stroke: '#ffffff', 'stroke-width': 1.2, class: 'npc-online' }, body);
    }
    if (!opt.seated && opt.solid !== false) block(x - 0.25, y - 0.25, x + 0.25, y + 0.25);
    return g;
  }

  // ---------- Đồ vật ----------
  function plant(parent, x, y, size = 1, opt = {}) {
    const g = el('g', { class: 'plant' }, parent);
    const pot = opt.pot || '#f1efe9';
    const ps = 0.28 * size;
    box(g, x - ps, y - ps, 0, ps * 2, ps * 2, 0.42 * size, pot, { top: '#3b2a1e' });
    const [cx, cy] = iso(x, y, 0.42 * size);
    const r = 10 * size;
    const leaves = el('g', { class: 'leaves' }, g);
    leaves.style.animationDelay = (-(x + y) % 4).toFixed(2) + 's';
    const blobs = opt.tall
      ? [[0, -2.6, 0.9], [-0.8, -1.9, 0.8], [0.8, -2, 0.8], [-0.5, -1.1, 0.9], [0.6, -1.2, 0.85], [0, -3.3, 0.7], [0, -0.6, 0.8]]
      : [[0, -1.1, 0.9], [-0.75, -0.6, 0.75], [0.75, -0.6, 0.75], [0, -0.2, 0.7], [-0.4, -1.6, 0.6], [0.45, -1.55, 0.6]];
    if (opt.tall) el('line', { x1: cx, y1: cy, x2: cx, y2: cy - r * 2.8, stroke: '#5b4030', 'stroke-width': 2.2 * size }, leaves);
    const cols = [C.green1, C.green2, C.green3, C.green2, C.green4, C.green3, C.green1];
    blobs.forEach(([dx, dy, rr], k) => el('circle', { cx: cx + dx * r, cy: cy + dy * r, r: rr * r, fill: cols[k % cols.length] }, leaves));
    if (opt.flowers) {
      for (let k = 0; k < 7; k++) {
        const a = k * 2.4, rad = r * (0.4 + (k % 3) * 0.25);
        el('circle', { cx: cx + Math.cos(a) * rad, cy: cy - r * 0.9 + Math.sin(a) * rad * 0.7, r: 2.6 * size, fill: opt.flowers }, leaves);
      }
    }
    el('circle', { cx: cx - r * 0.3, cy: cy - r * 1.3, r: r * 0.35, fill: '#ffffff', opacity: 0.12 }, leaves);
    return g;
  }

  function flowerBed(parent, x, y, w, d, color) {
    const g = el('g', {}, parent);
    box(g, x, y, 0, w, d, 0.25, '#e9e4d8', { top: '#5a7a3a' });
    for (let i = 0; i < w * d * 3; i++) {
      const px = x + 0.2 + ((i * 0.618) % 1) * (w - 0.4), py = y + 0.2 + ((i * 0.381 + 0.13) % 1) * (d - 0.4);
      const [cx, cy] = iso(px, py, 0.25);
      el('circle', { cx, cy: cy - 4, r: 6, fill: i % 2 ? C.green3 : C.green2 }, g);
      el('circle', { cx: cx + 1, cy: cy - 7, r: 2.4, fill: i % 3 === 0 ? '#ffffff' : color }, g);
    }
    return g;
  }

  function chair(parent, x, y, color = '#2b2f3a', facing = 'front') {
    const g = el('g', {}, parent);
    box(g, x - 0.22, y - 0.22, 0.32, 0.44, 0.44, 0.1, color, { solid: false });
    if (facing === 'front') box(g, x - 0.22, y - 0.3, 0.42, 0.44, 0.08, 0.45, color, { solid: false });
    else box(g, x - 0.22, y + 0.18, 0.42, 0.44, 0.08, 0.45, color, { solid: false });
    return g;
  }

  function monitor(parent, x, y, z, faceFront = true, w = 0.62) {
    const g = el('g', {}, parent);
    box(g, x - 0.05, y - 0.04, z, 0.1, 0.08, 0.16, '#2a2d35', { solid: false });
    if (faceFront) {
      box(g, x - w / 2, y - 0.04, z + 0.14, w, 0.06, 0.4, '#20232b', { solid: false, left: 'url(#g-screen)' });
      const p = planeY(g, x - w / 2 + 0.05, y + 0.021, z + 0.5);
      for (let k = 0; k < 3; k++) el('rect', { x: 4 + k * 14, y: 28 - k * 6, width: 9, height: 8 + k * 6, fill: '#bfe6ff', opacity: 0.75 }, p);
    } else {
      box(g, x - w / 2, y - 0.04, z + 0.14, w, 0.06, 0.4, '#2c3039', { solid: false });
    }
    return g;
  }

  /** Bàn làm việc + ghế + người. side: 'back' = người ngồi phía sau nhìn ra, 'front' = quay lưng lại. */
  function workstation(parent, x, y, opt = {}) {
    const g = el('g', {}, parent);
    const facingViewer = opt.side !== 'front';
    if (facingViewer) {
      chair(g, x + 0.1, y - 0.25, '#2b2f3a', 'front');
      if (opt.person !== false) person(g, x + 0.1, y - 0.2, { seated: true, ...opt.p });
    }
    box(g, x - 0.65, y, 0, 1.4, 0.72, 0.68, '#f2f2f0', { top: C.wood });
    monitor(g, x + 0.05, y + 0.2, 0.68, !facingViewer);
    box(g, x + 0.35, y + 0.45, 0.68, 0.26, 0.16, 0.02, '#cfd3da', { solid: false });
    if (!facingViewer) {
      chair(g, x + 0.1, y + 1.0, '#2b2f3a', 'back');
      if (opt.person !== false) person(g, x + 0.1, y + 1.0, { seated: true, back: true, ...opt.p });
    }
    return g;
  }

  function shelf(parent, x, y, w, d, h, opt = {}) {
    const g = el('g', {}, parent);
    box(g, x, y, 0, w, d, h, opt.color || '#3b2a1e');
    const alongX = w >= d;
    for (let k = 1; k < 4; k++) {
      const z = h * k / 4;
      if (alongX) el('line', { x1: iso(x, y + d, z)[0], y1: iso(x, y + d, z)[1], x2: iso(x + w, y + d, z)[0], y2: iso(x + w, y + d, z)[1], stroke: '#c9a25a', 'stroke-width': 1.2, opacity: 0.8 }, g);
      else el('line', { x1: iso(x + w, y, z)[0], y1: iso(x + w, y, z)[1], x2: iso(x + w, y + d, z)[0], y2: iso(x + w, y + d, z)[1], stroke: '#c9a25a', 'stroke-width': 1.2, opacity: 0.8 }, g);
      const n = Math.floor((alongX ? w : d) / 0.28);
      for (let i = 0; i < n; i++) {
        const t = (i + 0.3) / n, col = ['#d9b45a', '#9b3d3d', '#3d5d9b', '#eaeaea', '#5a8a5a'][(i + k) % 5];
        const bx = alongX ? x + t * w : x + w, by = alongX ? y + d : y + t * d;
        const [sx, sy] = iso(bx, by, z);
        if ((i + k) % 3 !== 0) el('rect', { x: sx - 2.5, y: sy - 11, width: 5, height: 10, fill: col, opacity: 0.9 }, g);
      }
    }
    return g;
  }

  function sofa(parent, x, y, w, d, color = '#d9cbb3', back = 'y0') {
    const g = el('g', {}, parent);
    box(g, x, y, 0, w, d, 0.4, color);
    if (back === 'y0') box(g, x, y, 0.4, w, 0.25, 0.4, shade(color, 0.92));
    if (back === 'x0') box(g, x, y, 0.4, 0.25, d, 0.4, shade(color, 0.92));
    for (let k = 0; k < 3; k++) {
      const cx = back === 'y0' ? x + (k + 0.5) * w / 3 : x + 0.45, cy = back === 'y0' ? y + 0.45 : y + (k + 0.5) * d / 3;
      const [sx, sy] = iso(cx, cy, 0.62);
      el('ellipse', { cx: sx, cy: sy, rx: 9, ry: 6, fill: k === 1 ? '#c49a45' : shade(color, 1.08) }, g);
    }
    return g;
  }

  function lampPost(parent, x, y) {
    const g = el('g', {}, parent);
    box(g, x - 0.09, y - 0.09, 0, 0.18, 0.18, 0.7, '#2a2d35');
    const [cx, cy] = iso(x, y, 0.75);
    el('circle', { cx, cy, r: 9, fill: '#ffd36b', opacity: 0.55, filter: 'url(#f-glow)', class: 'lamp-glow' }, g);
    el('circle', { cx, cy, r: 3.4, fill: '#fff4c8' }, g);
    return g;
  }

  function screenOnWallY(parent, x, y, z, w, h, kind = 'chart') {
    const p = planeY(parent, x, y, z);
    el('rect', { x: -6, y: -6, width: w * 100 + 12, height: h * 100 + 12, rx: 6, fill: '#15181f' }, p);
    el('rect', { x: 0, y: 0, width: w * 100, height: h * 100, rx: 3, fill: 'url(#g-screen)' }, p);
    drawScreenContent(p, w * 100, h * 100, kind);
    return p;
  }
  function screenOnWallX(parent, x, y, z, w, h, kind = 'chart') {
    const p = planeX(parent, x, y, z);
    el('rect', { x: -6, y: -6, width: w * 100 + 12, height: h * 100 + 12, rx: 6, fill: '#15181f' }, p);
    el('rect', { x: 0, y: 0, width: w * 100, height: h * 100, rx: 3, fill: 'url(#g-screen)' }, p);
    drawScreenContent(p, w * 100, h * 100, kind);
    return p;
  }
  function drawScreenContent(p, w, h, kind) {
    if (kind === 'chart') {
      const vals = [0.35, 0.5, 0.42, 0.65, 0.58, 0.8, 0.92];
      vals.forEach((v, k) => el('rect', { x: 12 + k * (w - 24) / vals.length, y: h - 10 - v * (h - 30), width: (w - 24) / vals.length - 6, height: v * (h - 30), fill: k === vals.length - 1 ? '#ffd36b' : '#d8f0ff', opacity: 0.9 }, p));
      el('polyline', { points: vals.map((v, k) => `${16 + k * (w - 24) / vals.length},${h - 16 - v * (h - 30)}`).join(' '), fill: 'none', stroke: '#ffd36b', 'stroke-width': 3 }, p);
    } else if (kind === 'line') {
      el('polyline', { points: `10,${h - 15} ${w * 0.25},${h * 0.6} ${w * 0.45},${h * 0.7} ${w * 0.65},${h * 0.35} ${w - 10},${h * 0.2}`, fill: 'none', stroke: '#9effa8', 'stroke-width': 4 }, p);
      el('text', { x: 12, y: 26, 'font-size': 18, 'font-weight': 700, fill: '#fff', 'font-family': 'Be Vietnam Pro, sans-serif' }, p).textContent = 'Doanh số +12%';
    } else if (kind === 'live') {
      el('rect', { x: 10, y: 10, width: 56, height: 24, rx: 4, fill: '#ff2d55' }, p);
      el('text', { x: 18, y: 28, 'font-size': 17, 'font-weight': 800, fill: '#fff', 'font-family': 'Be Vietnam Pro, sans-serif' }, p).textContent = 'LIVE';
      el('text', { x: 12, y: h - 14, 'font-size': 16, fill: '#fff', 'font-family': 'Be Vietnam Pro, sans-serif' }, p).textContent = 'TikTok · Shopee';
    }
  }

  function glassWall(parent, ax, ay, bx, by, h, opt = {}) {
    const g = el('g', { class: 'glass' }, parent);
    poly(g, [[ax, ay, 0], [bx, by, 0], [bx, by, h], [ax, ay, h]], 'url(#g-glass)', { stroke: 'rgba(255,255,255,.18)', 'stroke-width': 0.6 });
    const len = Math.hypot(bx - ax, by - ay), n = Math.max(1, Math.round(len / 1.6));
    for (let k = 0; k <= n; k++) {
      const t = k / n, px = ax + (bx - ax) * t, py = ay + (by - ay) * t;
      const [x1, y1] = iso(px, py, 0), [x2, y2] = iso(px, py, h);
      el('line', { x1, y1, x2, y2, stroke: '#3c424f', 'stroke-width': 2 }, g);
    }
    const [t1x, t1y] = iso(ax, ay, h), [t2x, t2y] = iso(bx, by, h);
    el('line', { x1: t1x, y1: t1y, x2: t2x, y2: t2y, stroke: '#e7b64a', 'stroke-width': 2.4 }, g);
    const [b1x, b1y] = iso(ax, ay, 0), [b2x, b2y] = iso(bx, by, 0);
    el('line', { x1: b1x, y1: b1y, x2: b2x, y2: b2y, stroke: '#2c313b', 'stroke-width': 3 }, g);
    // vệt phản chiếu
    if (len > 2) {
      const t0 = 0.2, t1 = 0.3;
      poly(g, [[ax + (bx - ax) * t0, ay + (by - ay) * t0, 0.2], [ax + (bx - ax) * t1, ay + (by - ay) * t1, 0.2], [ax + (bx - ax) * (t1 + 0.12), ay + (by - ay) * (t1 + 0.12), h - 0.2], [ax + (bx - ax) * (t0 + 0.12), ay + (by - ay) * (t0 + 0.12), h - 0.2]], '#ffffff', { opacity: 0.1 });
    }
    if (!opt.noBlock) block(Math.min(ax, bx) - 0.12, Math.min(ay, by) - 0.12, Math.max(ax, bx) + 0.12, Math.max(ay, by) + 0.12);
    return g;
  }

  function goldLine(parent, list, width = 3) {
    const p = list.map((q) => iso(q[0], q[1], q[2] || 0).join(',')).join(' ');
    el('polyline', { points: p, fill: 'none', stroke: '#ffcf5a', 'stroke-width': width * 2.4, opacity: 0.45, filter: 'url(#f-glow)', 'stroke-linejoin': 'round' }, parent);
    el('polyline', { points: p, fill: 'none', stroke: '#ffe7a3', 'stroke-width': width * 0.6, 'stroke-linejoin': 'round' }, parent);
  }

  // ================= DỰNG CẢNH =================

  // --- Sàn ---
  (function floor() {
    const g = layerBase;
    // bóng đổ dưới sàn
    el('polygon', { points: pts([[0, 0, -0.4], [W, 0, -0.4], [W, D, -0.4], [0, D, -0.4]]), fill: '#000', opacity: 0.45, filter: 'url(#f-soft)', transform: 'translate(0,24)' }, g);
    box(g, 0, 0, -0.35, W, D, 0.35, '#c7ccd4', { top: 'url(#g-floor)', left: '#2a2f3a', right: '#1d212a', solid: false });
    // ô gạch
    const lines = el('g', { stroke: '#ffffff', 'stroke-width': 1, opacity: 0.45 }, g);
    for (let x = 2; x < W; x += 2) { const [a, b] = iso(x, 0), [c, d] = iso(x, D); el('line', { x1: a, y1: b, x2: c, y2: d }, lines); }
    for (let y = 2; y < D; y += 2) { const [a, b] = iso(0, y), [c, d] = iso(W, y); el('line', { x1: a, y1: b, x2: c, y2: d }, lines); }
    const lines2 = el('g', { stroke: '#8d96a5', 'stroke-width': 0.6, opacity: 0.35 }, g);
    for (let x = 2; x < W; x += 2) { const [a, b] = iso(x + 0.04, 0), [c, d] = iso(x + 0.04, D); el('line', { x1: a, y1: b, x2: c, y2: d }, lines2); }
    // phản chiếu ánh đèn trên sàn bóng
    [[11, 12, 5], [20, 15, 4], [6, 18, 4], [24, 24, 3], [35, 12, 4], [34, 24, 3]].forEach(([x, y, r]) => {
      const [cx, cy] = iso(x, y);
      el('ellipse', { cx, cy, rx: r * TW / 2, ry: r * TH / 2, fill: 'url(#g-floor-shine)' }, g);
    });
    // viền vàng sàn
    goldLine(g, [[0, D, 0], [W, D, 0], [W, 0, 0]], 2.2);
    goldLine(g, [[0, D, -0.35], [W, D, -0.35], [W, 0, -0.35]], 1.4);
    // lối đi phát sáng quanh sân chào cờ
    goldLine(layerBase, [[8.6, 7.6], [15.4, 7.6], [15.4, 21.6], [8.6, 21.6], [8.6, 7.6]], 1.6);
  })();

  // --- Tường ngoài + cửa sổ thành phố + tường logo ---
  (function walls() {
    const g = layerBase;
    // tường phía sau bên phải (y = 0) – cửa kính nhìn ra thành phố
    box(g, -0.5, -0.5, 0, W + 0.5, 0.5, WALL_H, '#1c2333', { left: 'url(#g-wall)', top: '#3a4255', solid: false });
    const win = planeY(g, 0, 0.001, WALL_H - 0.25);
    const ww = W * 100, wh = (WALL_H - 0.6) * 100;
    el('rect', { x: 0, y: 0, width: ww, height: wh, fill: 'url(#g-sky)' }, win);
    let seed = 7; const rnd = () => ((seed = (seed * 9301 + 49297) % 233280) / 233280);
    for (let bx = 0; bx < ww; bx += 40 + rnd() * 50) {
      const bw = 40 + rnd() * 70, bh = 90 + rnd() * 230;
      el('rect', { x: bx, y: wh - bh, width: bw, height: bh, fill: rnd() > 0.5 ? '#0f2140' : '#132a4f' }, win);
      for (let wy = wh - bh + 10; wy < wh - 8; wy += 16) for (let wx = bx + 6; wx < bx + bw - 6; wx += 12) {
        if (rnd() > 0.55) el('rect', { x: wx, y: wy, width: 5, height: 7, fill: rnd() > 0.3 ? '#ffd98a' : '#9fd3ff', opacity: 0.85 }, win);
      }
    }
    for (let k = 0; k <= W; k += 2) el('rect', { x: k * 100 - 4, y: 0, width: 8, height: wh, fill: '#2a2f3a' }, win);
    el('rect', { x: 0, y: -6, width: ww, height: 10, fill: '#e7b64a' }, win);
    el('rect', { x: 0, y: wh - 4, width: ww, height: 10, fill: '#2a2f3a' }, win);

    // tường phía sau bên trái (x = 0)
    box(g, -0.5, 0, 0, 0.5, D, WALL_H, '#1c2333', { right: 'url(#g-wall)', top: '#3a4255', solid: false });
    // ốp gỗ có đèn hắt vàng
    const wallP = planeX(g, 0.001, D, WALL_H);
    for (let k = 0; k < D; k += 1.3) el('rect', { x: k * 100, y: 0, width: 4, height: WALL_H * 100, fill: '#e7b64a', opacity: 0.35 }, wallP);
    el('rect', { x: 0, y: 0, width: D * 100, height: 10, fill: '#e7b64a' }, wallP);

    // Tường logo KINGALAN (y từ 2.5 tới 11.5)
    const y0 = 2.6, y1 = 11.6, zt = WALL_H - 0.25;
    box(g, 0, y0, 0, 0.22, y1 - y0, zt, '#17191f', { right: 'url(#g-logo-wall)', solid: false });
    const lp = planeX(g, 0.221, y1, zt);
    const lw = (y1 - y0) * 100, lh = zt * 100;
    el('rect', { x: 10, y: 10, width: lw - 20, height: lh - 20, fill: 'none', stroke: '#e7b64a', 'stroke-width': 3, opacity: 0.8 }, lp);
    el('image', { href: DATA.assets.kaMark, x: lw / 2 - 85, y: 45, width: 170, height: 180 }, lp);
    const t1 = el('text', { x: lw / 2, y: 300, 'text-anchor': 'middle', 'font-size': 92, 'font-weight': 800, fill: 'url(#g-gold)', 'font-family': 'Be Vietnam Pro, sans-serif', 'letter-spacing': 6 }, lp);
    t1.textContent = 'KINGALAN';
    const t2 = el('text', { x: lw / 2, y: 345, 'text-anchor': 'middle', 'font-size': 34, 'font-weight': 600, fill: '#f2c351', 'font-family': 'Be Vietnam Pro, sans-serif', 'letter-spacing': 22 }, lp);
    t2.textContent = '— GROUP —';
    const t3 = el('text', { x: lw / 2, y: 400, 'text-anchor': 'middle', 'font-size': 30, 'font-weight': 700, fill: '#ffffff', 'font-family': 'Be Vietnam Pro, sans-serif', 'letter-spacing': 3 }, lp);
    t3.textContent = 'CHANGE OR BE REPLACED.';
    goldLine(g, [[0.25, y0, 0.05], [0.25, y1, 0.05]], 1.4);

    // Bảng thương hiệu Q.P Cosmétique và ALAN Farm trên tường kính
    [[DATA.assets.qp, 19.4, 2.4, 1.11], [DATA.assets.farm, 22.2, 3.3, 0.16]].forEach(([src, bx, bw, ratio]) => {
      const zt = WALL_H - 0.35, bh = 1.9;
      box(g, bx, 0, zt - bh, bw, 0.12, bh, '#f7f5ef', { left: '#ffffff', solid: false });
      const bp = planeY(g, bx, 0.121, zt);
      el('rect', { x: 0, y: 0, width: bw * 100, height: bh * 100, fill: 'none', stroke: '#e7b64a', 'stroke-width': 4 }, bp);
      const iw = Math.min(bw * 100 - 30, (bh * 100 - 30) / ratio), ih = iw * ratio;
      el('image', { href: src, x: (bw * 100 - iw) / 2, y: (bh * 100 - ih) / 2, width: iw, height: ih }, bp);
      const [lx, ly] = iso(bx + bw / 2, 0.3, zt + 0.05);
      el('ellipse', { cx: lx, cy: ly, rx: 40, ry: 8, fill: '#ffe7a3', opacity: 0.5, filter: 'url(#f-glow)' }, g);
    });
    block(0, 0, 0.3, D); block(0, 0, W, 0.3);
  })();

  // --- Phòng ban ---
  const roomInfo = Object.fromEntries((DATA.rooms || []).map((r) => [r.id, r]));
  const rooms = [];
  /**
   * Định nghĩa hình học các phòng. door: { side: 'y1' | 'x0', at, width }.
   * area = khu vực mở (không có tường kính).
   */
  const ROOMS = [
    { id: 'ceo', x: 4, y: 0, w: 7, d: 6, h: 1.9, floor: '#ece4d6', door: { side: 'y1', at: 9.3, width: 1.4 }, label: [7.5, 3, 3.2] },
    { id: 'cfo', x: 13, y: 0, w: 8, d: 6, h: 1.9, floor: '#e9e2d2', door: { side: 'y1', at: 13.5, width: 1.4 }, label: [17, 3, 3.2] },
    { id: 'tmdt', x: 23, y: 0, w: 7, d: 6.5, h: 1.8, floor: '#e5e2dc', door: { side: 'y1', at: 23.5, width: 1.4 }, label: [27, 3.2, 2.6] },
    { id: 'hop', x: 32, y: 0, w: 9, d: 6, h: 1.9, floor: '#e3e6ec', door: { side: 'y1', at: 33, width: 1.4 }, label: [36.5, 3, 3.2] },
    { id: 'marketing', x: 16, y: 8.5, w: 6, d: 5.5, h: 1.8, floor: '#e8e3ef', door: { side: 'x0', at: 12.2, width: 1.4 }, label: [19, 11.2, 2.6] },
    { id: 'kol', x: 23.5, y: 8.5, w: 6.5, d: 5.5, h: 1.8, floor: '#f0e4e6', door: { side: 'y1', at: 24, width: 1.4 }, label: [26.7, 11.2, 2.6] },
    { id: 'media', x: 32, y: 8.5, w: 9, d: 5.5, h: 1.8, floor: '#e2e6ee', door: { side: 'y1', at: 33, width: 1.4 }, label: [36.5, 11.2, 2.6] },
    { id: 'design', x: 16, y: 16, w: 6, d: 6, h: 1.8, floor: '#e2ebe4', door: { side: 'x0', at: 19.8, width: 1.4 }, label: [19, 19, 2.6] },
    { id: 'ketoan', x: 23.5, y: 16, w: 6.5, d: 6, h: 1.8, floor: '#e6e7dd', door: { side: 'y1', at: 24, width: 1.4 }, label: [26.7, 19, 2.6] },
    { id: 'cskh', x: 32, y: 16, w: 4.6, d: 6, h: 1.8, floor: '#e4ecef', door: { side: 'y1', at: 32.6, width: 1.4 }, label: [34.3, 19, 2.6] },
    { id: 'khovan', x: 37.2, y: 16, w: 3.8, d: 9.8, area: true, floor: '#d9d3c6', label: [39.1, 20.6, 2.4] },
    { id: 'chung', x: 0.4, y: 13.2, w: 7.6, d: 7.2, area: true, floor: '#dcd6cc', label: [4.2, 16.8, 2.2] },
    { id: 'thugian', x: 0.4, y: 21.2, w: 7.6, d: 4.6, area: true, floor: '#e8dcc8', label: [4.2, 23.5, 2] },
    { id: 'sanh', x: 0.4, y: 2.6, w: 3.4, d: 9, area: true, floor: null, label: [2.4, 9.6, 1.9] },
    // Sân chào cờ: chỉ nhãn bấm được (không phủ vùng bấm lên sân để vẫn bấm sàn để đi lại được)
    { id: 'sanco', x: 8.6, y: 7.6, w: 6.8, d: 14, area: true, ghost: true, label: null },
  ];

  function roomContains(r, x, y) { return x > r.x && x < r.x + r.w && y > r.y && y < r.y + r.d; }

  function buildRoom(def) {
    const info = roomInfo[def.id] || { name: def.id };
    const g = drawable(def.x + def.w / 2 + def.y + def.d / 2, 'room');
    g.dataset.room = def.id;
    const { x, y, w, d } = def;
    // nền phòng (phòng "ghost" chỉ có nhãn, không phủ vùng bấm)
    if (def.ghost) {
      // không vẽ gì
    } else if (def.floor) {
      poly(g, [[x, y, 0.02], [x + w, y, 0.02], [x + w, y + d, 0.02], [x, y + d, 0.02]], def.floor, { class: 'room-floor', opacity: def.area ? 0.55 : 1 });
    } else {
      poly(g, [[x, y, 0.02], [x + w, y, 0.02], [x + w, y + d, 0.02], [x, y + d, 0.02]], '#ffffff', { class: 'room-floor', opacity: 0.001 });
    }
    if (!def.ghost) el('polygon', { points: pts([[x, y, 0.03], [x + w, y, 0.03], [x + w, y + d, 0.03], [x, y + d, 0.03]]), class: 'room-outline', fill: 'none' }, g);
    const content = el('g', { class: 'room-content' }, g);
    const front = el('g', {}, g);
    if (!def.area) {
      // tường phía sau (không vẽ nếu sát tường ngoài)
      const back = el('g', {}, content);
      if (y > 0.1) wallWithDoor(back, x, y, x + w, y, def.h, def.door, 'y0');
      if (x > 0.1) wallWithDoor(back, x, y, x, y + d, def.h, def.door, 'x0');
      // tường phía trước
      wallWithDoor(front, x, y + d, x + w, y + d, def.h, def.door, 'y1');
      wallWithDoor(front, x + w, y, x + w, y + d, def.h, def.door, 'x1');
    }
    const room = { def, info, g, content, items: [] };
    rooms.push(room);
    return room;
  }

  function wallWithDoor(parent, ax, ay, bx, by, h, door, side) {
    if (door && door.side === side) {
      const alongX = ay === by;
      const a = alongX ? ax : ay, b = alongX ? bx : by, s = door.at, e = door.at + door.width;
      if (s > a) glassWall(parent, alongX ? a : ax, alongX ? ay : a, alongX ? s : ax, alongX ? ay : s, h);
      if (e < b) glassWall(parent, alongX ? e : ax, alongX ? ay : e, alongX ? b : ax, alongX ? ay : b, h);
      // khung cửa vàng
      [s, e].forEach((p) => {
        const [x1, y1] = iso(alongX ? p : ax, alongX ? ay : p, 0), [x2, y2] = iso(alongX ? p : ax, alongX ? ay : p, h);
        el('line', { x1, y1, x2, y2, stroke: '#e7b64a', 'stroke-width': 3 }, parent);
      });
    } else {
      glassWall(parent, ax, ay, bx, by, h);
    }
  }

  /** Vật thể trong phòng: tự sắp xếp theo độ sâu bên trong nhóm phòng. */
  function item(room, key, fn) {
    const g = el('g', {});
    g.dataset.key = key;
    fn(g);
    room.items.push({ key, g });
  }
  function flushRoom(room) {
    room.items.sort((a, b) => a.key - b.key).forEach((it) => room.content.appendChild(it.g));
  }

  const R = Object.fromEntries(ROOMS.map((def) => [def.id, buildRoom(def)]));

  // ---- Nhân sự thật (từ CSDL qua DATA.staff), xếp vào phòng theo phòng ban ----
  const STAFF = Array.isArray(DATA.staff) ? DATA.staff.filter((s) => s && s.name) : [];
  function roomOfStaff(s) {
    if (s.room && R[s.room]) return s.room; // phòng do PHP xếp sẵn (office_room_of)
    const d = String(s.department || '').toLowerCase(), p = String(s.position || '').toLowerCase();
    if (s.code === 'KA000' || /(^|\W)ceo(\W|$)|tổng giám đốc/.test(p) || d.includes('ban điều hành')) return 'ceo';
    if (/(^|\W)cfo(\W|$)|giám đốc tài chính/.test(p) || d.includes('tài chính')) return 'cfo';
    if (d.includes('kế toán')) return 'ketoan';
    if (d.includes('kho')) return 'khovan';
    if (d.includes('design') || d.includes('thiết kế')) return 'design';
    if (d.includes('mcn') || d.includes('kol') || d.includes('koc') || d.includes('affiliate')) return 'kol';
    if (d.includes('ecommerce') || d.includes('thương mại điện tử') || d.includes('tmđt')) return 'tmdt';
    if (d.includes('media')) return 'media';
    if (d.includes('marketing')) return 'marketing';
    if (d.includes('chăm sóc') || d.includes('cskh')) return 'cskh';
    if (d.includes('lễ tân') || d.includes('hành chính')) return 'sanh';
    return 'chung';
  }
  const lead = (s) => (/trưởng|giám đốc|ceo|cfo|quản lý|leader/i.test(s.position || '') ? 0 : 1);
  const staffByRoom = {};
  STAFF.forEach((s) => { const id = roomOfStaff(s); (staffByRoom[id] = staffByRoom[id] || []).push(s); });
  Object.values(staffByRoom).forEach((list) => list.sort((a, b) => lead(a) - lead(b)));
  const seatQueue = Object.fromEntries(Object.entries(staffByRoom).map(([k, v]) => [k, v.slice()]));
  const SUITS = [C.suit, C.shirt, '#2b2f3a', '#25365f', '#4b515e', '#1f4f4a'];
  function staffOpts(s, room) {
    if (!s) return null;
    let h = 0; for (const ch of String(s.code || s.name)) h = (h * 31 + ch.charCodeAt(0)) >>> 0;
    return {
      name: s.name,
      role: [s.position, s.department].filter(Boolean).join(' · '),
      room,
      code: s.code || '',
      username: s.username || '',
      online: !!s.online,
      female: s.gender ? /nữ|female|f/i.test(s.gender) : undefined,
      suit: SUITS[h % SUITS.length],
      say: (s.online ? 'Đang trực tuyến' : 'Chưa trực tuyến') + (s.code ? ' · Mã NV ' + s.code : ''),
    };
  }
  /** Lấy nhân sự kế tiếp của phòng cho một chỗ ngồi (null = chỗ trống). */
  const nextStaff = (room) => staffOpts((seatQueue[room] || []).shift(), room);
  const CEO = (staffByRoom.ceo || [])[0];
  const ceoName = CEO ? CEO.name : DATA.user.name;

  // ---- Workstations helper cho các phòng: mỗi bàn nhận 1 nhân sự thật của phòng, thiếu thì để bàn trống ----
  function officeRow(r, xs, y, side) {
    xs.forEach((px) => {
      const p = nextStaff(r.def.id);
      item(r, px + y + (side === 'front' ? 0.9 : 0), (g) => workstation(g, px, y, { side, person: !!p, p: p || {} }));
    });
  }

  // ---- Phòng CEO ----
  (() => {
    const r = R.ceo;
    item(r, 5, (g) => { shelf(g, 4.6, 0.25, 3.2, 0.45, 2.1); shelf(g, 8.3, 0.25, 2.2, 0.45, 2.1); });
    item(r, 0, (g) => {
      const p = planeZ(g, 5.4, 1.7, 0.03);
      el('rect', { x: 0, y: 0, width: 420, height: 330, rx: 20, fill: '#9c7b4f', opacity: 0.35 }, p);
      el('rect', { x: 20, y: 20, width: 380, height: 290, rx: 16, fill: 'none', stroke: '#e7b64a', 'stroke-width': 6, opacity: 0.6 }, p);
    });
    const ceo = nextStaff('ceo') || { name: DATA.user.name, role: 'Tổng Giám đốc', room: 'ceo' };
    item(r, 9.5, (g) => {
      chair(g, 7.6, 1.85, '#16181d', 'front');
      box(g, 7.32, 1.45, 0.42, 0.56, 0.1, 0.75, '#16181d', { solid: false });
      person(g, 7.6, 1.95, { ...ceo, seated: true, suit: '#18233f', say: 'Phòng CEO. Bấm "Vào phòng" để xem tổng quan toàn tập đoàn.' });
    });
    item(r, 10.9, (g) => {
      box(g, 6.2, 2.45, 0, 2.9, 1.05, 0.74, '#4a2f1d', { top: '#6e4a2f', stroke: 'rgba(231,182,74,.5)', sw: 0.8 });
      box(g, 7.2, 2.65, 0.74, 0.62, 0.42, 0.03, '#c7cbd2', { solid: false });
      box(g, 7.2, 2.62, 0.77, 0.62, 0.04, 0.36, '#2d3138', { solid: false, left: '#2b2f37', top: '#2d3138' });
      const [cx, cy] = iso(8.6, 2.75, 0.74);
      el('ellipse', { cx, cy: cy - 3, rx: 6, ry: 3, fill: '#e7b64a' }, g);
      el('rect', { x: cx - 1, y: cy - 16, width: 2, height: 13, fill: '#e7b64a' }, g);
      const [nx, ny] = iso(6.6, 2.8, 0.74);
      el('rect', { x: nx - 8, y: ny - 6, width: 16, height: 5, rx: 1, fill: '#e7b64a' }, g);
    });
    item(r, 12, (g) => { chair(g, 7, 4.4, '#ece6da', 'back'); chair(g, 8.4, 4.4, '#ece6da', 'back'); });
    item(r, 11.2, (g) => plant(g, 10.4, 0.8, 1.15, { tall: true, pot: '#1b1d22' }));
    item(r, 9.9, (g) => plant(g, 4.7, 5.2, 1.0, { flowers: '#ffffff', pot: '#1b1d22' }));
    flushRoom(r);
  })();

  // ---- Phòng CFO (cạnh phòng CEO) ----
  (() => {
    const r = R.cfo;
    item(r, 14.5, (g) => { shelf(g, 13.5, 0.25, 3.0, 0.45, 2.0, { color: '#2e3442' }); });
    item(r, 0, (g) => {
      const p = planeZ(g, 14.6, 1.8, 0.03);
      el('rect', { x: 0, y: 0, width: 380, height: 300, rx: 18, fill: '#7d6a4f', opacity: 0.28 }, p);
      el('rect', { x: 18, y: 18, width: 344, height: 264, rx: 14, fill: 'none', stroke: '#e7b64a', 'stroke-width': 5, opacity: 0.55 }, p);
    });
    // két sắt
    item(r, 18.2 + 1, (g) => {
      box(g, 17.6, 0.4, 0, 0.9, 0.8, 1.05, '#3a3f4a', { top: '#4a505c', stroke: 'rgba(231,182,74,.45)', sw: 0.7 });
      const [cx, cy] = iso(18.05, 1.2, 0.6);
      el('circle', { cx, cy, r: 5, fill: 'none', stroke: '#e7b64a', 'stroke-width': 1.8 }, g);
      el('line', { x1: cx, y1: cy - 5, x2: cx, y2: cy + 5, stroke: '#e7b64a', 'stroke-width': 1 }, g);
    });
    const cfo = nextStaff('cfo');
    item(r, 16.6 + 1.95, (g) => {
      chair(g, 16.6, 1.85, '#16181d', 'front');
      box(g, 16.32, 1.45, 0.42, 0.56, 0.1, 0.7, '#16181d', { solid: false });
      if (cfo) person(g, 16.6, 1.95, { ...cfo, seated: true, suit: '#2b2f3a', tie: '#e7b64a' });
    });
    item(r, 16.6 + 2.95, (g) => {
      box(g, 15.3, 2.45, 0, 2.7, 1.0, 0.74, '#3b2a1e', { top: '#5a3f2a', stroke: 'rgba(231,182,74,.45)', sw: 0.8 });
      box(g, 16.3, 2.62, 0.74, 0.6, 0.4, 0.03, '#c7cbd2', { solid: false });
      box(g, 16.3, 2.6, 0.77, 0.6, 0.04, 0.34, '#2d3138', { solid: false, left: '#2b2f37', top: '#2d3138' });
      // sổ sách + máy tính tiền
      const [bx, by] = iso(15.7, 2.8, 0.74);
      el('rect', { x: bx - 7, y: by - 8, width: 14, height: 6, rx: 1, fill: '#9b3d3d' }, g);
      el('rect', { x: bx - 6, y: by - 12, width: 12, height: 5, rx: 1, fill: '#3d5d9b' }, g);
    });
    item(r, 17 + 4.4, (g) => { chair(g, 16, 4.4, '#ece6da', 'back'); chair(g, 17.3, 4.4, '#ece6da', 'back'); });
    // chỗ ngồi thêm cho nhân sự cùng phòng ban (nếu có)
    officeRow(r, [19.9], 3.3, 'back');
    item(r, 20.4 + 5.2, (g) => plant(g, 20.4, 5.3, 1.0, { flowers: '#ffffff', pot: '#1b1d22' }));
    item(r, 13.6 + 5.3, (g) => plant(g, 13.6, 5.3, 1.0, { tall: true, pot: '#1b1d22' }));
    flushRoom(r);
  })();

  // ---- Phòng họp (cánh phía đông) – phòng dùng chung, ghế trống ----
  (() => {
    const r = R.hop, ox = 19; // dịch toàn bộ bố cục phòng họp cũ sang cánh đông
    item(r, 0.5, (g) => screenOnWallY(g, 15.2 + ox, 0.02, 1.95, 3.4, 1.15, 'chart'));
    const backY = 1.75, frontY = 4.25;
    [15, 16.2, 17.4, 18.6].forEach((px, k) => item(r, 10 + k, (g) => chair(g, px + ox, backY - 0.05, '#2b2f3a', 'front')));
    item(r, 20, (g) => box(g, 14.4 + ox, 2.2, 0, 5, 1.6, 0.72, '#f4f1ea', { top: '#f8f6f1', stroke: 'rgba(0,0,0,.08)' }));
    item(r, 20.5, (g) => chair(g, 19.9 + ox, 3, '#2b2f3a', 'front'));
    [15.6, 17.4].forEach((px, k) => item(r, 21 + k, (g) => chair(g, px + ox, frontY, '#2b2f3a', 'back')));
    item(r, 21.2, (g) => plant(g, 20.4 + ox, 0.8, 1, { tall: true }));
    item(r, 22.5, (g) => plant(g, 32.6, 0.8, 1, { flowers: '#ffffff' }));
    flushRoom(r);
  })();

  // ---- Phòng Ecommerce ----
  (() => {
    const r = R.tmdt;
    item(r, 0.4, (g) => screenOnWallY(g, 24.4, 0.02, 1.95, 2.3, 1.1, 'live'));
    officeRow(r, [24.6, 26.4], 2.2, 'back');
    officeRow(r, [25.5, 27.3], 4.3, 'front');
    item(r, 28.6 + 2, (g) => {
      box(g, 28.2, 1.2, 0, 0.8, 0.8, 0.6, '#c99a5f', { top: '#d8ad75' });
      box(g, 28.3, 1.3, 0.6, 0.6, 0.6, 0.45, '#c99a5f', { top: '#e0b884', solid: false });
      box(g, 28.4, 2.3, 0, 0.7, 0.7, 0.5, '#c99a5f', { top: '#d8ad75' });
    });
    item(r, 29 + 5.6, (g) => plant(g, 29.3, 5.8, 0.9));
    flushRoom(r);
  })();

  // ---- Phòng Digital Marketing ----
  (() => {
    const r = R.marketing;
    item(r, 16.2 + 8.6, (g) => {
      const p = planeY(g, 17, 8.52, 1.5);
      el('rect', { x: 0, y: 0, width: 260, height: 110, rx: 6, fill: '#f7f7f5', stroke: '#c9ccd2', 'stroke-width': 4 }, p);
      ['#ffd36b', '#ff9aa2', '#9ad0ff', '#b8f0a0', '#ffd36b', '#ff9aa2'].forEach((c, k) => el('rect', { x: 16 + (k % 3) * 80, y: 14 + Math.floor(k / 3) * 46, width: 58, height: 36, fill: c }, p));
    });
    officeRow(r, [17.4, 19.4], 10.2, 'back');
    officeRow(r, [17.4, 19.4], 12, 'front');
    item(r, 21.4 + 9.1, (g) => plant(g, 21.4, 9.1, 0.9, { flowers: '#ff8fb1' }));
    flushRoom(r);
  })();

  // ---- Phòng MCN/KOL/KOC ----
  (() => {
    const r = R.kol;
    item(r, 24 + 9, (g) => {
      const p = planeY(g, 24, 8.52, 1.55);
      el('rect', { x: 0, y: 0, width: 300, height: 150, fill: '#f6dfe4' }, p);
      el('text', { x: 150, y: 90, 'text-anchor': 'middle', 'font-size': 40, 'font-weight': 800, fill: '#c2185b', 'font-family': 'Be Vietnam Pro, sans-serif' }, p).textContent = 'LIVE';
    });
    item(r, 25.4 + 10.8, (g) => {
      box(g, 24.8, 10.5, 0, 1.3, 0.6, 0.7, '#ffffff', { top: '#f3e8ea' });
      [[25, 10.7], [25.35, 10.7], [25.7, 10.7]].forEach(([px, py], k) => {
        const [sx, sy] = iso(px, py, 0.7);
        el('rect', { x: sx - 2.5, y: sy - 12, width: 5, height: 12, rx: 1.5, fill: ['#4f8db3', '#e7b64a', '#2f7a3b'][k] }, g);
      });
    });
    const host = nextStaff('kol');
    if (host) item(r, 25.5 + 10, (g) => person(g, 25.5, 10.1, { ...host, suit: '#c2185b' }));
    item(r, 27.6 + 12, (g) => {
      // đèn vòng + điện thoại trên chân máy
      box(g, 27.55, 11.95, 0, 0.1, 0.1, 1.1, '#2a2d35', { solid: false });
      block(27.4, 11.8, 27.8, 12.2);
      const [cx, cy] = iso(27.6, 12, 1.45);
      el('ellipse', { cx, cy, rx: 15, ry: 15, fill: 'none', stroke: '#fff6dc', 'stroke-width': 4 }, g);
      el('ellipse', { cx, cy, rx: 15, ry: 15, fill: 'none', stroke: '#ffe9a6', 'stroke-width': 9, opacity: 0.35, filter: 'url(#f-glow)' }, g);
      el('rect', { x: cx - 4, y: cy - 7, width: 8, height: 14, rx: 2, fill: '#111' }, g);
    });
    officeRow(r, [28.2], 9.2, 'back');
    item(r, 24 + 13.3, (g) => sofa(g, 24, 12.6, 1.6, 0.9, '#efd8dd', 'y0'));
    flushRoom(r);
  })();

  // ---- Phòng Media (studio quay dựng) ----
  (() => {
    const r = R.media;
    // phông xanh quay hình trên tường sau
    item(r, 37 + 8.6, (g) => {
      const p = planeY(g, 36.6, 8.52, 1.75);
      el('rect', { x: 0, y: 0, width: 340, height: 175, rx: 4, fill: '#2fae5a' }, p);
      el('rect', { x: 0, y: 0, width: 340, height: 175, rx: 4, fill: 'none', stroke: '#1f7a3e', 'stroke-width': 6 }, p);
      const fl = planeZ(g, 36.6, 8.55, 0.03);
      el('rect', { x: 0, y: 0, width: 340, height: 170, fill: '#2fae5a', opacity: 0.7 }, fl);
    });
    // máy quay trên chân máy
    item(r, 38.4 + 12.4, (g) => {
      box(g, 38.35, 12.35, 0, 0.1, 0.1, 0.95, '#2a2d35', { solid: false });
      block(38.1, 12.1, 38.7, 12.7);
      box(g, 38.15, 12.2, 0.95, 0.45, 0.3, 0.28, '#1b1d22', { solid: false });
      const [lx, ly] = iso(38.25, 12.2, 1.09);
      el('circle', { cx: lx, cy: ly, r: 4, fill: '#3fb4ff' }, g);
      const [rx, ry] = iso(38.8, 12.6, 1.2);
      el('circle', { cx: rx + 6, cy: ry - 6, r: 3, fill: '#ff2d55' }, g);
    });
    // đèn softbox hai bên
    [[36.9, 11.6], [40.4, 11.2]].forEach(([sx, sy]) => item(r, sx + sy, (g) => {
      box(g, sx - 0.05, sy - 0.05, 0, 0.1, 0.1, 1.2, '#2a2d35', { solid: false });
      block(sx - 0.25, sy - 0.25, sx + 0.25, sy + 0.25);
      box(g, sx - 0.3, sy - 0.08, 1.15, 0.6, 0.16, 0.5, '#f4f6fa', { solid: false, left: '#fffbe8' });
      const [cx, cy] = iso(sx, sy, 1.4);
      el('circle', { cx, cy, r: 14, fill: '#fff4c8', opacity: 0.35, filter: 'url(#f-glow)' }, g);
    }));
    // bàn dựng video
    officeRow(r, [33.2, 35], 10.2, 'back');
    officeRow(r, [33.2, 35], 12, 'front');
    item(r, 40.4 + 9.1, (g) => plant(g, 40.4, 9.1, 0.9, { tall: true }));
    flushRoom(r);
  })();

  // ---- Phòng Design ----
  (() => {
    const r = R.design;
    item(r, 17 + 16.1, (g) => {
      const p = planeY(g, 17.2, 16.02, 1.5);
      el('rect', { x: 0, y: 0, width: 240, height: 100, rx: 6, fill: '#f7f7f5', stroke: '#c9ccd2', 'stroke-width': 4 }, p);
      ['#1e2d52', '#e7b64a', '#f3ead6', '#2f7a3b', '#c2185b'].forEach((c, k) => el('rect', { x: 16 + k * 44, y: 16, width: 34, height: 34, rx: 4, fill: c }, p));
      el('text', { x: 16, y: 82, 'font-size': 20, 'font-weight': 800, fill: '#1e2d52', 'font-family': 'Be Vietnam Pro, sans-serif' }, p).textContent = 'Brand palette';
    });
    officeRow(r, [17.4, 19.6], 17.6, 'back');
    officeRow(r, [17.4, 19.6], 19.6, 'front');
    item(r, 21.4 + 21.4, (g) => plant(g, 21.4, 21.4, 0.9));
    flushRoom(r);
  })();

  // ---- Phòng Kế toán ----
  (() => {
    const r = R.ketoan;
    item(r, 24 + 16.4, (g) => { shelf(g, 24, 16.15, 2.4, 0.45, 1.3, { color: '#d8d4cc' }); });
    item(r, 29.2 + 16.8, (g) => { box(g, 28.9, 16.3, 0, 0.8, 0.8, 1.0, '#3a3f4a', { top: '#4a505c' }); const [cx, cy] = iso(29.7, 16.7, 0.55); el('circle', { cx: cx + 2, cy, r: 4, fill: 'none', stroke: '#e7b64a', 'stroke-width': 1.6 }, g); });
    officeRow(r, [25, 27.2], 17.8, 'back');
    officeRow(r, [26.1], 19.9, 'front');
    item(r, 29.4 + 21.4, (g) => plant(g, 29.4, 21.4, 0.9, { flowers: '#ffffff' }));
    flushRoom(r);
  })();

  // ---- Phòng CSKH ----
  (() => {
    const r = R.cskh;
    item(r, 33 + 16.1, (g) => {
      const p = planeY(g, 32.6, 16.02, 1.5);
      el('rect', { x: 0, y: 0, width: 220, height: 90, rx: 6, fill: '#15181f' }, p);
      el('rect', { x: 6, y: 6, width: 208, height: 78, rx: 4, fill: 'url(#g-screen)' }, p);
      el('text', { x: 110, y: 40, 'text-anchor': 'middle', 'font-size': 22, 'font-weight': 800, fill: '#fff', 'font-family': 'Be Vietnam Pro, sans-serif' }, p).textContent = 'CSKH';
      el('text', { x: 110, y: 68, 'text-anchor': 'middle', 'font-size': 15, fill: '#d8f0ff', 'font-family': 'Be Vietnam Pro, sans-serif' }, p).textContent = 'Shopee · TikTok · Website';
    });
    officeRow(r, [33.2, 35.2], 17.6, 'back');
    officeRow(r, [34.2], 19.7, 'front');
    item(r, 36.1 + 21.5, (g) => plant(g, 36.1, 21.5, 0.8, { flowers: '#ff8fb1' }));
    flushRoom(r);
  })();

  // ---- Khu quản lý kho vận (mở) ----
  (() => {
    const r = R.khovan;
    // kệ hàng sát mép sàn
    item(r, 40.6 + 18, (g) => shelf(g, 40.3, 16.4, 0.6, 3.6, 1.9, { color: '#4b515e' }));
    item(r, 40.6 + 22.5, (g) => shelf(g, 40.3, 20.6, 0.6, 3.2, 1.9, { color: '#4b515e' }));
    // pallet thùng hàng
    [[37.7, 21.6], [37.7, 23.4], [39, 24.4]].forEach(([bx, by], k) => item(r, bx + by + 1, (g) => {
      box(g, bx, by, 0, 1.1, 1.1, 0.12, '#a07a4a', { top: '#b88c56' });
      box(g, bx + 0.05, by + 0.05, 0.12, 0.5, 0.5, 0.42, '#c99a5f', { top: '#d8ad75', solid: false });
      box(g, bx + 0.55, by + 0.05, 0.12, 0.5, 0.5, 0.42, '#c99a5f', { top: '#e0b884', solid: false });
      box(g, bx + 0.05, by + 0.55, 0.12, 0.5, 0.5, 0.42, '#c99a5f', { top: '#d8ad75', solid: false });
      if (k !== 1) box(g, bx + 0.3, by + 0.3, 0.54, 0.5, 0.5, 0.4, '#c99a5f', { top: '#e0b884', solid: false });
    }));
    // bàn đóng gói + nhân sự kho
    officeRow(r, [38.4], 17.2, 'back');
    item(r, 38 + 19.6, (g) => {
      box(g, 37.6, 19.2, 0, 1.6, 0.8, 0.8, '#e9e2d4', { top: C.wood });
      box(g, 37.8, 19.35, 0.8, 0.5, 0.45, 0.3, '#c99a5f', { top: '#e0b884', solid: false });
      const [cx, cy] = iso(38.8, 19.5, 0.8);
      el('rect', { x: cx - 6, y: cy - 6, width: 12, height: 4, rx: 1, fill: '#e7b64a' }, g);
    });
    flushRoom(r);
  })();

  // ---- Khu làm việc chung (mở) ----
  (() => {
    const r = R.chung;
    item(r, 0.7 + 16, (g) => { shelf(g, 0.35, 13.6, 0.5, 3.2, 1.9, { color: '#e9e2d4' }); shelf(g, 0.35, 17.2, 0.5, 2.8, 1.9, { color: '#e9e2d4' }); });
    const tables = [[2.6, 14.4], [2.6, 17.6]];
    tables.forEach(([tx, ty], ti) => {
      // dãy sau: người nhìn ra
      [0, 1.5, 3].forEach((dx) => {
        const p = nextStaff('chung');
        item(r, tx + dx + ty - 0.3, (g) => {
          chair(g, tx + dx + 0.5, ty - 0.2, '#2b2f3a', 'front');
          if (p) person(g, tx + dx + 0.5, ty - 0.15, { ...p, seated: true });
        });
      });
      item(r, tx + 2.2 + ty + 0.6, (g) => {
        box(g, tx, ty, 0, 4.4, 1.1, 0.7, '#f2f2f0', { top: C.wood });
        [0.5, 2, 3.5].forEach((dx) => monitor(g, tx + dx, ty + 0.3, 0.7, false, 0.5));
        [0.6, 2.1, 3.6].forEach((dx) => { const [lx, ly] = iso(tx + dx, ty + 0.85, 0.7); el('rect', { x: lx - 5, y: ly - 3, width: 10, height: 4, rx: 1, fill: '#c9ced6' }, g); });
      });
      if (ti === 0) [0.8, 2.3].forEach((dx) => {
        const p = nextStaff('chung');
        item(r, tx + dx + ty + 3, (g) => { chair(g, tx + dx + 0.5, ty + 1.5, '#2b2f3a', 'back'); if (p) person(g, tx + dx + 0.5, ty + 1.5, { ...p, seated: true, back: true }); });
      });
    });
    item(r, 7.6 + 13.6, (g) => plant(g, 7.6, 13.6, 0.85));
    item(r, 7.6 + 20, (g) => plant(g, 7.6, 20, 0.85, { flowers: '#ff8fb1' }));
    flushRoom(r);
  })();

  // ---- Khu thư giãn ----
  (() => {
    const r = R.thugian;
    item(r, 1 + 22.5, (g) => sofa(g, 0.7, 21.8, 1, 3.6, '#e2d3ba', 'x0'));
    item(r, 24, (g) => sofa(g, 2, 21.6, 3.6, 0.9, '#e2d3ba', 'y0'));
    item(r, 3.6 + 23.5, (g) => {
      const [cx, cy] = iso(3.6, 23.6, 0.4);
      el('ellipse', { cx, cy: cy + 8, rx: 34, ry: 16, fill: 'rgba(0,0,0,.15)' }, g);
      el('rect', { x: cx - 4, y: cy, width: 8, height: 13, fill: '#5a3a24' }, g);
      el('ellipse', { cx, cy, rx: 34, ry: 16, fill: '#8a5a35', stroke: '#e7b64a', 'stroke-width': 1.5 }, g);
      [[-12, -2], [10, 1], [0, 6]].forEach(([dx, dy]) => { el('rect', { x: cx + dx - 3, y: cy + dy - 7, width: 6, height: 7, rx: 1.5, fill: '#fff' }, g); });
      block(3.0, 23.0, 4.2, 24.2);
    });
    item(r, 0.9 + 25.3, (g) => plant(g, 0.9, 25.3, 1.1, { tall: true }));
    item(r, 7.5 + 22, (g) => plant(g, 7.5, 22, 0.9, { flowers: '#ff8fb1' }));
    // quầy cà phê
    item(r, 6.6 + 25.4, (g) => { box(g, 6, 25, 0, 1.6, 0.8, 0.85, '#3b2a1e', { top: '#e9dcc4' }); const [cx, cy] = iso(6.5, 25.3, 0.85); el('rect', { x: cx - 5, y: cy - 12, width: 10, height: 12, rx: 2, fill: '#2a2d35' }, g); });
    flushRoom(r);
  })();

  // ---- Quầy lễ tân ----
  (() => {
    const r = R.sanh;
    const rec = nextStaff('sanh');
    if (rec) item(r, 1.4 + 7.4, (g) => person(g, 1.5, 7.4, rec));
    item(r, 2.9 + 7.4, (g) => {
      box(g, 2.3, 4.9, 0, 0.9, 5, 0.95, '#1f232b', { top: '#f3ead6', stroke: 'rgba(231,182,74,.6)', sw: 0.8 });
      const p = planeX(g, 3.201, 9.7, 0.85);
      el('rect', { x: 0, y: 0, width: 480, height: 70, fill: 'none' }, p);
      el('text', { x: 240, y: 50, 'text-anchor': 'middle', 'font-size': 38, 'font-weight': 800, fill: 'url(#g-gold)', 'font-family': 'Be Vietnam Pro, sans-serif', 'letter-spacing': 2 }, p).textContent = 'TẬP ĐOÀN KING ALAN';
      goldLine(g, [[3.2, 4.9, 0.08], [3.2, 9.9, 0.08]], 1);
      monitor(g, 2.6, 7.2, 0.95, false, 0.5);
    });
    item(r, 3.5 + 3, (g) => plant(g, 3.4, 3.1, 1.2, { flowers: '#ff8fb1', pot: '#1b1d22' }));
    item(r, 1 + 11.9, (g) => plant(g, 1.2, 11.9, 1.15, { flowers: '#ffffff', pot: '#1b1d22' }));
    item(r, 1 + 1.6, (g) => plant(g, 1, 1.6, 1.3, { tall: true, pot: '#1b1d22' }));
    flushRoom(r);
  })();

  // --- Sân chào cờ ---
  const plaza = { flag: [11.2, 10.6] };
  (() => {
    const [fx, fy] = plaza.flag;
    const g = drawable(fx + fy, 'flag-area');
    // bục tròn 3 tầng
    [[2.1, 0, '#e9ecf0'], [1.6, 0.16, '#f4f5f7'], [1.05, 0.32, '#ffffff']].forEach(([r, z, col]) => {
      const [cx, cy] = iso(fx, fy, z), [, cy2] = iso(fx, fy, z + 0.16);
      const rx = r * TW / 2 * 1.0, ry = r * TH / 2 * 1.0;
      el('path', { d: `M${cx - rx},${cy2} L${cx - rx},${cy} A${rx},${ry} 0 0 0 ${cx + rx},${cy} L${cx + rx},${cy2} Z`, fill: shade('#c9ced6', 0.9) }, g);
      el('ellipse', { cx, cy: cy2, rx, ry, fill: col, stroke: '#e7b64a', 'stroke-width': 1.6 }, g);
    });
    block(fx - 1.6, fy - 1.6, fx + 1.6, fy + 1.6);
    const [bx, by] = iso(fx, fy, 0.48), [, ty] = iso(fx, fy, 4.1);
    el('rect', { x: bx - 2.4, y: ty, width: 4.8, height: by - ty, fill: 'url(#g-gold)' }, g);
    el('circle', { cx: bx, cy: ty - 3, r: 4.5, fill: '#ffe08a' }, g);
    const fg = el('g', { class: 'flag', transform: `translate(${bx + 2},${ty + 4})` }, g);
    el('path', { d: 'M0,0 C30,-8 60,8 96,0 L96,62 C60,70 30,54 0,62 Z', fill: 'url(#g-flag)' }, fg);
    el('use', { href: '#star5', x: 30, y: 13, width: 36, height: 36 }, fg);
    // diễn giả
    person(g, fx + 1.0, fy - 0.2, { name: ceoName, role: CEO ? [CEO.position, CEO.department].filter(Boolean).join(' · ') : 'Tổng Giám đốc', room: 'sanco', code: CEO ? CEO.code || '' : '', online: CEO ? !!CEO.online : false, say: 'Change or be replaced!', solid: false });
  })();
  // hàng người dự lễ chào cờ (hình minh hoạ, không gắn tên nhân sự)
  (() => {
    for (let row = 0; row < 4; row++) for (let col = 0; col < 5; col++) {
      const px = 11.2 + col * 0.85 - row * 0.15, py = 13.6 + row * 1.05 + col * 0.1;
      const g = drawable(px + py);
      const female = (row + col) % 3 === 1;
      person(g, px, py, { back: true, female, suit: C.shirt, pants: female ? '#1e2d52' : C.pants });
    }
  })();
  // hoa, cây, đèn quanh sân
  [[8.2, 9.8, '#ff8fb1'], [13.6, 8.6, '#ffffff']].forEach(([x, y, c]) => { const g = drawable(x + y + 1); flowerBed(g, x, y, 1.4, 1, c); block(x, y, x + 1.4, y + 1); });
  [[12.4, 7.2, 1.2, { tall: true }], [15.2, 22.9, 1, { flowers: '#ff8fb1' }], [8.9, 22.8, 1, { flowers: '#ffffff' }], [22.6, 7.5, 0.9, {}], [22.7, 15.1, 0.9, { flowers: '#ff8fb1' }], [29.3, 24.8, 1.2, { tall: true }], [21.8, 25, 1, { flowers: '#ffffff' }], [15.4, 14.6, 0.8, {}], [31.2, 7.3, 0.9, { flowers: '#ffffff' }], [35.8, 24.9, 1.1, { tall: true }], [31.2, 15.1, 0.8, {}]].forEach(([x, y, s, o]) => { const g = drawable(x + y); plant(g, x, y, s, o); });
  [[8.6, 7.6], [15.4, 7.6], [15.4, 21.6], [8.6, 21.6], [12, 21.6], [15.4, 11.5], [15.4, 18], [22.8, 23.2], [26.5, 23.2], [12, 25.3], [18, 25.3], [30.6, 23.2], [34.6, 23.2]].forEach(([x, y]) => { const g = drawable(x + y); lampPost(g, x, y); });

  // --- Nhân viên đi lại (hoạt cảnh) ---
  const walkers = [
    { route: [[16, 7.3], [22.2, 7.3], [22.2, 15], [16, 15]], opt: { female: false, suit: '#25365f' } },
    { route: [[12, 23.6], [20, 24.2], [33, 23.6], [20, 24.2]], opt: { female: true, suit: C.shirt } },
  ].map((w) => {
    const g = drawable(w.route[0][0] + w.route[0][1]);
    const p = person(g, 0, 0, { ...w.opt, solid: false, idle: false, cls: 'walker' });
    return { ...w, g, p, x: w.route[0][0], y: w.route[0][1], seg: 0, t: 0 };
  });

  // --- Nhân vật của người dùng ---
  const me = { x: 13.4, y: 21.4, path: [], g: el('g', { class: 'me' }) };
  (() => {
    me.ring = el('ellipse', { cx: 0, cy: 0, rx: 17, ry: 8, fill: 'none', stroke: '#59c3ff', 'stroke-width': 2.4, class: 'me-ring' }, me.g);
    me.body = person(me.g, 0, 0, { suit: '#0f1a33', solid: false, idle: false, tie: '#e7b64a' });
    me.body.classList.add('me-body');
    const tag = el('g', { transform: 'translate(0,-84) scale(1.25)' }, me.g);
    el('rect', { x: -26, y: -10, width: 52, height: 18, rx: 9, fill: '#0b1326', stroke: '#e7b64a', 'stroke-width': 1.2 }, tag);
    el('text', { x: 0, y: 3.5, 'text-anchor': 'middle', 'font-size': 10.5, 'font-weight': 700, fill: '#ffd36b', 'font-family': 'Be Vietnam Pro, sans-serif' }, tag).textContent = 'Bạn';
  })();
  const marker = el('g', { class: 'move-marker', opacity: 0 }, layerFx);
  el('ellipse', { cx: 0, cy: 0, rx: 22, ry: 11, fill: 'rgba(89,195,255,.18)', stroke: '#59c3ff', 'stroke-width': 2 }, marker);
  el('ellipse', { cx: 0, cy: 0, rx: 10, ry: 5, fill: '#59c3ff', opacity: 0.6 }, marker);

  // --- Sắp xếp theo độ sâu và gắn vào cảnh ---
  drawables.sort((a, b) => a.key - b.key).forEach((d) => layerObj.appendChild(d.g));

  /** Đặt một nhóm động (nhân vật di chuyển) đúng lớp theo độ sâu. */
  function placeDynamic(node, x, y) {
    const key = x + y;
    const inRoom = rooms.find((r) => roomContains(r.def, x, y));
    const container = inRoom ? inRoom.content : layerObj;
    const list = inRoom ? inRoom.items.map((it) => it.g) : drawables.map((d) => d.g);
    let before = null;
    for (const n of list) { if (n !== node && n.parentNode === container && parseFloat(n.dataset.key) > key) { before = n; break; } }
    if (node.parentNode !== container || node.nextSibling !== before) container.insertBefore(node, before);
    const [sx, sy] = iso(x, y, 0);
    node.setAttribute('transform', `translate(${sx.toFixed(1)},${sy.toFixed(1)})`);
  }
  placeDynamic(me.g, me.x, me.y);

  // ---------- Nhãn HTML (tên phòng, sự kiện) ----------
  const labels = [];
  function addLabel(wx, wy, wz, html, cls, onClick) {
    const n = document.createElement(onClick ? 'button' : 'div');
    if (onClick) n.type = 'button';
    n.className = 'olabel ' + (cls || '');
    n.innerHTML = html;
    if (onClick) n.addEventListener('click', (e) => { e.stopPropagation(); onClick(); });
    labelsEl.appendChild(n);
    const [x, y] = iso(wx, wy, wz);
    labels.push({ n, x, y });
    return n;
  }
  const esc = (s) => String(s).replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
  rooms.forEach((room) => {
    if (!room.def.label) return;
    const [lx, ly, lz] = room.def.label;
    room.labelEl = addLabel(lx, ly, lz, `${room.info.iconSvg || ''}<span>${esc(room.info.name)}</span>`, 'room-label', () => openRoom(room));
    room.labelEl.dataset.room = room.def.id;
  });
  addLabel(11.6, 20.8, 0.2, `<span class="ev-ico"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="4" width="18" height="18" rx="2"/><path d="M16 2v4M8 2v4M3 10h18"/></svg></span><span><strong>Sân chào cờ</strong><small>Lễ chào cờ đầu tuần</small><small>Thứ Hai - 08:00</small></span>`, 'event-label', () => openRoom(R.sanco));
  R.sanco.labelEl = labels[labels.length - 1].n;

  // ---------- Camera: phóng to / kéo ----------
  const bounds = { x0: iso(0, D)[0] - 40, x1: iso(W, 0)[0] + 40, y0: iso(0, 0, WALL_H)[1] - 20, y1: iso(W, D)[1] + 40 };
  const cam = { s: 1, tx: 0, ty: 0 };
  let fitS = 1, mobile = false;
  function fit() {
    const r = stage.getBoundingClientRect();
    const bw = bounds.x1 - bounds.x0, bh = bounds.y1 - bounds.y0;
    mobile = r.width < 760;
    if (mobile) {
      // điện thoại: phóng to quanh sân chào cờ, kéo để xem các phòng khác
      fitS = r.width / bw * 2.5;
      cam.s = fitS;
      const [cx, cy] = iso(13, 12);
      cam.tx = r.width / 2 - cx * cam.s;
      cam.ty = r.height * 0.44 - cy * cam.s;
    } else {
      fitS = Math.min(r.width / bw * 1.02, (r.height - 120) / bh * 1.08);
      cam.s = fitS;
      cam.tx = r.width / 2 - ((bounds.x0 + bounds.x1) / 2) * cam.s + r.width * 0.015;
      cam.ty = (r.height - 120) / 2 - ((bounds.y0 + bounds.y1) / 2) * cam.s + 22;
    }
    apply();
  }
  function apply() {
    world.setAttribute('transform', `translate(${cam.tx.toFixed(1)},${cam.ty.toFixed(1)}) scale(${cam.s.toFixed(4)})`);
    const ls = Math.max(0.72, Math.min(1.15, cam.s / fitS * 0.95 + 0.05)) * (mobile ? 0.72 : 1);
    labelsEl.style.setProperty('--ls', ls.toFixed(3));
    for (const l of labels) l.n.style.transform = `translate(${(l.x * cam.s + cam.tx).toFixed(1)}px,${(l.y * cam.s + cam.ty).toFixed(1)}px) translate(-50%,-100%) scale(var(--ls))`;
    positionPop();
  }
  function zoomAt(f, px, py) {
    const ns = Math.max(fitS * 0.7, Math.min(fitS * 2.8, cam.s * f));
    const k = ns / cam.s;
    cam.tx = px - (px - cam.tx) * k; cam.ty = py - (py - cam.ty) * k; cam.s = ns;
    apply();
  }
  const toWorld = (px, py) => {
    const sx = (px - cam.tx) / cam.s, sy = (py - cam.ty) / cam.s;
    // nghịch đảo iso tại z = 0
    const a = sx / (TW / 2), b = sy / (TH / 2);
    return [(a + b) / 2, (b - a) / 2];
  };

  let drag = null;
  svg.addEventListener('pointerdown', (e) => {
    if (e.button !== 0) return;
    drag = { x: e.clientX, y: e.clientY, tx: cam.tx, ty: cam.ty, moved: false };
  });
  window.addEventListener('pointermove', (e) => {
    if (!drag) return;
    const dx = e.clientX - drag.x, dy = e.clientY - drag.y;
    if (!drag.moved && Math.hypot(dx, dy) > 5) { drag.moved = true; stage.classList.add('dragging'); }
    if (drag.moved) { cam.tx = drag.tx + dx; cam.ty = drag.ty + dy; apply(); }
  });
  window.addEventListener('pointerup', () => { setTimeout(() => { drag = null; }, 0); stage.classList.remove('dragging'); });
  stage.addEventListener('wheel', (e) => {
    e.preventDefault();
    const r = stage.getBoundingClientRect();
    zoomAt(e.deltaY < 0 ? 1.12 : 1 / 1.12, e.clientX - r.left, e.clientY - r.top);
  }, { passive: false });
  document.querySelectorAll('[data-zoom]').forEach((b) => b.addEventListener('click', () => {
    const r = stage.getBoundingClientRect();
    if (b.dataset.zoom === 'reset') fit();
    else zoomAt(b.dataset.zoom === 'in' ? 1.2 : 1 / 1.2, r.width / 2, r.height / 2);
  }));
  window.addEventListener('resize', fit);

  // ---------- Tương tác ----------
  const panel = document.getElementById('room-panel');
  const pop = document.getElementById('npc-pop');
  let popTarget = null;

  function openRoom(room) {
    const info = room.info;
    panel.querySelector('[data-room-name]').textContent = info.name;
    panel.querySelector('[data-room-icon]').innerHTML = info.iconSvg || '';
    panel.querySelector('[data-room-desc]').textContent = info.desc || '';
    const inside = room.def.id === 'sanco' ? STAFF : (staffByRoom[room.def.id] || []);
    const online = inside.filter((p) => p.online).length;
    panel.querySelector('[data-room-people]').textContent = !STAFF.length ? 'Chưa có dữ liệu nhân sự'
      : SHARED.includes(room.def.id) && room.def.id !== 'sanco' ? 'Khu vực dùng chung'
      : inside.length ? `${inside.length} nhân sự · ${online} đang trực tuyến` : 'Chưa có nhân sự thuộc phòng này';
    panel.querySelector('[data-room-avatars]').innerHTML = inside.slice(0, 6).map((p) => `<span class="avatar sm${p.online ? ' on' : ''}" title="${esc(p.name)} · ${esc([p.position, p.department].filter(Boolean).join(' · '))}">${esc(String(p.name).split(' ').pop().charAt(0).toUpperCase())}</span>`).join('') + (inside.length > 6 ? `<span class="avatar sm more">+${inside.length - 6}</span>` : '');
    panel.querySelector('[data-room-link]').href = info.url || '#';
    panel.dataset.room = room.def.id;
    panel.classList.add('open');
    panel.setAttribute('aria-hidden', 'false');
    rooms.forEach((r) => { r.g.classList.toggle('selected', r === room); if (r.labelEl) r.labelEl.classList.toggle('selected', r === room); });
    hidePop();
    walkTo(...doorPoint(room));
  }
  const SHARED = ['hop', 'thugian', 'sanco'];
  function closeRoom() {
    panel.classList.remove('open');
    panel.setAttribute('aria-hidden', 'true');
    rooms.forEach((r) => { r.g.classList.remove('selected'); if (r.labelEl) r.labelEl.classList.remove('selected'); });
  }
  panel.querySelector('[data-close-room]').addEventListener('click', closeRoom);
  panel.querySelector('[data-room-chat]').addEventListener('click', () => { window.location.href = DATA.chatUrl; });
  // Gọi họp: mở biểu mẫu tạo lịch họp thật (lưu vào Lịch làm việc), điền sẵn phòng ban tham dự
  panel.querySelector('[data-room-meet]').addEventListener('click', () => {
    const name = (roomInfo[panel.dataset.room] || {}).name || '';
    const u = new URL(DATA.meetUrl, window.location.href);
    u.searchParams.set('title', 'Họp ' + name);
    u.searchParams.set('attendees', name);
    u.searchParams.set('back', window.location.pathname + window.location.search);
    window.location.href = u.toString();
  });

  function doorPoint(room) {
    const d = room.def;
    if (d.area) return [d.x + d.w / 2 + 0.5, d.y + d.d / 2 + 0.3];
    if (d.door.side === 'y1') return [d.door.at + d.door.width / 2, d.y + d.d - 0.6];
    return [d.x + 0.6, d.door.at + d.door.width / 2];
  }

  function showPop(node) {
    pop.querySelector('[data-npc-name]').textContent = node.dataset.name;
    pop.querySelector('[data-npc-role]').textContent = node.dataset.role;
    pop.querySelector('[data-npc-say]').textContent = node.dataset.say;
    popTarget = node;
    pop.hidden = false;
    positionPop();
  }
  function hidePop() { pop.hidden = true; popTarget = null; }
  function positionPop() {
    if (!popTarget || pop.hidden) return;
    const r = popTarget.getBoundingClientRect(), s = stage.getBoundingClientRect();
    pop.style.left = (r.left + r.width / 2 - s.left) + 'px';
    pop.style.top = (r.top - s.top - 8) + 'px';
  }
  pop.querySelector('[data-npc-chat]').addEventListener('click', () => { window.location.href = DATA.chatUrl; });

  svg.addEventListener('click', (e) => {
    if (drag && drag.moved) return;
    const npc = e.target.closest('.npc.clickable');
    if (npc) { e.stopPropagation(); showPop(npc); return; }
    const roomG = e.target.closest('.room');
    const r = stage.getBoundingClientRect();
    const [wx, wy] = toWorld(e.clientX - r.left, e.clientY - r.top);
    if (roomG) {
      const room = rooms.find((x) => x.g === roomG);
      if (room) { openRoom(room); return; }
    }
    hidePop();
    if (wx >= 0 && wy >= 0 && wx <= W && wy <= D) walkTo(wx, wy);
  });
  document.addEventListener('keydown', (e) => { if (e.key === 'Escape') { closeRoom(); hidePop(); } });

  // Hover phòng: làm sáng nhãn tương ứng
  rooms.forEach((room) => {
    room.g.addEventListener('mouseenter', () => room.labelEl && room.labelEl.classList.add('hover'));
    room.g.addEventListener('mouseleave', () => room.labelEl && room.labelEl.classList.remove('hover'));
    if (room.labelEl) {
      room.labelEl.addEventListener('mouseenter', () => room.g.classList.add('hover'));
      room.labelEl.addEventListener('mouseleave', () => room.g.classList.remove('hover'));
    }
  });

  function walkTo(tx, ty) {
    const path = findPath(me.x, me.y, tx, ty);
    if (!path) return;
    me.path = path.slice(1);
    const [mx, my] = iso(path[path.length - 1][0], path[path.length - 1][1]);
    marker.setAttribute('transform', `translate(${mx},${my})`);
    marker.setAttribute('opacity', 1);
    marker.classList.remove('pulse'); void marker.getBoundingClientRect(); marker.classList.add('pulse');
    me.g.classList.add('walking');
  }

  // ---------- Vòng lặp hoạt cảnh ----------
  let last = performance.now();
  const reduceMotion = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
  function tick(now) {
    const dt = Math.min(0.05, (now - last) / 1000); last = now;
    // nhân vật của tôi
    if (me.path.length) {
      const [tx, ty] = me.path[0];
      const dx = tx - me.x, dy = ty - me.y, dist = Math.hypot(dx, dy), step = 4.2 * dt;
      if (dist <= step) { me.x = tx; me.y = ty; me.path.shift(); } else { me.x += dx / dist * step; me.y += dy / dist * step; }
      if (dx - dy !== 0) me.body.setAttribute('transform', `scale(${dx - dy < 0 ? -1 : 1},1)`);
      placeDynamic(me.g, me.x, me.y);
      if (!me.path.length) { me.g.classList.remove('walking'); setTimeout(() => marker.setAttribute('opacity', 0), 400); }
    }
    // nhân viên đi lại
    if (!reduceMotion) for (const w of walkers) {
      const a = w.route[w.seg], b = w.route[(w.seg + 1) % w.route.length];
      const len = Math.hypot(b[0] - a[0], b[1] - a[1]);
      w.t += (1.3 * dt) / len;
      if (w.t >= 1) { w.t = 0; w.seg = (w.seg + 1) % w.route.length; }
      w.x = a[0] + (b[0] - a[0]) * w.t; w.y = a[1] + (b[1] - a[1]) * w.t;
      placeDynamic(w.g, w.x, w.y);
    }
    requestAnimationFrame(tick);
  }

  fit();
  // ?u=<username>: làm nổi bật và đưa camera tới chỗ ngồi của nhân sự đó (dùng từ trang hồ sơ)
  (() => {
    const u = new URLSearchParams(window.location.search).get('u');
    if (!u) return;
    const node = Array.from(svg.querySelectorAll('.npc.clickable')).find((n) => n.dataset.username === u);
    if (!node) {
      const s = STAFF.find((x) => x.username === u);
      const room = s && rooms.find((r) => r.def.id === roomOfStaff(s));
      if (room) openRoom(room);
      return;
    }
    el('ellipse', { cx: 0, cy: 0, rx: 18, ry: 9, class: 'focus-ring' }, node);
    node.classList.add('focused');
    const rr = stage.getBoundingClientRect();
    cam.s = fitS * (mobile ? 1.3 : 1.7);
    const [sx, sy] = iso(parseFloat(node.dataset.wx), parseFloat(node.dataset.wy));
    cam.tx = rr.width / 2 - sx * cam.s;
    cam.ty = rr.height * 0.66 - sy * cam.s;
    apply();
    showPop(node);
  })();
  document.getElementById('office-loading')?.remove();
  stage.classList.add('ready');
  requestAnimationFrame(tick);

  // để kiểm thử / gỡ lỗi
  window.KAOffice = { walkTo, openRoom: (id) => { const r = rooms.find((x) => x.def.id === id); if (r) openRoom(r); }, fit };
})();
