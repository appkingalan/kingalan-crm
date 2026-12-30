/* Chat nội bộ kiểu Zalo: danh sách + khung chat + bảng thông tin. Dữ liệu từ ?p=chat-api (app/Chat.php). */
(() => {
  'use strict';
  const root = document.querySelector('[data-live-chat]');
  if (!root) return;
  const boot = JSON.parse(document.getElementById('chat-boot').textContent);
  const api = root.dataset.api;
  const csrf = document.querySelector('meta[name="csrf-token"]').content;
  const $ = (s, p = root) => p.querySelector(s);
  const $$ = (s, p = root) => [...p.querySelectorAll(s)];
  const el = (tag, cls, text) => { const e = document.createElement(tag); if (cls) e.className = cls; if (text != null) e.textContent = text; return e; };
  const icons = $('[data-icons]').content;
  const ico = (n) => { const s = icons.querySelector('[data-i="' + n + '"]'); return s ? s.firstElementChild.cloneNode(true) : el('span'); };
  const btn = (cls, text, fn, icon) => { const b = el('button', cls); b.type = 'button'; if (icon) b.append(ico(icon)); if (text) b.append(el('span', '', text)); b.addEventListener('click', fn); return b; };
  const toast = (t) => { if (window.KA) KA.toast(t); };
  const phone = matchMedia('(max-width: 860px)');
  const touch = matchMedia('(pointer: coarse)');
  const fold = (s) => s.normalize('NFD').replace(/[\u0300-\u036f]/g, '').replace(/đ/gi, 'd').toLowerCase();
  const people = boot.people;
  const nameOf = (u) => (people[u] ? people[u].name : u);
  const shortName = (n) => n.trim().split(/\s+/).pop();
  const pad = (n) => String(n).padStart(2, '0');
  const mmss = (s) => Math.floor(s / 60) + ':' + pad(Math.floor(s % 60));
  const kb = (n) => (n >= 1048576 ? (n / 1048576).toFixed(1).replace('.', ',') + ' MB' : Math.max(1, Math.round(n / 1024)) + ' KB');
  const store = { get(k) { try { return sessionStorage.getItem(k); } catch (e) { return null; } }, set(k, v) { try { if (v) sessionStorage.setItem(k, v); else sessionStorage.removeItem(k); } catch (e) { /* trình duyệt chặn lưu */ } } };

  let rooms = [], online = new Set(), seen = {};
  let room = 0, cur = null;           // phòng đang mở
  let msgs = new Map(), nodes = new Map(), pending = [];
  let ver = 0, more = false, newFrom = 0, state = {}, gen = 0;
  let quote = null, atts = [], picks = {};

  async function call(params, data) {
    const opts = { credentials: 'same-origin' };
    if (data) {
      const fd = data instanceof FormData ? data : new FormData();
      if (!(data instanceof FormData)) Object.entries(data).forEach(([k, v]) => (Array.isArray(v) ? v.forEach((x) => fd.append(k + '[]', x)) : fd.append(k, v)));
      fd.append('_csrf', csrf);
      Object.assign(opts, { method: 'POST', body: fd, headers: { 'X-CSRF-Token': csrf } });
    }
    const r = await fetch(api + '&' + new URLSearchParams(params), opts);
    if (r.redirected) throw new Error('Phiên đăng nhập đã hết, tải lại trang');
    const j = await r.json().catch(() => ({ error: 'Máy chủ trả lời không hợp lệ' }));
    if (!r.ok || j.error) throw new Error(j.error || 'Lỗi ' + r.status);
    return j;
  }
  /** Đang chạy trong cửa sổ chat nhỏ ở góc màn hình: báo cho trang ngoài (chat-dock.js). */
  const tell = (op, data = {}) => { if (boot.frame && parent !== window) parent.postMessage({ kaChat: op, room, ...data }, location.origin); };
  const act = (a, data = {}) => call({ a }, { a, ...data });
  const run = (p) => p.catch((e) => { toast(e.message); return null; });

  // ================= Ảnh đại diện =================
  const TINT = ['#3d7bd9', '#d9603b', '#2f9e6e', '#8a5bd1', '#c94f86', '#b98518', '#2a97a8', '#a8453f', '#5a6fc0', '#6c8f2e'];
  const tint = (s) => { let h = 7; for (const c of s) h = (h * 33 + c.codePointAt(0)) % 100003; return TINT[h % TINT.length]; };
  function face(u, cls) {
    const p = people[u] || { name: u };
    const s = el('span', 'zl-ava ' + (cls || ''));
    if (p.img) { const i = el('img'); i.src = p.img; i.alt = ''; i.loading = 'lazy'; s.append(i); } else { s.textContent = shortName(p.name).charAt(0).toUpperCase(); s.style.background = tint(u); }
    return s;
  }
  function roomAva(r, cls) {
    const w = el('span', 'zl-rava ' + (cls || ''));
    if (r.img) { const s = el('span', 'zl-ava'), i = el('img'); i.src = r.img; i.alt = ''; s.append(i); w.append(s); } else if (r.kind === 'dm') { w.append(face(r.other)); if (online.has(r.other)) w.append(el('i', 'on')); } else if (r.kind === 'group' && r.faces.length > 1) {
      w.classList.add('multi', 'n' + Math.min(4, r.faces.length)); r.faces.slice(0, 4).forEach((u) => w.append(face(u)));
    } else { const s = el('span', 'zl-ava ico-ava ' + r.kind); s.append(ico(r.kind === 'all' ? 'megaphone' : 'users')); w.append(s); }
    return w;
  }

  /** Bọc ảnh thành nút đổi ảnh, có dấu máy ảnh ở góc. */
  function camera(ava, title, fn) { const b = btn('zl-cam', '', fn); const c = el('i', 'cam'); c.append(ico('camera')); b.append(ava, c); b.title = title; b.setAttribute('aria-label', title); return b; }
  /** Hộp chọn ảnh. Cửa sổ chat nhỏ thì mượn hộp của trang ngoài (trang ngoài không có kiểu dáng của chat nên ảnh hiện tại vẽ đơn giản). */
  function photoBox(o) {
    if (!boot.frame) { KAAvatar.open(o); return; }
    if (o.now) { const s = el('span', 'avatar xl' + (cur.img ? ' has-img' : ''), cur.img ? '' : cur.title.charAt(0)); if (cur.img) { const i = el('img'); i.src = cur.img; s.append(i); } o = { ...o, now: s }; }
    parent.KAAvatar.open(o);
  }
  /** Đổi ảnh nhóm / phòng. */
  const roomPhoto = (r) => photoBox({ title: 'Ảnh ' + r.title, api: api + '&a=photo', data: { a: 'photo', room: r.id }, removeData: { a: 'photo', room: r.id, off: 1 }, now: roomAva({ ...r, id: r.id }, 'big'), has: !!r.img, done: async () => { await loadRooms(); poll(); if (r.id === room && !right.hidden) info(true); } });
  /** Đổi ảnh của mình: mọi người thấy ở chat và khắp CRM. */
  const myPhoto = () => photoBox({ title: 'Ảnh đại diện của tôi' });
  const canPhoto = (r) => r.kind === 'group' || (r.kind !== 'dm' && boot.manager);

  // ================= Thời gian =================
  const day = (t) => { const d = new Date(t * 1000); return d.getFullYear() + '-' + d.getMonth() + '-' + d.getDate(); };
  const dm = (t) => { const d = new Date(t * 1000); return pad(d.getDate()) + '/' + pad(d.getMonth() + 1) + (d.getFullYear() !== new Date().getFullYear() ? '/' + d.getFullYear() : ''); };
  const now = () => Date.now() / 1000;
  const dayName = (t) => (day(t) === day(now()) ? 'Hôm nay' : day(t) === day(now() - 86400) ? 'Hôm qua' : dm(t));
  const hm = (t) => { const d = new Date(t * 1000); return pad(d.getHours()) + ':' + pad(d.getMinutes()); };
  function ago(t) {
    if (!t) return '';
    const s = now() - t;
    return s < 60 ? 'Vừa xong' : s < 3600 ? Math.floor(s / 60) + ' phút' : day(t) === day(now()) ? Math.floor(s / 3600) + ' giờ' : day(t) === day(now() - 86400) ? 'Hôm qua' : dm(t);
  }

  const status = (u) => (online.has(u) ? 'Đang online' : seen[u] ? 'Online ' + (now() - seen[u] < 3600 ? Math.max(3, Math.floor((now() - seen[u]) / 60)) + ' phút trước' : hm(seen[u]) + ' ' + dayName(seen[u]).toLowerCase()) : 'Chưa đăng nhập');

  // ================= Cột trái =================
  const list = $('[data-list]'), findBox = $('[data-find]');
  let tab = 'chat', chip = '', found = null, findTimer, listSig = '';
  const title0 = document.title;
  function roomRow(r) {
    const a = el('a', 'zl-row' + (r.id === room ? ' on' : '') + (r.unread && r.id !== room ? ' new' : '') + (r.muted ? ' mute' : ''));
    a.href = '/?p=chat&room=' + r.id; a.dataset.room = r.id;
    const t = el('span', 't'), top = el('span', 'l1'), bot = el('span', 'l2');
    top.append(el('strong', '', r.title));
    if (r.muted) { const m = ico('volume-x'); m.classList.add('sm'); top.append(m); }
    top.append(el('small', '', ago(r.at)));
    const draft = r.id !== room && store.get('ka_nhap_' + boot.me + r.id);
    if (draft) { const d = el('span', 'p', draft); d.prepend(el('em', '', 'Chưa gửi: ')); bot.append(d); } else bot.append(el('span', 'p', r.last || r.topic || 'Chưa có tin nhắn'));
    if (r.unread && r.id !== room) bot.append(el('b', '', r.unread > 99 ? '99+' : r.unread)); else if (r.pinned) { const p = ico('pushpin'); p.classList.add('sm'); bot.append(p); }
    t.append(top, bot); a.append(roomAva(r), t);
    a.addEventListener('click', (e) => { if (e.ctrlKey || e.metaKey || e.button) return; e.preventDefault(); open(r.id); });
    a.addEventListener('contextmenu', (e) => { e.preventDefault(); roomMenu(r, e.clientX, e.clientY); });
    return a;
  }
  function personRow(u, extra) {
    const p = people[u], b = el('button', 'zl-row'); b.type = 'button';
    const w = el('span', 'zl-rava'); w.append(face(u)); if (online.has(u)) w.append(el('i', 'on'));
    const t = el('span', 't'); const l1 = el('span', 'l1'); l1.append(el('strong', '', p.name)); const l2 = el('span', 'l2'); l2.append(el('span', 'p', [p.role, p.dept].filter(Boolean).join(' · ')));
    t.append(l1, l2); b.append(w, t); if (extra) b.append(extra);
    return b;
  }
  /** Hàng "Đang online" trên đầu danh sách: bấm vào ai là nhắn riêng người đó. */
  let onSig = '';
  function drawOnline() {
    const w = $('[data-online]'), us = [...online].filter((u) => u !== boot.me && people[u]).sort((a, b) => people[a].name.localeCompare(people[b].name, 'vi')), sig = JSON.stringify([us.map((u) => [u, people[u].img]), people[boot.me]?.img]);
    w.hidden = tab !== 'chat' || !!findBox.value.trim();
    if (sig === onSig && w.firstChild) return;
    onSig = sig; const y = $('.who-on', w)?.scrollLeft || 0;
    const h = btn('hd', '', () => { tab = 'people'; tabs(); }); h.append(el('i'), el('span', '', us.length ? us.length + ' người đang online' : 'Chưa có đồng nghiệp nào online'), el('small', '', 'Xem tất cả'));
    const l = el('div', 'who-on'); const my = camera(face(boot.me), 'Đổi ảnh đại diện của tôi', myPhoto); my.append(el('small', '', 'Đổi ảnh')); l.append(my); us.forEach((u) => { const b = btn('', '', () => talk(u)), f = el('span', 'zl-rava'); f.append(face(u), el('i', 'on')); b.append(f, el('small', '', shortName(people[u].name))); b.title = 'Nhắn cho ' + people[u].name; l.append(b); });
    w.replaceChildren(h, l); l.scrollLeft = y;
  }
  const talk = async (u) => { if (boot.frame) { tell('talk', { user: u, name: nameOf(u) }); return; } const j = await run(act('dm', { user: u })); if (j) { await loadRooms(); findBox.value = ''; found = null; tab = 'chat'; tabs(); open(j.room); } };
  const inKind = (r) => !chip || (chip === 'unread' ? r.unread > 0 && r.id !== room : chip === 'dept' ? r.kind === 'dept' || r.kind === 'all' : r.kind === chip);
  function drawList(force) {
    const q = fold(findBox.value.trim());
    const sig = JSON.stringify([rooms, [...online], tab, chip, q, found, room, Math.floor(Date.now() / 60000)]);
    if (sig === listSig && !force) return;
    listSig = sig;
    const box = document.createDocumentFragment();
    const head = (t) => box.append(el('h4', '', t));
    const others = Object.keys(people).filter((u) => u !== boot.me && people[u].on);
    if (q) {
      const rs = rooms.filter((r) => fold(r.title).includes(q)), ps = others.filter((u) => fold(people[u].name + ' ' + people[u].role + ' ' + people[u].dept).includes(q) && !rs.some((r) => r.other === u));
      if (rs.length) { head('Trò chuyện'); rs.forEach((r) => box.append(roomRow(r))); }
      if (ps.length) { head('Đồng nghiệp'); ps.forEach((u) => { const b = personRow(u); b.addEventListener('click', () => talk(u)); box.append(b); }); }
      if (found && found.length) { head('Tin nhắn'); found.forEach((m) => box.append(foundRow(m, true))); }
      if (!rs.length && !ps.length && found && !found.length) box.append(el('p', 'zl-none', 'Không tìm thấy kết quả nào.'));
    } else if (tab === 'people') {
      const by = {}, ons = others.filter((u) => online.has(u)), row = (u) => { const b = personRow(u); const s = el('small', 'pres' + (online.has(u) ? ' ok' : ''), status(u)); b.querySelector('.t').append(s); b.addEventListener('click', () => talk(u)); box.append(b); };
      head('Đang online (' + ons.length + ')'); ons.forEach(row); if (!ons.length) box.append(el('p', 'zl-none', 'Chưa có đồng nghiệp nào online.'));
      others.filter((u) => !online.has(u)).forEach((u) => { (by[people[u].dept || 'Khác'] ||= []).push(u); });
      Object.keys(by).sort((a, b) => a.localeCompare(b, 'vi')).forEach((d) => { head(d); by[d].forEach(row); });
      if (!others.length) box.append(el('p', 'zl-none', 'Chưa có đồng nghiệp nào có tài khoản.'));
    } else {
      const rs = rooms.filter(inKind); rs.forEach((r) => box.append(roomRow(r)));
      if (!rs.length) box.append(el('p', 'zl-none', chip === 'unread' ? 'Đã đọc hết tin nhắn.' : 'Chưa có cuộc trò chuyện nào.'));
    }
    const y = list.scrollTop; list.replaceChildren(box); list.scrollTop = y;
  }
  function foundRow(m, withRoom) {
    const b = el('button', 'zl-row'); b.type = 'button';
    const t = el('span', 't'), l1 = el('span', 'l1'), l2 = el('span', 'l2'), p = el('span', 'p');
    l1.append(el('strong', '', withRoom ? m.title : m.user), el('small', '', ago(m.at)));
    const i = fold(m.body).indexOf(fold((withRoom ? findBox.value : $('[data-in-q]')?.value || '').trim()));
    p.textContent = (withRoom ? shortName(m.user) + ': ' : '') + (i > 30 ? '…' + m.body.slice(i - 20) : m.body);
    l2.append(p); t.append(l1, l2); b.append(face(m.u), t);
    b.addEventListener('click', async () => { if (m.room !== room) await open(m.room); else if (phone.matches) info(false); jump(m.id); });
    return b;
  }
  function badge() {
    const n = rooms.reduce((s, r) => s + (r.id === room || r.muted ? 0 : r.unread), 0), b = $('[data-total]');
    b.hidden = !n; b.textContent = n > 99 ? '99+' : n;
    document.title = (n ? '(' + n + ') ' : '') + title0;
  }
  async function loadRooms() {
    try {
      const j = await call({ a: 'rooms' });
      rooms = j.rooms; Object.keys(people).forEach((u) => { people[u].img = j.img[u] || null; }); online = new Set(j.online); seen = j.seen; drawOnline();
      const c = rooms.find((r) => r.id === room);
      if (c) { cur = c; head(); } else if (room && cur) { tell('close', { say: 'Bạn không còn trong cuộc trò chuyện này.' }); close(); toast('Bạn không còn trong cuộc trò chuyện này.'); }
      drawList(); badge();
    } catch (e) { if (!rooms.length) list.replaceChildren(el('p', 'zl-none', e.message)); }
  }
  function tabs() { $$('[data-tabs] button').forEach((b) => b.classList.toggle('on', b.dataset.tab === tab)); $('[data-chips]').hidden = tab !== 'chat' || !!findBox.value.trim(); drawOnline(); drawList(); }
  $$('[data-tabs] button').forEach((b) => b.addEventListener('click', () => { tab = b.dataset.tab; findBox.value = ''; found = null; tabs(); }));
  $$('[data-chips] button').forEach((b) => b.addEventListener('click', () => { chip = b.dataset.k; $$('[data-chips] button').forEach((x) => x.classList.toggle('on', x === b)); drawList(); }));
  findBox.addEventListener('input', () => {
    found = null; clearTimeout(findTimer); tabs();
    const q = findBox.value.trim();
    if (q.length > 1) findTimer = setTimeout(async () => { const j = await run(call({ a: 'find', q })); if (j && findBox.value.trim() === q) { found = j.messages; drawList(); } }, 300);
  });
  function roomMenu(r, x, y) {
    menu([[r.pinned ? 'Bỏ ghim hội thoại' : 'Ghim hội thoại lên đầu', 'pushpin', () => roomSet('pin-room', r, !r.pinned)], [r.muted ? 'Bật lại thông báo' : 'Tắt thông báo', r.muted ? 'bell' : 'volume-x', () => roomSet('mute', r, !r.muted)], canPhoto(r) && ['Đổi ảnh ' + (r.kind === 'group' ? 'nhóm' : 'phòng'), 'camera', () => roomPhoto(r)]], x, y);
  }
  async function roomSet(a, r, on) { if (await run(act(a, { room: r.id, on: on ? 1 : 0 }))) { await loadRooms(); if (r.id === room && !right.hidden) info(true); } }

  // ================= Khung chat =================
  const mid = $('[data-mid]'), box = $('[data-msgs]'), form = $('[data-send]'), input = $('textarea', form), right = $('[data-info]');
  const down = $('[data-down]');
  let missed = 0;
  function head() {
    if (!cur) return;
    $('[data-h-ava]').replaceChildren(roomAva(cur));
    $('[data-h-title]').textContent = cur.title;
    const p = cur.kind === 'dm' ? people[cur.other] : null;
    $('[data-h-sub]').textContent = p ? status(cur.other) : (state.count ? state.count + ' thành viên' + (state.on ? ' · ' + state.on + ' đang online' : '') : cur.topic);
    $('[data-h-sub]').classList.toggle('ok', !!p && online.has(cur.other));
    input.placeholder = phone.matches ? 'Tin nhắn' : 'Nhập tin nhắn tới ' + cur.title;
  }
  async function open(id, push = true) {
    if (room === id && cur) { root.classList.add('opened'); return; }
    if (room) leave();
    saveDraft();
    const g = ++gen;
    room = id; cur = rooms.find((r) => r.id === id) || null;
    msgs = new Map(); nodes = new Map(); pending = []; ver = 0; more = false; newFrom = 0; state = {}; missed = 0;
    setQuote(null); setAtts([]); picks = {}; stopRec(false);
    root.classList.add('opened'); root.dataset.liveChat = id; $('[data-call-room]').value = id;
    if (push) history.pushState({ room: id, in: 1 }, '', '/?p=chat&room=' + id);
    box.replaceChildren(el('p', 'zl-none', 'Đang tải tin nhắn…'));
    $('[data-pin]').hidden = $('[data-meet-bar]').hidden = $('[data-typing]').hidden = down.hidden = true;
    input.value = store.get('ka_nhap_' + boot.me + id) || ''; grow();
    head(); drawList(true); badge();
    if (!right.hidden) info(!phone.matches);
    if (!touch.matches && (!boot.frame || boot.go)) input.focus();
    try {
      const j = await call({ a: 'messages', room: id });
      if (g !== gen) return;
      more = j.more;
      const first = j.messages.find((m) => m.id > j.last && !m.me);
      newFrom = j.last && first && j.last < j.messages[j.messages.length - 1].id ? first.id : 0;
      take(j); box.replaceChildren(); draw();
      const mark = $('.zl-newmark', box);
      if (mark) mark.scrollIntoView({ block: 'center' }); else box.scrollTop = box.scrollHeight;
      const r = rooms.find((x) => x.id === id); if (r) { r.unread = 0; drawList(true); badge(); }
    } catch (e) {
      if (g !== gen) return;
      const p = el('p', 'zl-none', e.message + ' '); p.append(btn('btn-ghost sm', 'Thử lại', () => { room = 0; open(id, false); })); box.replaceChildren(p);
    }
  }
  function close() { if (room) leave(); saveDraft(); gen++; room = 0; cur = null; root.classList.remove('opened'); info(false); listSig = ''; drawList(); badge(); }
  const saveDraft = () => { if (room) store.set('ka_nhap_' + boot.me + room, input.value.trim()); };

  /** Nhận dữ liệu từ máy chủ. Trả về số tin mới của người khác. */
  function take(j) {
    let fresh = 0;
    const top = Math.max(0, ...msgs.keys());
    (j.messages || []).forEach((m) => {
      if (!msgs.has(m.id) && m.id > top && !m.me && m.kind !== 'sys') fresh++;
      if (m.cid) pending = pending.filter((p) => { if (p.cid !== m.cid) return true; if (p.src) setTimeout(() => URL.revokeObjectURL(p.src), 5000); return false; });
      msgs.set(m.id, m);
    });
    if (j.v) {
      ver = j.v; state = { readers: j.readers, typing: j.typing, count: j.count, on: j.on, pin: j.pin, meet: j.meet };
      const bar = $('[data-meet-bar]'); bar.hidden = !j.meet;
      if (j.meet) { bar.href = j.meet.url; $('[data-meet-text]').textContent = (j.meet.mode === 'audio' ? 'Đang gọi thoại' : 'Đang họp video') + (j.meet.n ? ' · ' + j.meet.n + ' người' : ''); }
      const pin = $('[data-pin]'); pin.hidden = !j.pin;
      if (j.pin) { $('[data-pin-go] b').textContent = 'Tin ghim'; $('[data-pin-go] span').textContent = shortName(j.pin.user) + ': ' + j.pin.body; pin.dataset.id = j.pin.id; }
      const ty = $('[data-typing]'); ty.hidden = !j.typing.length;
      ty.textContent = j.typing.length > 2 ? j.typing.length + ' người đang soạn tin…' : j.typing.map((u) => shortName(nameOf(u))).join(', ') + ' đang soạn tin…';
      head();
    }
    return fresh;
  }

  const emojiOnly = (t) => t.length <= 24 && /^(?:\p{Extended_Pictographic}|\p{Emoji_Modifier}|\p{Regional_Indicator}|\u200d|\ufe0f|\s)+$/u.test(t) && [...t.replace(/[\ufe0f\u200d\s]/g, '')].length <= 6;
  /** Chữ thường + link bấm được + @tên đậm. Không dùng innerHTML. */
  function rich(p, text) {
    const re = /(https?:\/\/[^\s<>"]+)|(?<![\w@])@([A-Za-z0-9_.-]{2,64})/g;
    let at = 0, m;
    while ((m = re.exec(text))) {
      p.append(text.slice(at, m.index)); at = m.index + m[0].length;
      if (m[1]) {
        const u = m[1].replace(/[.,;:!?)]+$/, ''); at -= m[1].length - u.length; re.lastIndex = at;
        const a = el('a', '', u); a.href = u; a.target = '_blank'; a.rel = 'noopener noreferrer'; p.append(a);
      } else {
        const t = m[2].replace(/[.-]+$/, ''), k = t.toLowerCase() === 'all' ? '' : Object.keys(people).find((x) => x.toLowerCase() === t.toLowerCase());
        if (k === undefined) p.append(m[0]); else { p.append(el('b', 'at' + (k === boot.me || k === '' ? ' me' : ''), '@' + (k ? nameOf(k) : 'Tất cả'))); at -= m[2].length - t.length; re.lastIndex = at; }
      }
    }
    p.append(text.slice(at));
  }
  function fileNode(m) {
    const f = m.file, src = m.src || f.url;
    if (f.type === 'image') {
      const b = el('button', 'pic'); b.type = 'button'; const i = el('img'); i.src = src; i.alt = f.name; i.loading = 'lazy';
      if (f.w && f.h) { const k = Math.min(1, 320 / f.w, 360 / f.h); i.width = Math.max(60, Math.round(f.w * k)); i.height = Math.round(i.width * f.h / f.w); } else i.addEventListener('load', keepDown, { once: true });
      b.append(i); if (!m.wait) b.addEventListener('click', () => viewer(m.id)); return b;
    }
    if (f.type === 'video') { const v = el('video', 'vid'); v.src = src + (m.src ? '' : '#t=0.1'); v.controls = true; v.preload = 'metadata'; v.playsInline = true; return v; }
    if (f.type === 'voice' || f.type === 'audio') return player(src, f);
    const a = el(m.wait ? 'span' : 'a', 'doc'); if (!m.wait) { a.href = src + (/\.pdf$/i.test(f.name) ? '' : '&dl=1'); if (/\.pdf$/i.test(f.name)) a.target = '_blank'; }
    const x = (f.name.split('.').pop() || '').slice(0, 4).toUpperCase(), t = el('span', 't');
    t.append(el('strong', '', f.name), el('small', '', kb(f.size))); a.append(el('i', 'x-' + x.toLowerCase(), x), t); if (!m.wait) a.append(ico('download'));
    return a;
  }
  let playing = null;
  function player(src, f) {
    const w = el('span', 'voice'), b = el('button', '', '▶'), bar = el('span', 'bar'), fill = el('i'), t = el('small', '', mmss(f.dur || 0));
    const a = new Audio(); a.preload = 'none'; a.src = src; b.type = 'button'; b.setAttribute('aria-label', 'Nghe'); bar.append(fill);
    const len = () => (isFinite(a.duration) && a.duration ? a.duration : f.dur || 1);
    b.addEventListener('click', () => { if (a.paused) { if (playing && playing !== a) playing.pause(); playing = a; a.play().catch(() => toast('Máy này không phát được đoạn ghi âm.')); } else a.pause(); });
    a.addEventListener('play', () => { b.textContent = '❚❚'; }); a.addEventListener('pause', () => { b.textContent = '▶'; });
    a.addEventListener('timeupdate', () => { fill.style.width = Math.min(100, a.currentTime / len() * 100) + '%'; t.textContent = mmss(a.currentTime); });
    a.addEventListener('ended', () => { fill.style.width = 0; t.textContent = mmss(len()); });
    bar.addEventListener('click', (e) => { const r = bar.getBoundingClientRect(); try { a.currentTime = (e.clientX - r.left) / r.width * len(); } catch (x) { /* chưa tải xong */ } });
    w.append(b, bar, t); return w;
  }
  function msgNode(m, first, lastOf) {
    if (m.kind === 'sys') { const s = el('div', 'zl-sys'); s.append(el('span', '', (m.me ? 'Bạn' : m.user) + ' ' + m.body)); return s; }
    const w = el('div', 'zl-m ' + (m.me ? 'me' : 'other') + (first ? ' first' : '') + (lastOf ? ' last' : '')); if (!m.wait) w.dataset.id = m.id;
    if (!m.me) { const f = el('button', 'who'); f.type = 'button'; if (first) { f.append(face(m.u)); f.title = m.user; f.addEventListener('click', () => profile(m.u)); } w.append(f); }
    const col = el('div', 'col'), big = !m.gone && !m.file && !m.reply && emojiOnly(m.body);
    const b = el('div', 'bub' + (m.gone ? ' gone' : '') + (big ? ' big' : '') + (m.file && ['image', 'video'].includes(m.file.type) && !m.body && !m.reply ? ' media' : ''));
    if (!m.me && first && cur && cur.kind !== 'dm') b.append(el('span', 'nm', m.user));
    if (m.gone) b.append(el('span', 'tx', 'Tin nhắn đã được thu hồi'));
    else {
      if (m.reply) { const q = el('button', 'qt'); q.type = 'button'; q.append(el('b', '', m.reply.user), el('span', '', m.reply.body)); q.addEventListener('click', () => jump(m.reply.id)); b.append(q); }
      if (m.file) b.append(fileNode(m));
      if (m.body) { const t = el('span', 'tx'); rich(t, m.body); b.append(t); }
    }
    if (lastOf && !m.wait) b.append(el('small', 'tm', hm(m.at)));
    if (m.reacts && m.reacts.length) {
      const r = el('button', 'rx'); r.type = 'button';
      [...new Set(m.reacts.map((x) => x.e))].slice(0, 3).forEach((e) => r.append(el('span', '', e)));
      if (m.reacts.length > 1) r.append(el('em', '', m.reacts.length));
      r.title = m.reacts.map((x) => x.n + ' ' + x.e).join('\n');
      r.addEventListener('click', () => dialog('Cảm xúc', m.reacts.map((x) => { const l = el('div', 'zl-row'); l.append(face(x.u), el('span', 't', x.n), el('span', 'e', x.e)); return l; })));
      b.append(r); w.classList.add('has-rx');
    }
    const line = el('div', 'line'); line.append(b);
    if (!m.wait) {
      const tools = el('div', 'tools');
      if (!m.gone) { const q = btn('', '', () => setQuote(m)); q.textContent = '↩'; q.title = 'Trả lời'; const e = btn('', '', () => reactBar(m, e)); e.textContent = '☺'; e.title = 'Thả cảm xúc'; tools.append(q, e); }
      const o = btn('', '', () => { const r = o.getBoundingClientRect(); msgMenu(m, r.left, r.bottom); }, 'more'); o.title = 'Thêm'; tools.append(o); line.append(tools);
      hold(b, (x, y) => msgMenu(m, x, y));
    }
    col.append(line);
    if (m.wait) {
      const s = el('small', 'st' + (m.fail ? ' bad' : ''), m.fail ? 'Chưa gửi được: ' + m.fail + ' ' : m.pct ? 'Đang gửi ' + m.pct + '%' : 'Đang gửi…');
      if (m.fail) s.append(btn('', 'Gửi lại', () => { m.fail = ''; draw(); push(m); }), btn('', 'Xoá', () => { pending = pending.filter((p) => p !== m); draw(); }));
      col.append(s);
    }
    w.append(col); return w;
  }
  /** Giữ ngón tay (điện thoại) hoặc bấm chuột phải để mở menu. */
  function hold(n, fn) {
    let t = 0, x = 0, y = 0;
    n.addEventListener('touchstart', (e) => { x = e.touches[0].clientX; y = e.touches[0].clientY; clearTimeout(t); t = setTimeout(() => { t = 0; if (navigator.vibrate) navigator.vibrate(15); fn(x, y); }, 420); }, { passive: true });
    n.addEventListener('touchmove', (e) => { if (Math.hypot(e.touches[0].clientX - x, e.touches[0].clientY - y) > 10) clearTimeout(t); }, { passive: true });
    n.addEventListener('touchend', (e) => { if (!t && e.cancelable) e.preventDefault(); clearTimeout(t); t = 1; });
    n.addEventListener('contextmenu', (e) => { e.preventDefault(); if (!touch.matches) fn(e.clientX, e.clientY); });
  }

  /** Ai đã xem / đã nhận mà chưa xem / chưa nhận tin này. */
  function reach(m) {
    const r = { seen: [], got: [], none: [] };
    (state.readers || []).forEach(([u, seen, got]) => { if (u !== m.u) r[seen >= m.id ? 'seen' : got >= m.id ? 'got' : 'none'].push(u); }); return r;
  }
  const tick = (k) => { const t = el('i', 'tick ' + k, k ? '✓✓' : '✓'); return t; };
  function whoSaw(m) {
    const r = reach(m), out = [], sec = (t, k, us) => { if (!us.length) return; const h = el('h4'); h.append(tick(k), t + ' (' + us.length + ')'); out.push(h, ...us.map((u) => { const b = personRow(u); b.addEventListener('click', () => profile(u)); return b; })); };
    sec('Đã xem', 'seen', r.seen); sec('Đã nhận, chưa xem', 'got', r.got); sec('Chưa nhận', '', r.none);
    dialog('Tình trạng tin nhắn', out.length ? out : [el('p', '', 'Cuộc trò chuyện chưa có thành viên khác.')]);
  }

  /** Vẽ lại phần thay đổi: tin nào không đổi thì giữ nguyên (video đang phát không bị ngắt). */
  function draw() {
    const all = [...msgs.values()].sort((a, b) => a.id - b.id).concat(pending);
    const want = [];
    const put = (key, sig, make) => { let n = nodes.get(key); if (!n || n.sig !== sig) { n = { sig, node: make() }; nodes.set(key, n); } want.push(n.node); };
    if (!all.length) put('none', '', () => { const d = el('div', 'zl-hello'); if (cur) d.append(roomAva(cur, 'xl'), el('strong', '', cur.title), el('small', '', 'Hãy gửi lời chào để bắt đầu cuộc trò chuyện.')); return d; });
    if (more) put('more', '', () => { const p = el('p', 'zl-none'); p.append(btn('btn-ghost sm', 'Xem tin cũ hơn', older)); return p; });
    all.forEach((m, i) => {
      const a = all[i - 1], z = all[i + 1], same = (p, q) => p && q && p.u === q.u && p.kind !== 'sys' && q.kind !== 'sys' && day(p.at) === day(q.at) && Math.abs(q.at - p.at) < 300;
      if (!a || day(a.at) !== day(m.at)) put('d' + day(m.at), dayName(m.at), () => { const s = el('div', 'zl-sys day'); s.append(el('span', '', dayName(m.at))); return s; });
      if (m.id === newFrom) put('new', '', () => { const s = el('div', 'zl-newmark'); s.append(el('span', '', 'Tin nhắn mới')); return s; });
      const f = !same(a, m) || m.id === newFrom, l = !same(m, z) || (z && z.id === newFrom);
      put(m.wait ? m.cid : m.id, JSON.stringify([m, f, l]), () => msgNode(m, f, l));
    });
    const end = [...msgs.values()].reduce((x, m) => (m.kind !== 'sys' && (!x || m.id > x.id) ? m : x), null);
    if (end && !pending.length && state.readers) {
      const { seen, got, none } = reach(end), all = seen.length + got.length + none.length;
      if ((seen.length && !cur?.kind.startsWith('dm')) || end.me) put('seen', JSON.stringify([seen, got, none, end.id, end.me]), () => {
        const s = el('button', 'zl-seen'); s.type = 'button';
        if (cur && cur.kind === 'dm') s.append(tick(seen.length ? 'seen' : got.length ? 'got' : ''), seen.length ? 'Đã xem' : got.length ? 'Đã nhận, chưa xem' : 'Đã gửi, chưa nhận');
        else {
          if (seen.length) { s.append(tick('seen'), 'Đã xem '); seen.slice(0, 5).forEach((u) => { const f = face(u); f.title = nameOf(u); s.append(f); }); if (seen.length > 5) s.append('+' + (seen.length - 5)); if (end.me && seen.length < all) s.append(' · ' + (all - seen.length) + ' chưa xem'); }
          else s.append(tick(got.length ? 'got' : ''), got.length ? 'Đã nhận ' + got.length + '/' + all + ', chưa ai xem' : 'Đã gửi, chưa ai nhận');
        }
        s.addEventListener('click', () => whoSaw(end)); return s;
      });
    }
    const keep = new Set(want);
    [...box.childNodes].forEach((n) => { if (!keep.has(n)) n.remove(); });
    let at = box.firstChild;
    want.forEach((n) => { if (n === at) at = at.nextSibling; else box.insertBefore(n, at); });
  }
  const atEnd = () => box.scrollHeight - box.scrollTop - box.clientHeight < 120;
  let stick = true;
  const keepDown = () => { if (stick) box.scrollTop = box.scrollHeight; };
  function redraw(fresh = 0, force = false) {
    const end = force || atEnd();
    draw();
    if (end) { box.scrollTop = box.scrollHeight; missed = 0; } else missed += fresh;
    showDown();
  }
  function showDown() { down.hidden = atEnd(); if (down.hidden) missed = 0; const b = $('b', down); b.hidden = !missed; b.textContent = missed; }
  let loadingOld = false;
  box.addEventListener('scroll', () => { stick = atEnd(); showDown(); if (more && box.scrollTop < 80) older(); });
  down.addEventListener('click', () => { box.scrollTo({ top: box.scrollHeight, behavior: 'smooth' }); });
  async function older(to = 0) {
    if (loadingOld || !msgs.size) return;
    loadingOld = true; const g = gen;
    const j = await run(call({ a: 'older', room, before: Math.min(...msgs.keys()), to: typeof to === 'number' ? to : 0 }));
    loadingOld = false;
    if (!j || g !== gen) return;
    more = j.more; const h = box.scrollHeight, y = box.scrollTop;
    j.messages.forEach((m) => msgs.set(m.id, m)); draw(); box.scrollTop = y + box.scrollHeight - h;
  }
  async function jump(id) {
    if (msgs.size && !msgs.has(id) && id < Math.min(...msgs.keys())) await older(id);
    const n = $('[data-id="' + id + '"]', box);
    if (!n) { toast('Tin này không còn hiển thị.'); return; }
    n.scrollIntoView({ block: 'center' }); n.classList.remove('flash'); void n.offsetWidth; n.classList.add('flash');
  }
  $('[data-pin-go]').addEventListener('click', () => jump(+$('[data-pin]').dataset.id));
  $('[data-pin-off]').addEventListener('click', async () => { if (await run(act('unpin', { room }))) poll(); });

  // ================= Hỏi tin mới =================
  let busy = false, fails = 0, timer, idle = Date.now();
  ['pointerdown', 'keydown', 'pointermove'].forEach((t) => addEventListener(t, () => { idle = Date.now(); }, { passive: true }));
  async function poll() {
    clearTimeout(timer);
    if (!document.hidden && room && cur && !busy && box.querySelector('.zl-m, .zl-hello, .zl-sys')) {
      busy = true; const g = gen;
      try {
        const j = await call({ a: 'messages', room, after: Math.max(0, ...msgs.keys()), v: ver });
        if (g === gen) { const n = take(j); redraw(n); if (j.messages.length) loadRooms(); }
        if (fails >= 3) toast('Đã kết nối lại.');
        fails = 0;
      } catch (e) { if (++fails === 3) toast('Mất kết nối chat, đang thử lại… (' + e.message + ')'); } finally { busy = false; }
    }
    clearTimeout(timer); timer = setTimeout(poll, fails > 2 ? 10000 : Date.now() - idle > 60000 ? 5000 : 2500);
  }
  // Ẩn / rời trang hoặc đổi phòng: báo máy chủ để tin mới hiện thành thông báo; quay lại thì tải tin ngay
  function leave() { const fd = new FormData(); fd.append('a', 'leave'); fd.append('room', room); fd.append('_csrf', csrf); navigator.sendBeacon(api, fd); }
  addEventListener('pagehide', () => { saveDraft(); if (room) leave(); });
  document.addEventListener('visibilitychange', () => { if (document.hidden) { saveDraft(); if (room) leave(); } else { poll(); loadRooms(); } });
  setInterval(() => { if (!document.hidden) loadRooms(); }, 10000);

  // ================= Gửi tin =================
  const typed = () => input.value.trim() || atts.length;
  function grow() { input.style.height = 'auto'; input.style.height = Math.min(140, input.scrollHeight) + 'px'; form.classList.toggle('has', !!typed()); }
  let typeAt = 0;
  input.addEventListener('input', () => {
    grow(); mention();
    if (input.value.trim() && Date.now() - typeAt > 3500 && room) { typeAt = Date.now(); act('typing', { room }).catch(() => {}); }
  });
  input.addEventListener('keydown', (e) => {
    if (!mentionBox.hidden) {
      const it = $$('button', mentionBox), i = it.findIndex((b) => b.classList.contains('on'));
      if (e.key === 'ArrowDown' || e.key === 'ArrowUp') { e.preventDefault(); it[i].classList.remove('on'); const n = it[(i + (e.key === 'ArrowDown' ? 1 : it.length - 1)) % it.length]; n.classList.add('on'); n.scrollIntoView({ block: 'nearest' }); return; }
      if ((e.key === 'Enter' && !e.isComposing) || e.key === 'Tab') { e.preventDefault(); it[i].click(); return; }
      if (e.key === 'Escape') { mentionBox.hidden = true; return; }
    }
    if (e.key === 'Enter' && !e.shiftKey && !e.isComposing && e.keyCode !== 229 && !touch.matches) { e.preventDefault(); form.requestSubmit(); }
    if (e.key === 'Escape') setQuote(null);
  });
  const uid = () => Date.now().toString(36) + Math.random().toString(36).slice(2, 10);
  function queue(body, file, extra = {}) {
    const type = !file ? '' : extra.voice ? 'voice' : /^image\/(jpeg|png|gif|webp)$/.test(file.type) ? 'image' : /^video\/(mp4|webm|quicktime)$/.test(file.type) ? 'video' : 'file';
    const p = { wait: true, cid: uid(), u: boot.me, me: true, kind: 'text', body, at: now(), room, blob: file || null, reply: quote ? { id: quote.id, user: quote.user, body: quote.body || label(quote) } : null };
    if (file) { p.src = URL.createObjectURL(file); p.file = { name: file.name, size: file.size, type, w: extra.w || 0, h: extra.h || 0, dur: extra.dur || 0 }; }
    pending.push(p); return p;
  }
  const label = (m) => (m.file ? { image: '[Hình ảnh]', video: '[Video]', voice: '[Tin nhắn thoại]' }[m.file.type] || '[Tệp] ' + m.file.name : m.body);
  let line = Promise.resolve();
  /** Gửi lần lượt để giữ đúng thứ tự. */
  function push(p) { line = line.then(() => send(p)); return line; }
  function send(p) {
    return new Promise((done) => {
      const fd = new FormData(), at = p.room, g = gen;
      Object.entries({ a: 'send', room: at, body: p.body, cid: p.cid, reply: p.reply ? p.reply.id : 0, after: at === room ? Math.max(0, ...msgs.keys()) : 0, v: ver, _csrf: csrf }).forEach(([k, v]) => fd.append(k, v));
      if (p.blob) { fd.append('file', p.blob, p.file.name); if (p.file.type === 'voice') { fd.append('voice', 1); fd.append('dur', p.file.dur); } }
      const x = new XMLHttpRequest(); x.open('POST', api + '&a=send'); x.setRequestHeader('X-CSRF-Token', csrf); x.timeout = 300000;
      if (p.blob) x.upload.addEventListener('progress', (e) => { const n = Math.round(e.loaded / e.total * 100); if (n - (p.pct || 0) >= 10 && n < 100) { p.pct = n; if (g === gen) { const s = nodes.get(p.cid); const t = s && s.node.querySelector('.st'); if (t) t.textContent = 'Đang gửi ' + n + '%'; } } });
      const bad = (t) => { p.fail = t; if (g === gen) redraw(0, true); else toast('Có tin chưa gửi được: ' + t); done(); };
      x.onerror = () => bad('mất mạng.'); x.ontimeout = () => bad('mạng quá chậm.');
      x.onload = () => {
        let j; try { j = JSON.parse(x.responseText); } catch (e) { j = { error: 'máy chủ trả lời không hợp lệ.' }; }
        if (x.status >= 400 || j.error) return bad((j.error || 'Lỗi ' + x.status) + '.');
        if (g === gen) { newFrom = 0; pending = pending.filter((q) => q !== p); take(j); redraw(0, true); }
        loadRooms(); done();
      };
      x.send(fd);
    });
  }
  form.addEventListener('submit', (e) => {
    e.preventDefault();
    if (!room || !cur) return;
    let body = input.value.trim();
    Object.keys(picks).sort((a, b) => b.length - a.length).forEach((n) => { body = body.split(n).join('@' + picks[n]); });
    if (!body && !atts.length) body = '👍';
    const out = atts.map((a) => queue('', a.file, a));
    if (body) { if (out.length === 1 && out[0].file.type === 'image') out[0].body = body; else out.push(queue(body)); }
    out.slice(1).forEach((p) => { p.reply = null; });
    input.value = ''; picks = {}; store.set('ka_nhap_' + boot.me + room, ''); setAtts([]); setQuote(null); grow(); emoPanel(false); mentionBox.hidden = true;
    redraw(0, true); out.forEach(push);
    input.focus();
  });
  function setQuote(m) {
    quote = m; const q = $('[data-quote]'); q.hidden = !m;
    if (m) { $('b', q).textContent = 'Trả lời ' + (m.me ? 'chính mình' : m.user); $('small', q).textContent = m.body || label(m); input.focus(); }
  }
  $('[data-quote-off]').addEventListener('click', () => setQuote(null));

  // ---- Ảnh, tệp: chọn, dán (Ctrl+V), kéo thả ----
  /** Ảnh chụp nặng: thu nhỏ trước khi gửi cho nhanh (GIF và tệp khác giữ nguyên). */
  async function shrink(f) {
    if (!/^image\/(jpeg|png|webp)$/.test(f.type)) return { file: f };
    try {
      const b = await createImageBitmap(f, { imageOrientation: 'from-image' }), k = Math.min(1, 2048 / Math.max(b.width, b.height));
      if (k === 1 && f.size < 700000) return { file: f, w: b.width, h: b.height };
      const c = el('canvas'); c.width = Math.round(b.width * k); c.height = Math.round(b.height * k);
      const x = c.getContext('2d'); x.fillStyle = '#fff'; x.fillRect(0, 0, c.width, c.height); x.drawImage(b, 0, 0, c.width, c.height);
      const o = await new Promise((r) => c.toBlob(r, 'image/jpeg', 0.87));
      return o && o.size < f.size ? { file: new File([o], f.name.replace(/\.\w+$/, '') + '.jpg', { type: 'image/jpeg' }), w: c.width, h: c.height } : { file: f, w: b.width, h: b.height };
    } catch (e) { return { file: f }; }
  }
  async function add(files) {
    const g = gen;
    for (const f of files) {
      if (atts.length >= 10) { toast('Mỗi lần gửi tối đa 10 tệp.'); break; }
      const a = await shrink(f);
      if (g !== gen) return;
      if (a.file.size > boot.max) { toast(f.name + ' lớn hơn ' + kb(boot.max) + ', không gửi được.'); continue; }
      setAtts(atts.concat({ ...a, src: /^image\//.test(a.file.type) ? URL.createObjectURL(a.file) : '' }));
    }
    input.focus();
  }
  function setAtts(l) {
    atts.filter((a) => a.src && !l.includes(a)).forEach((a) => URL.revokeObjectURL(a.src));
    atts = l; const w = $('[data-atts]'); w.hidden = !l.length; w.replaceChildren();
    l.forEach((a) => {
      const s = el('span', 'att'); if (a.src) { const i = el('img'); i.src = a.src; i.alt = ''; s.append(i); } else s.append(ico('file'), el('small', '', a.file.name));
      const x = btn('', '×', () => setAtts(atts.filter((b) => b !== a))); x.setAttribute('aria-label', 'Bỏ ' + a.file.name); s.append(x); w.append(s);
    });
    grow();
  }
  $$('[data-pick]').forEach((i) => i.addEventListener('change', () => { add([...i.files]); i.value = ''; }));
  input.addEventListener('paste', (e) => { const f = [...(e.clipboardData ? e.clipboardData.files : [])]; if (f.length) { e.preventDefault(); add(f.map((x, i) => (x.name && x.name !== 'image.png' ? x : new File([x], 'anh-' + Date.now() + i + '.png', { type: x.type })))); } });
  const drop = $('[data-drop]'); let depth = 0;
  const hasFiles = (e) => e.dataTransfer && [...e.dataTransfer.types].includes('Files');
  mid.addEventListener('dragenter', (e) => { if (hasFiles(e)) { e.preventDefault(); depth++; drop.hidden = false; } });
  mid.addEventListener('dragover', (e) => { if (hasFiles(e)) e.preventDefault(); });
  mid.addEventListener('dragleave', () => { if (--depth <= 0) { depth = 0; drop.hidden = true; } });
  mid.addEventListener('drop', (e) => { if (!hasFiles(e)) return; e.preventDefault(); depth = 0; drop.hidden = true; add([...e.dataTransfer.files]); });

  // ---- Ghi âm ----
  const rec = $('[data-rec]'); let mr = null, recT = 0, recOn = 0;
  $('[data-voice]').addEventListener('click', async () => {
    if (mr) return;
    if (!navigator.mediaDevices || !window.MediaRecorder) { toast('Trình duyệt này chưa ghi âm được. Mở bằng Chrome hoặc Safari mới.'); return; }
    const g = gen;
    let s; try { s = await navigator.mediaDevices.getUserMedia({ audio: true }); } catch (e) { toast('Chưa có quyền dùng micro. Cho phép micro rồi bấm lại.'); return; }
    if (g !== gen || mr) { s.getTracks().forEach((t) => t.stop()); return; }
    const type = ['audio/mp4;codecs=mp4a.40.2', 'audio/webm;codecs=opus', 'audio/mp4', 'audio/webm'].find((t) => MediaRecorder.isTypeSupported(t)) || '';
    const parts = []; const r = mr = new MediaRecorder(s, type ? { mimeType: type } : {}); recOn = Date.now(); r.send = false;
    r.ondataavailable = (e) => { if (e.data.size) parts.push(e.data); };
    r.onstop = () => {
      s.getTracks().forEach((t) => t.stop());
      const dur = Math.round((r.end - recOn) / 1000);
      if (!r.send || g !== gen) return;
      if (dur < 1 || !parts.length) { toast('Ghi âm quá ngắn.'); return; }
      const mp4 = (r.mimeType || type).includes('mp4');
      const f = new File(parts, 'ghi-am-' + dur + 's.' + (mp4 ? 'm4a' : 'webm'), { type: mp4 ? 'audio/mp4' : 'audio/webm' });
      const p = queue('', f, { voice: true, dur }); setQuote(null); redraw(0, true); push(p);
    };
    r.start(1000); rec.hidden = false; form.hidden = true;
    recT = setInterval(() => { const d = (Date.now() - recOn) / 1000; $('[data-rec-t]').textContent = mmss(d); if (d > 300) stopRec(true); }, 250);
    $('[data-rec-t]').textContent = '0:00';
  });
  function stopRec(send) { if (!mr) return; const r = mr; mr = null; clearInterval(recT); rec.hidden = true; form.hidden = false; r.send = send; r.end = Date.now(); if (r.state !== 'inactive') r.stop(); }
  $('[data-rec-ok]').addEventListener('click', () => stopRec(true));
  $('[data-rec-x]').addEventListener('click', () => stopRec(false));

  // ---- @nhắc tên ----
  const mentionBox = $('[data-mention]'); let memberCache = {};
  async function membersOf(id) { return (memberCache[id] ||= call({ a: 'info', room: id }).then((j) => j.members).catch(() => { delete memberCache[id]; return []; })); }
  async function mention() {
    const m = input.value.slice(0, input.selectionStart).match(/(?:^|\s)@([^\s@]*(?: [^\s@]*)?)$/);
    if (!m || !cur || cur.kind === 'dm') { mentionBox.hidden = true; return; }
    const id = room, q = fold(m[1]), us = (await membersOf(id)).filter((u) => u !== boot.me && people[u] && (!q || fold(people[u].name).split(/\s+/).some((w, i, a) => a.slice(i).join(' ').startsWith(q))));
    if (id !== room) return;
    const add1 = (key, name, node) => { node.addEventListener('click', () => {
      const at = input.selectionStart, s = input.value.slice(0, at).replace(/@[^@]*$/, ''); picks['@' + name] = key;
      input.value = s + '@' + name + ' ' + input.value.slice(at); const c = (s + '@' + name + ' ').length; mentionBox.hidden = true; input.focus(); input.setSelectionRange(c, c); grow();
    }); mentionBox.append(node); };
    mentionBox.replaceChildren();
    if (!q || 'tat ca'.startsWith(q)) { const b = el('button', 'zl-row'); b.type = 'button'; const a = el('span', 'zl-ava ico-ava all', '@'); b.append(a, el('span', 't', 'Báo cho cả nhóm')); add1('all', 'Tất cả', b); }
    us.slice(0, 20).forEach((u) => add1(u, people[u].name, personRow(u)));
    mentionBox.style.bottom = form.offsetHeight + ($('[data-quote]').offsetHeight || 0) + ($('[data-atts]').offsetHeight || 0) + 6 + 'px'; mentionBox.hidden = !mentionBox.children.length; if (!mentionBox.hidden) mentionBox.firstChild.classList.add('on');
  }

  // ---- Bảng biểu tượng ----
  const EMO = '😀 😁 😂 🤣 😊 😍 🥰 😘 😎 🤩 🤗 🤔 🤨 😐 😴 😪 😮 😲 😳 🥺 😢 😭 😤 😡 🤯 😱 😰 😅 😆 😉 😋 😜 🤪 😇 🥳 🤓 🤒 🤧 😷 🙄 😏 🤐 🤫 🤭 👍 👎 👌 ✌️ 🤞 🤝 👏 🙏 💪 👋 🤙 👉 👈 👆 👇 ☝️ ✊ 👊 🙌 🫶 ❤️ 🧡 💛 💚 💙 💜 🖤 💔 💕 💯 🔥 ⭐ ✨ 🎉 🎊 🎁 🎂 🌹 🌸 🌿 ☀️ 🌧️ ⚡ ☕ 🍵 🍻 🍜 🍚 🍰 🍎 🚀 📦 🚚 🛒 💰 💵 📈 📉 📌 📎 📅 ⏰ 📞 📸 🎥 💡 ✅ ❌ ❗ ❓ ⚠️ 🆗 🆕 🔔'.split(' ');
  const emo = el('div', 'zl-emo'); emo.hidden = true; EMO.forEach((x) => emo.append((() => { const b = el('button', '', x); b.type = 'button'; b.addEventListener('click', () => { const a = input.selectionStart, z = input.selectionEnd; input.setRangeText(x, a, z, 'end'); grow(); if (!touch.matches) input.focus(); }); return b; })())); mid.append(emo);
  function emoPanel(on) { emo.style.bottom = form.offsetHeight + 6 + 'px'; emo.hidden = !on; }
  $('[data-emo]').addEventListener('click', (e) => { e.stopPropagation(); if (touch.matches) input.blur(); emoPanel(emo.hidden); });
  document.addEventListener('pointerdown', (e) => { if (!emo.hidden && !e.target.closest('.zl-emo, [data-emo], .zl-input')) emoPanel(false); if (pop && !pop.contains(e.target)) shut(); });

  // ================= Menu, cảm xúc =================
  let pop = null;
  function shut() { if (pop) pop.remove(); pop = null; }
  function menu(items, x, y, top) {
    shut(); pop = el('div', 'zl-menu'); if (top) pop.append(top);
    items.filter(Boolean).forEach(([t, i, fn, cls]) => pop.append(btn(cls || '', t, () => { shut(); fn(); }, i)));
    root.append(pop); place(x, y);
  }
  function place(x, y) { const r = pop.getBoundingClientRect(), z = pop.currentCSSZoom || 1; pop.style.left = Math.max(8, Math.min(x, innerWidth - r.width - 8)) / z + 'px'; pop.style.top = Math.max(8, Math.min(y, innerHeight - r.height - 8)) / z + 'px'; }
  addEventListener('keydown', (e) => { if (e.key === 'Escape') shut(); });
  function faces(m) {
    const w = el('div', 'zl-react'), mine = (m.reacts.find((x) => x.u === boot.me) || {}).e;
    boot.emojis.forEach((e) => { const b = btn(mine === e ? 'on' : '', '', async () => { shut(); if (await run(act('react', { m: m.id, e: mine === e ? '' : e }))) poll(); }); b.textContent = e; w.append(b); });
    return w;
  }
  function reactBar(m, at) { shut(); pop = el('div', 'zl-menu flat'); pop.append(faces(m)); root.append(pop); const r = at.getBoundingClientRect(); place(r.left - 120, r.top - 58); }
  function msgMenu(m, x, y) {
    const own = m.me && now() - m.at < boot.recall * 3600, text = m.body;
    menu([
      !m.gone && ['Trả lời', 'chat', () => setQuote(m)],
      !m.gone && ['Chuyển tiếp', 'arrow-right', () => forward(m)],
      !m.gone && m.me && ['Ai đã xem', 'eye', () => whoSaw(m)],
      text && ['Sao chép', 'file', () => copy(readable(text), 'Đã chép tin nhắn.')],
      m.file && ['Tải về', 'download', () => { location.href = m.file.url + '&dl=1'; }],
      !m.gone && ['Ghim tin nhắn', 'pushpin', async () => { if (await run(act('pin', { m: m.id }))) poll(); }],
      !m.gone && boot.tasks && ['Tạo công việc', 'assign', () => { window.open('/?p=ql&e=tasks&new=1&' + new URLSearchParams({ title: readable(text || label(m)).slice(0, 180), back: '/?p=chat&room=' + room }), '_blank'); }],
      !m.gone && (own || (boot.admin && !m.me && cur.kind !== 'dm')) && ['Thu hồi với mọi người', 'refresh', () => ask('Thu hồi tin nhắn này?', 'Mọi người trong cuộc trò chuyện sẽ không xem được nội dung nữa.', 'Thu hồi', async () => { if (await run(act('recall', { m: m.id }))) poll(); }), 'red'],
      ['Xoá ở phía tôi', 'trash', async () => { if (await run(act('hide', { m: m.id }))) { msgs.delete(m.id); redraw(); loadRooms(); } }, 'red'],
    ], x, y, m.gone ? null : faces(m));
  }
  const readable = (t) => t.replace(/(?<![\w@])@([A-Za-z0-9_.-]{2,64})/g, (a, u) => (u === 'all' ? '@Tất cả' : people[u] ? '@' + people[u].name : a));
  async function copy(t, ok) {
    try { await navigator.clipboard.writeText(t); toast(ok); } catch (e) { toast('Trình duyệt không cho chép tự động.'); }
  }

  // ================= Hộp thoại =================
  const dlg = $('[data-dlg]');
  function dialog(title, body, foot) {
    dlg.replaceChildren(); const h = el('header'); h.append(el('strong', '', title), btn('zl-ib', '', () => dlg.close(), 'x'));
    const b = el('div', 'body'); b.append(...body); dlg.append(h, b); if (foot) { const f = el('footer'); f.append(...foot); dlg.append(f); }
    if (!dlg.open) dlg.showModal(); return dlg;
  }
  $$('dialog.zl-dlg').forEach((d) => d.addEventListener('click', (e) => { if (e.target === d) d.close(); }));
  function ask(title, text, yes, fn) { dialog(title, [el('p', '', text)], [btn('btn-ghost sm', 'Không', () => dlg.close()), btn('btn-gold sm', yes, () => { dlg.close(); fn(); })]); }
  /** Danh sách chọn nhiều người (và phòng). Trả về hàm lấy lựa chọn. */
  function chooser(rows) {
    const q = el('input', 'zl-q'); q.type = 'search'; q.placeholder = 'Tìm theo tên'; const w = el('div', 'zl-pick'), on = new Set();
    rows.forEach((r) => { const l = el('label', 'zl-row'), c = el('input'); c.type = 'checkbox'; c.addEventListener('change', () => { if (c.checked) on.add(r.key); else on.delete(r.key); });
      const t = el('span', 't'); t.append(el('strong', '', r.name)); if (r.sub) t.append(el('small', '', r.sub)); l.append(c, r.ava, t); l.dataset.n = fold(r.name + ' ' + (r.sub || '')); w.append(l); });
    if (!rows.length) w.append(el('p', 'zl-none', 'Không còn ai để chọn.'));
    q.addEventListener('input', () => { const k = fold(q.value.trim()); $$('label', w).forEach((l) => { l.hidden = !l.dataset.n.includes(k); }); });
    return { nodes: [q, w], get: () => [...on] };
  }
  const staff = (skip) => Object.keys(people).filter((u) => people[u].on && !skip.includes(u)).map((u) => ({ key: u, name: people[u].name, sub: [people[u].role, people[u].dept].filter(Boolean).join(' · '), ava: face(u) }));
  $('[data-new-group]').addEventListener('click', () => {
    const n = el('input', 'zl-q'); n.placeholder = 'Tên nhóm (VD: Dự án Tết 2027)'; n.maxLength = 120; const c = chooser(staff([boot.me]));
    dialog('Tạo nhóm', [n, ...c.nodes], [btn('btn-gold', 'Tạo nhóm', async () => {
      if (!n.value.trim()) { n.focus(); toast('Nhập tên nhóm.'); return; }
      if (!c.get().length) { toast('Chọn ít nhất một người.'); return; }
      const j = await run(act('group', { name: n.value.trim(), members: c.get() })); if (j) { dlg.close(); await loadRooms(); open(j.room); }
    })]); n.focus();
  });
  function forward(m) {
    const rs = rooms.map((r) => ({ key: 'r' + r.id, name: r.title, ava: roomAva(r) })), have = rooms.map((r) => r.other).filter(Boolean);
    const c = chooser(rs.concat(staff([boot.me, ...have]).map((s) => ({ ...s, key: 'u' + s.key }))));
    dialog('Chuyển tiếp tới', c.nodes, [btn('btn-gold', 'Chuyển', async () => {
      const k = c.get(); if (!k.length) { toast('Chọn nơi muốn chuyển tới.'); return; }
      const j = await run(act('forward', { m: m.id, rooms: k.filter((x) => x[0] === 'r').map((x) => x.slice(1)), users: k.filter((x) => x[0] === 'u').map((x) => x.slice(1)) }));
      if (j) { dlg.close(); toast('Đã chuyển tới ' + j.n + ' cuộc trò chuyện.'); poll(); loadRooms(); }
    })]);
  }
  function profile(u) {
    const p = people[u]; if (!p) return;
    const w = el('div', 'zl-card'); w.append(face(u, 'xl'), el('strong', '', p.name), el('small', '', [p.role, p.dept].filter(Boolean).join(' · ')), el('small', online.has(u) ? 'ok' : '', status(u)));
    if (u === boot.me) w.firstChild.replaceWith(camera(face(u, 'xl'), 'Đổi ảnh đại diện', () => { dlg.close(); myPhoto(); }));
    const link = el('a', 'btn-ghost sm', 'Xem hồ sơ'); link.href = '/?p=ho-so&u=' + encodeURIComponent(u);
    dialog('Thông tin', [w], u === boot.me ? [link, btn('btn-gold sm', 'Đổi ảnh', () => { dlg.close(); myPhoto(); })] : [link, btn('btn-gold sm', 'Nhắn riêng', () => { dlg.close(); talk(u); })]);
  }
  /** Xem ảnh lớn, bấm trái / phải để sang ảnh khác trong cuộc trò chuyện. */
  function viewer(id, pics) {
    const all = pics || [...msgs.values()].filter((m) => m.file && m.file.type === 'image' && !m.gone).sort((a, b) => a.id - b.id).map((m) => ({ id: m.id, ...m.file, user: m.user, at: m.at }));
    if (boot.frame) { tell('pics', { pics: all.map((p) => ({ id: p.id, url: p.url, name: p.name, cap: p.user + ' · ' + hm(p.at) + ' ' + dayName(p.at) })), id }); return; }
    pics = all; let i = pics.findIndex((p) => p.id === id); if (i < 0) return;
    const d = el('dialog', 'zl-view'), im = el('img'), cap = el('span'), dl = el('a', 'zl-ib'); dl.append(ico('download')); dl.title = 'Tải về';
    const show = () => { const p = pics[i]; im.src = p.url; im.alt = p.name; cap.textContent = p.user + ' · ' + hm(p.at) + ' ' + dayName(p.at); dl.href = p.url + '&dl=1'; prev.hidden = i === 0; next.hidden = i === pics.length - 1; };
    const prev = btn('zl-ib pv', '', () => { i--; show(); }, 'arrow-left'), next = btn('zl-ib nx', '', () => { i++; show(); }, 'arrow-right');
    const h = el('header'); h.append(cap, dl, btn('zl-ib', '', () => d.close(), 'x'));
    d.append(h, im, prev, next); d.addEventListener('click', (e) => { if (e.target === d) d.close(); }); d.addEventListener('close', () => d.remove());
    d.addEventListener('keydown', (e) => { if (e.key === 'ArrowLeft' && i > 0) { i--; show(); } if (e.key === 'ArrowRight' && i < pics.length - 1) { i++; show(); } });
    let sx = 0; im.addEventListener('touchstart', (e) => { sx = e.touches[0].clientX; }, { passive: true }); im.addEventListener('touchend', (e) => { const x = e.changedTouches[0].clientX - sx; if (x > 60 && i > 0) { i--; show(); } else if (x < -60 && i < pics.length - 1) { i++; show(); } });
    root.append(d); show(); d.showModal();
  }

  // ================= Bảng thông tin (cột phải) =================
  async function info(on, search) {
    right.hidden = !on; root.classList.toggle('with-info', on); $('[data-info-toggle]').classList.toggle('on', on);
    if (!on || !cur) return;
    const g = gen, r = cur;
    if (right.dataset.room !== String(r.id)) right.replaceChildren(el('p', 'zl-none', 'Đang tải…'));
    right.dataset.room = r.id;
    const h = el('header'); h.append(el('strong', '', search ? 'Tìm trong cuộc trò chuyện' : 'Thông tin hội thoại'), btn('zl-ib', '', () => info(false), 'x'));
    if (search) {
      const q = el('input', 'zl-q'), res = el('div'); q.type = 'search'; q.placeholder = 'Nhập từ cần tìm'; q.dataset.inQ = ''; let t;
      q.addEventListener('input', () => { clearTimeout(t); t = setTimeout(async () => { const k = q.value.trim(); if (k.length < 2) { res.replaceChildren(); return; } const j = await run(call({ a: 'find', q: k, room: r.id })); if (!j || q.value.trim() !== k) return; res.replaceChildren(...(j.messages.length ? j.messages.map((m) => foundRow(m, false)) : [el('p', 'zl-none', 'Không có tin nào chứa "' + k + '".')])); }, 300); });
      right.replaceChildren(h, q, res); q.focus(); return;
    }
    const j = await run(call({ a: 'info', room: r.id }));
    if (!j || g !== gen || right.hidden) return;
    memberCache[r.id] = Promise.resolve(j.members);
    const card = el('div', 'zl-card'); card.append(j.photo ? camera(roomAva(r, 'xl'), 'Đổi ảnh', () => roomPhoto(r)) : roomAva(r, 'xl'), el('strong', '', r.title)); if (r.topic && r.kind !== 'dm') card.append(el('small', '', r.topic)); if (r.kind === 'dm') card.append(el('small', '', [people[r.other]?.role, people[r.other]?.dept].filter(Boolean).join(' · ')));
    const acts = el('div', 'zl-acts');
    acts.append(btn(j.muted ? 'on' : '', j.muted ? 'Bật thông báo' : 'Tắt thông báo', () => roomSet('mute', r, !j.muted), j.muted ? 'volume-x' : 'bell'), btn(j.pinned ? 'on' : '', j.pinned ? 'Bỏ ghim' : 'Ghim hội thoại', () => roomSet('pin-room', r, !j.pinned), 'pushpin'));
    if (j.photo) acts.append(btn('', 'Đổi ảnh', () => roomPhoto(r), 'camera'));
    if (r.kind === 'group') acts.append(btn('', 'Thêm người', () => { const c = chooser(staff(j.members)); dialog('Thêm vào nhóm', c.nodes, [btn('btn-gold', 'Thêm', async () => { if (await run(act('add', { room: r.id, members: c.get() }))) { dlg.close(); again(); } })]); }, 'user-plus'),
      btn('', 'Đổi tên', () => { const n = el('input', 'zl-q'); n.value = r.title; n.maxLength = 120; dialog('Đổi tên nhóm', [n], [btn('btn-gold', 'Lưu', async () => { if (await run(act('rename', { room: r.id, name: n.value }))) { dlg.close(); again(); } })]); n.select(); }, 'edit'));
    if (r.kind === 'dm') acts.append(btn('', 'Hồ sơ', () => { window.top.location.href = '/?p=ho-so&u=' + encodeURIComponent(r.other); }, 'contacts'));
    const again = async () => { await loadRooms(); poll(); info(true); };
    const link = (t, i, href) => { const a = el('a', 'zl-line'); a.href = href; a.append(ico(i), el('span', '', t)); return a; };
    const back = '/?p=chat&room=' + r.id;
    const out = [h, card, acts, link('Tạo lịch họp', 'calendar', '/?p=ql&e=events&new=1&' + new URLSearchParams({ title: 'Họp: ' + r.title, back })), btn('zl-line', 'KA AI tóm tắt hôm nay', () => summary(r), 'sparkles')];
    const sec = (t, n, rows, start) => { const d = el('details', 'zl-sec'); d.open = start; const s = el('summary', '', t + ' (' + n + ')'); d.append(s, ...rows); out.push(d); };
    if (r.kind !== 'dm') sec('Thành viên', j.members.length, j.members.slice().sort((a, b) => online.has(b) - online.has(a)).map((u) => {
      const tag = u === j.owner ? el('em', 'gold', 'Trưởng nhóm') : null, b = personRow(u, tag); b.addEventListener('click', () => profile(u));
      if (j.manage && u !== boot.me) b.addEventListener('contextmenu', (e) => { e.preventDefault(); kick(u, r, again); });
      if (!j.manage || u === boot.me || u === j.owner) return b;
      const w = el('div', 'zl-with'); w.append(b, (() => { const x = btn('zl-ib', '', () => kick(u, r, again), 'x'); x.title = 'Mời ra khỏi nhóm'; return x; })()); return w;
    }), j.members.length <= 8 || r.kind === 'group');
    const gal = el('div', 'zl-gal'); const pics = j.media.filter((m) => m.type === 'image').slice().reverse();
    j.media.forEach((m) => { if (m.type === 'image') { const b = btn('', '', () => viewer(m.id, pics)); const i = el('img'); i.src = m.url; i.loading = 'lazy'; i.alt = m.name; b.append(i); gal.append(b); } else { const b = btn('v', '▶', () => { if (phone.matches) info(false); jump(m.id); }); gal.append(b); } });
    sec('Ảnh, video', j.media.length, j.media.length ? [gal] : [el('p', 'zl-none', 'Chưa có ảnh nào.')], true);
    sec('Tệp', j.files.length, j.files.length ? j.files.map((f) => fileNode({ file: f })) : [el('p', 'zl-none', 'Chưa có tệp nào.')], j.files.length > 0);
    sec('Link', j.links.length, j.links.length ? j.links.map((l) => { const a = el('a', 'zl-line', l.url); a.href = l.url; a.target = '_blank'; a.rel = 'noopener noreferrer'; return a; }) : [el('p', 'zl-none', 'Chưa có link nào.')], false);
    if (r.kind === 'group') out.push(btn('zl-line red', 'Rời nhóm', () => ask('Rời nhóm này?', 'Bạn sẽ không xem được tin nhắn của nhóm nữa.', 'Rời nhóm', async () => { if (await run(act('out', { room: r.id }))) { tell('close'); cur = null; close(); history.replaceState({}, '', '/?p=chat'); loadRooms(); } }), 'logout'));
    right.replaceChildren(...out);
  }
  const kick = (u, r, again) => ask('Mời ' + nameOf(u) + ' ra khỏi nhóm?', 'Người này sẽ không xem được tin nhắn của nhóm nữa.', 'Mời ra', async () => { if (await run(act('remove', { room: r.id, user: u }))) again(); });
  async function summary(r) {
    dialog('KA AI tóm tắt hôm nay', [el('p', 'zl-none', 'KA AI đang đọc tin nhắn hôm nay…')]);
    try { const j = await act('tom-tat', { room: r.id }); if (dlg.open) dialog('KA AI tóm tắt hôm nay', [el('p', 'sum', j.text)]); } catch (e) { if (dlg.open) dialog('KA AI tóm tắt hôm nay', [el('p', '', e.message)]); }
  }
  $('[data-info-toggle]').addEventListener('click', () => info(right.hidden)); $('[data-info-open]').addEventListener('click', () => { if (cur && cur.kind === 'dm') profile(cur.other); else info(true); });
  $('[data-find-in]').addEventListener('click', () => info(true, true));
  $('[data-back]').addEventListener('click', () => { if (history.state && history.state.in) history.back(); else { close(); history.replaceState({}, '', '/?p=chat'); loadRooms(); } });
  addEventListener('popstate', () => { const id = +(new URLSearchParams(location.search).get('room') || 0); if (id && rooms.some((r) => r.id === id)) open(id, false); else if (phone.matches) { close(); loadRooms(); } });

  // ================= Họp với đối tác =================
  const meet = $('[data-meet-dlg]');
  $('[data-open-meet]').addEventListener('click', () => meet.showModal()); $('[data-close]', meet).addEventListener('click', () => meet.close());
  if ('auto' in meet.dataset) meet.showModal();
  $$('[data-copy-link]').forEach((b) => b.addEventListener('click', () => copy(b.dataset.copyLink, 'Đã chép link. Dán vào Zalo gửi đối tác.')));

  // Điện thoại: khung chat ôm đúng phần màn hình còn lại khi bàn phím bật lên
  new ResizeObserver(keepDown).observe(box);
  if (window.visualViewport && !boot.frame) {
    const fit = () => { root.style.setProperty('--vh', visualViewport.height + 'px'); root.style.setProperty('--vt', visualViewport.offsetTop + 'px'); keepDown(); };
    visualViewport.addEventListener('resize', fit); visualViewport.addEventListener('scroll', fit); fit();
  }

  $$('[data-frame]').forEach((b) => b.addEventListener('click', () => {
    if (pending.some((p) => !p.fail) || mr) { toast(mr ? 'Đang ghi âm, gửi hoặc huỷ trước đã.' : 'Tin đang gửi, đợi một chút.'); return; }
    saveDraft(); tell(b.dataset.frame);
  }));
  if (boot.frame) addEventListener('keydown', (e) => { if (e.key === 'Escape' && !e.defaultPrevented && !dlg.open && right.hidden && mentionBox.hidden && emo.hidden && !quote) $('[data-frame="close"]').click(); });

  (async () => {
    await loadRooms();
    const id = +root.dataset.liveChat;
    if (id && rooms.some((r) => r.id === id) && (boot.asked || !phone.matches)) { history.replaceState({ room: id }, '', location.href); await open(id, false); }
    if (cur) tell('ready', { title: cur.title, user: cur.kind === 'dm' ? cur.other : '', img: cur.img || (cur.kind === 'dm' && people[cur.other] ? people[cur.other].img : null) || '' });
    poll();
  })();
})();
