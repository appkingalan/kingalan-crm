/* Bảng giao việc: kéo thả việc giữa các nhân viên, hộp giao việc nhanh (chọn người bằng ảnh), đổi người trên điện thoại. */
(() => {
  'use strict';
  const board = document.querySelector('[data-assign-board]');
  const dlg = document.getElementById('gv-dlg');
  if (!board || !dlg) return;
  const $$ = (s, r = document) => Array.from(r.querySelectorAll(s));
  const form = dlg.querySelector('form');
  const msg = dlg.querySelector('[data-gv-msg]');
  const send = dlg.querySelector('[data-gv-send]');
  const picks = $$('.gv-pick', dlg);
  const csrf = document.querySelector('meta[name="csrf-token"]').content;
  async function api(fd) {
    fd.set('_csrf', csrf);
    try {
      const r = await fetch('/?p=giao-viec-api', { method: 'POST', body: fd, credentials: 'same-origin' });
      return await r.json();
    } catch (e) { return { error: 'Không kết nối được máy chủ, kiểm tra mạng rồi thử lại.' }; }
  }
  const norm = (s) => s.toLowerCase().normalize('NFD').replace(/[\u0300-\u036f]/g, '').replace(/đ/g, 'd');

  // ---- Lọc người theo tên / phòng ban ----
  const q = board.querySelector('[data-gv-q]');
  const dep = board.querySelector('[data-gv-dept]');
  const people = $$('.gv-person', board);
  function filter() {
    let n = 0;
    people.forEach((p) => {
      const show = (!dep.value || p.dataset.dept === dep.value) && norm(p.dataset.name).includes(norm(q.value.trim()));
      p.hidden = !show; n += show ? 1 : 0;
    });
    board.querySelector('[data-gv-empty]').hidden = n > 0;
  }
  q.addEventListener('input', filter);
  dep.addEventListener('change', filter);

  // ---- Hộp giao việc ----
  let moving = 0; // > 0: đang đổi người cho việc này; 0: giao việc mới
  function refresh() {
    const on = picks.filter((p) => p.querySelector('input').checked);
    picks.forEach((p) => p.classList.toggle('on', p.querySelector('input').checked));
    if (moving) { send.textContent = on.length ? 'Chuyển cho ' + on[0].dataset.name : 'Chọn người nhận'; } else {
      send.textContent = on.length > 1 ? 'Giao cho ' + on.length + ' người' : (on.length ? 'Giao cho ' + on[0].dataset.name : 'Giao việc');
    }
    send.disabled = !on.length;
  }
  function open(opt) {
    moving = opt.move || 0;
    dlg.classList.toggle('moving', !!moving);
    dlg.querySelector('[data-gv-title]').textContent = moving ? 'Đổi người làm' : 'Giao việc';
    dlg.querySelector('[data-gv-task]').textContent = moving ? opt.title : '';
    form.elements.title.required = !moving;
    picks.forEach((p) => {
      const i = p.querySelector('input');
      i.checked = !!opt.user && i.value === opt.user;
      p.hidden = !!moving && i.value === opt.from;
    });
    msg.textContent = '';
    refresh();
    dlg.showModal();
    if (!moving) form.elements.title.focus();
  }
  picks.forEach((p) => p.querySelector('input').addEventListener('change', (e) => {
    if (moving && e.target.checked) picks.forEach((o) => { const i = o.querySelector('input'); if (i !== e.target) i.checked = false; });
    refresh();
  }));
  document.addEventListener('click', (e) => {
    const n = e.target.closest('[data-gv-new]');
    if (n) { e.preventDefault(); open({ user: n.dataset.gvNew }); return; }
    const m = e.target.closest('[data-gv-move]');
    if (m) { const c = m.closest('.gv-task'); open({ move: +c.dataset.id, title: c.dataset.title, from: c.dataset.user }); return; }
    const more = e.target.closest('[data-gv-more]');
    if (more) { more.closest('.gv-tasks').classList.add('all'); more.remove(); }
  });
  dlg.querySelector('[data-gv-close]').addEventListener('click', () => dlg.close());
  const when = form.elements.deadline;
  const quick = $$('[data-gv-due]', dlg);
  const markDue = () => quick.forEach((b) => b.classList.toggle('on', b.dataset.gvDue === when.value));
  quick.forEach((b) => b.addEventListener('click', () => { when.value = b.dataset.gvDue; markDue(); }));
  when.addEventListener('input', markDue);
  markDue();

  form.addEventListener('submit', async (e) => {
    e.preventDefault();
    const fd = new FormData(form);
    send.disabled = true;
    msg.textContent = '';
    if (moving) {
      const to = fd.get('nguoi[]');
      const c = board.querySelector('.gv-task[data-id="' + moving + '"]');
      dlg.close();
      await move(c, to);
      return;
    }
    fd.set('op', 'giao');
    const j = await api(fd);
    if (j.error) { msg.textContent = j.error; refresh(); return; }
    location.reload();
  });

  // ---- Chuyển việc sang người khác ----
  const count = (p, d) => { const b = p && p.querySelector('[data-gv-n]'); if (b) b.textContent = Math.max(0, (+b.textContent || 0) + d); };
  const box = (user) => board.querySelector(user ? '.gv-person[data-user="' + CSS.escape(user) + '"]' : '.gv-none');
  async function move(c, to) {
    const from = c.dataset.user;
    if (!to || to === from) return;
    const home = c.parentNode, next = c.nextSibling, src = c.closest('.gv-person'), dst = box(to);
    const list = dst.querySelector('.gv-tasks');
    list.prepend(c);
    c.classList.add('busy');
    const fd = new FormData(); fd.set('op', 'chuyen'); fd.set('id', c.dataset.id); fd.set('to', to);
    const j = await api(fd);
    c.classList.remove('busy');
    if (j.error) { home.insertBefore(c, next); window.KA.toast(j.error); return; }
    c.dataset.user = to;
    count(src, -1); count(dst, 1);
    const st = c.querySelector('[data-gv-state]');
    if (st && /^(Đã xem|Chưa xem|Người cũ|Cần làm)/.test(st.textContent)) { st.textContent = to === board.dataset.me ? 'Cần làm' : 'Chưa xem'; st.className = 'pill mute'; }
    const none = board.querySelector('.gv-none');
    if (none && !none.querySelector('.gv-task')) none.hidden = true;
    window.KA.toast(j.msg);
  }

  // ---- Kéo thả (máy tính) ----
  let drag = null;
  board.addEventListener('dragstart', (e) => {
    const c = e.target.closest('.gv-task[draggable="true"]');
    if (!c) return;
    drag = c;
    e.dataTransfer.effectAllowed = 'move';
    e.dataTransfer.setData('text/plain', c.dataset.id);
    setTimeout(() => { c.classList.add('drag'); board.classList.add('dragging'); });
  });
  const clear = () => $$('.gv-person.over', board).forEach((p) => p.classList.remove('over'));
  board.addEventListener('dragend', () => { if (drag) drag.classList.remove('drag'); drag = null; board.classList.remove('dragging'); clear(); });
  board.addEventListener('dragover', (e) => {
    const p = drag && e.target.closest('.gv-person');
    if (!p) { clear(); return; }
    e.preventDefault();
    if (!p.classList.contains('over')) { clear(); p.classList.add('over'); }
  });
  board.addEventListener('drop', (e) => {
    const p = drag && e.target.closest('.gv-person');
    if (!p) return;
    e.preventDefault();
    move(drag, p.dataset.user);
  });
})();
