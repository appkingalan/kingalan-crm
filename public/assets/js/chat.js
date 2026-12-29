/* Chat nội bộ thật: tải tin nhắn, gửi tin / tệp, tự cập nhật mỗi 4 giây, đếm tin chưa đọc. */
(() => {
  'use strict';
  const root = document.querySelector('[data-live-chat]');
  if (!root) return;
  const api = root.dataset.api;
  const room = Number(root.dataset.liveChat);
  const csrf = document.querySelector('meta[name="csrf-token"]').content;
  const box = root.querySelector('[data-msgs]');
  const form = root.querySelector('[data-send]');
  let last = 0;
  let busy = false;
  let fails = 0;

  const el = (tag, cls, text) => { const e = document.createElement(tag); if (cls) e.className = cls; if (text != null) e.textContent = text; return e; };
  function render(list) {
    if (!box) return;
    const loading = box.querySelector('[data-loading]');
    if (loading) loading.remove();
    const atBottom = box.scrollHeight - box.scrollTop - box.clientHeight < 80;
    list.forEach((m) => {
      if (m.id <= last) return;
      last = m.id;
      const d = el('div', 'msg ' + (m.me ? 'me' : 'other'));
      if (!m.me) d.appendChild(el('b', '', m.user));
      d.appendChild(document.createTextNode(m.body));
      if (m.file) {
        const a = el('a', 'file');
        a.href = '/?p=chat-file&m=' + m.id;
        a.textContent = '⬇ ' + m.file;
        d.appendChild(a);
      }
      d.appendChild(el('small', '', m.time));
      box.appendChild(d);
    });
    if (!box.querySelector('.msg') && !box.querySelector('.chat-empty')) box.appendChild(el('div', 'chat-empty', 'Chưa có tin nhắn. Hãy bắt đầu cuộc trò chuyện!'));
    if (box.querySelector('.msg')) { const e = box.querySelector('.chat-empty'); if (e) e.remove(); }
    if (atBottom || list.some((m) => m.me)) box.scrollTop = box.scrollHeight;
  }
  async function call(params, body) {
    const opts = body ? { method: 'POST', body, headers: { 'X-CSRF-Token': csrf } } : {};
    const r = await fetch(api + '&' + new URLSearchParams(params), opts);
    const j = await r.json().catch(() => ({ error: 'Máy chủ trả lời không hợp lệ' }));
    if (!r.ok || j.error) throw new Error(j.error || 'Lỗi ' + r.status);
    return j;
  }
  async function poll() {
    if (busy || !room) return;
    busy = true;
    try {
      const j = await call({ a: 'messages', room, after: last });
      render(j.messages);
      meetBar(j.meet);
      fails = 0;
    } catch (e) {
      if (++fails === 3 && window.KA) KA.toast('Mất kết nối chat, đang thử lại… (' + e.message + ')');
    } finally { busy = false; }
  }
  // Phòng đang có cuộc gọi: hiện thanh "Vào họp" ở đầu khung chat
  const bar = root.querySelector('[data-meet-bar]');
  function meetBar(m) {
    if (!bar) return;
    bar.hidden = !m;
    if (!m) return;
    bar.href = m.url;
    bar.querySelector('[data-meet-text]').textContent = (m.mode === 'audio' ? 'Đang gọi thoại' : 'Đang họp video') + (m.n ? ' · ' + m.n + ' người' : '');
  }
  root.querySelectorAll('[data-copy-link]').forEach((b) => b.addEventListener('click', async () => {
    try { await navigator.clipboard.writeText(b.dataset.copyLink); if (window.KA) KA.toast('Đã chép link. Dán vào Zalo gửi đối tác.'); }
    catch (e) { window.prompt('Chép link này gửi đối tác:', b.dataset.copyLink); }
  }));
  async function rooms() {
    try {
      const j = await call({ a: 'rooms' });
      j.rooms.forEach((r) => {
        const a = root.querySelector('[data-room-id="' + r.id + '"]');
        if (!a) return;
        const b = a.querySelector('[data-unread]');
        const n = r.id === room ? 0 : r.unread;
        b.textContent = n; b.hidden = !n;
        a.querySelector('[data-last]').textContent = r.last;
      });
    } catch (e) { /* thử lại lượt sau */ }
  }

  if (form) {
    const input = form.querySelector('[name="body"]');
    const file = form.querySelector('[data-file]');
    const fname = root.querySelector('[data-file-name]');
    file.addEventListener('change', () => { fname.textContent = file.files[0] ? '📎 ' + file.files[0].name + ' (bấm Gửi)' : ''; });
    form.addEventListener('submit', async (e) => {
      e.preventDefault();
      if (!input.value.trim() && !file.files[0]) return;
      const fd = new FormData();
      fd.append('a', 'send'); fd.append('room', room); fd.append('after', last); fd.append('_csrf', csrf);
      fd.append('body', input.value);
      if (file.files[0]) fd.append('file', file.files[0]);
      const btn = form.querySelector('button[type="submit"]');
      btn.disabled = true;
      try {
        busy = true;
        const j = await call({ a: 'send' }, fd);
        input.value = ''; file.value = ''; fname.textContent = '';
        render(j.messages);
      } catch (err) {
        if (window.KA) KA.toast('Chưa gửi được: ' + err.message + '. Bấm Gửi để thử lại.');
      } finally { busy = false; btn.disabled = false; input.focus(); }
    });
  }

  // Tạo nhóm
  const newForm = root.querySelector('[data-new-group]');
  const toggle = root.querySelector('[data-toggle-new]');
  if (toggle) toggle.addEventListener('click', () => { newForm.hidden = !newForm.hidden; });
  if (newForm) newForm.addEventListener('submit', async (e) => {
    e.preventDefault();
    const fd = new FormData(newForm);
    fd.append('a', 'group'); fd.append('_csrf', csrf);
    try { const j = await call({ a: 'group' }, fd); location.href = '/?p=chat&room=' + j.room; }
    catch (err) { if (window.KA) KA.toast(err.message); }
  });

  // Lọc phòng theo chữ và theo loại
  let kind = '';
  const filter = root.querySelector('[data-live-filter]');
  const apply = () => {
    const q = (filter.value || '').trim().toLowerCase();
    root.querySelectorAll('[data-room-id]').forEach((a) => { a.hidden = (q && !a.dataset.name.includes(q)) || (kind && a.dataset.k !== kind); });
  };
  filter.addEventListener('input', apply);
  root.querySelectorAll('[data-live-tabs] button').forEach((b) => b.addEventListener('click', () => {
    root.querySelectorAll('[data-live-tabs] button').forEach((x) => x.classList.toggle('on', x === b));
    kind = b.dataset.k; apply();
  }));

  // Ẩn / rời trang: báo máy chủ để tin mới hiện thành thông báo; quay lại thì tải tin ngay
  const leave = () => {
    if (!room) return;
    const fd = new FormData();
    fd.append('a', 'leave'); fd.append('room', room); fd.append('_csrf', csrf);
    navigator.sendBeacon(api, fd);
  };
  addEventListener('pagehide', leave);
  document.addEventListener('visibilitychange', () => { if (document.hidden) leave(); else poll(); });

  poll();
  setInterval(() => { if (!document.hidden) poll(); }, 4000);
  setInterval(() => { if (!document.hidden) rooms(); }, 15000);
})();
