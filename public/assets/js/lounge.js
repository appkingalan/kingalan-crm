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
  // CẢNH: tường, sàn và 7 khu
  // =====================================================================
  const AISLE = 412;
  const Z = {
    'ca-phe': { x: 16, y: 66, w: 286, h: 316, lx: 159, ly: 84, slots: [[92, 346, 'sit'], [160, 346, 'sit'], [228, 346, 'sit'], [56, 392], [272, 392]] },
    'an-vat': { x: 310, y: 66, w: 282, h: 316, lx: 451, ly: 84, slots: [[388, 372], [516, 372], [452, 396], [350, 396], [560, 396]] },
    game: { x: 600, y: 66, w: 302, h: 316, lx: 751, ly: 84, slots: [[676, 356, 'sit'], [756, 362, 'sit'], [836, 356, 'sit'], [712, 398], [880, 398]] },
    'be-ca': { x: 910, y: 66, w: 274, h: 316, lx: 1047, ly: 84, slots: [[968, 370], [1046, 376], [1124, 370], [1006, 398], [1150, 398]] },
    'doc-sach': { x: 16, y: 426, w: 366, h: 286, lx: 199, ly: 444, slots: [[204, 628, 'sit'], [318, 628, 'sit'], [96, 690], [170, 700], [262, 700]] },
    'tra-dao': { x: 390, y: 426, w: 420, h: 286, lx: 600, ly: 444, slots: [[500, 606, 'sit'], [700, 606, 'sit'], [556, 672, 'sit'], [644, 672, 'sit'], [440, 694], [760, 694]] },
    'trong-cay': { x: 818, y: 426, w: 366, h: 286, lx: 1001, ly: 444, slots: [[872, 698], [950, 704], [1030, 698], [1110, 704], [1160, 690]] },
  };
  const ENTRY = [600, AISLE];
  const defs = el('defs', {}, svg);
  defs.innerHTML = `
    <linearGradient id="lg-wall" x1="0" y1="0" x2="0" y2="1"><stop offset="0" stop-color="#0b0d16"/><stop offset="1" stop-color="#151a2b"/></linearGradient>
    <linearGradient id="lg-floor" x1="0" y1="0" x2="0" y2="1"><stop offset="0" stop-color="#2a1d13"/><stop offset="1" stop-color="#1a120c"/></linearGradient>
    <linearGradient id="lg-gold" x1="0" y1="0" x2="1" y2="1"><stop offset="0" stop-color="#fff0b8"/><stop offset=".45" stop-color="#e7b64a"/><stop offset="1" stop-color="#9c7124"/></linearGradient>
    <linearGradient id="lg-wood" x1="0" y1="0" x2="0" y2="1"><stop offset="0" stop-color="#6b4429"/><stop offset="1" stop-color="#3e2616"/></linearGradient>
    <linearGradient id="lg-water" x1="0" y1="0" x2="0" y2="1"><stop offset="0" stop-color="#2a8fb8"/><stop offset="1" stop-color="#0b3553"/></linearGradient>
    <linearGradient id="lg-screen" x1="0" y1="0" x2="1" y2="1"><stop offset="0" stop-color="#1a3d7a"/><stop offset="1" stop-color="#0c1730"/></linearGradient>
    <radialGradient id="rg-lamp"><stop offset="0" stop-color="#ffe7a3" stop-opacity=".55"/><stop offset="1" stop-color="#ffe7a3" stop-opacity="0"/></radialGradient>
    <clipPath id="cp-tank"><rect x="942" y="116" width="206" height="138" rx="4"/></clipPath>
    <filter id="f-glow" x="-30%" y="-30%" width="160%" height="160%"><feGaussianBlur stdDeviation="3" result="b"/><feMerge><feMergeNode in="b"/><feMergeNode in="SourceGraphic"/></feMerge></filter>`;
  const L = { base: el('g', {}, svg), deco: el('g', {}, svg), garden: el('g', {}, svg), fish: el('g', { 'clip-path': 'url(#cp-tank)' }, svg), front: el('g', {}, svg), hit: el('g', {}, svg), people: el('g', {}, svg), fx: el('g', {}, svg) };

  function room() {
    const b = L.base, d = L.deco;
    el('rect', { x: 0, y: 0, width: 1200, height: 720, fill: 'url(#lg-floor)' }, b);
    el('rect', { x: 0, y: 0, width: 1200, height: 300, fill: 'url(#lg-wall)' }, b);
    for (let i = 0; i < 1200; i += 60) el('line', { x1: i, y1: 300, x2: i, y2: 720, stroke: 'rgba(0,0,0,.25)', 'stroke-width': 1 }, b);
    for (let y = 330; y < 720; y += 46) el('line', { x1: 0, y1: y, x2: 1200, y2: y, stroke: 'rgba(255,220,160,.05)', 'stroke-width': 1 }, b);
    el('rect', { x: 0, y: 292, width: 1200, height: 10, fill: '#0a0b10' }, b);
    el('rect', { x: 0, y: 290, width: 1200, height: 3, fill: 'url(#lg-gold)' }, b);
    el('rect', { x: 0, y: 44, width: 1200, height: 3, fill: 'url(#lg-gold)', opacity: 0.7 }, b);
    // lối đi giữa 2 dãy
    el('rect', { x: 0, y: AISLE - 16, width: 1200, height: 32, fill: 'rgba(231,182,74,.07)' }, b);
    el('line', { x1: 0, y1: AISLE - 16, x2: 1200, y2: AISLE - 16, stroke: 'rgba(231,182,74,.35)', 'stroke-dasharray': '10 8' }, b);
    el('line', { x1: 0, y1: AISLE + 16, x2: 1200, y2: AISLE + 16, stroke: 'rgba(231,182,74,.35)', 'stroke-dasharray': '10 8' }, b);
    // bảng hiệu
    const sign = el('g', { filter: 'url(#f-glow)' }, b);
    el('rect', { x: 470, y: 6, width: 260, height: 32, rx: 16, fill: '#0b0b0f', stroke: '#e7b64a', 'stroke-width': 1.5 }, sign);
    txt(sign, 600, 28, 'KA LOUNGE · KHU THƯ GIÃN', { 'text-anchor': 'middle', 'font-size': 15, 'font-weight': 800, fill: '#ffd76a', 'letter-spacing': 2 });
    // thảm từng khu
    Object.entries(Z).forEach(([k, z]) => {
      if (z.y > 300) el('rect', { x: z.x + 6, y: z.y + 30, width: z.w - 12, height: z.h - 36, rx: 18, fill: 'rgba(231,182,74,.05)', stroke: 'rgba(231,182,74,.22)' }, b);
    });
    coffee(d); snack(d); gameZone(d); tank(d); reading(d); tea(d); garden(d);
  }

  function coffee(g) {
    el('rect', { x: 34, y: 104, width: 112, height: 76, rx: 6, fill: '#1d2a22', stroke: '#6b4429', 'stroke-width': 5 }, g);
    txt(g, 90, 128, 'COFFEE', { 'text-anchor': 'middle', 'font-size': 15, 'font-weight': 800, fill: '#ffd76a' });
    ['Đen đá', 'Bạc xỉu', 'Latte'].forEach((s, i) => txt(g, 46, 148 + i * 12, '• ' + s, { 'font-size': 9.5, fill: '#e9efe9' }));
    el('rect', { x: 166, y: 132, width: 120, height: 5, fill: '#6b4429' }, g);
    for (let i = 0; i < 5; i++) { el('rect', { x: 172 + i * 23, y: 116, width: 14, height: 16, rx: 3, fill: ['#f7f1e6', '#e7b64a', '#f7f1e6', '#b0263a', '#f7f1e6'][i] }, g); }
    el('rect', { x: 166, y: 176, width: 120, height: 5, fill: '#6b4429' }, g);
    for (let i = 0; i < 4; i++) el('rect', { x: 176 + i * 28, y: 150, width: 18, height: 26, rx: 4, fill: ['#5a3a22', '#2f4a2a', '#5a3a22', '#7a5a2a'][i], stroke: '#e7b64a', 'stroke-width': 0.8 }, g);
    // quầy bar + máy pha
    el('rect', { x: 30, y: 252, width: 262, height: 74, rx: 6, fill: 'url(#lg-wood)' }, g);
    el('rect', { x: 24, y: 244, width: 274, height: 12, rx: 4, fill: 'url(#lg-gold)' }, g);
    for (let i = 0; i < 5; i++) el('rect', { x: 44 + i * 50, y: 268, width: 38, height: 44, rx: 4, fill: 'none', stroke: 'rgba(255,220,160,.25)' }, g);
    el('rect', { x: 196, y: 190, width: 80, height: 56, rx: 6, fill: '#c9ced8', stroke: '#8a909c' }, g);
    el('rect', { x: 204, y: 198, width: 64, height: 16, rx: 3, fill: '#20242e' }, g);
    el('circle', { cx: 214, cy: 206, r: 3, fill: '#35d07f' }, g); el('circle', { cx: 226, cy: 206, r: 3, fill: '#e7b64a' }, g);
    el('rect', { x: 220, y: 216, width: 10, height: 12, fill: '#20242e' }, g); el('rect', { x: 244, y: 216, width: 10, height: 12, fill: '#20242e' }, g);
    el('rect', { x: 218, y: 232, width: 14, height: 11, rx: 2, fill: '#fff' }, g);
    el('path', { d: 'M225,228 q-5,-10 0,-18 q5,-8 0,-16', stroke: 'rgba(255,255,255,.55)', 'stroke-width': 2, fill: 'none', class: 'steam' }, g);
    el('rect', { x: 70, y: 230, width: 14, height: 14, rx: 3, fill: '#f7f1e6' }, g); el('rect', { x: 100, y: 228, width: 26, height: 16, rx: 3, fill: '#6b4429' }, g);
    // ghế quầy
    [92, 160, 228].forEach((x) => {
      el('rect', { x: x - 2.5, y: 346, width: 5, height: 36, fill: '#8a909c' }, L.front);
      el('ellipse', { cx: x, cy: 382, rx: 12, ry: 3.5, fill: '#5c616c' }, L.front);
      el('ellipse', { cx: x, cy: 344, rx: 17, ry: 6, fill: '#e7b64a', stroke: '#9c7124' }, g);
    });
  }

  function snack(g) {
    // tủ lạnh
    el('rect', { x: 322, y: 112, width: 82, height: 196, rx: 8, fill: '#dfe5ee', stroke: '#9aa3b2' }, g);
    el('rect', { x: 330, y: 122, width: 66, height: 112, rx: 4, fill: '#a9d8f2', opacity: 0.85 }, g);
    [140, 172, 204].forEach((y, r) => { el('rect', { x: 330, y: y + 24, width: 66, height: 2, fill: '#7fb3cf' }, g); for (let i = 0; i < 5; i++) el('rect', { x: 334 + i * 12, y: y + 4, width: 8, height: 20, rx: 3, fill: ['#e5484d', '#ffb224', '#3dd68c', '#e7b64a', '#5b8def'][(i + r) % 5] }, g); });
    el('rect', { x: 330, y: 240, width: 66, height: 60, rx: 4, fill: '#cfd6e1' }, g);
    el('rect', { x: 388, y: 150, width: 4, height: 40, rx: 2, fill: '#7c8596' }, g);
    // kệ hũ ăn vặt
    [150, 204].forEach((y) => el('rect', { x: 420, y, width: 160, height: 6, rx: 2, fill: '#6b4429' }, g));
    const jars = [['#c58b4b', '#f3d9a9'], ['#e5484d', '#ffd6d6'], ['#e7b64a', '#fff1c4'], ['#5b3a1e', '#d9b38c']];
    jars.forEach(([c, l], i) => {
      el('rect', { x: 428 + i * 38, y: 112, width: 30, height: 38, rx: 7, fill: 'rgba(220,240,255,.25)', stroke: 'rgba(255,255,255,.5)' }, g);
      el('rect', { x: 431 + i * 38, y: 126, width: 24, height: 22, rx: 5, fill: c }, g);
      for (let k = 0; k < 4; k++) el('circle', { cx: 436 + i * 38 + k * 5, cy: 132 + (k % 2) * 6, r: 2, fill: l }, g);
      el('rect', { x: 430 + i * 38, y: 107, width: 26, height: 7, rx: 2, fill: '#e7b64a' }, g);
    });
    [['#e5484d', 'CHIPS'], ['#3d63dd', 'BÁNH'], ['#2f9e44', 'HẠT'], ['#e7b64a', 'KẸO']].forEach(([c, s], i) => {
      el('path', { d: `M${428 + i * 38},204 l3,-36 h24 l3,36 z`, fill: c, stroke: 'rgba(255,255,255,.35)' }, g);
      txt(g, 443 + i * 38, 192, s, { 'text-anchor': 'middle', 'font-size': 7, 'font-weight': 800, fill: '#fff' });
    });
    txt(g, 500, 236, 'SNACK BAR', { 'text-anchor': 'middle', 'font-size': 14, 'font-weight': 800, fill: '#ffd76a', filter: 'url(#f-glow)' });
    // bàn tròn ăn vặt
    el('rect', { x: 446, y: 328, width: 12, height: 44, fill: '#3e2616' }, g);
    el('ellipse', { cx: 452, cy: 372, rx: 26, ry: 6, fill: '#2b1b10' }, g);
    el('ellipse', { cx: 452, cy: 326, rx: 66, ry: 18, fill: '#4a3020', stroke: 'url(#lg-gold)', 'stroke-width': 3 }, g);
    el('ellipse', { cx: 420, cy: 322, rx: 16, ry: 5, fill: '#f7f1e6' }, g);
    [[414, 318, '#e5484d'], [422, 316, '#3dd68c'], [427, 320, '#ffb224']].forEach(([x, y, c]) => el('circle', { cx: x, cy: y, r: 4, fill: c }, g));
    el('ellipse', { cx: 470, cy: 322, rx: 16, ry: 5, fill: '#f7f1e6' }, g);
    [[464, 318], [472, 316], [478, 319]].forEach(([x, y]) => { el('circle', { cx: x, cy: y, r: 4.5, fill: '#c58b4b' }, g); el('circle', { cx: x, cy: y - 1, r: 0.9, fill: '#5b3a1e' }, g); });
    el('path', { d: 'M496,312 h20 l-3,12 h-14 z', fill: '#e7b64a' }, g);
  }

  function gameZone(g) {
    const sign = el('g', { filter: 'url(#f-glow)' }, g);
    el('rect', { x: 646, y: 96, width: 150, height: 34, rx: 17, fill: 'none', stroke: '#59c3ff', 'stroke-width': 2 }, sign);
    txt(sign, 721, 119, 'GAME ZONE', { 'text-anchor': 'middle', 'font-size': 17, 'font-weight': 900, fill: '#9fdcff', 'letter-spacing': 2 });
    el('rect', { x: 640, y: 142, width: 172, height: 102, rx: 6, fill: '#0b0d12', stroke: '#2b2f3a', 'stroke-width': 4 }, g);
    el('rect', { x: 646, y: 148, width: 160, height: 90, fill: 'url(#lg-screen)' }, g);
    el('path', { d: 'M700,238 L718,160 L734,160 L752,238 Z', fill: '#2b2f3a' }, g);
    el('path', { d: 'M726,232 v-8 M726,214 v-8 M726,196 v-8 M726,178 v-8', stroke: '#ffd76a', 'stroke-width': 2 }, g);
    el('rect', { x: 708, y: 210, width: 12, height: 18, rx: 3, fill: '#e5484d' }, g); el('rect', { x: 734, y: 186, width: 10, height: 15, rx: 3, fill: '#3dd68c' }, g);
    txt(g, 654, 162, '1P 2,450', { 'font-size': 9, fill: '#ffd76a', 'font-weight': 700 });
    el('rect', { x: 630, y: 254, width: 194, height: 40, rx: 5, fill: 'url(#lg-wood)', stroke: '#e7b64a', 'stroke-width': 1 }, g);
    el('rect', { x: 700, y: 262, width: 54, height: 14, rx: 3, fill: '#111' }, g); el('circle', { cx: 746, cy: 269, r: 2, fill: '#59c3ff' }, g);
    // máy arcade
    el('path', { d: 'M842,110 h52 v190 h-52 z', fill: '#161925', stroke: '#e7b64a', 'stroke-width': 2 }, g);
    el('rect', { x: 848, y: 128, width: 40, height: 46, rx: 3, fill: '#0c1730' }, g);
    el('rect', { x: 852, y: 132, width: 32, height: 38, fill: '#e7b64a', opacity: 0.25, class: 'blink' }, g);
    txt(g, 868, 124, 'KA', { 'text-anchor': 'middle', 'font-size': 10, 'font-weight': 900, fill: '#ffd76a' });
    el('rect', { x: 846, y: 180, width: 44, height: 16, fill: '#222737' }, g);
    el('circle', { cx: 858, cy: 188, r: 3.5, fill: '#e5484d' }, g); el('circle', { cx: 872, cy: 188, r: 3, fill: '#3dd68c' }, g); el('circle', { cx: 882, cy: 188, r: 3, fill: '#59c3ff' }, g);
    // ghế lười
    [[676, '#7a2b3a'], [756, '#23406b'], [836, '#2f5a3d']].forEach(([x, c], i) => {
      el('ellipse', { cx: x, cy: i === 1 ? 366 : 360, rx: 30, ry: 16, fill: c }, g);
      el('ellipse', { cx: x - 6, cy: (i === 1 ? 358 : 352), rx: 14, ry: 6, fill: shade(c.length ? c : '#444', 1.25), opacity: 0.6 }, g);
    });
  }

  function tank(g) {
    el('rect', { x: 924, y: 262, width: 242, height: 58, rx: 6, fill: 'url(#lg-wood)', stroke: '#e7b64a', 'stroke-width': 1 }, g);
    el('rect', { x: 936, y: 108, width: 218, height: 154, rx: 8, fill: '#0e1420', stroke: 'url(#lg-gold)', 'stroke-width': 5 }, g);
    el('rect', { x: 942, y: 116, width: 206, height: 138, rx: 4, fill: 'url(#lg-water)' }, g);
    el('path', { d: 'M942,240 Q980,230 1020,240 T1100,238 T1148,240 V254 H942 Z', fill: '#d8c08a' }, g);
    [[960, '#2f9e44'], [990, '#3dd68c'], [1110, '#2f9e44'], [1130, '#3dd68c']].forEach(([x, c], i) => el('path', { d: `M${x},248 q-8,-20 2,-40 q8,-18 -2,-38`, stroke: c, 'stroke-width': 4, fill: 'none', 'stroke-linecap': 'round', class: 'weed w' + (i % 2) }, g));
    el('ellipse', { cx: 1050, cy: 244, rx: 18, ry: 8, fill: '#6f7a93' }, g); el('ellipse', { cx: 1068, cy: 246, rx: 10, ry: 6, fill: '#8f9bb6' }, g);
    for (let i = 0; i < 6; i++) el('circle', { cx: 1000 + (i % 3) * 40, cy: 240, r: 2 + (i % 3), fill: 'none', stroke: 'rgba(255,255,255,.6)', class: 'bubble b' + i }, g);
    el('rect', { x: 942, y: 116, width: 206, height: 8, fill: 'rgba(255,255,255,.15)' }, g);
    txt(g, 1045, 300, 'BỂ CÁ KINGALAN', { 'text-anchor': 'middle', 'font-size': 11, 'font-weight': 800, fill: '#ffd76a', 'letter-spacing': 1 });
  }

  const bookLayer = el('g', {});
  function reading(g) {
    el('ellipse', { cx: 250, cy: 664, rx: 120, ry: 30, fill: '#3a1d24', stroke: '#e7b64a', 'stroke-width': 1.5, opacity: 0.9 }, g);
    el('rect', { x: 34, y: 470, width: 130, height: 196, rx: 4, fill: 'url(#lg-wood)', stroke: '#2b1b10', 'stroke-width': 3 }, g);
    [512, 556, 600, 644].forEach((y) => el('rect', { x: 40, y, width: 118, height: 5, fill: '#2b1b10' }, g));
    g.appendChild(bookLayer);
    // đèn cây
    el('circle', { cx: 262, cy: 520, r: 70, fill: 'url(#rg-lamp)' }, g);
    el('rect', { x: 260, y: 510, width: 3, height: 140, fill: '#9c7124' }, g);
    el('path', { d: 'M244,512 h38 l-8,-24 h-22 z', fill: '#f3e2b5', stroke: '#e7b64a' }, g);
    // 2 ghế bành
    [204, 318].forEach((x, i) => {
      const c = i ? '#1f3b37' : '#5a2430';
      el('rect', { x: x - 26, y: 580, width: 52, height: 40, rx: 12, fill: shade(c, 0.85) }, g);
      el('rect', { x: x - 30, y: 616, width: 60, height: 24, rx: 8, fill: c }, L.front);
      el('rect', { x: x - 34, y: 604, width: 12, height: 34, rx: 6, fill: shade(c, 1.2) }, L.front);
      el('rect', { x: x + 22, y: 604, width: 12, height: 34, rx: 6, fill: shade(c, 1.2) }, L.front);
    });
    el('rect', { x: 248, y: 650, width: 28, height: 6, rx: 3, fill: '#4a3020' }, g);
  }
  function drawBooks() {
    bookLayer.replaceChildren();
    const books = S.books || [];
    const cols = ['#b0263a', '#1e2d52', '#e7b64a', '#2f5a3d', '#6b3fa0', '#f7f1e6', '#c2410c', '#0e7490'];
    let i = 0;
    books.slice(0, 40).forEach((b) => {
      const shelf = Math.floor(i / 10), k = i % 10;
      if (shelf > 3) return;
      const y = [478, 522, 566, 610][shelf], h = 30 + (b.id % 3) * 2;
      const r = el('rect', { x: 44 + k * 11, y: y + (34 - h), width: 9.5, height: h, rx: 1.5, fill: cols[b.id % cols.length], stroke: 'rgba(0,0,0,.35)', 'stroke-width': 0.6 }, bookLayer);
      el('title', {}, r).textContent = b.title + (b.author ? ' · ' + b.author : '');
      i++;
    });
    if (!books.length) txt(bookLayer, 99, 494, 'Giá sách trống', { 'text-anchor': 'middle', 'font-size': 10, fill: '#f3e2b5' });
  }

  function tea(g) {
    // bình phong giấy
    el('rect', { x: 472, y: 462, width: 256, height: 78, rx: 4, fill: '#f3e7c8', stroke: '#3b2415', 'stroke-width': 4, opacity: 0.95 }, g);
    for (let i = 1; i < 6; i++) el('line', { x1: 472 + i * 42.6, y1: 462, x2: 472 + i * 42.6, y2: 540, stroke: '#3b2415', 'stroke-width': 1.5 }, g);
    el('line', { x1: 472, y1: 501, x2: 728, y2: 501, stroke: '#3b2415', 'stroke-width': 1.5 }, g);
    el('circle', { cx: 600, cy: 501, r: 20, fill: '#b0263a', opacity: 0.85 }, g);
    // chiếu tatami
    el('rect', { x: 430, y: 548, width: 340, height: 148, rx: 6, fill: '#a8945a', stroke: '#2c3a2a', 'stroke-width': 5 }, g);
    for (let y = 556; y < 692; y += 8) el('line', { x1: 436, y1: y, x2: 764, y2: y, stroke: 'rgba(60,50,20,.25)' }, g);
    el('line', { x1: 600, y1: 548, x2: 600, y2: 696, stroke: '#2c3a2a', 'stroke-width': 3 }, g);
    // bàn trà thấp
    el('rect', { x: 528, y: 600, width: 8, height: 22, fill: '#2a170c' }, g); el('rect', { x: 664, y: 600, width: 8, height: 22, fill: '#2a170c' }, g);
    el('rect', { x: 516, y: 584, width: 168, height: 22, rx: 4, fill: '#3b2415', stroke: 'url(#lg-gold)', 'stroke-width': 2 }, g);
    // ấm + chén
    el('ellipse', { cx: 600, cy: 578, rx: 16, ry: 12, fill: '#7a3b22' }, g);
    el('path', { d: 'M614,574 q12,-4 14,-12', stroke: '#7a3b22', 'stroke-width': 4, fill: 'none' }, g);
    el('path', { d: 'M586,572 q-10,0 -10,8 q0,6 10,6', stroke: '#7a3b22', 'stroke-width': 3, fill: 'none' }, g);
    el('ellipse', { cx: 600, cy: 566, rx: 7, ry: 3, fill: '#5a2a16' }, g); el('circle', { cx: 600, cy: 562, r: 2.5, fill: '#e7b64a' }, g);
    teaSteam = el('path', { d: 'M628,560 q-5,-10 0,-18 q5,-8 0,-16', stroke: 'rgba(255,255,255,.6)', 'stroke-width': 2, fill: 'none', class: 'steam', opacity: 0 }, g);
    [552, 572, 628, 648].forEach((x) => { el('path', { d: `M${x - 6},584 l2,-8 h8 l2,8 z`, fill: '#f7f1e6', stroke: '#c9ccd4', 'stroke-width': 0.6 }, g); el('ellipse', { cx: x, cy: 576, rx: 4, ry: 1.2, fill: '#b58b2a' }, g); });
    // đệm ngồi
    [[500, 606], [700, 606], [556, 672], [644, 672]].forEach(([x, y]) => el('rect', { x: x - 20, y: y - 8, width: 40, height: 16, rx: 6, fill: '#7a1f2a', stroke: '#e7b64a', 'stroke-width': 1.2 }, g));
    // bonsai + đèn lồng
    el('rect', { x: 432, y: 480, width: 30, height: 14, rx: 3, fill: '#2c3a2a' }, g);
    el('path', { d: 'M447,480 q-4,-14 4,-22', stroke: '#5b3a1e', 'stroke-width': 4, fill: 'none' }, g);
    [[440, 458, 12], [456, 452, 10], [448, 446, 9]].forEach(([x, y, r]) => el('ellipse', { cx: x, cy: y, rx: r, ry: r * 0.6, fill: '#2f7a3d' }, g));
    el('circle', { cx: 760, cy: 486, r: 40, fill: 'url(#rg-lamp)' }, g);
    el('line', { x1: 760, y1: 452, x2: 760, y2: 466, stroke: '#2b1b10', 'stroke-width': 2 }, g);
    el('ellipse', { cx: 760, cy: 486, rx: 14, ry: 20, fill: '#e5484d', stroke: '#9c1c22' }, g);
    txt(g, 760, 491, '茶', { 'text-anchor': 'middle', 'font-size': 12, fill: '#ffe7a3', 'font-weight': 700 });
  }
  let teaSteam = null;

  function garden(g) {
    el('circle', { cx: 1150, cy: 470, r: 46, fill: 'url(#rg-lamp)' }, g);
    el('rect', { x: 846, y: 540, width: 308, height: 8, rx: 3, fill: '#6b4429' }, g);
    el('rect', { x: 852, y: 548, width: 6, height: 40, fill: '#3e2616' }, g); el('rect', { x: 1142, y: 548, width: 6, height: 40, fill: '#3e2616' }, g);
    el('rect', { x: 840, y: 632, width: 320, height: 42, rx: 6, fill: 'url(#lg-wood)', stroke: '#e7b64a', 'stroke-width': 1 }, g);
    el('rect', { x: 846, y: 628, width: 308, height: 8, rx: 3, fill: '#3b2a1c' }, g);
    // bình tưới trang trí
    el('path', { d: 'M1120,700 h30 v-22 h-30 z', fill: '#59c3ff', opacity: 0.85 }, g);
    el('path', { d: 'M1120,686 l-16,-12', stroke: '#59c3ff', 'stroke-width': 4 }, g);
  }

  const PLANT_COL = { 'huong-duong': '#ffd23f', hong: '#e5484d', 'kim-tien': '#3dd68c', 'sen-da': '#8fd19e', lan: '#c084fc' };
  function drawPlant(parent, x, y, p, mine) {
    const g = el('g', { class: 'pot' + (mine ? ' mine' : '') + (p && p.dry ? ' dry' : ''), transform: `translate(${x},${y})` }, parent);
    if (mine) el('ellipse', { cx: 0, cy: 0, rx: 20, ry: 5, fill: 'none', stroke: '#ffd76a', 'stroke-width': 2, filter: 'url(#f-glow)' }, g);
    el('path', { d: 'M-13,-22 h26 l-4,22 h-18 z', fill: '#c2642c', stroke: '#8a3f17' }, g);
    el('rect', { x: -15, y: -25, width: 30, height: 6, rx: 2, fill: '#d97a3e' }, g);
    el('ellipse', { cx: 0, cy: -24, rx: 12, ry: 2.5, fill: '#4a2c16' }, g);
    if (!p) return g;
    const st = p.stage, c = PLANT_COL[p.kind] || '#3dd68c', leaf = p.dry ? '#9a8f4a' : '#2f9e44';
    const h = [0, 8, 18, 30, 38, 44][st];
    if (st === 0) { el('ellipse', { cx: 0, cy: -26, rx: 3, ry: 2, fill: '#8a6a3a' }, g); }
    if (st >= 1) el('path', { d: `M0,-24 V${-24 - h}`, stroke: leaf, 'stroke-width': 2.4 }, g);
    const leaves = [0, 2, 4, 6, 6, 6][st];
    for (let i = 0; i < leaves; i++) {
      const ly = -28 - (i >> 1) * (h / 4 + 2), side = i % 2 ? 1 : -1;
      el('ellipse', { cx: side * 6, cy: ly, rx: 6, ry: 3, fill: leaf, transform: `rotate(${side * -25} ${side * 6} ${ly})` }, g);
    }
    if (st === 1) { el('ellipse', { cx: -4, cy: -32, rx: 4, ry: 2.2, fill: leaf }, g); el('ellipse', { cx: 4, cy: -32, rx: 4, ry: 2.2, fill: leaf }, g); }
    if (st === 4) el('ellipse', { cx: 0, cy: -26 - h, rx: 4, ry: 5.5, fill: c, stroke: leaf, 'stroke-width': 1.5 }, g);
    if (st === 5) {
      const fy = -26 - h;
      for (let k = 0; k < 8; k++) el('ellipse', { cx: 0, cy: fy - 7, rx: 3.6, ry: 7, fill: c, transform: `rotate(${k * 45} 0 ${fy})` }, g);
      el('circle', { cx: 0, cy: fy, r: 4.5, fill: p.kind === 'huong-duong' ? '#5b3a1e' : '#ffd76a' }, g);
    }
    const t = el('title', {}, g); t.textContent = `${p.name} (${p.kindName}) · ${p.stageName} · của ${p.owner}`;
    if (mine) txt(g, 0, 14, 'Chậu của bạn', { 'text-anchor': 'middle', 'font-size': 9, 'font-weight': 700, fill: '#ffd76a' });
    else txt(g, 0, 14, String(p.owner).split(' ').slice(-1)[0], { 'text-anchor': 'middle', 'font-size': 8.5, fill: '#f3e2b5' });
    return g;
  }
  let myPot = null;
  function drawGarden() {
    L.garden.replaceChildren();
    myPot = null;
    const plants = S.plants || [];
    const spots = [[880, 536], [940, 536], [1000, 536], [1060, 536], [1120, 536], [880, 626], [940, 626], [1000, 626], [1060, 626], [1120, 626], [910, 626], [1090, 626]];
    for (let i = 0; i < 10; i++) {
      const p = plants[i];
      const g = drawPlant(L.garden, spots[i][0], spots[i][1], p || null, p && p.user === S.me);
      if (p && p.user === S.me) myPot = { g, x: spots[i][0], y: spots[i][1] };
    }
    if (!plants.some((p) => p.user === S.me)) txt(L.garden, 1000, 600, 'Bấm vào vườn để gieo hạt chậu của bạn', { 'text-anchor': 'middle', 'font-size': 11, fill: '#ffd76a', opacity: 0.9 });
  }

  // =====================================================================
  // CÁ
  // =====================================================================
  const FISH_COL = { do: ['#ff5a3d', '#fff'], vang: ['#ffc53d', '#ff8a00'], xanh: ['#2dd4bf', '#0e7490'], trang: ['#f7f8fb', '#ff5a3d'], tim: ['#a855f7', '#f0abfc'] };
  let fishes = [];
  function drawFish() {
    L.fish.replaceChildren();
    fishes = (S.fish || []).map((f, i) => {
      const [c1, c2] = FISH_COL[f.color] || FISH_COL.do;
      const g = el('g', { class: 'fish' }, L.fish);
      const inner = el('g', {}, g);
      const sc = 0.8 + Math.min(f.feeds, 30) * 0.02;
      el('path', { d: 'M-14,0 L-24,-8 L-22,0 L-24,8 Z', fill: c2 }, inner);
      el('ellipse', { cx: 0, cy: 0, rx: 15, ry: 8, fill: c1 }, inner);
      el('path', { d: 'M-2,-7 q4,-6 8,0', fill: c2 }, inner);
      el('circle', { cx: 8, cy: -2, r: 1.8, fill: '#111' }, inner);
      if (f.color === 'trang' || f.color === 'do') el('ellipse', { cx: 2, cy: 1, rx: 5, ry: 3, fill: c2, opacity: 0.85 }, inner);
      el('title', {}, g).textContent = `${f.name} · ${f.kindName} của ${f.owner}`;
      return { g, inner, sc, x: 960 + ((i * 53) % 170), y: 135 + ((i * 37) % 90), dir: i % 2 ? -1 : 1, sp: 18 + (i % 4) * 6, ph: i * 1.3 };
    });
  }
  function fishTick(dt, t) {
    const hungry = !S.lastFeed || S.lastFeed.ago + (Date.now() - fetchedAt) / 1000 > 86400;
    fishes.forEach((f) => {
      f.x += f.dir * f.sp * (hungry ? 0.5 : 1) * dt;
      if (f.x > 1132) f.dir = -1; if (f.x < 958) f.dir = 1;
      const y = f.y + Math.sin(t / 900 + f.ph) * 6;
      f.g.setAttribute('transform', `translate(${f.x.toFixed(1)},${y.toFixed(1)}) scale(${f.dir * f.sc},${f.sc})`);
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
    const sc = el('g', { transform: 'scale(1.55)' }, flip);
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
    const a = { p, g, flip, bubble, x: ENTRY[0], y: ENTRY[1], path: [], pose: '', zone: null, slot: -1, me, act: null };
    agents.set(p.username, a);
    return a;
  }
  function setPose(a, pose) { if (a.pose !== pose) { a.pose = pose; a.g.dataset.pose = pose; } }
  function place(a) { a.g.setAttribute('transform', `translate(${a.x.toFixed(1)},${a.y.toFixed(1)})`); }
  function walkTo(a, x, y, direct) {
    const pts = [];
    if (!direct && Math.abs(a.y - AISLE) > 4 && (Math.abs(a.x - x) > 4 || (a.y < AISLE) !== (y < AISLE))) pts.push([a.x, AISLE]);
    if (!direct && Math.abs(a.x - x) > 1) pts.push([x, AISLE]);
    pts.push([x, y]);
    a.path = reduce ? [] : pts;
    if (reduce) { a.x = x; a.y = y; place(a); setTimeout(() => arrived(a), 0); }
    setPose(a, 'stand');
    if (a.hint) { a.hint = false; a.bubble.replaceChildren(); }
    a.g.classList.toggle('walking', !reduce);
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
        const extra = i >= z.slots.length ? (Math.floor(i / z.slots.length)) * 18 : 0;
        let a = agents.get(pr.user);
        const fresh = !a;
        if (fresh) a = makeAgent(p);
        const tx = s[0] + extra, ty = s[1];
        a.sitAt = s[2] === 'sit' && !extra;
        if (a && a.free) { present.add(pr.user); return; }
        if (fresh && (!a.me || !CFG._moved)) { a.x = tx; a.y = ty; a.path = []; place(a); setPose(a, a.sitAt ? 'sit' : 'stand'); }
        else if (Math.abs(a.x - tx) > 1 || Math.abs(a.y - ty) > 1 || a.zone !== zk) { if (!a.path.length || a.tx !== tx || a.ty !== ty) walkTo(a, tx, ty, a.zone === zk); }
        a.tx = tx; a.ty = ty; a.slot = i;
        if (a.me && pendingApp === zk && !a.path.length && Math.abs(a.x - tx) < 2 && Math.abs(a.y - ty) < 2) setTimeout(() => arrived(a), 0);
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
      if (!a) { a = makeAgent(pmap.get(S.me)); place(a); setPose(a, 'stand'); bubbleText(a, '👇 Bấm một khu để đi tới', 0); a.hint = true; }
      present.add(S.me);
    }
    agents.forEach((a, u) => { if (!present.has(u)) { a.g.remove(); agents.delete(u); } });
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
      const dx = x - a.x, dy = y - a.y, d = Math.hypot(dx, dy), step = 230 * dt;
      if (Math.abs(dx) > 0.5) a.flip.setAttribute('transform', dx < 0 ? 'scale(-1,1)' : '');
      if (d <= step) { a.x = x; a.y = y; a.path.shift(); } else { a.x += dx / d * step; a.y += dy / d * step; }
      if (!a.path.length) { a.g.classList.remove('walking'); setPose(a, a.sitAt ? 'sit' : 'stand'); a.flip.setAttribute('transform', ''); arrived(a); }
      place(a); moved = true;
    });
    if (moved) [...agents.values()].sort((p, q) => p.y - q.y).forEach((a) => L.people.appendChild(a.g));
    keyTick(dt);
    if (!reduce) fishTick(dt, t);
    requestAnimationFrame(frame);
  }

  // vùng bấm từng khu + nhãn
  Object.entries(Z).forEach(([k, z]) => {
    const r = el('rect', { x: z.x, y: z.y, width: z.w, height: z.h, rx: 14, class: 'zone-hit', 'data-z': k, tabindex: 0, role: 'button', 'aria-label': CFG.zones[k] }, L.hit);
    r.addEventListener('click', () => openZone(k, true));
    r.addEventListener('keydown', (e) => { if (e.key === 'Enter' || e.key === ' ') { e.preventDefault(); openZone(k, true); } });
    const lab = el('g', { class: 'zone-label', 'data-zl': k }, L.fx);
    const w = CFG.zones[k].length * 7.6 + 46;
    el('rect', { x: z.lx - w / 2, y: z.ly - 13, width: w, height: 26, rx: 13, fill: 'rgba(10,8,4,.9)', stroke: '#e7b64a', 'stroke-width': 1.2 }, lab);
    txt(lab, z.lx - 6, z.ly + 4.5, CFG.zones[k], { 'text-anchor': 'middle', 'font-size': 12.5, 'font-weight': 800, fill: '#ffe7a3' });
    const cnt = el('g', { class: 'zl-count' }, lab);
    el('circle', { cx: z.lx + w / 2 - 14, cy: z.ly, r: 8.5, fill: '#e7b64a' }, cnt);
    txt(cnt, z.lx + w / 2 - 14, z.ly + 3.5, '0', { 'text-anchor': 'middle', 'font-size': 10, 'font-weight': 800, fill: '#14110a' });
  });

  // =====================================================================
  // BẢNG ĐIỀU KHIỂN TỪNG KHU
  // =====================================================================
  const $ = (s, r = document) => r.querySelector(s);
  const $$ = (s, r = document) => [...r.querySelectorAll(s)];
  let openK = '', pendingApp = '', pendingTimer = 0;
  const appDlg = document.getElementById('zone-app');
  const ZINFO = {
    'ca-phe': ['☕', 'Chọn đồ uống, nhân vật ngồi quầy thưởng thức'], 'an-vat': ['🍪', 'Lấy một món, ăn cùng đồng nghiệp'],
    game: ['🎮', '7 trò chơi, thắng được cộng KA COIN'], 'be-ca': ['🐠', 'Bể cá chung: thả cá, cho cả đàn ăn mỗi ngày'],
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
    if (a.me && pendingApp && a.zone === pendingApp) showApp(pendingApp);
  }
  function openZone(k, go) {
    openK = k;
    $$('[data-zone]').forEach((b) => b.classList.toggle('on', b.dataset.zone === k));
    $$('.zone-hit').forEach((r) => r.classList.toggle('on', r.dataset.z === k));
    const stage = $('.lounge-stage');
    if (stage && stage.scrollWidth > stage.clientWidth) stage.scrollTo({ left: Math.max(0, (Z[k].x + Z[k].w / 2) / 1200 * stage.scrollWidth - stage.clientWidth / 2), behavior: reduce ? 'auto' : 'smooth' });
    if (!go) return;
    const me = agents.get(S.me);
    if (me) me.free = false;
    const mine = (S.presence || []).find((p) => p.user === S.me);
    if (!CFG.db) { showApp(k); return; }
    if (mine && mine.zone === k && me && !me.path.length && Math.abs(me.x - me.tx) < 2 && Math.abs(me.y - me.ty) < 2) { showApp(k); return; }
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
    if (fishes.length !== (S.fish || []).length || fishes.some((f, i) => S.fish[i] && f.sc !== 0.8 + Math.min(S.fish[i].feeds, 30) * 0.02)) drawFish();
  }

  // hiệu ứng
  function pellets() {
    if (reduce) return;
    for (let i = 0; i < 12; i++) {
      const c = el('circle', { cx: 960 + Math.random() * 170, cy: 120, r: 2, fill: '#e7b64a', class: 'pellet', style: `animation-delay:${(i * 0.08).toFixed(2)}s` }, L.fx);
      setTimeout(() => c.remove(), 2600);
    }
  }
  function drops() {
    if (reduce || !myPot) return;
    for (let i = 0; i < 8; i++) {
      const c = el('ellipse', { cx: myPot.x - 10 + Math.random() * 20, cy: myPot.y - 70, rx: 1.6, ry: 2.6, fill: '#59c3ff', class: 'drop', style: `animation-delay:${(i * 0.1).toFixed(2)}s` }, L.fx);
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

  // đi bằng phím mũi tên / WASD: dừng trong khu nào thì vào khu đó
  const keys = new Set();
  const KEYMAP = { ArrowUp: [0, -1], ArrowDown: [0, 1], ArrowLeft: [-1, 0], ArrowRight: [1, 0], w: [0, -1], s: [0, 1], a: [-1, 0], d: [1, 0] };
  const typing = (e) => /input|select|textarea/i.test((e.target && e.target.tagName) || '') || (e.target && e.target.isContentEditable);
  const anyDialog = () => !!document.querySelector('dialog[open]');
  document.addEventListener('keydown', (e) => {
    const k = KEYMAP[e.key] ? e.key : KEYMAP[e.key && e.key.toLowerCase()] ? e.key.toLowerCase() : null;
    if (!k || typing(e) || anyDialog() || !agents.get(S.me)) return;
    const r = svg.getBoundingClientRect();
    if (r.bottom < 0 || r.top > window.innerHeight) return;
    e.preventDefault();
    keys.add(k);
  });
  document.addEventListener('keyup', (e) => {
    const k = KEYMAP[e.key] ? e.key : e.key && e.key.toLowerCase();
    if (!keys.delete(k) || keys.size) return;
    const a = agents.get(S.me); if (!a || !a.free) return;
    const zk = Object.keys(Z).find((z) => a.x >= Z[z].x && a.x <= Z[z].x + Z[z].w && a.y >= Z[z].y + 40 && a.y <= Z[z].y + Z[z].h);
    if (zk) openZone(zk, true);
  });
  window.addEventListener('blur', () => keys.clear());
  function keyTick(dt) {
    if (!keys.size) return;
    const a = agents.get(S.me); if (!a) return;
    let dx = 0, dy = 0;
    keys.forEach((k) => { dx += KEYMAP[k][0]; dy += KEYMAP[k][1]; });
    if (!dx && !dy) return;
    const n = Math.hypot(dx, dy), sp = 240 * dt;
    a.free = true; a.path = [];
    a.x = Math.max(20, Math.min(1180, a.x + dx / n * sp));
    a.y = Math.max(330, Math.min(710, a.y + dy / n * sp));
    if (a.y < AISLE && a.y > 300) a.y = Math.max(a.y, 340); // không đi xuyên quầy/tường
    if (a.hint) { a.hint = false; a.bubble.replaceChildren(); }
    setPose(a, 'stand'); a.g.classList.add('walking');
    if (dx) a.flip.setAttribute('transform', dx < 0 ? 'scale(-1,1)' : '');
    place(a);
    clearTimeout(a.wt); a.wt = setTimeout(() => a.g.classList.remove('walking'), 150);
    [...agents.values()].sort((p, q) => p.y - q.y).forEach((x) => L.people.appendChild(x.g));
  }

  // khởi động
  room();
  svg.addEventListener('click', (e) => { if (e.target === svg) return; });
  apply(S);
  drawFish();
  requestAnimationFrame(frame);
  openZone(CFG.zone || ((S.presence || []).find((p) => p.user === S.me) || {}).zone || 'tra-dao', !!CFG.zone);
  if (!CFG.db) return;
  setInterval(async () => {
    if (document.hidden) return;
    const res = await api({ action: 'state' });
    if (res && res.ok) apply(res.state);
  }, 15000);
})();
