/*
 * Chat ở góc phải dưới như Facebook, ở mọi trang CRM trên máy tính.
 * Bấm ảnh đại diện (data-talk, xem Avatar::talk) hoặc link "Nhắn tin" (?p=chat&dm=) là mở cửa sổ; bên trong là khung chat thật (?p=chat&khung=1, views/chat-frame.php).
 * Cửa sổ đang mở được nhớ theo tab trình duyệt nên chuyển trang vẫn còn. Thu nhỏ thì gỡ hẳn khung bên trong, để tin mới không bị tính là đã xem.
 */
(() => {
  'use strict';
  const { url, api, user } = document.currentScript.dataset;
  const KEY = 'ka_chat_dock_' + user;
  const desk = matchMedia('(min-width: 861px) and (min-height: 421px)');
  const el = (t, c, x) => { const n = document.createElement(t); if (c) n.className = c; if (x) n.textContent = x; return n; };
  const btn = (c, x, label, fn) => { const b = el('button', c, x); b.type = 'button'; b.title = label; b.setAttribute('aria-label', label); b.addEventListener('click', fn); return b; };
  const link = (q) => url + (url.includes('?') ? '&' : '?') + new URLSearchParams(q);
  const root = el('div', 'cd'), tabs = el('div', 'cd-tabs');
  root.append(tabs);
  document.body.append(root);

  /** @type {{room:number,user:string,title:string,img:string,min:boolean,news:boolean,node?:HTMLElement}[]} mới mở nhất đứng đầu */
  let list = [];
  const z = () => parseFloat(getComputedStyle(document.documentElement).getPropertyValue('--z')) || 1;
  const room4 = () => Math.max(1, Math.min(3, Math.floor((innerWidth - 90 * z()) / (362 * z()))));
  const save = () => { try { sessionStorage.setItem(KEY, JSON.stringify(list.filter((b) => b.room).map(({ room, user, title, img, min }) => ({ room, user, title, img, min })))); } catch (e) { /* trình duyệt chặn lưu */ } };

  function build(b, focus) {
    const n = el('section', 'cd-box'), wait = el('div', 'cd-wait'), h = el('header'), f = el('iframe');
    n.setAttribute('aria-label', 'Chat với ' + b.title);
    h.append(el('strong', '', b.title), btn('', '×', 'Đóng', () => drop(b)));
    wait.append(h, el('p', '', 'Đang mở…'));
    f.title = 'Chat với ' + b.title; f.allow = 'microphone; clipboard-write';
    f.src = link({ ...(b.room ? { room: b.room } : { dm: b.user }), khung: 1, ...(focus ? { go: 1 } : {}) });
    f.addEventListener('load', () => {
      let ok = false;
      try { const d = f.contentDocument; ok = !!d.querySelector('[data-live-chat]'); d.documentElement.style.zoom = z(); } catch (e) { /* trang lỗi của trình duyệt */ }
      if (!ok && b.node === n) { drop(b); if (focus) window.KA.toast('Chưa mở được chat. Tải lại trang rồi thử lại.'); }
    });
    n.append(f, wait); b.node = n; b.frame = f; b.wait = wait;
    return n;
  }
  /** Gỡ khung bên trong và báo máy chủ là không còn xem phòng này: từ giờ có tin mới thì báo. */
  function unmount(b) {
    if (!b.node) return;
    b.node.remove(); b.node = b.frame = null;
    if (!b.room) return;
    const fd = new FormData(); fd.append('a', 'leave'); fd.append('room', b.room); fd.append('_csrf', document.querySelector('meta[name="csrf-token"]').content);
    navigator.sendBeacon(api, fd);
  }
  function shrink(b) { b.min = true; unmount(b); }
  function drop(b) { unmount(b); list = list.filter((x) => x !== b); draw(); }
  function show(b, focus) {
    const was = !b.min && b.node;
    b.min = false; b.news = false;
    if (!was) { list = [b, ...list.filter((x) => x !== b)]; draw(focus); return; }
    if (focus && b.frame) { b.frame.focus(); try { b.frame.contentDocument.querySelector('.zl-input textarea').focus(); } catch (e) { /* đang tải */ } }
  }
  function draw(focus) {
    list.filter((b) => !b.min).slice(room4()).forEach(shrink); // hết chỗ: cửa sổ cũ nhất thu nhỏ lại
    [...list].reverse().forEach((b) => { if (!b.min && !b.node) root.append(build(b, focus)); });
    tabs.replaceChildren(...list.filter((b) => b.min).slice(0, 6).map((b) => {
      const t = el('div', 'cd-tab'), o = btn('', '', b.title + (b.news ? ' (có tin mới)' : ''), () => show(b, true));
      if (b.img) { const i = el('img'); i.src = b.img; i.alt = ''; o.append(i); } else o.textContent = b.title.trim().split(/\s+/).pop().charAt(0).toUpperCase();
      t.append(o); if (b.news) t.append(el('b')); t.append(btn('x', '×', 'Đóng chat với ' + b.title, () => drop(b)));
      return t;
    }));
    save();
  }

  /** Mở chat riêng với một người. Trả về false khi màn hình nhỏ (điện thoại dùng trang chat). */
  function open(u, name) {
    if (!desk.matches) return false;
    show(list.find((b) => b.user === u) || { room: 0, user: u, title: name || u, img: '', min: false }, true);
    return true;
  }
  /** Mở theo phòng (từ khung báo tin nhắn mới). */
  function openRoom(id, e) {
    if (!desk.matches || (e && (e.ctrlKey || e.metaKey || e.shiftKey || e.button))) return false;
    if (e) e.preventDefault();
    show(list.find((b) => b.room === id) || { room: id, user: '', title: 'Trò chuyện', img: '', min: false }, true);
    return true;
  }
  window.KAChat = {
    open, room: openRoom,
    showing: (id) => desk.matches && !document.hidden && list.some((b) => b.room === id && !b.min),
    unread(items) {
      let ch = false;
      list.forEach((b) => { const n = b.min && items.some((i) => i.room === b.room); if (n !== !!b.news) { b.news = n; ch = true; } });
      if (ch) draw();
    },
  };

  addEventListener('message', (e) => {
    const m = e.data;
    if (e.origin !== location.origin || !m || !m.kaChat) return;
    const b = list.find((x) => x.frame && x.frame.contentWindow === e.source);
    if (!b) return;
    if (m.kaChat === 'ready') {
      list.filter((x) => x !== b && x.room === m.room).forEach((x) => { if (x.node) x.node.remove(); list = list.filter((y) => y !== x); });
      Object.assign(b, { room: m.room, user: m.user, title: m.title, img: m.img }); b.wait.remove(); draw();
    } else if (m.kaChat === 'min') { shrink(b); draw(); } else if (m.kaChat === 'close') { drop(b); if (m.say) window.KA.toast(m.say); } else if (m.kaChat === 'talk') open(m.user, m.name);
    else if (m.kaChat === 'pics') pics(m.pics, m.id);
  });

  /** Xem ảnh lớn cả màn hình (cửa sổ chat quá nhỏ để xem). */
  function pics(ps, id) {
    let i = ps.findIndex((p) => p.id === id); if (i < 0) return;
    const d = el('dialog', 'cd-view'), im = el('img'), cap = el('span'), dl = el('a', '', 'Tải về'), h = el('header');
    const go = (n) => { if (ps[i + n]) { i += n; draw1(); } };
    const pv = btn('pv', '‹', 'Ảnh trước', () => go(-1)), nx = btn('nx', '›', 'Ảnh sau', () => go(1));
    const draw1 = () => { im.src = ps[i].url; im.alt = ps[i].name; cap.textContent = ps[i].cap; dl.href = ps[i].url + '&dl=1'; pv.hidden = !i; nx.hidden = i === ps.length - 1; };
    h.append(cap, dl, btn('', '×', 'Đóng', () => d.close())); d.append(im, h, pv, nx);
    d.addEventListener('click', (e) => { if (e.target === d) d.close(); });
    d.addEventListener('keydown', (e) => { if (e.key === 'ArrowLeft') go(-1); if (e.key === 'ArrowRight') go(1); });
    d.addEventListener('close', () => d.remove());
    document.body.append(d); draw1(); d.showModal();
  }

  // ---- Bấm ảnh đại diện / link nhắn riêng ----
  /** Ảnh nằm trong nút, ô chọn hay link tới việc khác thì giữ nguyên tác dụng cũ; link tới hồ sơ của chính người đó thì ảnh mở chat, tên mở hồ sơ. */
  function talkable(n) {
    if (n.closest('label, button, summary')) return false;
    const a = n.closest('a');
    return !a || (desk.matches && /[?&]p=ho-so(&|$)/.test(a.getAttribute('href') || ''));
  }
  function go(n, e) {
    e.preventDefault();
    if (!open(n.dataset.talk, n.dataset.talkName)) location.href = link({ dm: n.dataset.talk });
  }
  document.addEventListener('click', (e) => {
    if (e.defaultPrevented || e.button || e.ctrlKey || e.metaKey || e.shiftKey) return;
    const n = e.target.closest('[data-talk]');
    if (n && talkable(n)) { go(n, e); return; }
    const a = e.target.closest('a[href*="p=chat&"][href*="dm="]');
    if (a && a.target !== '_blank') { const u = new URL(a.href).searchParams.get('dm'); if (u && open(u, a.dataset.talkName || a.closest('.db-card')?.querySelector('strong')?.textContent)) e.preventDefault(); }
  });
  document.querySelectorAll('[data-talk]').forEach((n) => {
    if (!talkable(n)) return;
    n.classList.add('ka-talk'); n.title = 'Nhắn cho ' + n.dataset.talkName;
    if (n.closest('a')) return;
    n.tabIndex = 0; n.setAttribute('role', 'button'); n.setAttribute('aria-label', n.title);
    n.addEventListener('keydown', (e) => { if (e.key === 'Enter' || e.key === ' ') go(n, e); });
  });

  // ---- Mở lại các cửa sổ của trang trước ----
  try { list = JSON.parse(sessionStorage.getItem(KEY)) || []; } catch (e) { list = []; }
  const sync = () => { if (desk.matches) draw(); else list.forEach(unmount); };
  desk.addEventListener('change', sync);
  let rt; addEventListener('resize', () => { clearTimeout(rt); rt = setTimeout(() => { if (desk.matches && list.filter((b) => !b.min).length > room4()) draw(); }, 200); });
  if (list.length) sync();
})();
