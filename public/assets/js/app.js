/* KING ALAN AI OS – tương tác chung: menu, thông báo, trợ lý KA AI, chat. */
(() => {
  'use strict';
  const $ = (s, r = document) => r.querySelector(s);
  const $$ = (s, r = document) => Array.from(r.querySelectorAll(s));

  // ---- Thông báo nhỏ (toast) ----
  const toastEl = $('#toast');
  let toastTimer;
  function toast(msg) {
    if (!toastEl) return;
    toastEl.textContent = msg;
    toastEl.classList.add('show');
    clearTimeout(toastTimer);
    toastTimer = setTimeout(() => toastEl.classList.remove('show'), 2800);
  }
  window.KA = { toast };

  // ---- Dropdown (thông báo, tài khoản) ----
  $$('[data-dropdown]').forEach((btn) => btn.addEventListener('click', (e) => {
    e.stopPropagation();
    const dd = btn.closest('.dropdown');
    const open = dd.classList.contains('open');
    $$('.dropdown.open').forEach((d) => d.classList.remove('open'));
    if (!open) dd.classList.add('open');
  }));
  document.addEventListener('click', (e) => {
    if (!e.target.closest('.dropdown')) $$('.dropdown.open').forEach((d) => d.classList.remove('open'));
  });

  // ---- Thanh bên trên điện thoại ----
  $$('[data-toggle-sidebar]').forEach((b) => b.addEventListener('click', () => {
    const on = document.body.classList.toggle('sidebar-open');
    if (on) layerIn(); else layerOut();
  }));

  // ---- Điện thoại: vuốt / bấm quay lại thì đóng menu, KA AI đang mở chứ không rời trang; ở trang mở đầu của app thì hỏi lại trước khi thoát ----
  const small = matchMedia('(max-width: 1180px)');
  const st = () => (history.state && history.state.ka) || '';
  function layerIn() { if (small.matches && st() !== 'lop') history.pushState({ ...(history.state || {}), ka: 'lop' }, ''); }
  function layerOut() { if (st() === 'lop') history.back(); }
  function closeLayers() { document.body.classList.remove('sidebar-open'); closeAI(); }
  addEventListener('popstate', () => {
    if (st() === 'lop') { layerOut(); return; } // bấm "tiến" về lớp đã đóng
    closeLayers();
    if (st() === 'goc') { toast('Vuốt quay lại lần nữa để thoát app'); armAt = Date.now() + 3000; }
  });
  // Quay lại từ trang khác: lớp cũ (menu, KA AI) đã mở trước đó thì gỡ đi
  addEventListener('pageshow', () => { if (st() === 'lop') { closeLayers(); history.back(); } });
  // Android: vuốt quay lại ở trang đầu tiên là app đóng luôn. Chèn 1 bước đệm (trình duyệt chỉ nhận sau khi người dùng đã chạm vào trang).
  let armAt = 0;
  if (document.documentElement.classList.contains('is-app') && /Android/i.test(navigator.userAgent) && document.body.dataset.page !== 'chat') {
    const root = ['office', 'trang-chu'].includes(document.body.dataset.page) ? 2 : 1; // trang chủ sau khi đăng nhập: trang đăng nhập nằm ngay trước
    document.addEventListener('click', () => {
      if (Date.now() < armAt || !(st() === 'goc' || (!st() && history.length <= root))) return;
      history.replaceState({ ...(history.state || {}), ka: 'goc' }, '');
      history.pushState({ ka: 'dem' }, '');
    }, true);
  }

  // ---- Nút chức năng chưa nối dữ liệu ----

  // ---- Đóng / mở widget lịch ----
  $$('[data-close]').forEach((b) => b.addEventListener('click', () => {
    const t = $(b.dataset.close);
    if (t) t.hidden = true;
    const re = $('#schedule-reopen');
    if (re) re.hidden = false;
  }));
  const reopen = $('#schedule-reopen');
  if (reopen) reopen.addEventListener('click', () => { $('#schedule-widget').hidden = false; reopen.hidden = true; });
  // Trên điện thoại, thu gọn lịch để nhìn thấy văn phòng
  if (reopen && window.innerWidth < 760) { $('#schedule-widget').hidden = true; reopen.hidden = false; }

  // ---- Trợ lý KA AI: hỏi máy chủ (mô hình Claude + số liệu thật), lưu lịch sử trong DB ----
  const drawer = $('#ai-drawer');
  const box = $('[data-ai-messages]');
  const csrfMeta = document.querySelector('meta[name="csrf-token"]');
  const aiUrl = (a) => '?p=ai-api&a=' + a;
  function addMsg(text, cls, target) {
    const el = target || box;
    const d = document.createElement('div');
    d.className = 'msg ' + cls;
    d.textContent = text;
    el.appendChild(d);
    el.scrollTop = el.scrollHeight;
    return d;
  }
  // Trang Trung tâm KA AI có khung chat ngay trên trang: hỏi ở đó thay vì mở ngăn kéo.
  const inline = $('[data-ai-inline]');
  let busy = false;
  async function ask(q, inDrawer) {
    if (!q.trim() || busy) return;
    const target = inline && !inDrawer ? inline : box;
    if (target === box) openAI();
    addMsg(q, 'user', target);
    const t = addMsg('KA AI đang soạn câu trả lời...', 'bot typing', target);
    busy = true;
    try {
      const fd = new FormData();
      fd.append('a', 'ask'); fd.append('q', q); fd.append('_csrf', csrfMeta ? csrfMeta.content : '');
      const r = await fetch(aiUrl('ask'), { method: 'POST', body: fd, credentials: 'same-origin' });
      const j = await r.json().catch(() => ({ error: 'Máy chủ trả lời không hợp lệ (mã ' + r.status + ').' }));
      t.textContent = j.text || ('Lỗi: ' + (j.error || 'không rõ'));
      if (j.tools && j.tools.length) {
        const s = document.createElement('small');
        s.className = 'ai-src';
        const acted = j.tools.some((n) => /^(tao_|gui_|cap_nhat_)/.test(n));
        s.textContent = (acted ? 'AI AGENT KA đã thực hiện trong CRM lúc ' : 'Số liệu tra trực tiếp từ CRM lúc ') + new Date().toLocaleTimeString('vi-VN', { hour: '2-digit', minute: '2-digit' });
        t.appendChild(s);
      }
    } catch (e) {
      t.textContent = 'Không kết nối được máy chủ, kiểm tra mạng rồi thử lại.';
    } finally {
      busy = false;
      t.classList.remove('typing');
      target.scrollTop = target.scrollHeight;
    }
  }
  // Nạp lại cuộc trò chuyện đã lưu
  async function loadHistory(target) {
    if (!target || target.dataset.loaded) return;
    target.dataset.loaded = '1';
    try {
      const j = await (await fetch(aiUrl('history'), { credentials: 'same-origin' })).json();
      (j.messages || []).forEach((m) => addMsg(m.text, m.role === 'user' ? 'user' : 'bot', target));
    } catch (e) { /* bỏ qua */ }
  }
  if (inline) loadHistory(inline);
  $$('[data-ai-reset]').forEach((b) => b.addEventListener('click', async () => {
    const fd = new FormData(); fd.append('a', 'reset'); fd.append('_csrf', csrfMeta ? csrfMeta.content : '');
    await fetch(aiUrl('reset'), { method: 'POST', body: fd, credentials: 'same-origin' });
    [inline, box].forEach((el) => { if (el) $$('.msg', el).slice(1).forEach((m) => m.remove()); });
    toast('Đã bắt đầu cuộc trò chuyện mới.');
  }));
  function openAI() { layerIn(); drawer.classList.add('open'); drawer.setAttribute('aria-hidden', 'false'); loadHistory(box); }
  function closeAI() { drawer.classList.remove('open'); drawer.setAttribute('aria-hidden', 'true'); }
  $$('[data-open-ai]').forEach((b) => b.addEventListener('click', (e) => {
    // Nút tròn KA AI ở thanh dưới là link tới trang KA AI: mở ngăn kéo chat; đang ở trang KA AI thì đưa con trỏ vào ô hỏi của trang.
    if (b.tagName === 'A') e.preventDefault();
    const pageForm = inline ? $$('[data-ai-form]').find((f) => !f.closest('#ai-drawer')) : null;
    if (pageForm && b.tagName === 'A') { pageForm.q.focus(); return; }
    openAI();
    const di = drawer.querySelector('input[name="q"]');
    if (di) setTimeout(() => di.focus(), 250);
  }));
  $$('[data-close-ai]').forEach((b) => b.addEventListener('click', () => { closeAI(); layerOut(); }));
  $$('[data-ai-ask]').forEach((b) => b.addEventListener('click', () => ask(b.dataset.aiAsk, !!b.closest('#ai-drawer'))));
  $$('[data-ai-form]').forEach((form) => form.addEventListener('submit', (e) => { e.preventDefault(); const i = form.q; ask(i.value, !!form.closest('#ai-drawer')); i.value = ''; }));
  document.addEventListener('keydown', (e) => { if (e.key === 'Escape' && drawer.classList.contains('open')) { closeAI(); layerOut(); } });

  // ---- Chat nội bộ (bản thử nghiệm, tin nhắn chưa lưu) ----
  const chatForm = $('[data-chat-form]');
  if (chatForm) {
    const list = $('[data-chat-messages]');
    list.scrollTop = list.scrollHeight;
    chatForm.addEventListener('submit', (e) => {
      e.preventDefault();
      const input = chatForm.querySelector('input');
      if (!input.value.trim()) return;
      const d = document.createElement('div');
      d.className = 'msg me';
      d.textContent = input.value;
      const s = document.createElement('small');
      s.textContent = new Date().toLocaleTimeString('vi-VN', { hour: '2-digit', minute: '2-digit' });
      d.appendChild(s);
      list.appendChild(d);
      list.scrollTop = list.scrollHeight;
      input.value = '';
    });
  }
  // Lọc danh sách phòng chat và chọn phòng
  const chatFilter = $('[data-chat-filter]');
  if (chatFilter) chatFilter.addEventListener('input', () => {
    const q = chatFilter.value.trim().toLowerCase();
    $$('[data-room-name]').forEach((r) => { r.hidden = q !== '' && !r.dataset.roomName.includes(q); });
  });
  $$('[data-room-name]').forEach((r) => r.addEventListener('click', () => {
    $$('[data-room-name]').forEach((x) => x.classList.toggle('on', x === r));
    if (!r.classList.contains('on')) return;
    toast('Đang xem bản mẫu Phòng Marketing. Tin nhắn thật sẽ có khi nối cơ sở dữ liệu.');
  }));
  // Menu trái: mở/đóng menu con, lưu theo tài khoản
  const navEl = document.querySelector('[data-nav]');
  if (navEl) {
    let saveTimer;
    const save = () => {
      clearTimeout(saveTimer);
      saveTimer = setTimeout(() => {
        const fd = new FormData();
        fd.append('_csrf', document.querySelector('meta[name=csrf-token]').content);
        navEl.querySelectorAll('.nav-group.open').forEach((g) => fd.append('open[]', g.dataset.group));
        fetch('/?p=pref-nav', { method: 'POST', body: fd, credentials: 'same-origin' }).catch(() => {});
      }, 400);
    };
    navEl.querySelectorAll('[data-nav-toggle]').forEach((b) => b.addEventListener('click', () => {
      const g = b.closest('.nav-group');
      const open = g.classList.toggle('open');
      b.setAttribute('aria-expanded', open ? 'true' : 'false');
      save();
    }));
    // Ghi lại nhóm vừa bấm, các nhóm đang mở và vị trí cuộn; layout.php dùng lại để menu đứng yên khi sang trang mới.
    const bar = document.getElementById('sidebar');
    const remember = () => {
      const open = Array.from(navEl.querySelectorAll('.nav-group.open'), (g) => g.dataset.group);
      try { sessionStorage.setItem('ka_nav_state', JSON.stringify({ top: bar.scrollTop, open })); } catch (e) { /* trình duyệt chặn lưu */ }
    };
    const markGroup = (e) => {
      const a = e.target.closest('a');
      const g = a && a.closest('.nav-group');
      if (g) document.cookie = 'ka_nav=' + encodeURIComponent(g.dataset.group) + '; path=/; SameSite=Lax';
    };
    navEl.addEventListener('click', markGroup);
    navEl.addEventListener('auxclick', markGroup);
    window.addEventListener('pagehide', remember);
  }
})();

