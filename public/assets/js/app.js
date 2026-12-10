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
  $$('[data-toggle-sidebar]').forEach((b) => b.addEventListener('click', () => document.body.classList.toggle('sidebar-open')));

  // ---- Nút chức năng chưa nối dữ liệu ----
  $$('[data-demo]').forEach((b) => b.addEventListener('click', () => toast(`"${b.dataset.demo}" sẽ hoạt động khi nối cơ sở dữ liệu (bản tiếp theo).`)));
  $$('[data-demo-form]').forEach((f) => f.addEventListener('submit', (e) => { e.preventDefault(); toast(f.dataset.demoForm); f.reset(); }));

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

  // ---- Trợ lý KA AI (câu trả lời mẫu, chưa nối mô hình AI) ----
  const drawer = $('#ai-drawer');
  const box = $('[data-ai-messages]');
  const ANSWERS = [
    [/doanh thu|doanh số/i, 'Doanh thu hôm nay tạm tính 198 triệu đồng (+14% so với hôm qua). TikTok Shop dẫn đầu với 612 đơn, Q.P Cosmétique chiếm 61%. (Số liệu mẫu)'],
    [/lịch|họp|hôm nay/i, 'Hôm nay anh có: 08:00 Lễ chào cờ đầu tuần · 09:00 Họp Ban Giám đốc · 13:30 Review dự án Q.P · 15:00 Gặp đối tác Xanh Mart.'],
    [/duyệt|phê duyệt/i, 'Có 6 đề xuất chờ anh duyệt, 2 việc khẩn: ngân sách quảng cáo Tết Q.P (350 triệu) và thanh toán nguyên liệu serum (412,5 triệu). Mở trang Phê duyệt nhé?'],
    [/hết hàng|tồn kho|kho/i, 'Sắp hết: Serum dưỡng trắng 30ml (còn ~4 ngày bán) và Combo rau hữu cơ 2kg (còn ~2 ngày). Em đề xuất tạo phiếu đặt hàng ngay.'],
    [/koc|kol|live/i, 'Top KOC tháng này: @thuha.review (2.410 đơn, 312 triệu), @baongoc.skincare (1.860 đơn). Tối nay 20:00 có live serum Q.P.'],
    [/caption|nội dung|soạn/i, 'Gợi ý caption: "Tết này rạng rỡ theo cách của bạn ✨ Serum Q.P Cosmétique: dưỡng sáng, căng mịn chỉ sau 14 ngày. Ưu đãi mùa Tết đến 30%!"'],
    [/giao việc/i, 'Một việc giao tốt nên có: kết quả cần đạt, hạn chót cụ thể, người chịu trách nhiệm chính và tài liệu kèm theo. Anh ghi thêm tiêu chí "xong" để tránh hiểu nhầm nhé.'],
  ];
  function answer(q) {
    for (const [re, a] of ANSWERS) if (re.test(q)) return a;
    return 'Em đã ghi nhận câu hỏi. Khi KA AI được kết nối mô hình AI và dữ liệu thật (Cài đặt › KA AI), em sẽ trả lời chính xác hơn.';
  }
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
  function ask(q, inDrawer) {
    if (!q.trim()) return;
    const target = inline && !inDrawer ? inline : box;
    if (target === box) openAI();
    addMsg(q, 'user', target);
    const t = addMsg('KA AI đang soạn câu trả lời...', 'bot typing', target);
    setTimeout(() => { t.classList.remove('typing'); t.textContent = answer(q); target.scrollTop = target.scrollHeight; }, 650);
  }
  function openAI() { drawer.classList.add('open'); drawer.setAttribute('aria-hidden', 'false'); }
  function closeAI() { drawer.classList.remove('open'); drawer.setAttribute('aria-hidden', 'true'); }
  $$('[data-open-ai]').forEach((b) => b.addEventListener('click', openAI));
  $$('[data-close-ai]').forEach((b) => b.addEventListener('click', closeAI));
  $$('[data-ai-ask]').forEach((b) => b.addEventListener('click', () => ask(b.dataset.aiAsk, !!b.closest('#ai-drawer'))));
  $$('[data-ai-form]').forEach((form) => form.addEventListener('submit', (e) => { e.preventDefault(); const i = form.q; ask(i.value, !!form.closest('#ai-drawer')); i.value = ''; }));
  document.addEventListener('keydown', (e) => { if (e.key === 'Escape') closeAI(); });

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
  }
})();
