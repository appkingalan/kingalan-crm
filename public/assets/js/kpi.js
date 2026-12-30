/* KPI & báo cáo kết quả: nhân viên tự điền, gửi chữ + hình + tệp, lead duyệt. */
(() => {
  'use strict';
  const cfg = document.currentScript.dataset;
  const MAX = +cfg.max, TOTAL = +cfg.total, FILES = +cfg.files;
  const dlg = document.getElementById('kp-dlg');
  const board = document.querySelector('[data-kpi]');
  const csrf = document.querySelector('meta[name="csrf-token"]').content;
  const form = dlg.querySelector('[data-kp-form]');
  const msg = dlg.querySelector('[data-kp-msg]');
  const go = dlg.querySelector('[data-kp-go]');
  const toast = (t) => window.KA.toast(t);

  async function api(data, files) {
    const fd = new FormData();
    if (board) { fd.set('ky', board.dataset.ky); fd.set('ngay', board.dataset.ngay); }
    Object.entries(data).forEach(([k, v]) => fd.set(k, v));
    (files || []).forEach((f) => fd.append('files[]', f, f.name));
    fd.set('_csrf', csrf);
    try {
      const r = await fetch('/?p=kpi-api', { method: 'POST', body: fd, credentials: 'same-origin' });
      if (r.status === 413) return { error: 'Tệp quá lớn, bớt tệp rồi gửi lại.' };
      return await r.json();
    } catch (e) { return { error: 'Không kết nối được máy chủ, kiểm tra mạng rồi thử lại.' }; }
  }
  /** Gọi máy chủ rồi tải lại trang (giữ đúng chỗ đang xem). */
  async function run(btn, data) {
    if (btn) btn.disabled = true;
    const j = await api(data);
    if (j.error) { if (btn) btn.disabled = false; toast(j.error); return false; }
    location.reload();
    return true;
  }

  // ---- Báo cáo kết quả ----
  let cur = null, atts = [];
  async function shrink(f) { // ảnh chụp nặng: thu nhỏ trước khi gửi
    if (!/^image\/(jpeg|png|webp)$/.test(f.type)) return f;
    try {
      const b = await createImageBitmap(f, { imageOrientation: 'from-image' }), k = Math.min(1, 2048 / Math.max(b.width, b.height));
      if (k === 1 && f.size < 700000) return f;
      const c = document.createElement('canvas'); c.width = Math.round(b.width * k); c.height = Math.round(b.height * k);
      const x = c.getContext('2d'); x.fillStyle = '#fff'; x.fillRect(0, 0, c.width, c.height); x.drawImage(b, 0, 0, c.width, c.height);
      const o = await new Promise((r) => c.toBlob(r, 'image/jpeg', 0.87));
      return o && o.size < f.size ? new File([o], f.name.replace(/\.\w+$/, '') + '.jpg', { type: 'image/jpeg' }) : f;
    } catch (e) { return f; }
  }
  function draw() {
    const w = dlg.querySelector('[data-kp-atts]');
    w.querySelectorAll('img').forEach((i) => URL.revokeObjectURL(i.src));
    w.hidden = !atts.length; w.replaceChildren();
    atts.forEach((f) => {
      const s = document.createElement('span');
      if (/^image\//.test(f.type)) { const i = document.createElement('img'); i.src = URL.createObjectURL(f); i.alt = f.name; s.append(i); } else { const t = document.createElement('small'); t.textContent = f.name; s.append(t); }
      const x = document.createElement('button'); x.type = 'button'; x.textContent = '×'; x.setAttribute('aria-label', 'Bỏ ' + f.name);
      x.addEventListener('click', () => { atts = atts.filter((a) => a !== f); draw(); });
      s.append(x); w.append(s);
    });
  }
  async function add(list) {
    msg.textContent = '';
    const at = cur;
    for (const raw of list) {
      const f = await shrink(raw);
      if (at !== cur) return;
      if (atts.length >= FILES) { msg.textContent = 'Mỗi báo cáo tối đa ' + FILES + ' tệp.'; break; }
      if (f.size > MAX) { msg.textContent = f.name + ' lớn hơn ' + Math.floor(MAX / 1048576) + ' MB, không gửi được.'; continue; }
      if (atts.reduce((a, b) => a + b.size, f.size) > TOTAL) { msg.textContent = 'Tổng dung lượng quá lớn, bớt tệp hoặc gửi link.'; break; }
      atts.push(f);
    }
    draw();
  }
  dlg.querySelectorAll('[data-kp-file]').forEach((i) => i.addEventListener('change', () => { add([...i.files]); i.value = ''; }));
  dlg.addEventListener('paste', (e) => {
    const f = [...(e.clipboardData ? e.clipboardData.files : [])];
    if (f.length) { e.preventDefault(); add(f.map((x, n) => (x.name && x.name !== 'image.png' ? x : new File([x], 'anh-' + Date.now() + n + '.png', { type: x.type })))); }
  });
  const val = (box, k) => { const i = box.querySelector('[data-v="' + k + '"]'); return i ? i.value : ''; };
  function open(btn) {
    const box = btn.closest('[data-id]'), kind = btn.dataset.kpSend, target = val(box, 'target');
    cur = { kind, id: box.dataset.id }; atts = []; draw(); form.reset(); msg.textContent = ''; go.disabled = false;
    dlg.querySelector('[data-kp-title]').textContent = val(box, 'title');
    const num = dlg.querySelector('[data-kp-num]'), so = box.querySelector('[data-kp-so]');
    num.hidden = kind !== 'kpi' || !target;
    dlg.querySelector('[data-kp-target]').textContent = target ? 'chỉ tiêu ' + target + ' ' + val(box, 'unit') : '';
    if (so) form.elements.actual.value = so.value === '0' ? '' : so.value;
    dlg.showModal();
    form.elements[num.hidden ? 'body' : 'actual'].focus();
  }
  dlg.querySelector('[data-kp-close]').addEventListener('click', () => dlg.close());
  form.addEventListener('submit', async (e) => {
    e.preventDefault();
    if (go.disabled) return;
    if (!form.elements.body.value.trim() && !atts.length) { msg.textContent = 'Ghi vài dòng kết quả hoặc đính kèm hình / tệp.'; return; }
    go.disabled = true; msg.textContent = '';
    const lb = go.querySelector('span'); lb.textContent = 'Đang gửi...';
    const j = await api({ op: 'gui', kind: cur.kind, id: cur.id, body: form.elements.body.value, actual: form.elements.actual.value }, atts);
    if (j.error) { msg.textContent = j.error; go.disabled = false; lb.textContent = 'Hoàn thành'; return; }
    location.reload();
  });

  // ---- Điền, sửa, xoá, duyệt ----
  document.addEventListener('click', (e) => {
    const b = e.target.closest('button');
    if (!b) return;
    const id = () => b.closest('[data-id]').dataset.id;
    if (b.dataset.kpSend) open(b);
    else if (b.dataset.kpBack) run(b, { op: 'rut', kind: b.dataset.kpBack, id: id() });
    else if (b.hasAttribute('data-kp-copy')) run(b, { op: 'chep' });
    else if (b.hasAttribute('data-kp-all')) { b.previousElementSibling.classList.remove('cut'); b.remove(); }
    else if (b.hasAttribute('data-kp-edit')) edit(b.closest('.kp-line'));
    else if (b.hasAttribute('data-kp-del')) { // bấm lần 2 mới xoá
      if (b.dataset.sure) run(b, { op: 'xoa', id: id() });
      else { b.dataset.sure = 1; b.textContent = 'Bấm lần nữa để xoá'; setTimeout(() => { delete b.dataset.sure; b.textContent = 'Xoá'; }, 4000); }
    } else if (b.dataset.kpOp) {
      const w = b.closest('[data-kp-decide]'), note = w.querySelector('[data-kp-note]');
      if (b.dataset.kpOp === 'lai' && !note.value.trim()) { note.focus(); toast('Ghi rõ cần sửa gì để người làm biết.'); return; }
      run(b, { op: b.dataset.kpOp, kind: w.dataset.kind, id: w.dataset.id, note: note.value });
    }
  });
  function edit(line) {
    if (line.querySelector('.kp-add')) return;
    const f = document.createElement('form'); f.className = 'kp-add';
    [['title', 'Việc / chỉ tiêu'], ['target', 'Số lượng'], ['unit', 'Đơn vị'], ['note', 'Ghi chú (tuỳ chọn)']].forEach(([k, ph]) => {
      const i = document.createElement('input'); i.type = 'text'; i.name = k; i.value = val(line, k); i.placeholder = ph; i.setAttribute('aria-label', ph); i.maxLength = { title: 190, target: 30, unit: 40, note: 500 }[k]; if (k === 'target') i.inputMode = 'decimal'; f.append(i);
    });
    const s = document.createElement('button'); s.type = 'submit'; s.className = 'btn-gold'; s.textContent = 'Lưu'; f.append(s);
    f.addEventListener('submit', (e) => { e.preventDefault(); run(s, { op: 'sua', id: line.dataset.id, ...Object.fromEntries(new FormData(f)) }); });
    line.append(f); f.elements.title.focus();
  }
  if (!board) return;
  const addForm = board.querySelector('[data-kp-add]');
  if (addForm) addForm.addEventListener('submit', (e) => { e.preventDefault(); run(addForm.querySelector('button'), { op: 'them', ...Object.fromEntries(new FormData(addForm)) }); });
  board.querySelectorAll('[data-kp-so]').forEach((i) => i.addEventListener('change', () => run(null, { op: 'so', id: i.closest('[data-id]').dataset.id, actual: i.value })));
  const norm = (s) => s.toLowerCase().normalize('NFD').replace(/[\u0300-\u036f]/g, '').replace(/đ/g, 'd');
  const q = board.querySelector('[data-kp-q]');
  if (q) q.addEventListener('input', () => board.querySelectorAll('.kp-man').forEach((m) => { m.hidden = !norm(m.dataset.name).includes(norm(q.value.trim())); }));
})();
