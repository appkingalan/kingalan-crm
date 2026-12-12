/*
 * KINGALAN AI OS – Trung tâm điều hành, bản "đúng ảnh thiết kế".
 * Nền là chính ảnh thiết kế của CEO (đã bỏ menu/dock vẽ sẵn, nâng độ phân giải x2 → 2830×1742),
 * phủ lên trên: nhân vật chibi của TẤT CẢ nhân sự thật (DATA.staff), vùng bấm cho từng phòng ban,
 * đường đi giữa các phòng (đồ thị điểm nối), lễ chào cờ + điểm danh 30 giây.
 * Toạ độ: điểm ảnh của ảnh nền ở cỡ 1415 × 871.
 */
(() => {
  'use strict';
  const dataEl = document.getElementById('office-data');
  const svg = document.getElementById('office-scene');
  const worldEl = document.getElementById('art-world');
  if (!dataEl || !svg || !worldEl) return;

  const DATA = JSON.parse(dataEl.textContent);
  const stage = document.getElementById('office-stage');
  const hotEl = document.getElementById('art-hot');
  const liveEl = document.getElementById('art-live');
  const NS = 'http://www.w3.org/2000/svg';
  const IW = 1415, IH = 871;
  const reduceMotion = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
  const esc = (s) => String(s ?? '').replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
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

  // =====================================================================
  // PHÒNG BAN TRÊN ẢNH: nhãn (vùng bấm), cửa, chỗ ngồi
  // =====================================================================
  const roomInfo = Object.fromEntries((DATA.rooms || []).map((r) => [r.id, r]));
  // label: [x, y, w, h] khung nhãn vẽ trên ảnh; area: vùng bàn ghế (bấm được); door: điểm nối đường đi; seats: chỗ ngồi
  const ROOMS = {
    ceo:       { label: [745, 180, 130, 32], area: [770, 212, 90, 40], door: [800, 262], link: 'R1', seats: [[800, 236]] },
    cfo:       { label: [822, 260, 156, 43], area: [818, 305, 70, 40], door: [850, 345], link: 'R1', seats: [[838, 330], [866, 334]] },
    chienluoc: { label: [240, 257, 160, 46], area: [232, 355, 60, 42], door: [300, 372], link: 'L1', seats: [[252, 382], [276, 388]] },
    nhansu:    { label: [70, 352, 165, 44], area: [92, 398, 100, 45], door: [210, 446], link: 'L2', seats: [[118, 428], [146, 434], [174, 426]] },
    marketing: { label: [205, 405, 160, 47], area: [198, 456, 75, 45], door: [290, 478], link: 'L2', seats: [[216, 482], [242, 490], [262, 474]] },
    kol:       { label: [270, 490, 145, 45], area: [288, 538, 95, 45], door: [330, 528], link: 'L3', seats: [[302, 566], [330, 574], [358, 562]] },
    tmdt:      { label: [837, 355, 185, 45], area: [872, 402, 66, 40], door: [880, 452], link: 'R2', seats: [[880, 446], [906, 450], [930, 444]] },
    media:     { label: [1075, 360, 165, 42], area: [1012, 384, 140, 46], door: [1060, 444], link: 'M1', seats: [[1030, 428], [1062, 432], [1096, 434], [1128, 428]] },
    rd:        { label: [940, 415, 155, 45], area: [978, 466, 70, 40], door: [968, 515], link: 'M1', seats: [[990, 492], [1022, 500]] },
    live:      { label: [1170, 422, 172, 43], area: [1125, 452, 200, 76], door: [1150, 522], link: 'M2', seats: [[1216, 500], [1252, 506]] },
    data:      { label: [780, 485, 165, 50], area: [886, 532, 52, 30], door: [872, 566], link: 'R3', seats: [[898, 550], [924, 554]] },
    design:    { label: [762, 545, 143, 47], area: [782, 590, 82, 42], door: [826, 588], link: 'R4', seats: [[798, 612], [826, 618], [850, 606]] },
    design3d:  { label: [1045, 525, 162, 50], area: [1086, 568, 66, 34], door: [1080, 562], link: 'M2', seats: [], as: 'design', name: 'Phòng Design', sub: '& Sáng tạo 3D/Đồ hoạ' },
    khovan:    { label: [912, 585, 185, 43], area: [850, 620, 270, 84], door: [905, 642], link: 'R4', seats: [[1004, 662], [1068, 690]] },
    thugian:   { label: [1285, 60, 90, 75], area: [1285, 60, 90, 75], door: [1080, 525], link: 'M2', seats: [], hidden: true },
    hq:        { label: [480, 70, 200, 130], area: [480, 70, 200, 130], door: [580, 395], link: 'A', seats: [], as: 'ceo', hidden: true },
  };
  // Phòng có trong hệ thống nhưng ảnh thiết kế không vẽ riêng: ngồi chung phòng gần nhất
  const SCENE_ROOM = { cskh: 'tmdt', chung: 'tmdt', sanco: 'tmdt' };
  const sceneRoomOf = (s) => (ROOMS[s.room] && !ROOMS[s.room].hidden && !ROOMS[s.room].as ? s.room : SCENE_ROOM[s.room] || 'tmdt');
  const infoOf = (id) => {
    const r = ROOMS[id];
    const base = roomInfo[r && r.as ? r.as : id] || { name: id };
    return r && r.name ? { ...base, name: r.name, sub: r.sub } : base;
  };

  // Đồ thị lối đi (nút + cạnh), đi theo đường ngắn nhất
  const NODES = {
    A: [580, 392], L1: [420, 350], L2: [372, 448], L3: [392, 522], L4: [418, 622], F: [580, 640],
    R4: [770, 632], R3: [762, 522], R2: [790, 452], R1: [762, 352], C0: [580, 478], C1: [580, 560],
    M1: [980, 458], M2: [1080, 525],
  };
  const EDGES = [['A', 'L1'], ['L1', 'L2'], ['L2', 'L3'], ['L3', 'L4'], ['L4', 'F'], ['F', 'R4'], ['R4', 'R3'], ['R3', 'R2'], ['R2', 'R1'], ['R1', 'A'],
    ['F', 'C1'], ['C1', 'C0'], ['C0', 'L2'], ['C0', 'R2'], ['R2', 'M1'], ['M1', 'M2'], ['R3', 'M2']];
  const PLAZA = { podium: [612, 447], spot: () => [520 + Math.random() * 120, 625 + Math.random() * 20] };
  Object.entries(ROOMS).forEach(([id, r]) => {
    const door = 'D_' + id;
    NODES[door] = r.door;
    EDGES.push([door, r.link]);
  });
  const ADJ = {};
  EDGES.forEach(([a, b]) => { (ADJ[a] = ADJ[a] || []).push(b); (ADJ[b] = ADJ[b] || []).push(a); });
  const dist = (p, q) => Math.hypot(p[0] - q[0], p[1] - q[1]);
  function nearestNode(p) {
    let best = null, bd = Infinity;
    for (const k in NODES) { const d = dist(p, NODES[k]); if (d < bd) { bd = d; best = k; } }
    return best;
  }
  function route(from, to) { // Dijkstra trên đồ thị nhỏ
    const D = {}, prev = {}, Q = new Set(Object.keys(NODES));
    for (const k of Q) D[k] = Infinity;
    D[from] = 0;
    while (Q.size) {
      let u = null; for (const k of Q) if (u === null || D[k] < D[u]) u = k;
      Q.delete(u);
      if (u === to) break;
      for (const v of ADJ[u] || []) { const alt = D[u] + dist(NODES[u], NODES[v]); if (alt < D[v]) { D[v] = alt; prev[v] = u; } }
    }
    const path = [];
    for (let k = to; k; k = prev[k]) { path.unshift(NODES[k]); if (k === from) break; }
    return path;
  }
  /** Đường đi từ điểm p tới điểm q: ra nút gần p, theo lối đi, rồi vào q. */
  function pathBetween(p, q, fromNode, toNode) {
    const a = fromNode || nearestNode(p), b = toNode || nearestNode(q);
    if (a === b || dist(p, q) < 40) return [q];
    return [...route(a, b), q];
  }

  // =====================================================================
  // NHÂN VẬT CHIBI
  // =====================================================================
  const C = { skin: '#f9dcc4', shirt: '#f7f8fb', pants: '#1b1e27' };
  const HAIRS = ['#231b17', '#2f221b', '#3a2a20', '#1b1716', '#4a3326'];
  const SHIRTS = ['#f7f8fb', '#f7f8fb', '#eef3ff', '#fff6ea'];
  const hashOf = (s) => { let h = 0; for (const ch of String(s)) h = (h * 31 + ch.charCodeAt(0)) >>> 0; return h; };
  const isLead = (s) => /trưởng|giám đốc|ceo|cfo|quản lý|leader|director/i.test(s.position || '') || s.code === 'KA000';
  function lookOf(s) {
    const h = hashOf(s.code || s.name);
    const female = s.gender ? /nữ|female|^f$/i.test(s.gender) : /thị|thuý|thủy|thùy|linh|nhi|duyên|my|yến|vy|thảo|hương|lan|trang|ngọc/i.test(String(s.name).split(' ').slice(1).join(' '));
    const ceo = s.code === 'KA000' || s.room === 'ceo';
    const lead = isLead(s);
    return {
      female, hair: HAIRS[h % HAIRS.length], shirt: SHIRTS[h % SHIRTS.length], pants: female && h % 2 ? '#1f2a44' : C.pants,
      suit: ceo ? '#14161d' : lead ? ['#1e2d52', '#2b2f3a', '#1f3b37'][h % 3] : null, tie: ceo ? '#e7b64a' : '#b0263a',
    };
  }
  function drawPose(parent, pose, look) {
    const g = el('g', { class: 'pose pose-' + pose }, parent);
    const back = pose === 'back', top = -14;
    el('ellipse', { cx: 0, cy: 0, rx: 9, ry: 3.4, fill: 'rgba(0,0,0,.35)' }, g);
    const legL = el('g', { class: 'leg leg-l' }, g), legR = el('g', { class: 'leg leg-r' }, g);
    el('rect', { x: -5.2, y: -15, width: 4.4, height: 14, rx: 2, fill: look.pants }, legL);
    el('rect', { x: 0.8, y: -15, width: 4.4, height: 14, rx: 2, fill: look.pants }, legR);
    el('ellipse', { cx: -3, cy: -1, rx: 3.2, ry: 1.7, fill: '#0c0c0e' }, legL);
    el('ellipse', { cx: 3, cy: -1, rx: 3.2, ry: 1.7, fill: '#0c0c0e' }, legR);
    const body = el('g', { class: 'npc-body' }, g);
    const arm = look.suit ? shade(look.suit, 0.85) : shade(look.shirt, 0.88);
    el('rect', { x: -10.6, y: top - 17, width: 4.8, height: 14, rx: 2.4, fill: arm }, body);
    el('rect', { x: 5.8, y: top - 17, width: 4.8, height: 14, rx: 2.4, fill: arm }, body);
    el('circle', { cx: -8.2, cy: top - 3.5, r: 2.2, fill: C.skin }, body);
    el('circle', { cx: 8.2, cy: top - 3.5, r: 2.2, fill: C.skin }, body);
    el('rect', { x: -8.2, y: top - 19, width: 16.4, height: 18.5, rx: 6, fill: look.suit || look.shirt }, body);
    if (!back) {
      if (look.suit) {
        el('polygon', { points: `-3.4,${top - 19} 3.4,${top - 19} 0,${top - 11}`, fill: C.shirt }, body);
        el('polygon', { points: `-1,${top - 17.5} 1,${top - 17.5} 1.4,${top - 11.5} 0,${top - 10} -1.4,${top - 11.5}`, fill: look.tie }, body);
      } else {
        el('path', { d: `M-3.6,${top - 19} L0,${top - 15} L3.6,${top - 19}`, stroke: '#c9ccd4', 'stroke-width': 1, fill: 'none' }, body);
        el('rect', { x: 2.2, y: top - 14, width: 3.6, height: 4.4, rx: 0.8, fill: '#e7b64a' }, body);
      }
    }
    const hy = top - 30;
    if (look.female) el('path', { d: `M-11.5,${hy - 2} Q-13,${hy + 14} -8,${hy + 15} L8,${hy + 15} Q13,${hy + 14} 11.5,${hy - 2} Z`, fill: look.hair }, body);
    el('circle', { cx: 0, cy: hy, r: 11, fill: C.skin }, body);
    if (back) {
      el('circle', { cx: 0, cy: hy - 0.6, r: 11.3, fill: look.hair }, body);
    } else {
      el('path', { d: `M-11.4,${hy + 1} C-12.4,${hy - 13} 12.4,${hy - 15} 11.4,${hy + 1} C8.6,${hy - 5} 2.4,${hy - 7.4} -3,${hy - 6.2} C-6.4,${hy - 5.2} -9.4,${hy - 3} -11.4,${hy + 1}Z`, fill: look.hair }, body);
      el('ellipse', { cx: -3.8, cy: hy + 1.6, rx: 1.4, ry: 1.7, fill: '#24242c' }, body);
      el('ellipse', { cx: 3.8, cy: hy + 1.6, rx: 1.4, ry: 1.7, fill: '#24242c' }, body);
      el('ellipse', { cx: -6.4, cy: hy + 4.8, rx: 1.9, ry: 1, fill: '#f3a3a3', opacity: 0.6 }, body);
      el('ellipse', { cx: 6.4, cy: hy + 4.8, rx: 1.9, ry: 1, fill: '#f3a3a3', opacity: 0.6 }, body);
      el('path', { d: `M-1.8,${hy + 5.4} Q0,${hy + 6.9} 1.8,${hy + 5.4}`, stroke: '#9a5a4a', 'stroke-width': 0.9, fill: 'none', 'stroke-linecap': 'round' }, body);
    }
    return g;
  }

  const STAFF = Array.isArray(DATA.staff) ? DATA.staff.filter((s) => s && s.name) : [];
  const ME_USER = (DATA.user || {}).username || '';
  let checkins = DATA.checkins && typeof DATA.checkins === 'object' && !Array.isArray(DATA.checkins) ? DATA.checkins : {};
  const peopleLayer = el('g', { class: 'people' }, svg);
  const agents = [];
  const persp = (y) => 0.5 + (y - 200) / 500 * 0.24; // người ở xa (phía trên) nhỏ hơn

  function makeAgent(s, opt = {}) {
    const g = el('g', { class: 'npc clickable' + (opt.me ? ' me' : '') }, peopleLayer);
    if (opt.me) el('ellipse', { cx: 0, cy: 0, rx: 16, ry: 6, fill: 'none', stroke: '#59c3ff', 'stroke-width': 2.4, class: 'me-ring' }, g);
    const flip = el('g', {}, g);
    const look = lookOf(s);
    drawPose(flip, 'stand', look); drawPose(flip, 'back', look);
    if (s.online) el('circle', { cx: 10, cy: -56, r: 3.4, fill: '#35d07f', stroke: '#fff', 'stroke-width': 1.2 }, g);
    const name = el('g', { class: 'npc-name' }, g);
    const short = opt.me ? 'Bạn' : String(s.name).trim().split(/\s+/).slice(-2).join(' ');
    const tw = Math.max(30, short.length * 5.8 + 12);
    el('rect', { x: -tw / 2, y: -82, width: tw, height: 14, rx: 7, fill: opt.me ? '#0b1326' : 'rgba(8,10,16,.88)', stroke: opt.me ? '#59c3ff' : '#e7b64a', 'stroke-width': 0.9 }, name);
    const t = el('text', { x: 0, y: -72, 'text-anchor': 'middle', 'font-size': 9, 'font-weight': 700, fill: opt.me ? '#9fdcff' : '#ffe7a3', 'font-family': 'Be Vietnam Pro, sans-serif' }, name);
    t.textContent = short;
    el('title', {}, g).textContent = s.name + (s.position ? ' · ' + s.position : '');
    const a = { s, g, flip, x: 0, y: 0, path: [], speed: 46, state: 'idle', wait: Infinity, pose: '', me: !!opt.me, visitor: !!opt.visitor };
    g._agent = a;
    agents.push(a);
    return a;
  }
  function setPose(a, p) { if (a.pose !== p) { a.pose = p; a.g.dataset.pose = p; } }
  function place(a) {
    const sc = persp(a.y);
    a.g.setAttribute('transform', `translate(${a.x.toFixed(1)},${a.y.toFixed(1)}) scale(${sc.toFixed(3)})`);
  }
  function sortDepth() {
    const list = agents.slice().sort((p, q) => p.y - q.y);
    list.forEach((a) => peopleLayer.appendChild(a.g));
  }

  // xếp chỗ: trưởng phòng trước; hết ghế thì đứng quanh cửa phòng
  const byRoom = {};
  STAFF.forEach((s) => { const id = sceneRoomOf(s); (byRoom[id] = byRoom[id] || []).push(s); });
  Object.values(byRoom).forEach((list) => list.sort((a, b) => (isLead(b) - isLead(a)) || String(a.code || a.name).localeCompare(String(b.code || b.name))));
  Object.entries(byRoom).forEach(([id, list]) => {
    const r = ROOMS[id];
    list.forEach((s, k) => {
      const a = makeAgent(s, { me: !!ME_USER && s.username === ME_USER });
      a.home = id;
      const seat = r.seats[k] || [r.door[0] + ((k % 3) - 1) * 16, r.door[1] - 8 - Math.floor(k / 3) * 10];
      a.seat = { x: seat[0], y: seat[1], room: id };
      a.x = seat[0]; a.y = seat[1];
      setPose(a, 'stand');
      place(a);
    });
  });
  let ME = agents.find((a) => a.me) || null;
  if (!ME) {
    ME = makeAgent({ name: DATA.user.name || 'Bạn', position: 'Tài khoản đang đăng nhập', username: ME_USER, online: true, room: 'sanco' }, { me: true, visitor: true });
    ME.x = 580; ME.y = 395; ME.seat = null; setPose(ME, 'stand'); place(ME);
  }
  ME.speed = 70;
  sortDepth();

  // =====================================================================
  // VÙNG BẤM + NHÃN SỐNG
  // =====================================================================
  const hotByRoom = {};
  Object.entries(ROOMS).forEach(([id, r]) => {
    const info = infoOf(id);
    const mk = (box, cls) => {
      const b = document.createElement('button');
      b.type = 'button';
      b.className = 'art-spot ' + cls;
      b.style.cssText = `left:${box[0] / IW * 100}%;top:${box[1] / IH * 100}%;width:${box[2] / IW * 100}%;height:${box[3] / IH * 100}%`;
      b.setAttribute('aria-label', info.name + (info.sub ? ' ' + info.sub : ''));
      b.title = info.name + (info.sub ? ' ' + info.sub : '');
      b.addEventListener('click', (e) => { e.stopPropagation(); if (!drag || !drag.moved) openRoom(id); });
      hotEl.appendChild(b);
      (hotByRoom[id] = hotByRoom[id] || []).push(b);
      return b;
    };
    mk(r.label, r.hidden ? 'area' : 'label');
    if (!r.hidden) mk(r.area, 'area');
  });
  // Sân chào cờ: bấm vào nhãn CHÀO CỜ
  const SANCO_BOX = [418, 215, 340, 88];
  (() => {
    const b = document.createElement('button');
    b.type = 'button'; b.className = 'art-spot label sanco';
    b.style.cssText = `left:${SANCO_BOX[0] / IW * 100}%;top:${SANCO_BOX[1] / IH * 100}%;width:${SANCO_BOX[2] / IW * 100}%;height:${SANCO_BOX[3] / IH * 100}%`;
    b.title = 'Sân chào cờ'; b.setAttribute('aria-label', 'Sân chào cờ');
    b.addEventListener('click', (e) => { e.stopPropagation(); if (!drag || !drag.moved) openRoom('sanco'); });
    hotEl.appendChild(b);
    hotByRoom.sanco = [b];
  })();
  // Lịch chào cờ thật: nếu Lịch làm việc có lịch "chào cờ", phủ dòng giờ trên nhãn bằng giờ thật
  const cer = DATA.ceremony;
  if (cer) {
    const d = document.createElement('div');
    d.className = 'art-cer-time';
    d.style.cssText = `left:${490 / IW * 100}%;top:${253 / IH * 100}%;width:${200 / IW * 100}%;height:${22 / IH * 100}%`;
    d.innerHTML = `<span>${esc(cer.time)} &nbsp;|&nbsp; ${esc(cer.when)}</span>`;
    liveEl.appendChild(d);
  }

  // =====================================================================
  // CAMERA (phủ kín khung, kéo để xem, +/- phóng to tới 2.2 lần)
  // =====================================================================
  const cam = { s: 1, tx: 0, ty: 0 };
  let fitS = 1, mobile = false, camAnim = null;
  function bounds(s) {
    const r = stage.getBoundingClientRect();
    return { minX: Math.min(0, r.width - IW * s), minY: Math.min(0, r.height - IH * s), r };
  }
  function clamp() {
    const b = bounds(cam.s);
    const r = b.r;
    if (IW * cam.s <= r.width) cam.tx = (r.width - IW * cam.s) / 2; else cam.tx = Math.max(b.minX, Math.min(0, cam.tx));
    if (IH * cam.s <= r.height) cam.ty = (r.height - IH * cam.s) / 2; else cam.ty = Math.max(b.minY, Math.min(0, cam.ty));
  }
  function fit() {
    const r = stage.getBoundingClientRect();
    mobile = r.width < 760;
    fitS = Math.max(r.width / IW, r.height / IH);
    cam.s = fitS;
    cam.tx = r.width / 2 - 708 * cam.s; // giữa ảnh (trục toà KINGALAN)
    cam.ty = 0;
    if (mobile) cam.tx = r.width / 2 - 600 * cam.s;
    camAnim = null;
    clamp(); apply();
  }
  function apply() {
    worldEl.style.transform = `translate(${cam.tx.toFixed(2)}px,${cam.ty.toFixed(2)}px) scale(${cam.s.toFixed(5)})`;
    stage.classList.toggle('zoomed', cam.s > fitS * 1.35);
    positionPop();
  }
  function zoomAt(f, px, py) {
    camAnim = null;
    const ns = Math.max(fitS, Math.min(fitS * 2.4, cam.s * f)), k = ns / cam.s;
    cam.tx = px - (px - cam.tx) * k; cam.ty = py - (py - cam.ty) * k; cam.s = ns;
    clamp(); apply();
  }
  function flyTo(x, y, zoom, ms = 900, offX = 0) {
    const r = stage.getBoundingClientRect();
    const s = Math.max(fitS, Math.min(fitS * 2.4, fitS * zoom));
    const save = { ...cam };
    cam.s = s; cam.tx = r.width * (0.5 + offX) - x * s; cam.ty = r.height * (mobile ? 0.32 : 0.5) - y * s; clamp();
    const to = { ...cam };
    Object.assign(cam, save);
    camAnim = { from: save, to, t0: performance.now(), ms };
  }
  const toImage = (cx, cy) => { const r = stage.getBoundingClientRect(); return [(cx - r.left - cam.tx) / cam.s, (cy - r.top - cam.ty) / cam.s]; };

  const pointers = new Map();
  let drag = null, pinch = null;
  stage.addEventListener('pointerdown', (e) => {
    if (e.target.closest('.widget, .room-panel, .npc-pop, .ceremony, .view-controls, .flag-btn, .widget-reopen')) return;
    pointers.set(e.pointerId, { x: e.clientX, y: e.clientY });
    if (pointers.size === 2) {
      const [p1, p2] = [...pointers.values()];
      pinch = { d: Math.hypot(p1.x - p2.x, p1.y - p2.y), s: cam.s, tx: cam.tx, ty: cam.ty, cx: (p1.x + p2.x) / 2, cy: (p1.y + p2.y) / 2 };
      drag = { moved: true };
      return;
    }
    if (e.button !== 0) return;
    drag = { x: e.clientX, y: e.clientY, tx: cam.tx, ty: cam.ty, moved: false };
  });
  window.addEventListener('pointermove', (e) => {
    if (pointers.has(e.pointerId)) pointers.set(e.pointerId, { x: e.clientX, y: e.clientY });
    if (pinch && pointers.size === 2) {
      const [p1, p2] = [...pointers.values()];
      const r = stage.getBoundingClientRect();
      const ns = Math.max(fitS, Math.min(fitS * 2.4, pinch.s * Math.hypot(p1.x - p2.x, p1.y - p2.y) / pinch.d)), k = ns / pinch.s;
      const cx = pinch.cx - r.left, cy = pinch.cy - r.top;
      cam.s = ns; cam.tx = cx - (cx - pinch.tx) * k; cam.ty = cy - (cy - pinch.ty) * k;
      camAnim = null; clamp(); apply();
      return;
    }
    if (!drag || drag.x === undefined) return;
    const dx = e.clientX - drag.x, dy = e.clientY - drag.y;
    if (!drag.moved && Math.hypot(dx, dy) > 6) { drag.moved = true; stage.classList.add('dragging'); camAnim = null; }
    if (drag.moved) { cam.tx = drag.tx + dx; cam.ty = drag.ty + dy; clamp(); apply(); }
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
    if (e.target.closest('.ceremony, .room-panel, .widget')) return;
    e.preventDefault();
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
  // BẢNG PHÒNG + THẺ NHÂN VIÊN
  // =====================================================================
  const panel = document.getElementById('room-panel');
  const pop = document.getElementById('npc-pop');
  const toast = (msg) => { const t = document.getElementById('toast'); if (!t) return; t.textContent = msg; t.classList.add('show'); clearTimeout(toast._t); toast._t = setTimeout(() => t.classList.remove('show'), 3200); };
  const initial = (n) => String(n).trim().split(/\s+/).pop().charAt(0).toUpperCase();
  const peopleIn = (id) => (id === 'sanco' ? STAFF : STAFF.filter((s) => sceneRoomOf(s) === (ROOMS[id] && ROOMS[id].as && id !== 'hq' ? id : id === 'hq' ? 'ceo' : id)));
  let popAgent = null, openId = null;

  function openRoom(id) {
    const info = id === 'sanco' ? (roomInfo.sanco || { name: 'Sân chào cờ' }) : infoOf(id);
    openId = id;
    panel.querySelector('[data-room-name]').textContent = info.name + (info.sub ? ' ' + info.sub : '');
    panel.querySelector('[data-room-icon]').innerHTML = info.iconSvg || '';
    panel.querySelector('[data-room-desc]').textContent = info.desc || '';
    const inside = peopleIn(id);
    const online = inside.filter((p) => p.online).length;
    panel.querySelector('[data-room-people]').textContent = !STAFF.length ? 'Chưa có dữ liệu nhân sự'
      : id === 'thugian' ? 'Khu vực dùng chung'
      : inside.length ? `${inside.length} nhân sự · ${online} đang trực tuyến` : 'Chưa có nhân sự thuộc phòng này';
    panel.querySelector('[data-room-avatars]').innerHTML = inside.slice(0, 8).map((p) => `<button type="button" class="avatar sm${p.online ? ' on' : ''}" data-focus="${esc(p.code || p.name)}" title="${esc(p.name)} · ${esc([p.position, p.department].filter(Boolean).join(' · '))}">${p.avatar ? `<img src="${esc(p.avatar)}" alt="">` : esc(initial(p.name))}</button>`).join('') + (inside.length > 8 ? `<span class="avatar sm more">+${inside.length - 8}</span>` : '');
    const link = panel.querySelector('[data-room-link]');
    link.href = id === 'sanco' ? (cer ? cer.url : DATA.ceremonyNewUrl) : (info.url || '#');
    if (link.firstChild && link.firstChild.nodeType === 3) link.firstChild.textContent = id === 'sanco' ? (cer ? 'Xem lịch chào cờ ' : 'Đặt lịch chào cờ ') : 'Vào phòng ';
    panel.querySelector('[data-room-flag]').hidden = id !== 'sanco';
    panel.dataset.room = ROOMS[id] && ROOMS[id].as ? ROOMS[id].as : id;
    panel.classList.add('open');
    panel.setAttribute('aria-hidden', 'false');
    Object.values(hotByRoom).flat().forEach((b) => b.classList.remove('selected'));
    (hotByRoom[id] || []).forEach((b) => b.classList.add('selected'));
    hidePop();
  }
  function closeRoom() {
    panel.classList.remove('open');
    panel.setAttribute('aria-hidden', 'true');
    Object.values(hotByRoom).flat().forEach((b) => b.classList.remove('selected'));
    openId = null;
  }
  panel.querySelector('[data-close-room]').addEventListener('click', closeRoom);
  panel.querySelector('[data-room-chat]').addEventListener('click', () => { window.location.href = DATA.chatUrl; });
  panel.querySelector('[data-room-meet]').addEventListener('click', () => {
    const info = openId ? (openId === 'sanco' ? roomInfo.sanco || {} : infoOf(openId)) : {};
    const u = new URL(DATA.meetUrl, window.location.href);
    const name = (info.name || '') + (info.sub ? ' ' + info.sub : '');
    u.searchParams.set('title', 'Họp ' + name);
    u.searchParams.set('attendees', name);
    u.searchParams.set('back', window.location.pathname + window.location.search);
    window.location.href = u.toString();
  });
  panel.querySelector('[data-room-go]').addEventListener('click', () => {
    if (!openId) return;
    if (openId === 'sanco') { walk(ME, ...PLAZA.spot(), { stay: Infinity }); return; }
    const r = ROOMS[openId];
    walk(ME, r.door[0], r.door[1] - 6, { stay: Infinity, toNode: 'D_' + openId });
  });
  panel.querySelector('[data-room-flag]').addEventListener('click', () => { closeRoom(); startCeremony(); });
  panel.querySelector('[data-room-avatars]').addEventListener('click', (e) => {
    const b = e.target.closest('[data-focus]');
    if (!b) return;
    const a = agents.find((x) => !x.visitor && (x.s.code || x.s.name) === b.dataset.focus);
    if (a) focusAgent(a);
  });

  function statusLine(s) {
    const parts = [s.online ? 'Đang trực tuyến' : 'Chưa trực tuyến'];
    if (s.code) parts.push('Mã NV ' + s.code);
    if (s.username && checkins[s.username]) parts.push('Đã điểm danh ' + checkins[s.username]);
    return parts.join(' · ');
  }
  function showPop(a) {
    const s = a.s;
    popAgent = a;
    pop.querySelector('[data-npc-name]').textContent = s.name;
    const roomName = a.visitor ? '' : (infoOf(a.home).name || '');
    pop.querySelector('[data-npc-role]').textContent = [s.position, s.department].filter(Boolean).join(' · ') || roomName;
    const ava = pop.querySelector('[data-npc-ava]');
    if (s.avatar) { ava.innerHTML = ''; const im = document.createElement('img'); im.src = s.avatar; im.alt = ''; ava.appendChild(im); } else ava.textContent = initial(s.name);
    ava.classList.toggle('on', !!s.online);
    pop.querySelector('[data-npc-say]').textContent = a.me ? 'Đây là bạn. Nhấp lên sân hoặc bấm "Đi tới đây" ở một phòng để di chuyển.' : (roomName ? roomName + ' · ' : '') + statusLine(s);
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
    const half = Math.min(150, s.width / 2 - 8);
    const left = Math.max(half + 6, Math.min(s.width - half - 6, r.left + r.width / 2 - s.left));
    pop.style.left = left + 'px';
    pop.style.top = Math.max(pop.offsetHeight + 10, r.top - s.top - 6) + 'px';
  }
  pop.querySelector('[data-npc-close]').addEventListener('click', hidePop);
  pop.querySelector('[data-npc-chat]').addEventListener('click', async () => {
    const s = popAgent && popAgent.s;
    if (!s || !s.username) return;
    try {
      const fd = new FormData();
      fd.append('a', 'dm'); fd.append('user', s.username);
      fd.append('_csrf', document.querySelector('meta[name="csrf-token"]').content);
      const j = await (await fetch(DATA.chatApi, { method: 'POST', body: fd })).json();
      if (j && j.room) { window.location.href = DATA.chatUrl + (DATA.chatUrl.includes('?') ? '&' : '?') + 'room=' + j.room; return; }
      toast(j && j.error ? j.error : 'Chưa mở được cuộc trò chuyện.');
    } catch (err) { window.location.href = DATA.chatUrl; }
  });
  pop.querySelector('[data-npc-call]').addEventListener('click', () => {
    const a = popAgent;
    if (!a || a.me) return;
    walk(a, ME.x + (Math.random() < 0.5 ? -18 : 18), ME.y + 4, { stay: 25 });
    toast(`${a.s.name} đang đi tới chỗ bạn.`);
    hidePop();
  });
  function focusAgent(a) {
    closeRoom();
    flyTo(a.x, a.y - 20, mobile ? 1.6 : 2, 700);
    setTimeout(() => showPop(a), 720);
  }

  svg.addEventListener('click', (e) => {
    const npc = e.target.closest('.npc');
    if (npc && npc._agent && !(drag && drag.moved)) { e.stopPropagation(); showPop(npc._agent); }
  });
  stage.addEventListener('click', (e) => {
    if (drag && drag.moved) return;
    if (e.target.closest('.npc, .art-spot, .widget, .room-panel, .npc-pop, .ceremony, .view-controls, .flag-btn, .widget-reopen, .olabel')) return;
    hidePop();
    if (ceremony.on) return;
    const [x, y] = toImage(e.clientX, e.clientY);
    if (x < 0 || y < 0 || x > IW || y > IH) return;
    walk(ME, x, y, { stay: Infinity });
  });
  document.addEventListener('keydown', (e) => { if (e.key === 'Escape') { closeRoom(); hidePop(); } });

  // =====================================================================
  // DI CHUYỂN + HÀNH VI
  // =====================================================================
  function walk(a, x, y, opt = {}) {
    a.path = pathBetween([a.x, a.y], [x, y], opt.fromNode || (a.state !== 'walk' && a.seat && Math.hypot(a.x - a.seat.x, a.y - a.seat.y) < 2 ? 'D_' + a.home : null), opt.toNode);
    a.state = 'walk';
    a.stay = opt.stay ?? 8;
    a.then = opt.then || null;
    a.g.classList.add('walking');
    return true;
  }
  function arrive(a) {
    a.g.classList.remove('walking');
    setPose(a, 'stand');
    if (a.then) { const f = a.then; a.then = null; f(a); return; }
    if (a.going === 'home') { a.going = null; a.state = 'idle'; a.wait = Infinity; return; }
    a.state = 'idle'; a.wait = a.stay;
  }
  function goHome(a) {
    if (!a.seat) { a.state = 'idle'; a.wait = Infinity; return; }
    a.going = 'home';
    walk(a, a.seat.x, a.seat.y, { stay: 0, toNode: 'D_' + a.home });
  }
  let nextWander = 3;
  function wander(dt) {
    nextWander -= dt;
    if (nextWander > 0 || ceremony.on) return;
    nextWander = 3 + Math.random() * 5;
    const busy = agents.filter((a) => !a.me && (a.state === 'walk' || a.wait !== Infinity)).length;
    if (busy >= Math.max(2, Math.ceil(agents.length / 4))) return;
    const pool = agents.filter((a) => !a.me && a.state === 'idle' && a.wait === Infinity);
    if (!pool.length) return;
    const a = pool[Math.floor(Math.random() * pool.length)];
    const ids = Object.keys(ROOMS).filter((id) => id !== a.home && !ROOMS[id].hidden);
    if (Math.random() < 0.25) { walk(a, ...PLAZA.spot(), { stay: 6 + Math.random() * 6 }); return; }
    const id = ids[Math.floor(Math.random() * ids.length)], r = ROOMS[id];
    const p = r.seats.length ? r.seats[Math.floor(Math.random() * r.seats.length)] : r.door;
    walk(a, p[0] + (Math.random() - 0.5) * 14, p[1] + 10, { stay: 7 + Math.random() * 7, toNode: 'D_' + id });
  }
  function step(a, dt) {
    if (a.state === 'walk') {
      if (!a.path.length) { arrive(a); return; }
      const [tx, ty] = a.path[0];
      const dx = tx - a.x, dy = ty - a.y, d = Math.hypot(dx, dy), st = a.speed * dt;
      if (d <= st) { a.x = tx; a.y = ty; a.path.shift(); } else { a.x += dx / d * st; a.y += dy / d * st; }
      if (Math.abs(dx) > 0.5) a.flip.setAttribute('transform', dx < 0 ? 'scale(-1,1)' : '');
      setPose(a, dy < -Math.abs(dx) * 0.5 ? 'back' : 'stand');
      place(a);
      if (!a.path.length) arrive(a);
    } else if (a.state === 'idle' && a.wait !== Infinity) {
      a.wait -= dt;
      if (a.wait <= 0) goHome(a);
    }
  }

  // =====================================================================
  // LỄ CHÀO CỜ + ĐIỂM DANH (30 giây)
  // =====================================================================
  const CER_SECONDS = 30;
  const ceremony = { on: false, t: 0, el: document.getElementById('ceremony'), btn: document.getElementById('flag-btn'), called: 0 };
  const cerList = ceremony.el.querySelector('[data-cer-list]');
  function slotsFor(n) { // hàng phía trước khối người dự lễ, quay về cờ
    const perRow = 7, out = [];
    for (let k = 0; k < n; k++) {
      const row = Math.floor(k / perRow), col = k % perRow, inRow = Math.min(perRow, n - row * perRow);
      out.push([580 + (col - (inRow - 1) / 2) * 40, 624 + row * 22]);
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
  async function checkinApi() {
    try {
      const fd = new FormData();
      fd.append('action', 'checkin');
      fd.append('_csrf', document.querySelector('meta[name="csrf-token"]').content);
      return await (await fetch(DATA.apiUrl, { method: 'POST', body: fd })).json();
    } catch (err) { return { ok: false, msg: 'Mất kết nối, chưa lưu được điểm danh.' }; }
  }
  const pathLen = (a) => { let l = 0, px = a.x, py = a.y; for (const [x, y] of a.path) { l += Math.hypot(x - px, y - py); px = x; py = y; } return l; };
  async function startCeremony() {
    if (ceremony.on) return;
    closeRoom(); hidePop();
    ceremony.on = true; ceremony.t = 0; ceremony.called = 0;
    ceremony.el.hidden = false; ceremony.el.classList.remove('finished');
    ceremony.btn.classList.add('running'); ceremony.btn.querySelector('span').textContent = 'Kết thúc chào cờ';
    stage.classList.add('ceremony-on');
    ceremony.el.querySelector('[data-cer-stop]').textContent = 'Kết thúc chào cờ';
    const meLine = ceremony.el.querySelector('[data-cer-me]');
    meLine.textContent = 'Đang ghi nhận điểm danh của bạn...'; meLine.className = 'cer-me';
    const people = agents.filter((a) => !a.visitor);
    const ceo = people.find((a) => a.s.code === 'KA000') || people.find((a) => a.home === 'ceo');
    const crowd = agents.filter((a) => a !== ceo);
    const slots = slotsFor(crowd.length);
    agents.forEach((a) => { a.atPlaza = false; });
    if (ceo) walk(ceo, PLAZA.podium[0], PLAZA.podium[1], { stay: Infinity, toNode: 'C0', then: (a) => { a.state = 'cer'; a.atPlaza = true; a.flip.setAttribute('transform', ''); setPose(a, 'stand'); renderRoll(); } });
    crowd.forEach((a, k) => walk(a, slots[k][0], slots[k][1], { stay: Infinity, toNode: 'F', then: (b) => { b.state = 'cer'; b.atPlaza = true; setPose(b, 'back'); renderRoll(); } }));
    agents.forEach((a) => { if (a.state === 'walk') a.speed = Math.max(60, pathLen(a) / 6.5); });
    flyTo(600, 520, mobile ? 1.15 : 1.45, 1400, mobile ? 0 : -0.12);
    renderRoll();
    const j = await checkinApi();
    if (j && j.checkins && typeof j.checkins === 'object') checkins = Array.isArray(j.checkins) ? {} : j.checkins;
    if (j && j.ok) { meLine.textContent = j.already ? `Bạn đã điểm danh hôm nay lúc ${j.time}.` : `Đã điểm danh cho bạn lúc ${j.time} (lưu trong Nhật ký thao tác).`; meLine.classList.add('ok'); }
    else { meLine.textContent = (j && j.msg) || 'Chưa lưu được điểm danh.'; meLine.classList.add('err'); }
    renderRoll();
  }
  function ceremonyTick(dt) {
    if (!ceremony.on) return;
    ceremony.t += dt;
    const t = ceremony.t;
    ceremony.el.querySelector('[data-cer-time]').textContent = Math.max(0, Math.ceil(CER_SECONDS - t));
    ceremony.el.querySelector('[data-cer-bar]').style.width = Math.min(100, t / CER_SECONDS * 100) + '%';
    ceremony.el.querySelector('[data-cer-phase]').textContent = t < 8 ? 'Tập trung tại sân chào cờ' : t < 22 ? 'Nghiêm! Chào cờ – chào!' : 'Điểm danh';
    stage.classList.toggle('salute', t >= 8 && t < 22);
    if (t >= 22) {
      const n = agents.filter((a) => !a.visitor).length;
      const want = Math.min(n, Math.floor((t - 22) / 7.5 * n) + 1);
      if (want !== ceremony.called) { ceremony.called = want; renderRoll(); const li = cerList.children[want - 1]; if (li && li.scrollIntoView) li.scrollIntoView({ block: 'nearest' }); }
    }
    if (t >= CER_SECONDS) finishCeremony();
  }
  function finishCeremony() {
    if (!ceremony.on) return;
    ceremony.on = false;
    ceremony.btn.classList.remove('running'); ceremony.btn.querySelector('span').textContent = 'Bắt đầu chào cờ';
    stage.classList.remove('ceremony-on', 'salute');
    ceremony.el.classList.add('finished');
    ceremony.el.querySelector('[data-cer-phase]').textContent = 'Kết thúc lễ chào cờ';
    ceremony.el.querySelector('[data-cer-time]').textContent = '0';
    ceremony.el.querySelector('[data-cer-stop]').textContent = 'Đóng';
    ceremony.called = agents.length; renderRoll();
    agents.forEach((a, k) => {
      a.atPlaza = false;
      a.speed = a.me ? 70 : 46;
      if (a.me) { a.state = 'idle'; a.wait = Infinity; return; }
      setTimeout(() => { a.state = 'idle'; goHome(a); }, 500 + k * 200);
    });
  }
  ceremony.btn.addEventListener('click', () => (ceremony.on ? finishCeremony() : startCeremony()));
  ceremony.el.querySelector('[data-cer-stop]').addEventListener('click', () => { if (ceremony.on) finishCeremony(); else ceremony.el.hidden = true; });

  // =====================================================================
  // VÒNG LẶP
  // =====================================================================
  let last = performance.now(), sortT = 0;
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
    sortT += dt; if (sortT > 0.25) { sortT = 0; sortDepth(); }
    if (popAgent) positionPop();
    requestAnimationFrame(tick);
  }

  fit();
  (() => { // ?u=<username>: đưa camera tới nhân sự đó
    const u = new URLSearchParams(window.location.search).get('u');
    const a = u && agents.find((x) => !x.visitor && x.s.username === u);
    if (!a) return;
    a.g.classList.add('focused');
    const r = stage.getBoundingClientRect();
    cam.s = fitS * (mobile ? 1.5 : 1.9); cam.tx = r.width / 2 - a.x * cam.s; cam.ty = r.height * 0.6 - a.y * cam.s; clamp(); apply();
    setTimeout(() => showPop(a), 60);
  })();
  document.getElementById('office-loading')?.remove();
  stage.classList.add('ready', 'art-mode');
  requestAnimationFrame(tick);

  (() => { // đồng hồ thanh đầu trang
    const c = document.querySelector('[data-clock]');
    if (!c) return;
    const tz = c.dataset.tz || undefined;
    const days = ['Chủ nhật', 'Thứ Hai', 'Thứ Ba', 'Thứ Tư', 'Thứ Năm', 'Thứ Sáu', 'Thứ Bảy'];
    const upd = () => {
      let p;
      try { p = Object.fromEntries(new Intl.DateTimeFormat('en-GB', { timeZone: tz, hour12: false, weekday: 'short', year: 'numeric', month: '2-digit', day: '2-digit', hour: '2-digit', minute: '2-digit', second: '2-digit' }).formatToParts(new Date()).map((x) => [x.type, x.value])); } catch (e) { return; }
      const wd = { Sun: 0, Mon: 1, Tue: 2, Wed: 3, Thu: 4, Fri: 5, Sat: 6 }[p.weekday];
      c.querySelector('[data-clock-time]').textContent = `${p.hour === '24' ? '00' : p.hour}:${p.minute}:${p.second}`;
      c.querySelector('[data-clock-date]').textContent = `${days[wd]}, ${p.day}/${p.month}/${p.year}`;
    };
    upd(); setInterval(upd, 1000);
  })();

  window.KAOffice = {
    walkTo: (x, y) => walk(ME, x, y, { stay: Infinity }), openRoom, startCeremony, finishCeremony, fit, agents,
    focus: (u) => { const a = agents.find((x) => x.s.username === u || x.s.code === u); if (a) focusAgent(a); },
    state: () => ({ staff: STAFF.length, agents: agents.length, ceremony: ceremony.on, t: ceremony.t, mode: 'art' }),
  };
})();