// AI AGENT KA: soạn câu trả lời khách trong hộp thư CSKH (nhân viên xem lại rồi mới bấm Gửi)
document.addEventListener('click', async (ev) => {
  const b = ev.target.closest('[data-agent-draft]');
  if (!b) return;
  const form = b.closest('form');
  const ta = form && form.querySelector('textarea[name="text"]');
  if (!ta || b.disabled) return;
  b.disabled = true;
  const old = b.innerHTML;
  b.textContent = 'Đang soạn...';
  try {
    const fd = new FormData(form);
    fd.delete('text');
    if (ta.value.trim() !== '') fd.set('moi', '1'); // đã có bản soạn => soạn bản mới
    const r = await fetch(b.dataset.agentDraft, { method: 'POST', body: fd, credentials: 'same-origin' });
    const j = await r.json().catch(() => ({ error: 'Máy chủ trả lời không hợp lệ (mã ' + r.status + ').' }));
    if (j.text) { ta.value = j.text; ta.focus(); } else { alert(j.error || 'Không soạn được.'); }
  } catch (e) {
    alert('Không kết nối được máy chủ.');
  } finally {
    b.disabled = false;
    b.innerHTML = old;
  }
});

// AI AGENT KA: sao chép kết quả agent
document.addEventListener('click', (ev) => {
  const b = ev.target.closest('[data-copy-agent]');
  if (!b) return;
  const pre = document.querySelector('.agent-out');
  if (pre && navigator.clipboard) navigator.clipboard.writeText(pre.textContent).then(() => { b.textContent = 'Đã sao chép'; });
});

