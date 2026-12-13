/* Khu thư giãn chibi: cảnh vector 7 khu, nhân vật thật (tài khoản) đi lại, cử chỉ, hoạt động; mọi thao tác lưu ở máy chủ (lounge-api). */
(() => {
  'use strict';
  const cfgEl = document.getElementById('lounge-data');
  const svg = document.getElementById('lounge-svg');
  if (!cfgEl || !svg) return;
  const CFG = JSON.parse(cfgEl.textContent);
  const NS = 'http://www.w3.org/2000/svg';
  const toast = (m) => window.KA && window.KA.toast ? window.KA.toast(m) : null;
  const esc = (s) => String(s ?? '').replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
  const reduce = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;
  let S = CFG.state || {};
  let fetchedAt = Date.now();

  function el(tag, attrs, parent) {
    const n = document.createElementNS(NS, tag);
    for (const k in attrs || {}) n.setAttribute(k, attrs[k]);
    if (parent) parent.appendChild(n);
    return n;
  }
  function txt(parent, x, y, s, attrs) { const t = el('text', Object.assign({ x, y }, attrs || {}), parent); t.textContent = s; return t; }
  function shade(hex, f) {
    const n = parseInt(hex.slice(1), 16);
    const ch = [n >> 16, (n >> 8) & 255, n & 255].map((v) => Math.round(Math.max(0, Math.min(255, f >= 1 ? v + (255 - v) * (f - 1) : v * f))));
    return `rgb(${ch.join(',')})`;
  }

  async function api(data) {
    const fd = new FormData();
    fd.append('_csrf', CFG.csrf);
    Object.entries(data).forEach(([k, v]) => fd.append(k, v));
    try {
      const r = await fetch(CFG.api, { method: 'POST', body: fd, credentials: 'same-origin' });
      return await r.json();
    } catch (e) {
      return { ok: false, msg: 'Mất kết nối, chưa lưu được.' };
    }
  }
  function setBalance(b) { if (typeof b === 'number') document.querySelectorAll('[data-coin-balance]').forEach((n) => { n.textContent = b.toLocaleString('vi-VN'); }); }
  async function act(data, quiet) {
    if (!CFG.db) { toast('Chưa kết nối cơ sở dữ liệu nên chưa lưu được.'); return null; }
    const res = await api(data);
    if (!quiet || !res.ok) toast(res.msg || (res.ok ? 'Đã lưu' : 'Không lưu được'));
    if (res.ok) { setBalance(res.balance); if (res.state) apply(res.state); }
    return res;
  }

  // =====================================================================
  // CẢNH 3D ISOMETRIC: hòn đảo KA LOUNGE với 7 phòng (cùng kiểu Trung tâm điều hành)
  // =====================================================================
  const TW = 64, TH = 32, ZH = 30, W = 22, D = 22;
  const iso = (x, y, z = 0) => [(x - y) * TW / 2, (x + y) * TH / 2 - z * ZH];
  const pts = (list) => list.map((p) => iso(p[0], p[1], p[2] || 0).map((n) => n.toFixed(1)).join(',')).join(' ');
  const poly = (g, list, fill, extra = {}) => el('polygon', Object.assign({ points: pts(list), fill }, extra), g);
  const VB = { x: -770, y: -170, w: 1540, h: 930 };
  // ---------- camera: kéo để di chuyển màn hình, Ctrl + cuộn / 2 ngón để thu phóng ----------
  const ZMIN = 1, ZMAX = 3.2;
  const cam = { x: VB.x + VB.w / 2, y: VB.y + VB.h / 2, z: 1, follow: true };
  const camT = { x: cam.x, y: cam.y, z: 1 };
  const tall = window.matchMedia('(max-width: 640px)');
  const asp = () => (tall.matches && svg.clientWidth ? svg.clientHeight / svg.clientWidth : VB.h / VB.w);
  const zMin = () => Math.max(ZMIN, VB.w * asp() / VB.h);
  const halfView = (z) => { const hw = VB.w / z / 2; return [hw, hw * asp()]; };
  const clampCam = (c) => {
    c.z = Math.max(zMin(), Math.min(ZMAX, c.z));
    const [hw, hh] = halfView(c.z);
    c.x = Math.max(VB.x + hw, Math.min(VB.x + VB.w - hw, c.x));
    c.y = Math.max(VB.y + hh, Math.min(VB.y + VB.h - hh, c.y));
    return c;
  };
  function applyCam() {
    clampCam(cam);
    const [hw, hh] = halfView(cam.z), w = hw * 2, h = hh * 2;
    svg.setAttribute('viewBox', `${(cam.x - w / 2).toFixed(1)} ${(cam.y - h / 2).toFixed(1)} ${w.toFixed(1)} ${h.toFixed(1)}`);
    const zl = document.querySelector('[data-cam-level]'); if (zl) zl.textContent = Math.round(cam.z * 100) + '%';
  }
  function camJump() { clampCam(camT); cam.x = camT.x; cam.y = camT.y; cam.z = camT.z; applyCam(); }
  function camTick(dt) {
    const k = Math.min(1, dt * 8);
    if (Math.abs(cam.x - camT.x) + Math.abs(cam.y - camT.y) + Math.abs(cam.z - camT.z) * 100 < 0.3) return;
    cam.x += (camT.x - cam.x) * k; cam.y += (camT.y - cam.y) * k; cam.z += (camT.z - cam.z) * k; applyCam();
  }
  // phóng to quanh 1 điểm (toạ độ svg) giữ điểm đó đứng yên trên màn hình
  function zoomAt(z, px, py) {
    const nz = Math.max(zMin(), Math.min(ZMAX, z));
    const base = camT;
    camT.x = px - (px - base.x) * base.z / nz; camT.y = py - (py - base.y) * base.z / nz; camT.z = nz;
    clampCam(camT);
  }
  applyCam();

  // ---------- lưới tìm đường A* (ô 0,5) ----------
  const CELL = 0.5, GW = W / CELL, GD = D / CELL;
  const blocked = new Uint8Array(GW * GD);
  function block(x0, y0, x1, y1) {
    const i0 = Math.max(0, Math.floor(x0 / CELL)), i1 = Math.min(GW - 1, Math.ceil(x1 / CELL) - 1);
    const j0 = Math.max(0, Math.floor(y0 / CELL)), j1 = Math.min(GD - 1, Math.ceil(y1 / CELL) - 1);
    for (let i = i0; i <= i1; i++) for (let j = j0; j <= j1; j++) blocked[j * GW + i] = 1;
  }
  const free = (i, j) => i >= 0 && j >= 0 && i < GW && j < GD && !blocked[j * GW + i];
  const freeAt = (x, y) => free(Math.floor(x / CELL), Math.floor(y / CELL));
  const clampI = (v, n) => Math.max(0, Math.min(n - 1, v));
  function nearestFree(i, j) {
    for (let r = 1; r < 12; r++) for (let dx = -r; dx <= r; dx++) for (let dy = -r; dy <= r; dy++) if (free(i + dx, j + dy)) return [i + dx, j + dy];
    return null;
  }
  function lineFree(a, b) {
    const n = Math.ceil(Math.hypot(b[0] - a[0], b[1] - a[1]) / (CELL / 3));
    for (let k = 1; k < n; k++) if (!freeAt(a[0] + (b[0] - a[0]) * k / n, a[1] + (b[1] - a[1]) * k / n)) return false;
    return true;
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
        if (dx && dy && !startBlocked && (!free(ci + dx, cj) || !free(ci, cj + dy))) continue;
        const nk = nj * GW + ni, cost = g[cur] + (dx && dy ? 1.414 : 1);
        if (cost < g[nk]) { g[nk] = cost; f[nk] = cost + h(nk); from[nk] = cur; open.push(nk); }
      }
    }
    if (from[goal] === -1 && goal !== start) return null;
    const path = [];
    for (let k = goal; k !== -1; k = from[k]) path.unshift([(k % GW + 0.5) * CELL, (((k / GW) | 0) + 0.5) * CELL]);
    path[0] = [sx, sy];
    if (exact) path[path.length - 1] = [tx, ty];
    if (path.length < 3) return path.slice(1);
    const out = [path[0]]; let k = 0;
    while (k < path.length - 1) { let far = k + 1; for (let m = path.length - 1; m > k + 1; m--) if (lineFree(path[k], path[m])) { far = m; break; } out.push(path[far]); k = far; }
    return out.slice(1);
  }

  // ---------- 7 phòng: toạ độ ô, cửa, chỗ ngồi/đứng [x, y, 'sit'|'', z] ----------
  const R = {
    'ca-phe': { x0: 1, y0: 1, x1: 7, y1: 6.5, floor: '#b5875a', deck: 1, pergola: 1, tall: ['x0', 'y0'], doors: { y1: 4, x1: 3.6 },
      slots: [[2.3, 3.5, 'sit', 0.55], [3.5, 3.5, 'sit', 0.55], [4.7, 3.5, 'sit', 0.55], [6, 5.2], [2.2, 5.6], [4.2, 5.8]] },
    'an-vat': { x0: 8, y0: 1, x1: 14, y1: 6.5, floor: '#c89a63', deck: 1, pergola: 1, tall: ['y0'], doors: { y1: 11, x0: 3.6, x1: 3.6 },
      slots: [[10.1, 3.2], [12.9, 4.4], [11.3, 5.7], [9.3, 5.1], [13.2, 2.8], [9.2, 3.4]] },
    game: { x0: 15, y0: 1, x1: 21, y1: 7, floor: '#3a4468', pergola: 1, tall: ['y0'], doors: { y1: 18, x0: 3.6 },
      slots: [[16.8, 4.1, 'sit', 0.2], [18, 4.5, 'sit', 0.2], [19.2, 4.1, 'sit', 0.2], [16, 6.1], [20, 6.1], [18, 6.3]] },
    'be-ca': { x0: 1, y0: 7.5, x1: 6.5, y1: 13.5, floor: null, tall: ['x0'], doors: { x1: 10.5, y0: 4, y1: 4 },
      slots: [[2.0, 8.4], [4.0, 8.3], [5.8, 9.4], [5.8, 11.8], [4.0, 12.9], [2.0, 12.9]] },
    'doc-sach': { x0: 15.5, y0: 8, x1: 21, y1: 14, floor: '#a6825c', deck: 1, pergola: 1, tall: [], doors: { x0: 11, y0: 18, y1: 18 },
      slots: [[17.45, 11.5, 'sit', 0.4], [19.65, 11.5, 'sit', 0.4], [16.6, 13.2], [18.6, 13.4], [20.3, 13.1], [20.4, 9.9]] },
    'tra-dao': { x0: 1, y0: 14.5, x1: 8, y1: 21, floor: '#8a6a3a', deck: 1, pergola: 1, tall: ['x0'], doors: { y0: 4, x1: 16.5 },
      slots: [[3.0, 17.6, 'sit', 0.1], [5.8, 17.6, 'sit', 0.1], [4.4, 16.2, 'sit', 0.1], [4.4, 19.0, 'sit', 0.1], [6.8, 20.2], [2.2, 20.3]] },
    'trong-cay': { x0: 9, y0: 15, x1: 15, y1: 21, floor: '#8b6a45', tall: [], doors: { y0: 12, x0: 18, x1: 18 },
      slots: [[10.4, 17.4], [11.8, 17.45], [13.0, 17.4], [10.6, 19.8], [12.4, 19.9], [14.2, 18.4]] },
  };
  const Z = R;
  const ENTRY = [18.6, 18.2];
  const zoneAt = (x, y) => Object.keys(R).find((k) => x > R[k].x0 && x < R[k].x1 && y > R[k].y0 && y < R[k].y1) || null;

  const defs = el('defs', {}, svg);
  defs.innerHTML = `
    <linearGradient id="lg-sky" x1="0" y1="0" x2="0" y2="1"><stop offset="0" stop-color="#3a2a6a"/><stop offset=".45" stop-color="#d9708a"/><stop offset=".8" stop-color="#ffb46b"/><stop offset="1" stop-color="#ffd98a"/></linearGradient>
    <linearGradient id="lg-sea" x1="0" y1="0" x2="0" y2="1"><stop offset="0" stop-color="#3fa3b8"/><stop offset=".5" stop-color="#1f6f8f"/><stop offset="1" stop-color="#0f3f5c"/></linearGradient><radialGradient id="rg-sun"><stop offset="0" stop-color="#fff6d0"/><stop offset=".4" stop-color="#ffd27a" stop-opacity=".9"/><stop offset="1" stop-color="#ffb46b" stop-opacity="0"/></radialGradient><radialGradient id="rg-pond"><stop offset="0" stop-color="#5fc4d6"/><stop offset="1" stop-color="#16607a"/></radialGradient><clipPath id="cp-pond" clipPathUnits="userSpaceOnUse"><circle cx="0" cy="0" r="150"/></clipPath>
    <linearGradient id="lg-gold" x1="0" y1="0" x2="1" y2="1"><stop offset="0" stop-color="#fff0b8"/><stop offset=".45" stop-color="#e7b64a"/><stop offset="1" stop-color="#9c7124"/></linearGradient>
    <linearGradient id="lg-water" x1="0" y1="0" x2="0" y2="1"><stop offset="0" stop-color="#3aa6d0"/><stop offset="1" stop-color="#0b3553"/></linearGradient>
    <linearGradient id="lg-screen" x1="0" y1="0" x2="1" y2="1"><stop offset="0" stop-color="#2a5fb8"/><stop offset="1" stop-color="#0c1730"/></linearGradient>
    <radialGradient id="rg-lamp"><stop offset="0" stop-color="#ffe7a3" stop-opacity=".6"/><stop offset="1" stop-color="#ffe7a3" stop-opacity="0"/></radialGradient>
    <radialGradient id="rg-plaza"><stop offset="0" stop-color="#ffe7a3" stop-opacity=".35"/><stop offset="1" stop-color="#ffe7a3" stop-opacity="0"/></radialGradient>
    `;
  const L = { bg: el('g', {}, svg), floor: el('g', {}, svg), hl: el('g', {}, svg), world: el('g', {}, svg), labels: el('g', {}, svg), fx: el('g', {}, svg) };
  L.people = L.world; L.garden = el('g', {});
  const items = []; // { g, key } – sắp xếp theo chiều sâu cùng nhân vật
  function item(key, fn) { const g = el('g', {}, L.world); g._key = key; items.push(g); if (fn) fn(g); return g; }
  function sortWorld() {
    const list = items.concat([...agents.values()].map((a) => { a.g._key = a.x + a.y + 0.05; return a.g; }));
    list.sort((p, q) => p._key - q._key).forEach((n) => L.world.appendChild(n));
  }
  /** Hộp: 3 mặt nhìn thấy (trái = mặt y+d, phải = mặt x+w, trên). */
  function box(g, x, y, z, w, d, h, color, opt = {}) {
    const grp = el('g', {}, g);
    poly(grp, [[x, y + d, z], [x + w, y + d, z], [x + w, y + d, z + h], [x, y + d, z + h]], opt.left || shade(color, 0.86));
    poly(grp, [[x + w, y, z], [x + w, y + d, z], [x + w, y + d, z + h], [x + w, y, z + h]], opt.right || shade(color, 0.66));
    poly(grp, [[x, y, z + h], [x + w, y, z + h], [x + w, y + d, z + h], [x, y + d, z + h]], opt.top || shade(color, 1.12));
    if (opt.solid !== false && z < 1) block(x, y, x + w, y + d);
    return grp;
  }
  const S100 = 0.01;
  function planeY(g, x, y, zTop) { const [ex, ey] = iso(x, y, zTop); return el('g', { transform: `matrix(${TW / 2 * S100},${TH / 2 * S100},0,${ZH * S100},${ex},${ey})` }, g); }
  function planeX(g, x, y, zTop) { const [ex, ey] = iso(x, y, zTop); return el('g', { transform: `matrix(${TW / 2 * S100},${-TH / 2 * S100},0,${ZH * S100},${ex},${ey})` }, g); }
  function planeZ(g, x, y, z) { const [ex, ey] = iso(x, y, z); return el('g', { transform: `matrix(${TW / 2 * S100},${TH / 2 * S100},${-TW / 2 * S100},${TH / 2 * S100},${ex},${ey})` }, g); }
  function cherry(g, x, y, s = 1) {
    const [bx, by] = iso(x, y, 0), r = 24 * s;
    el('ellipse', { cx: bx, cy: by, rx: r * 0.8, ry: r * 0.38, fill: '#000', opacity: 0.22 }, g);
    el('path', { d: `M${bx - 4},${by} C${bx - 6},${by - 36} ${bx + 9},${by - 44} ${bx + 2},${by - 70} L${bx + 7},${by - 70} C${bx + 15},${by - 44} ${bx + 4},${by - 34} ${bx + 5},${by} Z`, fill: '#4a2c22' }, g);
    const cy = by - 84 * s;
    [[0, 0, 1, '#f7b6cf'], [-0.85, 0.25, 0.75, '#f39ac0'], [0.85, 0.2, 0.8, '#fbd0e0'], [-0.4, -0.55, 0.7, '#f39ac0'], [0.45, -0.5, 0.72, '#f7b6cf'], [0, 0.55, 0.7, '#fbd0e0']].forEach(([dx, dy, rr, c]) => el('circle', { cx: bx + dx * r, cy: cy + dy * r, r: rr * r, fill: c }, g));
    block(x - 0.3, y - 0.3, x + 0.3, y + 0.3);
  }
  function palm(g, x, y, s = 1) {
    const [bx, by] = iso(x, y, 0);
    el('ellipse', { cx: bx, cy: by, rx: 30 * s, ry: 13 * s, fill: '#000', opacity: 0.2 }, g);
    const tx = bx + 16 * s, ty = by - 118 * s;
    el('path', { d: `M${bx - 5},${by} Q${bx - 4},${by - 70 * s} ${tx - 3},${ty} L${tx + 4},${ty + 2} Q${bx + 6},${by - 66 * s} ${bx + 6},${by} Z`, fill: '#8a6440' }, g);
    for (let i = 1; i < 7; i++) { const t = i / 7; el('path', { d: `M${bx - 5 + (tx - bx) * t * t},${by - 118 * s * t} h${11}`, stroke: '#6b4a2c', 'stroke-width': 2 }, g); }
    [[-1, -0.2, '#2f8a3f'], [1, -0.25, '#3aa34b'], [-0.75, 0.5, '#2b7a38'], [0.8, 0.5, '#3aa34b'], [0, -1, '#46b157'], [-0.2, 0.75, '#2f8a3f']].forEach(([dx, dy, c]) => {
      const ex = tx + dx * 62 * s, ey = ty + dy * 34 * s + 18 * s;
      el('path', { d: `M${tx},${ty} Q${(tx + ex) / 2},${ty + dy * 30 * s - 22 * s} ${ex},${ey} Q${(tx + ex) / 2 + 4},${ty + dy * 20 * s - 2} ${tx},${ty + 6} Z`, fill: c }, g);
    });
    [[-5, 4], [5, 5], [0, 9]].forEach(([dx, dy]) => el('circle', { cx: tx + dx, cy: ty + dy, r: 5 * s, fill: '#6b4a2c' }, g));
    block(x - 0.25, y - 0.25, x + 0.25, y + 0.25);
  }
  function umbrella(g, x, y, c1, c2) {
    const [bx, by] = iso(x, y, 0), [tx, ty] = iso(x, y, 1.9);
    el('ellipse', { cx: bx, cy: by, rx: 46, ry: 20, fill: '#000', opacity: 0.16 }, g);
    el('line', { x1: bx, y1: by, x2: tx, y2: ty, stroke: '#ddd', 'stroke-width': 3 }, g);
    for (let i = 0; i < 8; i++) { const a0 = i / 8 * Math.PI * 2, a1 = (i + 1) / 8 * Math.PI * 2; el('path', { d: `M${tx},${ty - 10} L${tx + Math.cos(a0) * 60},${ty + Math.sin(a0) * 26} L${tx + Math.cos(a1) * 60},${ty + Math.sin(a1) * 26} Z`, fill: i % 2 ? c1 : c2 }, g); }
    block(x - 0.15, y - 0.15, x + 0.15, y + 0.15);
  }
  function lounger(g, x, y, c) {
    box(g, x, y, 0, 0.6, 1.4, 0.22, '#f3efe6', { top: c });
    box(g, x, y, 0.22, 0.6, 0.35, 0.35, '#f3efe6', { top: c, solid: false });
  }
  function lantern(g, x, y, h = 1) {
    box(g, x - 0.07, y - 0.07, 0, 0.14, 0.14, h, '#2a2d35');
    box(g, x - 0.16, y - 0.16, h, 0.32, 0.32, 0.3, '#f4c45a', { top: '#3a2a12', left: '#ffe3a0', right: '#f0b54a', solid: false });
    const [cx, cy] = iso(x, y, h + 0.15);
    el('circle', { cx, cy, r: 26, fill: 'url(#rg-lamp)' }, g);
  }
  function xmasTree(g, x, y) {
    const [bx, by] = iso(x, y, 0);
    el('ellipse', { cx: bx, cy: by, rx: 26, ry: 12, fill: '#000', opacity: 0.25 }, g);
    el('rect', { x: bx - 4, y: by - 14, width: 8, height: 14, fill: '#5b3a1e' }, g);
    [[0, 70, 30], [16, 54, 24], [30, 38, 17]].forEach(([o, hgt, w]) => el('path', { d: `M${bx},${by - 14 - hgt} L${bx + w},${by - 14 - o} L${bx - w},${by - 14 - o} Z`, fill: '#1f6b3a' }, g));
    ['#e5484d', '#ffd23f', '#59c3ff', '#ff7ad9', '#e5484d', '#ffd23f'].forEach((c, i) => el('circle', { cx: bx + [-14, 10, -6, 14, -18, 4][i], cy: by - [24, 30, 44, 50, 18, 60][i], r: 2.6, fill: c }, g));
    el('path', { d: `M${bx},${by - 92} l3,7 7,0 -6,4 2,7 -6,-4 -6,4 2,-7 -6,-4 7,0z`, fill: '#ffd76a' }, g);
    block(x - 0.4, y - 0.4, x + 0.4, y + 0.4);
  }

  function backdrop() {
    const b = L.bg;
    el('rect', { x: VB.x, y: VB.y, width: VB.w, height: VB.h, fill: 'url(#lg-sky)' }, b);
    el('circle', { cx: 520, cy: 40, r: 120, fill: 'url(#rg-sun)' }, b);
    el('circle', { cx: 520, cy: 40, r: 34, fill: '#fff3c4' }, b);
    [[-560, -90, 1], [-200, -130, 0.8], [180, -100, 1.1], [640, -140, 0.7]].forEach(([x, y, k]) => { const g = el('g', { opacity: 0.85 }, b); [[0, 0, 40], [34, -12, 30], [64, 2, 34], [-30, 6, 26]].forEach(([dx, dy, r]) => el('circle', { cx: x + dx * k, cy: y + dy * k, r: r * k, fill: '#fff1e0' }, g)); });
    el('path', { d: `M${VB.x},110 Q-520,-10 -380,60 Q-250,0 -120,70 Q40,-20 200,60 Q360,0 520,70 Q640,30 ${VB.x + VB.w},100 L${VB.x + VB.w},200 L${VB.x},200 Z`, fill: '#5f8a5a' }, b);
    el('path', { d: `M${VB.x},130 Q-400,60 -200,110 Q0,60 240,115 Q480,70 ${VB.x + VB.w},120 L${VB.x + VB.w},200 L${VB.x},200 Z`, fill: '#3f6e48' }, b);
    el('rect', { x: VB.x, y: 120, width: VB.w, height: VB.h, fill: 'url(#lg-sea)' }, b);
    for (let i = 0; i < 34; i++) el('path', { d: `M${VB.x + ((i * 173) % VB.w)},${160 + ((i * 97) % 560)} q12,-5 24,0`, stroke: 'rgba(255,255,255,.35)', 'stroke-width': 1.6, fill: 'none' }, b);
    [[-640, 600], [660, 560], [-560, 300]].forEach(([x, y]) => { el('path', { d: `M${x},${y} l22,-34 l22,34 z`, fill: '#fff' }, b); el('path', { d: `M${x - 6},${y} h56 l-8,10 h-40 z`, fill: '#b0263a' }, b); });
  }

  function island() {
    const f = L.floor;
    const T = 0.9;
    poly(f, [[0, D, 0], [W, D, 0], [W, D, -T], [0, D, -T]], '#a77b4f');
    poly(f, [[W, 0, 0], [W, D, 0], [W, D, -T], [W, 0, -T]], '#7f5a38');
    poly(f, [[0, 0, 0], [W, 0, 0], [W, D, 0], [0, D, 0]], '#efdcab');
    poly(f, [[0.55, 0.55, 0], [W - 0.55, 0.55, 0], [W - 0.55, D - 0.55, 0], [0.55, D - 0.55, 0]], '#7cbd57');
    for (let i = 1; i < W - 1; i += 2) poly(f, [[i, 0.55, 0], [i + 1, 0.55, 0], [i + 1, D - 0.55, 0], [i, D - 0.55, 0]], '#86c661');
    for (let k = 0; k < 160; k++) { const x = 0.8 + ((k * 7.31) % 20.4), y = 0.8 + ((k * 3.77) % 20.4); const [gx, gy] = iso(x, y); el('path', { d: `M${gx - 2},${gy} l2,-5 l2,5`, stroke: '#5a9a3e', 'stroke-width': 1, fill: 'none' }, f); }
    const e = [iso(0, D), iso(W, D), iso(W, 0)];
    el('polyline', { points: e.map((p) => p.join(',')).join(' '), fill: 'none', stroke: 'url(#lg-gold)', 'stroke-width': 2.5 }, f);
    // quảng trường tròn lát đá
    const pz = planeZ(f, 11, 11, 0.004);
    el('circle', { cx: 0, cy: 0, r: 300, fill: '#e9dfc8', stroke: '#c9b48a', 'stroke-width': 6 }, pz);
    [230, 160].forEach((r) => el('circle', { cx: 0, cy: 0, r, fill: 'none', stroke: '#d6c6a2', 'stroke-width': 5 }, pz));
    for (let k = 0; k < 12; k++) { const a = k * Math.PI / 6; el('line', { x1: Math.cos(a) * 160, y1: Math.sin(a) * 160, x2: Math.cos(a) * 300, y2: Math.sin(a) * 300, stroke: '#d6c6a2', 'stroke-width': 4 }, pz); }
    // lối đi lát đá tới từng khu
    const path = (x0, y0, x1, y1) => {
      const w = 0.9, ax = Math.min(x0, x1) - (x0 === x1 ? w / 2 : 0), ay = Math.min(y0, y1) - (y0 === y1 ? w / 2 : 0);
      const pw = x0 === x1 ? w : Math.abs(x1 - x0), pd = y0 === y1 ? w : Math.abs(y1 - y0);
      const p = planeZ(f, ax, ay, 0.003);
      el('rect', { x: 0, y: 0, width: pw * 100, height: pd * 100, rx: 30, fill: '#e3d5b5', stroke: '#c9b48a', 'stroke-width': 3 }, p);
      for (let t = 25; t < Math.max(pw, pd) * 100 - 10; t += 45) el('rect', { x: x0 === x1 ? 18 : t - 16, y: x0 === x1 ? t - 16 : 18, width: x0 === x1 ? pw * 100 - 36 : 32, height: x0 === x1 ? 32 : pd * 100 - 36, rx: 8, fill: '#d6c49c' }, p);
    };
    [[4, 6.5, 4, 7.4], [3.55, 7.4, 9, 7.4], [9, 7.4, 9, 9.2], [11, 6.5, 11, 8.1], [18, 7, 18, 7.6], [13, 7.6, 18.45, 7.6], [13, 7.6, 13, 9.2], [15.5, 11, 13.8, 11], [6.5, 10.5, 8.2, 10.5], [8, 16.5, 8.5, 16.5], [8.5, 16.95, 8.5, 13.2], [4, 14.5, 4, 13.9], [12, 15, 12, 13.8], [W, 18.5, 16, 18.5], [16, 18.95, 16, 12.6], [16.45, 12.6, 13.6, 12.6]]
      .forEach((q) => path(...q));
    // cầu tàu lối vào
    poly(f, [[W, 17.5, 0], [W + 2.6, 17.5, -0.2], [W + 2.6, 19.5, -0.2], [W, 19.5, 0]], '#9a6a44');
    for (let k = 0; k < 6; k++) { const a = iso(W + k * 0.45, 17.5, -k * 0.035), b = iso(W + k * 0.45, 19.5, -k * 0.035); el('line', { x1: a[0], y1: a[1], x2: b[0], y2: b[1], stroke: '#5a3a22', 'stroke-width': 1.2 }, f); }
  }

  /** Hàng rào cây xanh (phía ngoài đảo) + lan can gỗ thấp có lối vào, sàn gỗ và giàn pergola đèn dây. */
  function walls(k) {
    const r = R[k];
    if (r.floor) {
      const p = planeZ(L.floor, r.x0, r.y0, 0.006);
      const fw = (r.x1 - r.x0) * 100, fd = (r.y1 - r.y0) * 100;
      el('rect', { x: 0, y: 0, width: fw, height: fd, rx: 14, fill: r.floor }, p);
      if (r.deck) for (let v = 22; v < fd; v += 22) el('line', { x1: 6, y1: v, x2: fw - 6, y2: v, stroke: 'rgba(60,35,15,.28)', 'stroke-width': 2 }, p);
      el('rect', { x: 6, y: 6, width: fw - 12, height: fd - 12, rx: 12, fill: 'none', stroke: 'rgba(255,230,170,.35)', 'stroke-width': 3 }, p);
    }
    r.hl = el('polygon', { points: pts([[r.x0, r.y0], [r.x1, r.y0], [r.x1, r.y1], [r.x0, r.y1]]), class: 'zone-hl', 'data-z': k }, L.hl);
    const side = (s) => {
      const hedge = r.tall.includes(s);
      const along = s === 'y0' || s === 'y1' ? 'x' : 'y';
      const a0 = along === 'x' ? r.x0 : r.y0, a1 = along === 'x' ? r.x1 : r.y1;
      const at = s === 'x0' ? r.x0 : s === 'x1' ? r.x1 : s === 'y0' ? r.y0 : r.y1;
      const door = r.doors[s];
      for (let u = a0; u < a1 - 1e-6; u += 1) {
        const u1 = Math.min(a1, u + 1);
        if (door !== undefined && u1 > door - 0.9 && u < door + 0.9) {
          const c0 = Math.max(u, door - 0.9), c1 = Math.min(u1, door + 0.9);
          if (c0 > u + 0.01) segment(u, c0); if (c1 < u1 - 0.01) segment(c1, u1);
          continue;
        }
        segment(u, u1);
      }
      function segment(s0, s1) {
        const P = (t, z) => (along === 'x' ? [t, at, z] : [at, t, z]);
        const key = along === 'x' ? (s0 + s1) / 2 + at - (hedge ? 0.6 : 0) : at + (s0 + s1) / 2 - (hedge ? 0.6 : 0);
        item(key, (g) => {
          if (hedge) {
            const t = 0.22, H = 0.6;
            if (along === 'x') box(g, s0, at - t, 0, s1 - s0, t * 2, H, '#3f8a3a', { top: '#5fae4c', solid: false });
            else box(g, at - t, s0, 0, t * 2, s1 - s0, H, '#3f8a3a', { top: '#5fae4c', solid: false });
            for (let q = 0; q < 3; q++) { const [fx, fy] = iso(...P(s0 + (s1 - s0) * (q + 0.5) / 3, H + 0.02)); el('circle', { cx: fx + (q - 1) * 2, cy: fy - 2, r: 2.4, fill: ['#ff7ab0', '#ffd23f', '#ffffff'][(q + Math.round(s0)) % 3] }, g); }
          } else {
            const h = 0.42;
            const a = iso(...P(s0, h)), b2 = iso(...P(s1, h)), a2 = iso(...P(s0, h * 0.55)), b3 = iso(...P(s1, h * 0.55));
            const pb = iso(...P(s0, 0));
            el('line', { x1: pb[0], y1: pb[1], x2: a[0], y2: a[1] - 3, stroke: '#7a5232', 'stroke-width': 3 }, g);
            el('line', { x1: a[0], y1: a[1], x2: b2[0], y2: b2[1], stroke: '#a8784c', 'stroke-width': 3.2 }, g);
            el('line', { x1: a2[0], y1: a2[1], x2: b3[0], y2: b3[1], stroke: '#8a6040', 'stroke-width': 2.2 }, g);
          }
        });
        const e = hedge ? 0.22 : 0.12;
        if (along === 'x') block(s0, at - e, s1, at + e); else block(at - e, s0, at + e, s1);
      }
    };
    ['x0', 'y0', 'x1', 'y1'].forEach(side);
    if (!r.pergola) return;
    const PH = 2.15;
    [[r.x0 + 0.1, r.y0 + 0.1], [r.x1 - 0.1, r.y0 + 0.1], [r.x0 + 0.1, r.y1 - 0.1], [r.x1 - 0.1, r.y1 - 0.1]].forEach(([x, y]) => item(x + y, (g) => box(g, x - 0.08, y - 0.08, 0, 0.16, 0.16, PH, '#8a6040', { solid: false })));
    item(r.x1 + r.y1 + 0.3, (g) => {
      const ln = (p0, p1, c, w) => { const a = iso(...p0), b2 = iso(...p1); el('line', { x1: a[0], y1: a[1], x2: b2[0], y2: b2[1], stroke: c, 'stroke-width': w, 'stroke-linecap': 'round' }, g); };
      for (let x = r.x0 + 0.1; x <= r.x1 - 0.05; x += 0.75) ln([x, r.y0 + 0.1, PH], [x, r.y1 - 0.1, PH], 'rgba(122,82,50,.85)', 2.2);
      ln([r.x0 + 0.1, r.y0 + 0.1, PH], [r.x1 - 0.1, r.y0 + 0.1, PH], '#7a5232', 4);
      ln([r.x0 + 0.1, r.y1 - 0.1, PH], [r.x1 - 0.1, r.y1 - 0.1, PH], '#7a5232', 4);
      ln([r.x0 + 0.1, r.y0 + 0.1, PH], [r.x0 + 0.1, r.y1 - 0.1, PH], '#7a5232', 4);
      ln([r.x1 - 0.1, r.y0 + 0.1, PH], [r.x1 - 0.1, r.y1 - 0.1, PH], '#7a5232', 4);
      // đèn dây dọc 2 cạnh trước
      const bulbs = (p0, p1) => { const n = Math.round(Math.hypot(p1[0] - p0[0], p1[1] - p0[1]) * 2.2); for (let q = 0; q <= n; q++) { const t = q / n, sag = Math.sin(t * Math.PI * 3) * 0.12; const [bx, by] = iso(p0[0] + (p1[0] - p0[0]) * t, p0[1] + (p1[1] - p0[1]) * t, PH - 0.1 - Math.abs(sag)); el('circle', { cx: bx, cy: by, r: 2.6, fill: ['#ffe08a', '#ff9e6b', '#fff3c4', '#ffd23f'][q % 4] }, g); } };
      bulbs([r.x0 + 0.1, r.y1 - 0.1], [r.x1 - 0.1, r.y1 - 0.1]);
      bulbs([r.x1 - 0.1, r.y0 + 0.1], [r.x1 - 0.1, r.y1 - 0.1]);
    });
  }

  let teaSteam = null, tankFish = null, bookPlane = null, potSpots = [];
  function furnish() {
    // --- Góc cà phê ---
    item(1.5 + 1.1, (g) => {
      const mb = planeY(g, 1.6, 1.02, 2.05);
      el('rect', { x: 0, y: 0, width: 230, height: 80, rx: 6, fill: '#1d2a22', stroke: '#6b4429', 'stroke-width': 6 }, mb);
      txt(mb, 115, 30, 'COFFEE', { 'text-anchor': 'middle', 'font-size': 26, 'font-weight': 800, fill: '#ffd76a' });
      txt(mb, 115, 60, 'Đen đá · Bạc xỉu · Latte', { 'text-anchor': 'middle', 'font-size': 15, fill: '#e9efe9' });
    });
    item(1.6 + 1.8 + 0.8, (g) => {
      box(g, 1.6, 1.8, 0, 4.4, 0.8, 0.9, '#5a3a22', { top: '#c9973a' });
      box(g, 4.7, 1.9, 0.9, 0.7, 0.55, 0.55, '#c9ced8', { solid: false });
      box(g, 2.2, 1.95, 0.9, 0.25, 0.25, 0.22, '#f7f1e6', { solid: false });
      box(g, 3.0, 1.95, 0.9, 0.5, 0.3, 0.3, '#6b4429', { solid: false });
      const [sx, sy] = iso(5.05, 2.2, 1.5);
      el('path', { d: `M${sx},${sy} q-5,-10 0,-18 q5,-8 0,-16`, stroke: 'rgba(255,255,255,.55)', 'stroke-width': 2, fill: 'none', class: 'steam' }, g);
    });
    [2.3, 3.5, 4.7].forEach((x) => item(x + 3.5 - 0.1, (g) => { box(g, x - 0.06, 3.44, 0, 0.12, 0.12, 0.5, '#8a909c', { solid: false }); box(g, x - 0.22, 3.28, 0.5, 0.44, 0.44, 0.06, '#e7b64a', { solid: false }); }));
    item(6 + 3.7, (g) => { box(g, 5.6, 3.3, 0, 0.8, 0.8, 0.6, '#3b2415', { top: '#c9973a' }); });
    // --- Khu ăn vặt ---
    item(8.3 + 1.3 + 0.9, (g) => {
      box(g, 8.3, 1.3, 0, 1, 0.9, 2.0, '#dfe5ee');
      const fp = planeY(g, 8.35, 2.21, 1.9);
      el('rect', { x: 6, y: 6, width: 84, height: 110, rx: 4, fill: '#a9d8f2', opacity: 0.9 }, fp);
      [20, 55, 90].forEach((v, r) => { for (let i = 0; i < 5; i++) el('rect', { x: 12 + i * 15, y: v, width: 10, height: 22, rx: 3, fill: ['#e5484d', '#ffb224', '#3dd68c', '#e7b64a', '#5b8def'][(i + r) % 5] }, fp); });
    });
    item(9.8 + 1.2 + 0.4, (g) => {
      box(g, 9.8, 1.2, 0, 3.6, 0.5, 1.8, '#3e2616');
      const sp = planeY(g, 9.8, 1.71, 1.8);
      ['#c58b4b', '#e5484d', '#e7b64a', '#5b3a1e', '#3d63dd', '#2f9e44', '#e7b64a', '#c58b4b'].forEach((c, i) => {
        const u = 20 + (i % 4) * 85, v = i < 4 ? 15 : 95;
        el('rect', { x: u, y: v, width: 50, height: 55, rx: 10, fill: 'rgba(220,240,255,.25)', stroke: 'rgba(255,255,255,.5)', 'stroke-width': 2 }, sp);
        el('rect', { x: u + 5, y: v + 20, width: 40, height: 32, rx: 8, fill: c }, sp);
        el('rect', { x: u + 3, y: v - 6, width: 44, height: 9, rx: 3, fill: '#e7b64a' }, sp);
      });
      el('rect', { x: 0, y: 78, width: 360, height: 6, fill: '#c9a25a' }, sp);
      txt(sp, 180, 172, 'SNACK BAR', { 'text-anchor': 'middle', 'font-size': 22, 'font-weight': 800, fill: '#ffd76a' });
    });
    item(10.6 + 3.6 + 1.4, (g) => {
      box(g, 10.6, 3.6, 0, 1.4, 1.4, 0.62, '#4a3020', { top: '#c9973a' });
      [[10.9, 3.9, '#e5484d'], [11.2, 4.1, '#3dd68c'], [11.6, 3.9, '#c58b4b'], [11.7, 4.5, '#ffb224'], [11.0, 4.6, '#c58b4b']].forEach(([x, y, c]) => { const [cx, cy] = iso(x, y, 0.66); el('circle', { cx, cy, r: 4, fill: c }, g); });
    });
    // --- Khu chơi game ---
    item(15.5 + 1.1, (g) => {
      const tv = planeY(g, 15.6, 1.02, 2.0);
      el('rect', { x: 0, y: 0, width: 300, height: 120, rx: 6, fill: '#0b0d12', stroke: '#2b2f3a', 'stroke-width': 6 }, tv);
      el('rect', { x: 8, y: 8, width: 284, height: 104, fill: 'url(#lg-screen)' }, tv);
      el('path', { d: 'M110,112 L140,20 L160,20 L190,112 Z', fill: '#2b2f3a' }, tv);
      el('path', { d: 'M150,104 v-12 M150,80 v-12 M150,56 v-12 M150,32 v-8', stroke: '#ffd76a', 'stroke-width': 3 }, tv);
      el('rect', { x: 125, y: 70, width: 14, height: 24, rx: 3, fill: '#e5484d' }, tv);
      txt(tv, 16, 26, '1P 2,450', { 'font-size': 14, fill: '#ffd76a', 'font-weight': 700 });
      txt(tv, 150, -14, 'GAME ZONE', { 'text-anchor': 'middle', 'font-size': 26, 'font-weight': 900, fill: '#9fdcff' });
    });
    item(15.8 + 1.3 + 0.6, (g) => box(g, 15.8, 1.3, 0, 3, 0.6, 0.5, '#3e2616', { top: '#2b2f3a' }));
    item(19.8 + 1.4 + 0.8, (g) => {
      box(g, 19.8, 1.4, 0, 0.8, 0.8, 1.8, '#161925', { top: '#e7b64a' });
      const ap = planeY(g, 19.82, 2.21, 1.65);
      el('rect', { x: 8, y: 6, width: 64, height: 50, rx: 4, fill: '#0c1730' }, ap);
      el('rect', { x: 14, y: 12, width: 52, height: 38, fill: '#e7b64a', opacity: 0.3, class: 'blink' }, ap);
      [[20, 72, '#e5484d'], [40, 72, '#3dd68c'], [58, 72, '#59c3ff']].forEach(([u, v, c]) => el('circle', { cx: u, cy: v, r: 6, fill: c }, ap));
    });
    [[16.8, 4.1, '#7a2b3a'], [18, 4.5, '#23406b'], [19.2, 4.1, '#2f5a3d']].forEach(([x, y, c]) => item(x + y - 0.2, (g) => {
      const [cx, cy] = iso(x, y, 0);
      el('ellipse', { cx, cy: cy - 6, rx: 24, ry: 13, fill: c }, g);
      el('ellipse', { cx: cx - 5, cy: cy - 11, rx: 11, ry: 5, fill: shade(c, 1.3), opacity: 0.6 }, g);
    }));
    // --- Hồ cá koi ngoài trời ---
    { const p = planeZ(L.floor, 3.6, 10.5, 0.01);
      el('circle', { cx: 0, cy: 0, r: 182, fill: '#9c9482' }, p);
      for (let i = 0; i < 22; i++) { const a = i / 22 * Math.PI * 2; el('ellipse', { cx: Math.cos(a) * 170, cy: Math.sin(a) * 170, rx: 22, ry: 15, transform: `rotate(${(a * 180 / Math.PI + 90).toFixed(0)} ${(Math.cos(a) * 170).toFixed(1)} ${(Math.sin(a) * 170).toFixed(1)})`, fill: ['#b9b09a', '#a69e88', '#c7bfa9'][i % 3], stroke: '#7d7563', 'stroke-width': 2 }, p); }
      el('circle', { cx: 0, cy: 0, r: 152, fill: 'url(#rg-pond)' }, p);
      el('circle', { cx: 0, cy: 0, r: 150, fill: 'none', stroke: 'rgba(255,255,255,.25)', 'stroke-width': 3 }, p);
      const water = el('g', { 'clip-path': 'url(#cp-pond)' }, p);
      [[-60, -70, 28], [70, 40, 24], [-30, 80, 20], [90, -60, 18]].forEach(([u, v, r]) => { el('path', { d: `M${u},${v} m${r},0 a${r},${r} 0 1,1 -${r * 0.3},-${r * 0.95} L${u},${v} Z`, fill: '#3f9a4f', stroke: '#2f7a3d', 'stroke-width': 2 }, water); });
      el('circle', { cx: -50, cy: -78, r: 9, fill: '#f7b6cf' }, water); el('circle', { cx: 62, cy: 34, r: 8, fill: '#fff3f7' }, water);
      for (let i = 0; i < 3; i++) el('circle', { cx: -20 + i * 35, cy: 10 - i * 20, r: 20, fill: 'none', stroke: 'rgba(255,255,255,.35)', 'stroke-width': 2, class: 'ripple r' + i }, water);
      tankFish = el('g', {}, water);
      tankFish._plane = water;
    }
    block(2.3, 9.2, 4.9, 11.8);
    item(1.6 + 8.6, (g) => { box(g, 1.3, 8.0, 0, 0.18, 0.18, 1.1, '#8a6040', { solid: false }); const sp = planeY(g, 1.15, 8.0, 1.5); el('rect', { x: 0, y: 0, width: 170, height: 40, rx: 8, fill: '#0b0b0f', stroke: '#e7b64a', 'stroke-width': 3 }, sp); txt(sp, 85, 27, 'HỒ CÁ KOI', { 'text-anchor': 'middle', 'font-size': 20, 'font-weight': 800, fill: '#ffd76a' }); });
    [[1.6, 13.0], [6.0, 8.0]].forEach(([x, y]) => item(x + y, (g) => palm(g, x, y, 0.85)));
    // --- Góc đọc sách ---
    item(15.7 + 8.6 + 2, (g) => {
      box(g, 15.7, 8.6, 0, 0.5, 4.2, 1.6, '#3e2616');
      bookPlane = planeX(g, 16.21, 12.8, 1.6);
      [40, 80, 120].forEach((v) => el('rect', { x: 0, y: v, width: 420, height: 5, fill: '#2b1b10' }, bookPlane));
      bookPlane = el('g', {}, bookPlane);
    });
    [17, 19.2].forEach((x, i) => item(x + 11 + 0.5, (g) => {
      const c = i ? '#1f3b37' : '#5a2430';
      box(g, x, 11, 0, 0.9, 0.9, 0.38, c, { solid: false });
      box(g, x, 11, 0.38, 0.9, 0.22, 0.5, shade(c, 0.9), { solid: false });
      box(g, x - 0.05, 11, 0.38, 0.15, 0.9, 0.22, shade(c, 1.15), { solid: false });
      box(g, x + 0.8, 11, 0.38, 0.15, 0.9, 0.22, shade(c, 1.15), { solid: false });
    }));
    item(20.4 + 11.6, (g) => lantern(g, 20.4, 11.6, 1.3));
    { const p = planeZ(L.floor, 18.6, 12, 0.01); el('ellipse', { cx: 0, cy: 0, rx: 190, ry: 130, fill: '#3a1d24', stroke: '#e7b64a', 'stroke-width': 4, opacity: 0.85 }, p); }
    // --- Bàn trà đạo ---
    { const p = planeZ(L.floor, 2.2, 15.4, 0.01); el('rect', { x: 0, y: 0, width: 450, height: 450, rx: 8, fill: '#c2ad6c', stroke: '#2c3a2a', 'stroke-width': 8 }, p); for (let v = 20; v < 450; v += 22) el('line', { x1: 6, y1: v, x2: 444, y2: v, stroke: 'rgba(60,50,20,.22)', 'stroke-width': 2 }, p); el('line', { x1: 225, y1: 0, x2: 225, y2: 450, stroke: '#2c3a2a', 'stroke-width': 5 }, p); }
    item(1.05 + 15 - 1, (g) => {
      const sp = planeX(g, 1.06, 20.4, 1.65);
      el('rect', { x: 0, y: 0, width: 520, height: 120, rx: 4, fill: '#f3e7c8', stroke: '#3b2415', 'stroke-width': 6 }, sp);
      for (let i = 1; i < 6; i++) el('line', { x1: i * 86.6, y1: 0, x2: i * 86.6, y2: 120, stroke: '#3b2415', 'stroke-width': 2.5 }, sp);
      el('line', { x1: 0, y1: 60, x2: 520, y2: 60, stroke: '#3b2415', 'stroke-width': 2.5 }, sp);
      el('circle', { cx: 260, cy: 60, r: 34, fill: '#b0263a', opacity: 0.85 }, sp);
    });
    [[3.0, 17.6], [5.8, 17.6], [4.4, 16.2], [4.4, 19.0]].forEach(([x, y]) => item(x + y - 0.3, (g) => box(g, x - 0.32, y - 0.32, 0, 0.64, 0.64, 0.1, '#7a1f2a', { top: '#8f2633', solid: false })));
    item(3.7 + 17 + 1.2, (g) => {
      box(g, 3.7, 17.0, 0, 1.4, 1.2, 0.34, '#3b2415', { top: '#5a3520' });
      const [tx, ty] = iso(4.4, 17.6, 0.34);
      el('ellipse', { cx: tx, cy: ty - 9, rx: 13, ry: 10, fill: '#7a3b22' }, g);
      el('path', { d: `M${tx + 12},${ty - 12} q10,-4 12,-12`, stroke: '#7a3b22', 'stroke-width': 4, fill: 'none' }, g);
      el('ellipse', { cx: tx, cy: ty - 18, rx: 6, ry: 2.5, fill: '#5a2a16' }, g);
      [[3.95, 17.25], [4.85, 17.25], [3.95, 17.95], [4.85, 17.95]].forEach(([x, y]) => { const [cx, cy] = iso(x, y, 0.34); el('path', { d: `M${cx - 5},${cy} l2,-6 h6 l2,6 z`, fill: '#f7f1e6' }, g); });
      teaSteam = el('path', { d: `M${tx + 24},${ty - 26} q-5,-10 0,-18 q5,-8 0,-16`, stroke: 'rgba(255,255,255,.6)', 'stroke-width': 2, fill: 'none', class: 'steam', opacity: 0 }, g);
    });
    item(7.2 + 15.2, (g) => lantern(g, 7.2, 15.2, 1.2));
    item(1.6 + 20.4, (g) => {
      box(g, 1.3, 20.1, 0, 0.6, 0.6, 0.3, '#2c3a2a', { top: '#3b2a1c' });
      const [bx, by] = iso(1.6, 20.4, 0.3);
      el('path', { d: `M${bx - 2},${by} q-4,-14 4,-24`, stroke: '#5b3a1e', 'stroke-width': 4, fill: 'none' }, g);
      [[-10, -24, 12], [10, -30, 10], [0, -38, 9]].forEach(([dx, dy, r]) => el('ellipse', { cx: bx + dx, cy: by + dy, rx: r * 1.3, ry: r * 0.7, fill: '#2f7a3d' }, g));
    });
    // --- Vườn cây mini ---
    potSpots = [];
    [16.0, 18.2].forEach((y, row) => {
      item(9.6 + y + 0.8 + 2, (g) => box(g, 9.6, y, 0, 3.9, 0.8, 0.45, '#6b4429', { top: '#4a2c16' }));
      for (let i = 0; i < 5; i++) potSpots.push([10.0 + i * 0.78, y + 0.4, 0.45, row]);
    });
    item(9.6 + 17.6 + 3.5, () => {}).appendChild(L.garden);
    item(14.6 + 20.6, (g) => { box(g, 14.3, 20.3, 0, 0.5, 0.4, 0.4, '#59c3ff', { solid: false }); });
    // --- Quảng trường + lối vào ---
    item(11 + 11, (g) => {
      box(g, 10.2, 10.2, 0, 1.6, 1.6, 0.25, '#bfb29a', { top: '#cfc3ab' });
      const p = planeZ(g, 10.35, 10.35, 0.26); el('rect', { x: 0, y: 0, width: 130, height: 130, rx: 30, fill: 'url(#lg-water)' }, p);
      box(g, 10.85, 10.85, 0.25, 0.3, 0.3, 0.7, '#e7b64a', { solid: false });
      const [fx, fy] = iso(11, 11, 1.05);
      el('path', { d: `M${fx},${fy} q-18,-24 -30,6 M${fx},${fy} q18,-24 30,6`, stroke: '#9fdcff', 'stroke-width': 2.5, fill: 'none', opacity: 0.85 }, g);
    });
    item(11 + 7.9, (g) => {
      box(g, 9.4, 7.8, 0, 0.12, 0.12, 1.6, '#2a2d35'); box(g, 12.5, 7.8, 0, 0.12, 0.12, 1.6, '#2a2d35');
      const sp = planeY(g, 9.3, 7.95, 2.5);
      el('rect', { x: 0, y: 0, width: 340, height: 95, rx: 12, fill: '#0b0b0f', stroke: '#e7b64a', 'stroke-width': 5 }, sp);
      txt(sp, 170, 42, 'KA LOUNGE · RESORT', { 'text-anchor': 'middle', 'font-size': 25, 'font-weight': 900, fill: '#ffd76a', 'letter-spacing': 1 });
      txt(sp, 170, 76, 'KHU GIẢI TRÍ · SÂN VƯỜN · GAME CENTER', { 'text-anchor': 'middle', 'font-size': 16, 'font-weight': 700, fill: '#f3e2b5' });
    });
    [[7.8, 14.6], [14.6, 14.4]].forEach(([x, y]) => item(x + y, (g) => cherry(g, x, y, 0.9)));
    [[7.8, 7.8], [14.6, 7.8], [19.2, 21.4], [16.4, 21.2]].forEach(([x, y]) => item(x + y, (g) => palm(g, x, y, 1)));
    [[7.6, 12.2, '#ff7aa8'], [14.3, 9.8, '#ffd23f'], [10.2, 14.4, '#c084fc']].forEach(([x, y, c]) => { const p = planeZ(L.floor, x, y, 0.02); el('ellipse', { cx: 0, cy: 0, rx: 52, ry: 40, fill: '#5a3d24', stroke: '#c7bfa9', 'stroke-width': 6 }, p); for (let i = 0; i < 14; i++) { const a = i * 2.4, rr = 8 + (i * 7) % 30; el('circle', { cx: Math.cos(a) * rr, cy: Math.sin(a) * rr * 0.75, r: 7, fill: i % 3 ? c : '#fff6d0' }, p); el('circle', { cx: Math.cos(a) * rr, cy: Math.sin(a) * rr * 0.75, r: 2.5, fill: '#ffb224' }, p); } });
    item(21.4 + 17.0, (g) => umbrella(g, 21.4, 17.0, '#ff6b6b', '#fff6ea'));
    item(20.6 + 17.6 + 1.2, (g) => lounger(g, 20.6, 17.6, '#3fa3b8'));
    item(21.4 + 19.6 + 0.6, (g) => umbrella(g, 21.4, 19.6, '#e7b64a', '#fff6ea'));
    const dec = new Date().getMonth() === 11;
    if (dec) [[9, 12.6], [13, 12.6]].forEach(([x, y]) => item(x + y, (g) => xmasTree(g, x, y)));
    [[8.6, 9.4], [13.4, 9.4], [8.6, 13.2], [13.4, 13.2], [16, 16], [20.6, 20.6]].forEach(([x, y]) => item(x + y, (g) => lantern(g, x, y, 1)));
    { const p = planeZ(L.floor, 18, 19.4, 0.01); el('rect', { x: 0, y: 0, width: 200, height: 110, rx: 10, fill: '#0b0b0f', stroke: '#e7b64a', 'stroke-width': 4 }, p); txt(p, 100, 68, 'KA', { 'text-anchor': 'middle', 'font-size': 52, 'font-weight': 900, fill: '#ffd76a' }); }
    [[17, 16.4], [19.6, 16.4]].forEach(([x, y]) => item(x + y + 0.4, (g) => { box(g, x, y, 0, 1.6, 0.45, 0.3, '#6b4429', { top: '#c9973a' }); }));
  }

  function labels() {
    Object.entries(R).forEach(([k, r]) => {
      const [lx, ly] = iso((r.x0 + r.x1) / 2, r.y0 + 0.3, 3.3);
      const lab = el('g', { class: 'zone-label', 'data-zl': k, tabindex: 0, role: 'button', 'aria-label': 'Đi tới ' + CFG.zones[k] }, L.labels);
      const w = CFG.zones[k].length * 8 + 52;
      el('rect', { x: lx - w / 2, y: ly - 15, width: w, height: 30, rx: 15, fill: 'rgba(10,8,4,.92)', stroke: '#e7b64a', 'stroke-width': 1.4 }, lab);
      txt(lab, lx - 6, ly + 5, CFG.zones[k], { 'text-anchor': 'middle', 'font-size': 14, 'font-weight': 800, fill: '#ffe7a3' });
      el('path', { d: `M${lx - 6},${ly + 15} L${lx},${ly + 22} L${lx + 6},${ly + 15} Z`, fill: '#e7b64a' }, lab);
      const cnt = el('g', { class: 'zl-count' }, lab);
      el('circle', { cx: lx + w / 2 - 15, cy: ly, r: 9.5, fill: '#e7b64a' }, cnt);
      txt(cnt, lx + w / 2 - 15, ly + 4, '0', { 'text-anchor': 'middle', 'font-size': 11, 'font-weight': 800, fill: '#14110a' });
      lab.addEventListener('click', (e) => { e.stopPropagation(); openZone(k, true); });
      lab.addEventListener('pointerdown', (e) => e.stopPropagation());
      lab.addEventListener('keydown', (e) => { if (e.key === 'Enter' || e.key === ' ') { e.preventDefault(); openZone(k, true); } });
    });
  }

  function room() {
    backdrop(); island();
    Object.keys(R).forEach(walls);
    furnish(); labels();
  }

  // ---------- giá sách: mỗi cuốn thật một gáy sách ----------
  function drawBooks() {
    if (!bookPlane) return;
    bookPlane.replaceChildren();
    const books = S.books || [];
    const cols = ['#b0263a', '#1e2d52', '#e7b64a', '#2f5a3d', '#6b3fa0', '#f7f1e6', '#c2411c', '#0e7490'];
    books.slice(0, 64).forEach((b, i) => {
      const row = Math.floor(i / 16), k = i % 16;
      if (row > 3) return;
      const h = 28 + (b.id % 3) * 3;
      const r = el('rect', { x: 8 + k * 25.5, y: [39, 79, 119, 158][row] - h, width: 20, height: h, rx: 2, fill: cols[b.id % cols.length], stroke: 'rgba(0,0,0,.35)', 'stroke-width': 1 }, bookPlane);
      el('title', {}, r).textContent = b.title + (b.author ? ' · ' + b.author : '');
    });
    if (!books.length) txt(bookPlane, 210, 30, 'Giá sách trống', { 'text-anchor': 'middle', 'font-size': 20, fill: '#f3e2b5' });
  }

  const PLANT_COL = { 'huong-duong': '#ffd23f', hong: '#e5484d', 'kim-tien': '#3dd68c', 'sen-da': '#8fd19e', lan: '#c084fc' };
  function drawPlant(parent, x, y, p, mine) {
    const g = el('g', { class: 'pot' + (mine ? ' mine' : '') + (p && p.dry ? ' dry' : ''), transform: `translate(${x},${y})` }, parent);
    if (mine) el('ellipse', { cx: 0, cy: 0, rx: 18, ry: 6, fill: 'none', stroke: '#ffd76a', 'stroke-width': 2 }, g);
    el('path', { d: 'M-11,-18 h22 l-3,18 h-16 z', fill: '#c2642c', stroke: '#8a3f17' }, g);
    el('rect', { x: -13, y: -21, width: 26, height: 5, rx: 2, fill: '#d97a3e' }, g);
    el('ellipse', { cx: 0, cy: -20, rx: 10, ry: 2.2, fill: '#4a2c16' }, g);
    if (!p) return g;
    const st = p.stage, c = PLANT_COL[p.kind] || '#3dd68c', leaf = p.dry ? '#9a8f4a' : '#2f9e44';
    const h = [0, 8, 18, 30, 38, 44][st];
    if (st === 0) el('ellipse', { cx: 0, cy: -22, rx: 3, ry: 2, fill: '#8a6a3a' }, g);
    if (st >= 1) el('path', { d: `M0,-20 V${-20 - h}`, stroke: leaf, 'stroke-width': 2.4 }, g);
    const leaves = [0, 2, 4, 6, 6, 6][st];
    for (let i = 0; i < leaves; i++) {
      const ly = -24 - (i >> 1) * (h / 4 + 2), side = i % 2 ? 1 : -1;
      el('ellipse', { cx: side * 6, cy: ly, rx: 6, ry: 3, fill: leaf, transform: `rotate(${side * -25} ${side * 6} ${ly})` }, g);
    }
    if (st === 1) { el('ellipse', { cx: -4, cy: -28, rx: 4, ry: 2.2, fill: leaf }, g); el('ellipse', { cx: 4, cy: -28, rx: 4, ry: 2.2, fill: leaf }, g); }
    if (st === 4) el('ellipse', { cx: 0, cy: -22 - h, rx: 4, ry: 5.5, fill: c, stroke: leaf, 'stroke-width': 1.5 }, g);
    if (st === 5) {
      const fy = -22 - h;
      for (let k = 0; k < 8; k++) el('ellipse', { cx: 0, cy: fy - 7, rx: 3.6, ry: 7, fill: c, transform: `rotate(${k * 45} 0 ${fy})` }, g);
      el('circle', { cx: 0, cy: fy, r: 4.5, fill: p.kind === 'huong-duong' ? '#5b3a1e' : '#ffd76a' }, g);
    }
    el('title', {}, g).textContent = `${p.name} (${p.kindName}) · ${p.stageName} · của ${p.owner}`;
    txt(g, 0, 12, mine ? 'Của bạn' : String(p.owner).split(' ').slice(-1)[0], { 'text-anchor': 'middle', 'font-size': 9, 'font-weight': 700, fill: mine ? '#ffd76a' : '#fff3cf' });
    return g;
  }
  let myPot = null;
  function drawGarden() {
    L.garden.replaceChildren();
    myPot = null;
    const plants = S.plants || [];
    potSpots.forEach(([x, y, z], i) => {
      const p = plants[i];
      const [sx, sy] = iso(x, y, z);
      drawPlant(L.garden, sx, sy, p || null, p && p.user === S.me);
      if (p && p.user === S.me) myPot = { x: sx, y: sy };
    });
  }

  // ---------- cá trong bể (toạ độ mặt kính 460 x 145) ----------
  const FISH_COL = { do: ['#ff5a3d', '#fff'], vang: ['#ffc53d', '#ff8a00'], xanh: ['#2dd4bf', '#0e7490'], trang: ['#f7f8fb', '#ff5a3d'], tim: ['#a855f7', '#f0abfc'] };
  let fishes = [];
  const fishScale = (f) => 1.2 + Math.min(f.feeds, 30) * 0.03;
  function drawFish() {
    if (!tankFish) return;
    tankFish.replaceChildren();
    fishes = (S.fish || []).map((f, i) => {
      const [c1, c2] = FISH_COL[f.color] || FISH_COL.do;
      const g = el('g', { class: 'fish' }, tankFish);
      const sc = fishScale(f);
      el('ellipse', { cx: 2, cy: 5, rx: 15, ry: 6, fill: '#000', opacity: 0.18 }, g);
      el('path', { d: 'M-14,0 L-26,-9 L-22,0 L-26,9 Z', fill: c2 }, g);
      el('ellipse', { cx: 0, cy: 0, rx: 16, ry: 7, fill: c1 }, g);
      el('path', { d: 'M-4,-6 q5,-7 10,0 M-4,6 q5,7 10,0', fill: c2 }, g);
      if (f.color === 'trang' || f.color === 'do') el('ellipse', { cx: 3, cy: 0, rx: 5, ry: 3, fill: c2, opacity: 0.85 }, g);
      el('title', {}, g).textContent = `${f.name} · ${f.kindName} của ${f.owner}`;
      return { g, sc, feeds: f.feeds, r: 45 + ((i * 37) % 85), a: i * 2.1, dir: i % 3 === 1 ? -1 : 1, sp: 0.35 + (i % 4) * 0.08, ph: i * 1.3 };
    });
  }
  function fishTick(dt, t) {
    const hungry = !S.lastFeed || S.lastFeed.ago + (Date.now() - fetchedAt) / 1000 > 86400;
    fishes.forEach((f) => {
      f.a += f.dir * f.sp * (hungry ? 0.5 : 1) * dt;
      const r = f.r + Math.sin(t / 1100 + f.ph) * 12;
      const x = Math.cos(f.a) * r, y = Math.sin(f.a) * r;
      const ang = f.a * 180 / Math.PI + (f.dir > 0 ? 90 : -90);
      f.g.setAttribute('transform', `translate(${x.toFixed(1)},${y.toFixed(1)}) rotate(${ang.toFixed(1)}) scale(${f.sc})`);
    });
  }

  // =====================================================================
  // NHÂN VẬT CHIBI (cùng kiểu với văn phòng 3D)
  // =====================================================================
  const SKIN = '#f9dcc4';
  const hashOf = (s) => { let h = 0; for (const ch of String(s)) h = (h * 31 + ch.charCodeAt(0)) >>> 0; return h; };
  function lookOf(p) {
    const h = hashOf(p.code || p.name);
    const female = p.gender ? /nữ|female|^f$/i.test(p.gender) : /thị|thuý|thủy|thùy|linh|nhi|duyên|my|yến|vy|thảo|hương|lan|trang|ngọc/i.test(String(p.name).split(' ').slice(1).join(' '));
    const ceo = p.code === 'KA000' || /(^|\W)ceo(\W|$)|tổng giám đốc/i.test(p.position || '');
    const lead = ceo || /trưởng|giám đốc|ceo|cfo|quản lý|leader|director/i.test(p.position || '');
    const shirt = ['#f7f8fb', '#f7f8fb', '#eef3ff', '#fff6ea'][h % 4];
    return { female, hair: ['#231b17', '#2f221b', '#3a2a20', '#1b1716', '#4a3326'][h % 5], shirt, pants: female && h % 2 ? '#1f2a44' : '#1b1e27',
      suit: ceo ? '#14161d' : lead ? ['#1e2d52', '#2b2f3a', '#1f3b37'][h % 3] : null, tie: ceo ? '#e7b64a' : '#b0263a', glasses: !female && h % 5 === 2 };
  }
  function drawPose(parent, pose, look) {
    const g = el('g', { class: 'pose pose-' + pose }, parent);
    const sit = pose === 'sit';
    const top = sit ? -4 : -14;
    el('ellipse', { cx: 0, cy: sit ? 2 : 0, rx: 9, ry: 3.6, fill: 'rgba(0,0,0,.32)' }, g);
    if (!sit) {
      const legL = el('g', { class: 'leg leg-l' }, g), legR = el('g', { class: 'leg leg-r' }, g);
      el('rect', { x: -5.2, y: -15, width: 4.4, height: 14, rx: 2, fill: look.pants }, legL);
      el('rect', { x: 0.8, y: -15, width: 4.4, height: 14, rx: 2, fill: look.pants }, legR);
      el('ellipse', { cx: -3, cy: -1, rx: 3.2, ry: 1.7, fill: '#0c0c0e' }, legL);
      el('ellipse', { cx: 3, cy: -1, rx: 3.2, ry: 1.7, fill: '#0c0c0e' }, legR);
    } else {
      el('rect', { x: -7, y: -6, width: 14, height: 6, rx: 2.5, fill: look.pants }, g);
      el('rect', { x: -6.4, y: -2, width: 4.4, height: 7, rx: 2, fill: look.pants }, g); el('rect', { x: 2, y: -2, width: 4.4, height: 7, rx: 2, fill: look.pants }, g);
      el('ellipse', { cx: -4.2, cy: 5, rx: 3, ry: 1.6, fill: '#0c0c0e' }, g); el('ellipse', { cx: 4.2, cy: 5, rx: 3, ry: 1.6, fill: '#0c0c0e' }, g);
    }
    const body = el('g', { class: 'cb-body' }, g);
    const arm = look.suit ? shade(look.suit, 0.85) : shade(look.shirt, 0.88);
    const armL = el('g', { class: 'arm arm-l' }, body), armR = el('g', { class: 'arm arm-r' }, body);
    el('rect', { x: -10.6, y: top - 17, width: 4.8, height: 14, rx: 2.4, fill: arm }, armL);
    el('circle', { cx: -8.2, cy: top - 3.5, r: 2.2, fill: SKIN }, armL);
    el('rect', { x: 5.8, y: top - 17, width: 4.8, height: 14, rx: 2.4, fill: arm }, armR);
    el('circle', { cx: 8.2, cy: top - 3.5, r: 2.2, fill: SKIN }, armR);
    el('rect', { x: -8.2, y: top - 19, width: 16.4, height: 18.5, rx: 6, fill: look.suit || look.shirt }, body);
    if (look.suit) {
      el('polygon', { points: `-3.4,${top - 19} 3.4,${top - 19} 0,${top - 11}`, fill: '#f7f8fb' }, body);
      el('polygon', { points: `-1,${top - 17.5} 1,${top - 17.5} 1.4,${top - 11.5} 0,${top - 10} -1.4,${top - 11.5}`, fill: look.tie }, body);
    } else {
      el('path', { d: `M-3.6,${top - 19} L0,${top - 15} L3.6,${top - 19}`, stroke: '#c9ccd4', 'stroke-width': 1, fill: 'none' }, body);
      el('rect', { x: 2.2, y: top - 14, width: 3.6, height: 4.4, rx: 0.8, fill: '#e7b64a' }, body);
    }
    const hy = top - 30;
    const head = el('g', { class: 'cb-head' }, body);
    if (look.female) el('path', { d: `M-11.5,${hy - 2} Q-13,${hy + 14} -8,${hy + 15} L8,${hy + 15} Q13,${hy + 14} 11.5,${hy - 2} Z`, fill: look.hair }, head);
    el('circle', { cx: 0, cy: hy, r: 11, fill: SKIN }, head);
    el('path', { d: `M-11.4,${hy + 1} C-12.4,${hy - 13} 12.4,${hy - 15} 11.4,${hy + 1} C8.6,${hy - 5} 2.4,${hy - 7.4} -3,${hy - 6.2} C-6.4,${hy - 5.2} -9.4,${hy - 3} -11.4,${hy + 1}Z`, fill: look.hair }, head);
    const eyes = el('g', { class: 'eyes' }, head);
    el('ellipse', { cx: -3.8, cy: hy + 1.6, rx: 1.4, ry: 1.7, fill: '#24242c' }, eyes);
    el('ellipse', { cx: 3.8, cy: hy + 1.6, rx: 1.4, ry: 1.7, fill: '#24242c' }, eyes);
    el('circle', { cx: -3.4, cy: hy + 1, r: 0.5, fill: '#fff' }, eyes); el('circle', { cx: 4.2, cy: hy + 1, r: 0.5, fill: '#fff' }, eyes);
    el('path', { d: `M-5,${hy + 1.8} q1.2,1 2.4,0 M2.6,${hy + 1.8} q1.2,1 2.4,0`, stroke: '#24242c', 'stroke-width': 0.8, fill: 'none', class: 'eyes-shut' }, head);
    el('ellipse', { cx: -6.4, cy: hy + 4.8, rx: 1.9, ry: 1, fill: '#f3a3a3', opacity: 0.6 }, head);
    el('ellipse', { cx: 6.4, cy: hy + 4.8, rx: 1.9, ry: 1, fill: '#f3a3a3', opacity: 0.6 }, head);
    el('path', { d: `M-1.8,${hy + 5.4} Q0,${hy + 6.9} 1.8,${hy + 5.4}`, stroke: '#9a5a4a', 'stroke-width': 0.9, fill: 'none', 'stroke-linecap': 'round' }, head);
    if (look.glasses) { el('circle', { cx: -3.8, cy: hy + 1.6, r: 2.6, fill: 'none', stroke: '#222', 'stroke-width': 0.8 }, head); el('circle', { cx: 3.8, cy: hy + 1.6, r: 2.6, fill: 'none', stroke: '#222', 'stroke-width': 0.8 }, head); }
    // đồ cầm tay (hiện theo hoạt động)
    const hx = 8.2, hyy = top - 3.5;
    const prop = (cls, draw) => { const p = el('g', { class: 'prop ' + cls, transform: `translate(${hx},${hyy})` }, armR); draw(p); };
    prop('p-cup', (p) => { el('rect', { x: -1, y: -9, width: 7, height: 9, rx: 1.5, fill: '#f7f1e6' }, p); el('rect', { x: -1, y: -9, width: 7, height: 2, fill: '#6b4429' }, p); el('path', { d: 'M6,-7 q3,0 3,3 q0,2 -3,2', stroke: '#f7f1e6', 'stroke-width': 1.2, fill: 'none' }, p); });
    prop('p-tea', (p) => { el('path', { d: 'M-2,-6 l1,6 h6 l1,-6 z', fill: '#f7f1e6', stroke: '#c9ccd4', 'stroke-width': 0.5 }, p); el('ellipse', { cx: 2, cy: -6, rx: 4, ry: 1, fill: '#b58b2a' }, p); });
    prop('p-snack', (p) => { el('circle', { cx: 2, cy: -4, r: 4.5, fill: '#c58b4b' }, p); el('circle', { cx: 1, cy: -5, r: 0.9, fill: '#5b3a1e' }, p); el('circle', { cx: 3.5, cy: -3, r: 0.9, fill: '#5b3a1e' }, p); });
    prop('p-can', (p) => { el('rect', { x: -2, y: -8, width: 9, height: 8, rx: 2, fill: '#59c3ff' }, p); el('path', { d: 'M7,-6 l6,-4', stroke: '#59c3ff', 'stroke-width': 1.8 }, p); });
    prop('p-feed', (p) => { el('rect', { x: -1, y: -10, width: 6, height: 10, rx: 1.5, fill: '#e7b64a' }, p); el('rect', { x: -1, y: -11, width: 6, height: 2, fill: '#b0263a' }, p); });
    prop('p-pad', (p) => { el('rect', { x: -9, y: -5, width: 16, height: 7, rx: 3.5, fill: '#1b1e27', stroke: '#e7b64a', 'stroke-width': 0.6 }, p); el('circle', { cx: 3, cy: -1.5, r: 1.1, fill: '#e5484d' }, p); });
    const book = el('g', { class: 'prop p-book' }, body);
    el('path', { d: `M-9,${top - 9} l9,2 l9,-2 v-10 l-9,2 l-9,-2 z`, fill: '#1e2d52', stroke: '#e7b64a', 'stroke-width': 0.6 }, book);
    el('path', { d: `M-8,${top - 10} l8,1.6 l8,-1.6 v-8 l-8,1.6 l-8,-1.6 z`, fill: '#f7f1e6' }, book);
    return g;
  }

  const agents = new Map();
  const people = () => new Map((S.people || []).map((p) => [p.username, p]));
  function makeAgent(p) {
    const me = p.username === S.me;
    const g = el('g', { class: 'cb' + (me ? ' me' : '') }, L.people);
    if (me) el('ellipse', { cx: 0, cy: 2, rx: 20, ry: 7, fill: 'none', stroke: '#ffd76a', 'stroke-width': 2, class: 'me-ring' }, g);
    const flip = el('g', { class: 'cb-flip' }, g);
    const sc = el('g', { transform: 'scale(1.3)' }, flip);
    const look = lookOf(p);
    drawPose(sc, 'stand', look); drawPose(sc, 'sit', look);
    const short = String(p.name).trim().split(/\s+/).slice(-2).join(' ');
    const label = me ? 'Bạn' : short;
    const tw = Math.max(30, label.length * 5.8 + 12);
    const tag = el('g', { class: 'cb-name' }, g);
    el('rect', { x: -tw / 2, y: -88, width: tw, height: 15, rx: 7.5, fill: me ? '#e7b64a' : 'rgba(8,10,16,.88)', stroke: '#e7b64a', 'stroke-width': 0.8 }, tag);
    txt(tag, 0, -77.5, label, { 'text-anchor': 'middle', 'font-size': 9.5, 'font-weight': 800, fill: me ? '#14110a' : '#ffe7a3' });
    if (p.online) el('circle', { cx: tw / 2 - 1, cy: -88, r: 3.6, fill: '#35d07f', stroke: '#fff', 'stroke-width': 1 }, g);
    const bubble = el('g', { class: 'cb-bubble', transform: 'translate(0,-100)' }, g);
    el('title', {}, g).textContent = p.name + (p.position ? ' · ' + p.position : '') + (p.department ? ' · ' + p.department : '');
    g.addEventListener('click', (e) => { e.stopPropagation(); if (!me) { toast(p.name + (p.position ? ' · ' + p.position : '')); } });
    const a = { p, g, flip, bubble, x: ENTRY[0], y: ENTRY[1], z: 0, path: [], pose: '', zone: null, slot: -1, me, act: null };
    agents.set(p.username, a);
    return a;
  }
  function setPose(a, pose) { if (a.pose !== pose) { a.pose = pose; a.g.dataset.pose = pose; } }
  function place(a) { const [sx, sy] = iso(a.x, a.y, a.z || 0); a.g.setAttribute('transform', `translate(${sx.toFixed(1)},${sy.toFixed(1)})`); }
  function walkTo(a, x, y) {
    const path = findPath(a.x, a.y, x, y) || [[x, y]];
    a.z = 0;
    a.path = reduce ? [] : path;
    if (reduce) { a.x = x; a.y = y; place(a); setTimeout(() => arrived(a), 0); }
    setPose(a, 'stand');
    if (a.hint) { a.hint = false; a.bubble.replaceChildren(); }
    a.g.classList.toggle('walking', !reduce && !!path.length);
    if (!reduce && !path.length) setTimeout(() => arrived(a), 0);
  }

  const PROPS = { coffee: 'p-cup', tea: 'p-tea', snack: 'p-snack', water: 'p-can', feed: 'p-feed', read: 'p-book' };
  const EMO = { wave: '👋', cheer: '🙌', clap: '👏', dance: '💃', heart: '❤️', sleep: '💤' };
  function bubbleText(a, s, ms) {
    a.bubble.replaceChildren();
    if (!s) return;
    const w = Math.max(28, [...s].length * 7 + 14);
    el('rect', { x: -w / 2, y: -14, width: w, height: 20, rx: 10, fill: '#fffaf0', stroke: '#e7b64a', 'stroke-width': 1 }, a.bubble);
    el('path', { d: 'M-4,6 L0,12 L4,6 Z', fill: '#fffaf0' }, a.bubble);
    txt(a.bubble, 0, 0.5, s, { 'text-anchor': 'middle', 'font-size': 11, 'font-weight': 700, fill: '#2b1b10' });
    clearTimeout(a.bt);
    if (ms) a.bt = setTimeout(() => a.bubble.replaceChildren(), ms);
  }
  function actLabel(act) {
    if (!act) return '';
    const [k, v] = act.split(':');
    if (k === 'coffee') return '☕ ' + (CFG.drinks[v] || '');
    if (k === 'snack') return '🍪 ' + (CFG.snacks[v] || '');
    if (k === 'tea') return '🍵 ' + (CFG.teas[v] || '');
    if (k === 'read') { const b = (S.books || []).find((x) => String(x.id) === v); return b ? '📖 ' + b.title.slice(0, 22) : '📖'; }
    if (k === 'water') return '💧 Tưới cây';
    if (k === 'feed') return '🐟 Cho cá ăn';
    return '';
  }
  function emote(a, k, secs) {
    Object.keys(EMO).forEach((e) => a.g.classList.remove('emo-' + e));
    if (!k || secs <= 0) return;
    a.g.classList.add('emo-' + k);
    bubbleText(a, EMO[k] + ' ' + (CFG.emotes[k] || ''), secs * 1000);
    clearTimeout(a.et);
    a.et = setTimeout(() => a.g.classList.remove('emo-' + k), secs * 1000);
  }
  function applyActivity(a, pr) {
    a.g.querySelectorAll('.prop.on').forEach((n) => n.classList.remove('on'));
    const kind = (pr && pr.activity || '').split(':')[0] || (pr && pr.zone === 'game' ? 'pad' : '');
    const cls = PROPS[kind] || (kind === 'pad' ? 'p-pad' : null);
    if (cls) a.g.querySelectorAll('.' + cls).forEach((n) => n.classList.add('on'));
  }

  function layout() {
    const pmap = people();
    const byZone = {};
    const present = new Set();
    (S.presence || []).forEach((pr) => { if (Z[pr.zone]) (byZone[pr.zone] = byZone[pr.zone] || []).push(pr); });
    Object.entries(byZone).forEach(([zk, list]) => {
      // giữ chỗ cũ của người đã ở trong khu, người mới lấy chỗ trống đầu tiên
      const z = Z[zk], taken = new Set(), slotOf = {};
      list.forEach((pr) => { const a = agents.get(pr.user); if (a && a.zone === zk && a.slot >= 0 && !taken.has(a.slot)) { taken.add(a.slot); slotOf[pr.user] = a.slot; } });
      list.forEach((pr) => { if (slotOf[pr.user] === undefined) { let k = 0; while (taken.has(k)) k++; taken.add(k); slotOf[pr.user] = k; } });
      list.forEach((pr) => {
        const p = pmap.get(pr.user); if (!p) return;
        present.add(pr.user);
        const i = slotOf[pr.user];
        const s = z.slots[i % z.slots.length];
        const extra = i >= z.slots.length ? (Math.floor(i / z.slots.length)) * 0.55 : 0;
        let a = agents.get(pr.user);
        const fresh = !a;
        if (fresh) a = makeAgent(p);
        const tx = s[0] + extra, ty = s[1];
        a.sitAt = s[2] === 'sit' && !extra; a.sitZ = a.sitAt ? (s[3] || 0) : 0;
        if (a && a.free) { present.add(pr.user); return; }
        if (fresh && (!a.me || !CFG._moved)) { a.x = tx; a.y = ty; a.z = a.sitZ; a.path = []; place(a); setPose(a, a.sitAt ? 'sit' : 'stand'); }
        else if (Math.abs(a.x - tx) > 0.05 || Math.abs(a.y - ty) > 0.05 || a.zone !== zk) { if (!a.path.length || a.tx !== tx || a.ty !== ty) walkTo(a, tx, ty); }
        a.tx = tx; a.ty = ty; a.slot = i;
        if (a.me && pendingApp === zk && !a.path.length && Math.abs(a.x - tx) < 0.05 && Math.abs(a.y - ty) < 0.05) setTimeout(() => arrived(a), 0);
        if (a.zone !== zk) a.prevZone = a.zone;
        a.zone = zk;
        applyActivity(a, pr);
        const ago = pr.ago + (Date.now() - fetchedAt) / 1000;
        if (pr.emote && pr.emoteAgo !== null && pr.emoteAgo < 8) { if (a.lastEmo !== pr.emote + pr.emoteAgo) { a.lastEmo = pr.emote + pr.emoteAgo; emote(a, pr.emote, 8 - pr.emoteAgo); } }
        else if (pr.activity && ago < 600 && a.lastAct !== pr.activity) { a.lastAct = pr.activity; bubbleText(a, actLabel(pr.activity), 6000); }
        a.g.classList.toggle('idle-long', ago > 3600);
      });
    });
    // tôi chưa vào khu nào: đứng ở lối vào
    if (S.me && !present.has(S.me) && pmap.get(S.me)) {
      let a = agents.get(S.me);
      if (!a) { a = makeAgent(pmap.get(S.me)); place(a); setPose(a, 'stand'); bubbleText(a, '👆 Bấm vào bản đồ để đi', 0); a.hint = true; }
      present.add(S.me);
    }
    agents.forEach((a, u) => { if (!present.has(u)) { a.g.remove(); agents.delete(u); } });
    sortWorld();
    if (teaSteam) teaSteam.setAttribute('opacity', (S.presence || []).some((pr) => pr.zone === 'tra-dao') ? 1 : 0);
  }

  // khung hình
  let last = performance.now();
  function frame(t) {
    const dt = Math.min(0.05, (t - last) / 1000); last = t;
    let moved = false;
    agents.forEach((a) => {
      if (!a.path.length) return;
      const [x, y] = a.path[0];
      const dx = x - a.x, dy = y - a.y, d = Math.hypot(dx, dy), step = 3.2 * dt;
      const sdx = dx - dy;
      if (Math.abs(sdx) > 0.01) a.flip.setAttribute('transform', sdx < 0 ? 'scale(-1,1)' : '');
      if (d <= step) { a.x = x; a.y = y; a.path.shift(); } else { a.x += dx / d * step; a.y += dy / d * step; }
      if (!a.path.length) {
        a.g.classList.remove('walking');
        const atSlot = Math.abs(a.x - a.tx) < 0.05 && Math.abs(a.y - a.ty) < 0.05 && !a.free;
        a.z = atSlot ? a.sitZ || 0 : 0;
        setPose(a, atSlot && a.sitAt ? 'sit' : 'stand'); a.flip.setAttribute('transform', '');
        arrived(a);
      }
      place(a); moved = true;
    });
    if (keyTick(dt)) moved = true;
    if (moved) sortWorld();
    const me = agents.get(S.me);
    if (me && cam.follow && camT.z > zMin() + 0.02) {
      const [mx, my] = iso(me.x, me.y, 0.8), [hw, hh] = halfView(camT.z);
      if (Math.abs(mx - camT.x) > hw * 0.45) camT.x = mx - Math.sign(mx - camT.x) * hw * 0.45;
      if (Math.abs(my - camT.y) > hh * 0.4) camT.y = my - Math.sign(my - camT.y) * hh * 0.4;
      clampCam(camT);
    }
    camTick(dt);
    if (!reduce) fishTick(dt, t);
    requestAnimationFrame(frame);
  }

  // =====================================================================
  // BẢNG ĐIỀU KHIỂN TỪNG KHU
  // =====================================================================
  const $ = (s, r = document) => r.querySelector(s);
  const $$ = (s, r = document) => [...r.querySelectorAll(s)];
  let openK = '', pendingApp = '', pendingTimer = 0;
  const appDlg = document.getElementById('zone-app');
  const ZINFO = {
    'ca-phe': ['☕', 'Chọn đồ uống, nhân vật ngồi quầy thưởng thức'], 'an-vat': ['🍪', 'Lấy một món, ăn cùng đồng nghiệp'],
    game: ['🎮', '7 trò chơi, thắng được cộng KA COIN'], 'be-ca': ['🐠', 'Hồ cá koi ngoài vườn: thả cá, cho cả đàn ăn mỗi ngày'],
    'doc-sach': ['📚', 'Giá sách chung: thêm sách, đọc cùng nhau'], 'tra-dao': ['🍵', 'Pha trà đủ 5 bước, mời đồng nghiệp'],
    'trong-cay': ['🌱', 'Gieo hạt, tưới mỗi ngày, chờ nở hoa'],
  };
  function showApp(k) {
    clearTimeout(pendingTimer); pendingApp = '';
    if (!appDlg) return;
    $$('[data-zone-panel]').forEach((p) => { p.hidden = p.dataset.zonePanel !== k; });
    appDlg.dataset.zone = k;
    $('[data-za-emoji]', appDlg).textContent = ZINFO[k][0];
    $('[data-za-name]', appDlg).textContent = CFG.zones[k];
    $('[data-za-tag]', appDlg).textContent = ZINFO[k][1];
    renderApp();
    if (!appDlg.open) appDlg.showModal();
  }
  function arrived(a) {
    if (!a.me) return;
    if (a.free && a.enterAfter) { a.enterAfter = false; const z = zoneAt(a.x, a.y); if (z) openZone(z, true); return; }
    if (pendingApp && a.zone === pendingApp && !a.free) showApp(pendingApp);
  }
  function openZone(k, go) {
    openK = k; if (go) cam.follow = true;
    $$('[data-zone]').forEach((b) => b.classList.toggle('on', b.dataset.zone === k));
    Object.entries(R).forEach(([z, r]) => r.hl && r.hl.classList.toggle('on', z === k));
    const stage = $('.lounge-stage');
    if (stage && stage.scrollWidth > stage.clientWidth) stage.scrollTo({ left: Math.max(0, (iso((R[k].x0 + R[k].x1) / 2, (R[k].y0 + R[k].y1) / 2)[0] - VB.x) / VB.w * stage.scrollWidth - stage.clientWidth / 2), behavior: reduce ? 'auto' : 'smooth' });
    if (!go) return;
    const me = agents.get(S.me);
    if (me) me.free = false;
    const mine = (S.presence || []).find((p) => p.user === S.me);
    if (!CFG.db) { showApp(k); return; }
    if (mine && mine.zone === k && me && !me.path.length && Math.abs(me.x - me.tx) < 0.05 && Math.abs(me.y - me.ty) < 0.05) { showApp(k); return; }
    if (mine && mine.zone === k && me && me.tx !== undefined) { pendingApp = k; walkTo(me, me.tx, me.ty); return; }
    pendingApp = k;
    clearTimeout(pendingTimer);
    pendingTimer = setTimeout(() => { if (pendingApp === k) showApp(k); }, 6000); // dự phòng nếu mạng chậm
    CFG._moved = true;
    act({ action: 'go', item: k }, true);
  }
  if (appDlg) {
    $$('[data-app-close]', appDlg).forEach((b) => b.addEventListener('click', () => appDlg.close()));
    appDlg.addEventListener('click', (e) => { if (e.target === appDlg) appDlg.close(); });
  }
  $$('[data-zone]').forEach((b) => b.addEventListener('click', () => openZone(b.dataset.zone, true)));
  $$('[data-la]').forEach((b) => b.addEventListener('click', async () => {
    b.disabled = true; CFG._moved = true;
    await act({ action: b.dataset.la, item: b.dataset.item });
    b.disabled = false;
  }));
  $$('[data-emote]').forEach((b) => b.addEventListener('click', async () => {
    const res = await act({ action: 'emote', item: b.dataset.emote }, true);
    if (res && res.ok) { const a = agents.get(S.me); if (a) emote(a, b.dataset.emote, 8); }
  }));

  function here(zone) {
    const names = (S.presence || []).filter((p) => p.zone === zone).map((p) => (p.user === S.me ? 'Bạn' : (people().get(p.user) || {}).name)).filter(Boolean);
    return names.length ? 'Đang ở đây: ' + names.join(', ') : 'Chưa có ai ở đây.';
  }
  function renderHere() {
    $$('[data-here]').forEach((n) => { n.textContent = here(n.dataset.here); });
    Object.keys(Z).forEach((k) => {
      const c = (S.presence || []).filter((p) => p.zone === k).length;
      $$(`[data-count="${k}"]`).forEach((n) => { n.textContent = c ? c : ''; });
      const lab = svg.querySelector(`[data-zl="${k}"] .zl-count`);
      if (lab) { lab.style.display = c ? '' : 'none'; lab.querySelector('text').textContent = c; }
    });
  }
  function renderPlant() {
    const box = $('[data-plant]'), sow = $('[data-sow]'); if (!box) return;
    const p = (S.plants || []).find((x) => x.user === S.me);
    sow.hidden = !!p || !CFG.db;
    if (!p) { box.innerHTML = `<p class="muted">Bạn chưa có chậu cây. Chọn loại cây và gieo hạt; tưới mỗi ngày một lần để cây lớn dần (${CFG.stages[5]} lần tưới là nở hoa).${S.harvested ? ` Bạn đã thu hoạch ${S.harvested} chậu.` : ''}</p>`; return; }
    const pct = p.next ? Math.round((p.waters / CFG.stages[5]) * 100) : 100;
    box.innerHTML = `<div class="plant-card"><b>${esc(p.name)}</b> <small class="muted">${esc(p.kindName)}</small>
      <div class="plant-stage"><span class="pill ${p.stage >= 5 ? 'gold' : 'green'}">${esc(p.stageName)}</span> <small>${p.waters} lần tưới${p.next ? ` · còn ${p.next - p.waters} lần nữa lên giai đoạn sau` : ''}</small>${p.dry ? ' <span class="pill red">Đang héo, tưới ngay!</span>' : ''}</div>
      <div class="bar"><i style="width:${pct}%"></i></div>
      <div class="lz-form">${p.stage >= 5 ? `<button type="button" class="btn-gold sm" data-plant-do="harvest">🌻 Thu hoạch (+${S.coin.harvest} KA COIN)</button>`
        : `<button type="button" class="btn-gold sm" data-plant-do="water" ${p.wateredToday ? 'disabled' : ''}>💧 ${p.wateredToday ? 'Hôm nay đã tưới' : 'Tưới cây'}</button>`}</div></div>`;
    $$('[data-plant-do]', box).forEach((b) => b.addEventListener('click', async () => {
      b.disabled = true; CFG._moved = true;
      const res = await act({ action: 'plant', do: b.dataset.plantDo });
      if (res && res.ok && b.dataset.plantDo === 'water') drops();
    }));
    const gl = $('[data-garden]');
    const others = (S.plants || []).filter((x) => x.user !== S.me);
    gl.innerHTML = others.length ? '<h4>Vườn của đồng nghiệp</h4><ul class="list">' + others.map((x) => `<li>🌱<span class="t">${esc(x.name)} <small class="muted">${esc(x.owner)}</small></span><span class="pill ${x.stage >= 5 ? 'gold' : 'green'}">${esc(x.stageName)}</span></li>`).join('') + '</ul>' : '';
  }
  function renderFish() {
    const box = $('[data-fish]'), form = $('[data-adopt]'); if (!box) return;
    const list = S.fish || [];
    const mine = list.find((f) => f.user === S.me);
    form.hidden = !!mine || !CFG.db;
    const lf = S.lastFeed;
    const hungry = !lf || lf.ago > 86400;
    const fedTxt = lf ? `Lần cho ăn gần nhất: ${esc(lf.name)}, ${lf.ago < 3600 ? Math.max(1, Math.round(lf.ago / 60)) + ' phút' : Math.round(lf.ago / 3600) + ' giờ'} trước.` : 'Chưa ai cho cá ăn.';
    box.innerHTML = `<p>${list.length ? `Bể có <b>${list.length}</b> chú cá. ` : 'Bể chưa có cá nào. '}${fedTxt}${hungry && list.length ? ' <span class="pill red">Cá đang đói</span>' : ''}</p>
      ${list.length ? `<div class="lz-form"><button type="button" class="btn-gold sm" data-feed ${S.done && S.done.feed ? 'disabled' : ''}>🐟 ${S.done && S.done.feed ? 'Hôm nay bạn đã cho ăn' : 'Cho cả đàn ăn'}</button></div>` : ''}
      ${list.length ? '<ul class="list">' + list.map((f) => `<li><i class="fish-dot f-${esc(f.color)}"></i><span class="t">${esc(f.name)} <small class="muted">${esc(f.kindName)} · ${f.user === S.me ? 'của bạn' : esc(f.owner)}</small></span><small>${f.feeds} bữa</small></li>`).join('') + '</ul>' : ''}`;
    const fb = $('[data-feed]', box);
    if (fb) fb.addEventListener('click', async () => { fb.disabled = true; CFG._moved = true; const res = await act({ action: 'feed' }); if (res && res.ok) pellets(); else fb.disabled = false; });
  }
  function renderBooks() {
    const box = $('[data-books]'); if (!box) return;
    const list = S.books || [];
    box.innerHTML = list.length ? '<ul class="list books">' + list.map((b) => `<li>📕<span class="t"><b>${esc(b.title)}</b>${b.author ? ` <small class="muted">· ${esc(b.author)}</small>` : ''}
      <small class="muted">Người đọc: ${b.readers.map((r) => esc(r.name) + (r.done ? ' ✓' : '')).join(', ') || 'chưa có'}</small></span>
      ${b.mine === 'Đã đọc xong' ? '<span class="pill gold">Đã đọc xong</span>' : b.mine ? `<button type="button" class="btn-ghost sm" data-book="read" data-id="${b.id}">Đọc tiếp</button><button type="button" class="btn-gold sm" data-book="finish" data-id="${b.id}">Đọc xong</button>` : `<button type="button" class="btn-ghost sm" data-book="read" data-id="${b.id}">📖 Đọc</button>`}</li>`).join('') + '</ul>'
      : '<p class="muted">Giá sách chưa có cuốn nào. Thêm cuốn bạn đang đọc để đồng nghiệp cùng đọc.</p>';
    $$('[data-book]', box).forEach((b) => b.addEventListener('click', async () => { b.disabled = true; CFG._moved = true; await act({ action: b.dataset.book, id: b.dataset.id }); }));
  }
  function renderLog() {
    const box = $('[data-lounge-log]'); if (!box) return;
    const list = S.log || [];
    box.innerHTML = list.length ? list.slice(0, 15).map((l) => `<li><small class="muted">${esc(l.time)}</small><span class="t"><b>${esc(l.user === S.me ? 'Bạn' : l.name)}</b> ${esc(l.detail.charAt(0).toLowerCase() + l.detail.slice(1))}</span>${l.coins ? `<span class="r gold">+${l.coins}</span>` : ''}</li>`).join('')
      : '<li class="muted">Chưa có hoạt động nào hôm nay.</li>';
  }
  function apply(state) {
    S = state || {}; fetchedAt = Date.now();
    layout(); drawGarden(); drawBooks(); renderHere(); renderPlant(); renderFish(); renderBooks(); renderLog(); renderApp();
    if (fishes.length !== (S.fish || []).length || fishes.some((f, i) => S.fish[i] && f.sc !== fishScale(S.fish[i]))) drawFish();
  }

  // hiệu ứng
  function pellets() {
    if (reduce) return;
    for (let i = 0; i < 12; i++) {
      if (!tankFish) return;
      const a = Math.random() * 6.28, rr = Math.random() * 110; const c = el('circle', { cx: (Math.cos(a) * rr).toFixed(1), cy: (Math.sin(a) * rr).toFixed(1), r: 5, fill: '#e7b64a', class: 'pellet-pond', style: `animation-delay:${(i * 0.08).toFixed(2)}s` }, tankFish._plane);
      setTimeout(() => c.remove(), 2600);
    }
  }
  function drops() {
    if (reduce || !myPot) return;
    for (let i = 0; i < 8; i++) {
      const c = el('ellipse', { cx: myPot.x - 10 + Math.random() * 20, cy: myPot.y - 60, rx: 1.8, ry: 2.8, fill: '#59c3ff', class: 'drop', style: `animation-delay:${(i * 0.1).toFixed(2)}s` }, L.fx);
      setTimeout(() => c.remove(), 1800);
    }
  }

  // forms
  const adopt = $('[data-adopt]');
  if (adopt) adopt.addEventListener('submit', async (e) => { e.preventDefault(); CFG._moved = true; const fd = new FormData(adopt); const res = await act({ action: 'adopt', item: fd.get('item'), name: fd.get('name') }); if (res && res.ok) adopt.reset(); });
  const sow = $('[data-sow]');
  if (sow) sow.addEventListener('submit', async (e) => { e.preventDefault(); CFG._moved = true; const fd = new FormData(sow); const res = await act({ action: 'plant', do: 'sow', item: fd.get('item'), name: fd.get('name') }); if (res && res.ok) sow.reset(); });
  const badd = $('[data-book-add]');
  if (badd) badd.addEventListener('submit', async (e) => { e.preventDefault(); CFG._moved = true; const fd = new FormData(badd); const res = await act({ action: 'book-add', title: fd.get('title'), author: fd.get('author') }); if (res && res.ok) badd.reset(); });
  const inv = $('[data-invite-send]');
  if (inv) inv.addEventListener('click', async () => {
    const to = $('[data-invite]').value;
    if (!to) { toast('Chọn đồng nghiệp để mời.'); return; }
    inv.disabled = true; CFG._moved = true;
    await act({ action: 'invite', to, item: $('[data-tea]').value });
    inv.disabled = false;
  });

  // trà đạo: 5 bước
  const STEPS = ['Tráng ấm và chén bằng nước sôi', 'Cho trà vào ấm', 'Rót nước, đợi trà ngấm', 'Rót trà ra chén', 'Mời trà và thưởng trà'];
  const tstart = $('[data-tea-start]'), tlist = $('[data-tea-steps]');
  if (tstart) tstart.addEventListener('click', () => {
    if (!CFG.db) { toast('Chưa kết nối cơ sở dữ liệu nên chưa lưu được.'); return; }
    const tea = $('[data-tea]').value;
    const mine = (S.presence || []).find((p) => p.user === S.me);
    if (!mine || mine.zone !== 'tra-dao') { CFG._moved = true; act({ action: 'go', item: 'tra-dao' }, true); }
    tlist.hidden = false; tstart.disabled = true;
    let i = 0;
    const render = () => {
      tlist.innerHTML = STEPS.map((s, k) => `<li class="${k < i ? 'done' : k === i ? 'now' : ''}">${k < i ? '✓ ' : ''}${esc(s)}${k === i ? ` <button type="button" class="btn-gold sm" data-step>${k === 2 ? 'Rót nước' : k === 4 ? 'Mời trà' : 'Làm'}</button>` : ''}</li>`).join('');
      const b = $('[data-step]', tlist);
      if (b) b.addEventListener('click', async () => {
        if (teaSteam) teaSteam.setAttribute('opacity', 1);
        if (i === 2) { b.disabled = true; let n = 5; b.textContent = `Đợi ${n}s…`; const tm = setInterval(() => { n--; b.textContent = `Đợi ${n}s…`; if (n <= 0) { clearInterval(tm); i++; render(); } }, 1000); return; }
        if (i === 4) { b.disabled = true; const res = await act({ action: 'tea', item: tea }); tstart.disabled = false; if (res && res.ok) { i = 5; render(); setTimeout(() => { tlist.hidden = true; }, 3500); } else b.disabled = false; return; }
        i++; render();
      });
    };
    render();
  });

  // ứng dụng của khu: ai đang ở đây + nhật ký hôm nay của khu
  function renderApp() {
    if (!appDlg || !appDlg.dataset.zone) return;
    const k = appDlg.dataset.zone, pm = people();
    const here = (S.presence || []).filter((p) => p.zone === k);
    $('[data-za-people]', appDlg).innerHTML = here.length
      ? '<span class="muted">Đang ở đây:</span> ' + here.map((pr) => { const p = pm.get(pr.user) || { name: pr.user }; const act = actLabel(pr.activity); return `<span class="za-chip${pr.user === S.me ? ' me' : ''}"><i>${esc((pr.user === S.me ? 'B' : String(p.name).trim().split(/\s+/).pop()[0] || '?'))}</i>${esc(pr.user === S.me ? 'Bạn' : p.name)}${act ? ` <small>${esc(act)}</small>` : ''}</span>`; }).join('')
      : '<span class="muted">Chưa có ai ở khu này.</span>';
    const logs = (S.log || []).filter((l) => l.zone === k && l.action !== 'go');
    $('[data-za-log]', appDlg).innerHTML = logs.length ? logs.slice(0, 12).map((l) => `<li><small class="muted">${esc(l.time)}</small><span class="t"><b>${esc(l.user === S.me ? 'Bạn' : l.name)}</b> ${esc(l.detail.charAt(0).toLowerCase() + l.detail.slice(1))}</span>${l.coins ? `<span class="r gold">+${l.coins}</span>` : ''}</li>`).join('')
      : '<li class="muted">Hôm nay chưa có hoạt động nào ở khu này.</li>';
  }

  // đi bằng phím mũi tên / WASD (theo hướng màn hình), thả phím trong phòng nào thì vào phòng đó
  const keys = new Set();
  const KEYMAP = { ArrowUp: [-1, -1], ArrowDown: [1, 1], ArrowLeft: [-1, 1], ArrowRight: [1, -1], w: [-1, -1], s: [1, 1], a: [-1, 1], d: [1, -1] };
  const typing = (e) => /input|select|textarea/i.test((e.target && e.target.tagName) || '') || (e.target && e.target.isContentEditable);
  const anyDialog = () => !!document.querySelector('dialog[open]');
  const keyOf = (e) => (KEYMAP[e.key] ? e.key : KEYMAP[(e.key || '').toLowerCase()] ? e.key.toLowerCase() : null);
  document.addEventListener('keydown', (e) => {
    const k = keyOf(e);
    if (!k || typing(e) || anyDialog() || !agents.get(S.me)) return;
    const r = svg.getBoundingClientRect();
    if (r.bottom < 0 || r.top > window.innerHeight) return;
    e.preventDefault(); cam.follow = true;
    keys.add(k);
  });
  document.addEventListener('keyup', (e) => {
    const k = keyOf(e);
    if (!k || !keys.delete(k) || keys.size) return;
    const a = agents.get(S.me); if (!a || !a.free) return;
    const z = zoneAt(a.x, a.y);
    if (z) openZone(z, true);
  });
  window.addEventListener('blur', () => keys.clear());
  function startFree(a) {
    a.free = true; a.z = 0;
    if (a.hint) { a.hint = false; a.bubble.replaceChildren(); }
    setPose(a, 'stand');
  }
  function keyTick(dt) {
    if (!keys.size) return false;
    const a = agents.get(S.me); if (!a) return false;
    let dx = 0, dy = 0;
    keys.forEach((k) => { dx += KEYMAP[k][0]; dy += KEYMAP[k][1]; });
    if (!dx && !dy) return false;
    const n = Math.hypot(dx, dy), sp = 3.4 * dt;
    startFree(a); a.path = [];
    const nx = a.x + dx / n * sp, ny = a.y + dy / n * sp;
    if (freeAt(nx, ny)) { a.x = nx; a.y = ny; } else if (freeAt(nx, a.y)) a.x = nx; else if (freeAt(a.x, ny)) a.y = ny;
    a.g.classList.add('walking');
    if (dx - dy) a.flip.setAttribute('transform', dx - dy < 0 ? 'scale(-1,1)' : '');
    place(a);
    clearTimeout(a.wt); a.wt = setTimeout(() => a.g.classList.remove('walking'), 150);
    return true;
  }

  // đi bằng chuột / chạm: bấm đâu đi đó (tìm đường); bấm vào phòng thì vào phòng; giữ chuột để nhân vật đi theo con trỏ
  function toWorld(e) {
    const m = svg.getScreenCTM(); if (!m) return null;
    const pt = svg.createSVGPoint(); pt.x = e.clientX; pt.y = e.clientY;
    const p = pt.matrixTransform(m.inverse());
    const u = p.x / (TW / 2), v = p.y / (TH / 2);
    return [(u + v) / 2, (v - u) / 2];
  }
  const onIsland = (w) => w && w[0] > 0.2 && w[1] > 0.2 && w[0] < W - 0.2 && w[1] < D - 0.2;
  let marker = null;
  function showMarker(w) {
    if (marker) marker.remove();
    const [mx, my] = iso(w[0], w[1]);
    marker = el('g', { class: 'walk-marker', transform: `translate(${mx},${my})` }, L.hl);
    el('ellipse', { cx: 0, cy: 0, rx: 16, ry: 8, fill: 'none', stroke: '#ffd76a', 'stroke-width': 2.5 }, marker);
    el('ellipse', { cx: 0, cy: 0, rx: 6, ry: 3, fill: '#ffd76a' }, marker);
    const mk = marker; setTimeout(() => { if (marker === mk) { mk.remove(); marker = null; } }, 1600);
  }
  function freeWalk(w, enter) {
    const a = agents.get(S.me); if (!a) return;
    pendingApp = '';
    startFree(a);
    a.enterAfter = !!enter;
    const path = findPath(a.x, a.y, w[0], w[1]) || [];
    a.path = path;
    a.g.classList.toggle('walking', !!path.length);
    if (!path.length) arrived(a);
  }
  let hold = null;
  const touches = new Map(); let pinch = null;
  const svgPt = (cx, cy) => { const m = svg.getScreenCTM(); const pt = svg.createSVGPoint(); pt.x = cx; pt.y = cy; return pt.matrixTransform(m.inverse()); };
  const unitsPerPx = () => (VB.w / cam.z) / (svg.clientWidth || 1);
  svg.addEventListener('pointerdown', (e) => {
    if (e.pointerType !== 'mouse') touches.set(e.pointerId, { x: e.clientX, y: e.clientY });
    if (touches.size === 2) {
      if (hold) { clearTimeout(hold.timer); hold = null; }
      const [p1, p2] = [...touches.values()];
      const mid = svgPt((p1.x + p2.x) / 2, (p1.y + p2.y) / 2);
      pinch = { d: Math.hypot(p1.x - p2.x, p1.y - p2.y) || 1, z: cam.z, mx: mid.x, my: mid.y };
      return;
    }
    if (e.button !== 0 || e.target.closest('.zone-label')) return;
    const w = toWorld(e);
    hold = { x: e.clientX, y: e.clientY, lx: e.clientX, ly: e.clientY, mouse: e.pointerType === 'mouse', follow: false, pan: false, last: 0, w, onCb: !!e.target.closest('.cb:not(.me)') };
    if (hold.mouse && onIsland(w) && !hold.onCb && agents.get(S.me)) hold.timer = setTimeout(() => { if (hold && !hold.pan) { hold.follow = true; svg.classList.add('following'); freeWalk(hold.w, false); } }, 380);
  });
  svg.addEventListener('pointermove', (e) => {
    if (touches.has(e.pointerId)) touches.set(e.pointerId, { x: e.clientX, y: e.clientY });
    if (pinch && touches.size >= 2) {
      const [p1, p2] = [...touches.values()];
      const d = Math.hypot(p1.x - p2.x, p1.y - p2.y) || 1;
      camT.z = pinch.z; camT.x = cam.x; camT.y = cam.y;
      zoomAt(pinch.z * d / pinch.d, pinch.mx, pinch.my); camJump(); cam.follow = false;
      return;
    }
    const w = toWorld(e);
    if (hold && hold.follow) {
      if (onIsland(w)) hold.w = w;
      const now = performance.now();
      if (now - hold.last > 120 && onIsland(w)) { hold.last = now; freeWalk(w, false); }
      return;
    }
    if (hold && !hold.pan && Math.hypot(e.clientX - hold.x, e.clientY - hold.y) > 6) {
      hold.pan = true; clearTimeout(hold.timer); svg.classList.add('panning');
      try { svg.setPointerCapture(e.pointerId); } catch (_) {}
    }
    if (hold && hold.pan) {
      const u = unitsPerPx();
      camT.x = cam.x - (e.clientX - hold.lx) * u; camT.y = cam.y - (e.clientY - hold.ly) * u; camT.z = cam.z;
      hold.lx = e.clientX; hold.ly = e.clientY; cam.follow = false; camJump();
      return;
    }
    if (e.pointerType === 'mouse') {
      const z = onIsland(w) ? zoneAt(w[0], w[1]) : null;
      Object.entries(R).forEach(([k, r]) => r.hl && r.hl.classList.toggle('hover', k === z));
      svg.style.cursor = onIsland(w) ? 'pointer' : 'grab';
    }
  });
  const endHold = (e, cancel) => {
    if (e && touches.has(e.pointerId)) touches.delete(e.pointerId);
    if (pinch) { if (touches.size < 2) pinch = null; hold = null; return; }
    if (!hold) return;
    clearTimeout(hold.timer); svg.classList.remove('following', 'panning');
    const h = hold; hold = null;
    if (cancel || h.pan || h.onCb || !agents.get(S.me)) return;
    const w = (e && toWorld(e)) || h.w;
    if (h.follow) { const target = onIsland(w) ? w : h.w; freeWalk(target, true); showMarker(target); return; }
    if (!onIsland(w)) return;
    cam.follow = true;
    const z = zoneAt(w[0], w[1]);
    if (z) { openZone(z, true); return; }
    showMarker(w); freeWalk(w, false);
  };
  svg.addEventListener('pointerup', (e) => endHold(e, false));
  svg.addEventListener('pointercancel', (e) => endHold(e, true));
  svg.addEventListener('pointerleave', (e) => { if (hold && hold.follow) endHold(e, false); });
  // Ctrl/⌘ + cuộn (hoặc chụm 2 ngón trên touchpad) để thu phóng; cuộn thường vẫn cuộn trang
  const zoomHint = document.querySelector('[data-cam-hint]');
  let hintT = 0;
  svg.addEventListener('wheel', (e) => {
    if (!(e.ctrlKey || e.metaKey) && camT.z <= zMin() + 0.01) {
      if (zoomHint && Math.abs(e.deltaY) > 0) { zoomHint.hidden = false; clearTimeout(hintT); hintT = setTimeout(() => { zoomHint.hidden = true; }, 1400); }
      return;
    }
    if (!(e.ctrlKey || e.metaKey)) { // đã phóng to: cuộn = di chuyển màn hình
      e.preventDefault(); const u = unitsPerPx();
      camT.x = camT.x + e.deltaX * u; camT.y = camT.y + e.deltaY * u; clampCam(camT); cam.follow = false; return;
    }
    e.preventDefault();
    const p = svgPt(e.clientX, e.clientY);
    zoomAt(camT.z * Math.exp(-e.deltaY * 0.0022), p.x, p.y); cam.follow = false;
  }, { passive: false });
  const camBtn = (sel, fn) => { const b = document.querySelector(sel); if (b) b.addEventListener('click', fn); };
  camBtn('[data-cam="in"]', () => { zoomAt(camT.z * 1.35, camT.x, camT.y); });
  camBtn('[data-cam="out"]', () => { zoomAt(camT.z / 1.35, camT.x, camT.y); });
  camBtn('[data-cam="me"]', () => { const a = agents.get(S.me); if (!a) return; const [mx, my] = iso(a.x, a.y, 0.8); if (camT.z < 1.6) camT.z = 1.8; camT.x = mx; camT.y = my; clampCam(camT); cam.follow = true; });
  camBtn('[data-cam="all"]', () => { camT.z = 1; camT.x = VB.x + VB.w / 2; camT.y = VB.y + VB.h / 2; cam.follow = true; });

  window.KALounge = { agents, R, findPath, cam, camT };
  // khởi động
  room();
  apply(S);
  drawFish();
  sortWorld();
  requestAnimationFrame(frame);
  { const cw = svg.clientWidth || 1200; if (cw < 900) { const a = agents.get(S.me); camT.z = Math.max(zMin(), Math.min(2.4, 960 / cw)); if (a) { const [mx, my] = iso(a.x, a.y, 0.8); camT.x = mx; camT.y = my; } camJump(); } }
  window.addEventListener('resize', () => { camT.z = Math.max(camT.z, zMin()); camJump(); });
  openZone(CFG.zone || ((S.presence || []).find((p) => p.user === S.me) || {}).zone || 'tra-dao', !!CFG.zone);
  if (!CFG.db) return;
  setInterval(async () => {
    if (document.hidden) return;
    const res = await api({ action: 'state' });
    if (res && res.ok) apply(res.state);
  }, 15000);
})();
