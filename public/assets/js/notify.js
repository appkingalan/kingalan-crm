/* Thông báo hiện ngay trên màn hình nhân viên (kể cả đang ở trang khác trong CRM) + bật thông báo đẩy trên điện thoại / máy tính. */
(() => {
  'use strict';
  const root = document.getElementById('ntf');
  if (!root) return;
  const me = root.dataset.user;
  const csrf = document.querySelector('meta[name="csrf-token"]').content;
  const LAST = 'ka_ntf_last_' + me;
  const LATER = 'ka_push_later_' + me; // "Để sau": chỉ hoãn lời mời
  const OFF = 'ka_push_off_' + me; // tự bấm "Tắt trên máy này": không tự bật lại
  const EP = 'ka_push_ep_' + me; // địa chỉ nhận đã báo máy chủ
  const store = {
    get(k) { try { return localStorage.getItem(k); } catch (e) { return null; } },
    set(k, v) { try { localStorage.setItem(k, v); } catch (e) { /* trình duyệt chặn lưu */ } },
  };
  const el = (tag, cls, text) => { const n = document.createElement(tag); if (cls) n.className = cls; if (text) n.textContent = text; return n; };
  const btn = (text, cls, fn) => { const b = el('button', cls, text); b.type = 'button'; b.addEventListener('click', fn); return b; };
  async function api(page, data) {
    const fd = new FormData();
    Object.entries({ _csrf: csrf, ...data }).forEach(([k, v]) => fd.append(k, v));
    try {
      const r = await fetch('/?p=' + page, { method: 'POST', body: fd, credentials: 'same-origin' });
      return await r.json();
    } catch (e) { return { error: 'Không kết nối được máy chủ, kiểm tra mạng rồi thử lại.' }; }
  }

  // ---- Chuông: số chưa đọc ----
  const bell = document.querySelector('[data-bell]');
  const nb = (k, n) => document.querySelectorAll('[data-nb="' + k + '"]').forEach((b) => { b.dataset.v = n; b.textContent = n > 99 ? '99+' : n; b.hidden = !n; });
  const nbOf = (k) => { const b = document.querySelector('[data-nb="' + k + '"]'); return b ? +(b.dataset.v || parseInt(b.textContent, 10) || 0) : 0; };
  function setUnread(n) {
    nb('ntf', n);
    if (!bell) return;
    let b = bell.querySelector('.badge');
    if (!n) { if (b) b.remove(); } else {
      if (!b) { b = el('span', 'badge'); bell.appendChild(b); }
      b.textContent = n > 99 ? '99+' : n;
    }
    if (navigator.setAppBadge) (n ? navigator.setAppBadge(n) : navigator.clearAppBadge()).catch(() => {});
  }
  const menu = document.querySelector('.notif-menu .dropdown-head');
  function addToMenu(it) {
    if (!menu || menu.parentNode.querySelector('[data-n="' + it.id + '"]')) return;
    const a = el('a', 'unread', it.body); a.href = it.url; a.dataset.n = it.id; a.appendChild(el('small', '', it.ago));
    menu.after(a);
  }

  // ---- Tiếng báo ngắn (trình duyệt chỉ cho kêu sau khi người dùng đã chạm vào trang) ----
  let audio;
  addEventListener('pointerdown', () => { try { audio = audio || new (window.AudioContext || window.webkitAudioContext)(); audio.resume(); } catch (e) { /* không có âm thanh */ } }, { once: true });
  function ding() {
    if (!audio || audio.state !== 'running') return;
    [[880, 0], [1320, 0.16]].forEach(([f, t]) => {
      const o = audio.createOscillator(), g = audio.createGain(), at = audio.currentTime + t;
      o.frequency.value = f; o.connect(g); g.connect(audio.destination);
      g.gain.setValueAtTime(0.0001, at); g.gain.exponentialRampToValueAtTime(0.18, at + 0.02); g.gain.exponentialRampToValueAtTime(0.0001, at + 0.3);
      o.start(at); o.stop(at + 0.32);
    });
  }

  // ---- Khung thông báo ----
  const HEAD = { assign: 'Việc mới được giao cho bạn', tasks: 'Cập nhật công việc', bell: 'Nhắc việc', clock: 'Nhắc hạn', chat: 'Tin nhắn mới' };
  function card(it) {
    if (root.querySelector('[data-n="' + it.id + '"]')) return;
    const task = it.icon === 'assign', msg = it.room > 0;
    const c = el('div', 'ntf-card' + (task ? ' task' : msg ? ' ntf-chat' : '')); c.dataset.n = it.id;
    if (msg) c.dataset.room = it.room;
    const gone = () => { c.classList.add('out'); setTimeout(() => c.remove(), 220); };
    const top = el('div', 'ntf-top');
    top.append(el('b', '', msg ? 'Tin nhắn nội bộ mới' : HEAD[it.icon] || 'Thông báo mới'), el('small', '', it.ago));
    const read = async () => { closed.add(it.id); gone(); const j = await api('thong-bao-api', { op: 'doc', id: it.id }); if (j.ok) setUnread(j.unread); };
    const x = btn('×', 'ntf-x', msg ? read : gone); x.setAttribute('aria-label', 'Đóng'); top.append(x);
    const body = el('a', 'ntf-body', it.body); body.href = it.url;
    const act = el('div', 'ntf-act');
    if (it.task) {
      const take = btn('Nhận việc', 'btn-gold sm', async () => {
        take.disabled = true;
        const j = await api('giao-viec-api', { op: 'nhan', id: it.task });
        if (j.error) { take.disabled = false; window.KA.toast(j.error); return; }
        setUnread(j.unread); gone(); window.KA.toast('Đã nhận việc, người giao đã được báo.');
      });
      act.append(take);
    }
    const see = el('a', 'btn-ghost sm', task ? 'Xem chi tiết' : msg ? 'Mở trả lời' : 'Mở xem'); see.href = it.url; act.append(see);
    if (msg) [body, see].forEach((a) => a.addEventListener('click', (e) => { if (window.KAChat && KAChat.room(it.room, e)) { closed.add(it.id); gone(); } }));
    if (!it.task) act.append(btn('Đã rõ', 'btn-ghost sm', read));
    c.append(top, body, act);
    root.prepend(c);
    if (!task && !msg) setTimeout(gone, 12000); // việc được giao, tin nhắn nội bộ thì giữ lại tới khi bấm
  }
  // Tin nhắn nội bộ chưa đọc: khung sáng nhấp nháy ở góc, theo sang trang khác; đọc ở nơi khác thì tự mất
  const closed = new Set();
  function chatCards(list) {
    if (document.querySelector('[data-live-chat]')) return; // đang ở trang chat: danh sách bên trái đã hiện tin mới
    if (window.KAChat) { KAChat.unread(list); list = list.filter((i) => !KAChat.showing(i.room)); } // cửa sổ chat góc phải đang mở đúng phòng này
    list = list.filter((i) => !closed.has(i.id));
    root.querySelectorAll('.ntf-card.ntf-chat').forEach((c) => { if (!list.some((i) => String(i.id) === c.dataset.n)) c.remove(); });
    list.reverse().forEach(card);
  }

  let timer, stop = false, first = true, running = false;
  async function poll() {
    clearTimeout(timer);
    if (stop || running) return;
    running = true;
    try {
      const last = store.get(LAST);
      const r = await fetch('/?p=thong-bao-moi&sau=' + (last === null ? -1 : last), { credentials: 'same-origin' });
      if (r.redirected) { stop = true; return; } // hết phiên đăng nhập
      const j = await r.json();
      store.set(LAST, j.last);
      setUnread(j.unread);
      const seen = +(root.dataset.shown || 0);
      const news = j.items.filter((i) => i.id > seen).reverse();
      news.filter((i) => !i.room).slice(-3).forEach(card);
      chatCards(j.chat || []);
      const newChat = news.filter((i) => i.room).length;
      if (!first && newChat) nb('chat', nbOf('chat') + newChat);
      news.forEach(addToMenu);
      if (news.length) { root.dataset.shown = j.last; ding(); }
      if (first) { first = false; pushState = j.push; syncPush(); }
    } catch (e) { /* mất mạng: lượt sau thử lại */ } finally {
      running = false;
      if (!stop) timer = setTimeout(poll, document.hidden ? 60000 : 8000);
    }
  }
  document.addEventListener('visibilitychange', () => { if (!document.hidden) poll(); });

  // ---- Thông báo đẩy ----
  let pushState = false; // máy chủ đã có đăng ký của máy này
  const KEY = root.dataset.key;
  const ios = /iPhone|iPad|iPod/.test(navigator.userAgent) || (navigator.platform === 'MacIntel' && navigator.maxTouchPoints > 1);
  const installed = matchMedia('(display-mode: standalone)').matches || navigator.standalone === true;
  const can = !!KEY && 'serviceWorker' in navigator && 'PushManager' in window && 'Notification' in window;
  const reg = can ? navigator.serviceWorker.register('/sw.js').then(() => navigator.serviceWorker.ready) : null;
  if (reg) {
    reg.catch(() => {});
    navigator.serviceWorker.addEventListener('message', (e) => { if (e.data && e.data.ka === 'thong-bao') poll(); });
  }
  const bytes = (s) => Uint8Array.from(atob(s.replace(/-/g, '+').replace(/_/g, '/')), (c) => c.charCodeAt(0));
  const b64 = (buf) => btoa(String.fromCharCode(...new Uint8Array(buf))).replace(/\+/g, '-').replace(/\//g, '_').replace(/=+$/, '');

  async function subscribe() {
    const sw = await reg;
    let s = await sw.pushManager.getSubscription();
    if (s && s.options.applicationServerKey && b64(s.options.applicationServerKey) !== KEY) { await s.unsubscribe(); s = null; }
    s = s || await sw.pushManager.subscribe({ userVisibleOnly: true, applicationServerKey: bytes(KEY) });
    const send = () => api('thong-bao-api', { op: 'dang-ky', endpoint: s.endpoint, p256dh: b64(s.getKey('p256dh')), auth: b64(s.getKey('auth')) });
    let j = await send();
    if (j.error === 'HET_HAN') { // Google / Apple đã bỏ địa chỉ cũ của máy này: xin địa chỉ mới
      await s.unsubscribe();
      s = await sw.pushManager.subscribe({ userVisibleOnly: true, applicationServerKey: bytes(KEY) });
      j = await send();
    }
    if (j.error) throw new Error(j.error);
    pushState = true;
    store.set(EP, s.endpoint);
    try { await (await caches.open('ka-push')).put('/ka-push-dia-chi', new Response(JSON.stringify({ ep: s.endpoint, key: KEY }))); } catch (e) { /* sw.js không tự đổi được thì lần mở app sau sẽ sửa */ }
  }
  async function turnOn() {
    try {
      // Phải hỏi quyền ngay trong lúc bấm (iPhone không cho hỏi sau khi chờ việc khác)
      if (await Notification.requestPermission() !== 'granted') { render(); window.KA.toast('Trình duyệt chưa cho phép thông báo.'); return; }
      store.set(OFF, ''); store.set(LATER, 0);
      await subscribe();
      const j = await api('thong-bao-api', { op: 'thu' });
      window.KA.toast(j.error ? 'Đã bật. ' + j.error : 'Đã bật thông báo trên máy này.');
    } catch (e) { window.KA.toast('Chưa bật được: ' + (e.message || 'trình duyệt từ chối.')); }
    render();
  }
  async function turnOff() {
    try { const s = await (await reg).pushManager.getSubscription(); if (s) await s.unsubscribe(); } catch (e) { /* vẫn gỡ ở máy chủ */ }
    await api('thong-bao-api', { op: 'huy' });
    pushState = false;
    store.set(OFF, '1'); store.set(LATER, Date.now() + 30 * 864e5);
    render();
  }
  // Bật một lần là giữ luôn: mỗi lần mở trang so lại, máy chủ chưa có (đăng nhập lại, hết hạn) hoặc địa chỉ nhận đã đổi thì tự đăng ký lại.
  async function syncPush() {
    if (can && Notification.permission === 'granted') {
      if (pushState) store.set(OFF, '');
      else if (store.get(OFF) === null && +store.get(LATER) > Date.now() + 4 * 864e5) store.set(OFF, '1'); // đã tắt ở bản cũ (hoãn 30 ngày)
      if (store.get(OFF) !== '1') {
        try {
          const s = await (await reg).pushManager.getSubscription();
          if (!pushState || !s || s.endpoint !== store.get(EP)) await subscribe();
        } catch (e) { /* bấm nút để thử lại */ }
      }
    }
    render();
  }

  function state() {
    if (ios && !installed) return 'ios';
    if (!can) return 'no';
    if (Notification.permission === 'denied') return 'denied';
    return pushState && Notification.permission === 'granted' ? 'on' : 'off';
  }
  const TEXT = {
    ios: ['Nhận việc trên iPhone kể cả khi đóng CRM', 'Cài CRM lên màn hình chính như một app (miễn phí, khoảng 1 phút), rồi mở app và bấm "Bật thông báo".'],
    no: ['Trình duyệt này không nhận được thông báo khi đóng CRM', 'Mở CRM bằng Chrome, Edge hoặc Cốc Cốc (iPhone dùng Safari). Khi CRM đang mở, thông báo vẫn hiện bình thường.'],
    denied: ['Thông báo đang bị chặn trên máy này', 'Bấm biểu tượng ổ khoá cạnh địa chỉ trang, chọn Thông báo, đổi sang Cho phép rồi tải lại trang.'],
    off: ['Bật thông báo trên máy này', 'Có tin nhắn hoặc được giao việc, thông báo hiện ngay trên điện thoại / máy tính, kể cả khi đang đóng CRM.'],
    on: ['Máy này đang nhận thông báo', 'Tin nhắn và việc mới hiện ngay cả khi đang đóng CRM. Bật một lần là giữ luôn, đăng nhập lại hay cập nhật app không phải bật lại.'],
  };
  function render() {
    const st = state();
    const panel = document.querySelector('[data-push-panel]');
    if (panel) {
      const act = el('div', 'push-act');
      if (st === 'ios') { const how = el('a', 'btn-gold sm', 'Xem cách cài'); how.href = '/?p=cai-app'; act.append(how); }
      if (st === 'off') act.append(btn('Bật thông báo', 'btn-gold sm', turnOn));
      if (st === 'on') {
        act.append(btn('Gửi thử', 'btn-gold sm', async (e) => { e.target.disabled = true; const j = await api('thong-bao-api', { op: 'thu' }); window.KA.toast(j.error || 'Đã gửi thử, xem thông báo trên máy.'); setTimeout(() => { e.target.disabled = false; }, 5000); }),
          btn('Tắt trên máy này', 'btn-ghost sm', turnOff));
      }
      const t = el('div'); t.append(el('b', '', TEXT[st][0]), el('p', '', TEXT[st][1]));
      panel.replaceChildren(t, act); panel.className = 'card push-panel ' + st; panel.hidden = false;
    }
    // Trang chủ điện thoại của nhân viên: nút nhỏ ở cuối trang, không che 5 ô
    const strip = document.querySelector('[data-push-strip]');
    if (strip) {
      strip.hidden = !['off', 'ios'].includes(st);
      strip.className = 'btn-gold sm'; // chưa bật thì phải thấy ngay
      strip.textContent = st === 'ios' ? 'Nhận thông báo' : 'Bật thông báo';
      strip.onclick = st === 'ios' ? () => { location.href = '/?p=cai-app'; } : turnOn;
      return;
    }
    // Lời mời bật thông báo ở góc màn hình (bấm "Để sau" thì 3 ngày sau mới hỏi lại)
    let ask = root.querySelector('.ntf-ask');
    if (ask) ask.remove();
    if (panel || !['off', 'ios'].includes(st) || +store.get(LATER) > Date.now()) return;
    ask = el('div', 'ntf-card ntf-ask');
    const top = el('div', 'ntf-top'); top.append(el('b', '', TEXT[st][0]));
    const act = el('div', 'ntf-act');
    if (st === 'off') act.append(btn('Bật thông báo', 'btn-gold sm', turnOn));
    if (st === 'ios') { const how = el('a', 'btn-gold sm', 'Xem cách cài'); how.href = '/?p=cai-app'; act.append(how); }
    act.append(btn(st === 'off' ? 'Để sau' : 'Đã hiểu', 'btn-ghost sm', () => { store.set(LATER, Date.now() + 3 * 864e5); ask.remove(); }));
    ask.append(top, el('p', 'ntf-body', TEXT[st][1]), act);
    root.append(ask);
  }
  poll();
})();