// Gửi biểu mẫu: khoá nút vài giây để không bấm đúp (máy chủ cũng tự bỏ lần gửi trùng); quay lại trang bằng nút Back thì mở khoá ngay
document.addEventListener('submit', (ev) => {
  const f = ev.target;
  if (ev.defaultPrevented || (f.method || '').toLowerCase() !== 'post' || (f.target && f.target !== '_self')) return;
  setTimeout(() => { // chờ trình duyệt lấy xong dữ liệu (cả tên nút vừa bấm) rồi mới khoá
    const bs = Array.from(f.querySelectorAll('button:not([type="button"]):not(:disabled)'));
    bs.forEach((b) => { b.disabled = true; b.dataset.sending = '1'; });
    if (ev.submitter) ev.submitter.classList.add('is-sending');
    setTimeout(unlockForms, 8000);
  }, 0);
});
function unlockForms() {
  document.querySelectorAll('[data-sending]').forEach((b) => { b.disabled = false; delete b.dataset.sending; b.classList.remove('is-sending'); });
}
window.addEventListener('pageshow', unlockForms);

// Điện thoại: banner giữ 2 nút chính, phần còn lại sau nút "⋯"; bộ lọc danh sách mở bằng nút "Lọc"; tab đang xem tự cuộn vào tầm mắt
(() => {
  document.querySelectorAll('.hero-btns').forEach((box) => {
    const items = Array.from(box.children).filter((c) => !c.matches('.data-tag, input, p'));
    if (items.length < 4) return;
    const keep = (items[0].textContent.trim() + items[1].textContent.trim()).length <= 26 ? 2 : 1; // hai nút đầu dài quá thì chỉ giữ một
    items.slice(keep).forEach((c) => c.classList.add('is-extra'));
    const b = document.createElement('button');
    b.type = 'button'; b.className = 'btn-ghost hero-more'; b.textContent = '⋯'; b.setAttribute('aria-label', 'Thêm ' + (items.length - keep) + ' nút'); b.setAttribute('aria-expanded', 'false');
    b.addEventListener('click', () => { const on = box.classList.toggle('open'); b.setAttribute('aria-expanded', String(on)); b.textContent = on ? 'Thu gọn' : '⋯'; });
    box.classList.add('fold');
    box.append(b);
  });
  document.querySelectorAll('[data-flt]').forEach((b) => b.addEventListener('click', () => b.setAttribute('aria-expanded', String(b.closest('form').classList.toggle('open')))));
  document.querySelectorAll('.tabs .on').forEach((on) => { const t = on.closest('.tabs'); if (t.scrollWidth > t.clientWidth) t.scrollLeft = on.offsetLeft - (t.clientWidth - on.offsetWidth) / 2; });
})();

// Vạch vàng báo đang mở trang (chỉ hiện khi chờ quá 0,15 giây)
(() => {
  const bar = document.createElement('div');
  bar.className = 'ka-load';
  document.body.append(bar);
  let t = 0, off = 0;
  const stop = () => { clearTimeout(t); clearTimeout(off); bar.classList.remove('on'); };
  const start = () => { stop(); t = setTimeout(() => bar.classList.add('on'), 150); off = setTimeout(stop, 12000); };
  document.addEventListener('click', (e) => {
    const a = e.target.closest && e.target.closest('a[href]');
    if (!a || e.defaultPrevented || e.button || e.ctrlKey || e.metaKey || e.shiftKey || a.target === '_blank' || a.hasAttribute('download')) return;
    const u = new URL(a.href, location.href);
    if (u.origin !== location.origin || (u.hash && u.pathname + u.search === location.pathname + location.search) || /csv|tep|tai-|xuat/.test(u.searchParams.get('p') || '')) return;
    start();
  });
  document.addEventListener('submit', (e) => { if (!e.defaultPrevented && e.target.target !== '_blank') start(); });
  window.addEventListener('pageshow', stop);
})();
