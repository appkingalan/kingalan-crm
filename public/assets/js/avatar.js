/**
 * Đổi ảnh đại diện: chọn ảnh -> kéo để căn, thanh trượt để phóng to -> cắt vuông 320px ngay trên trình duyệt -> gửi lên máy chủ.
 * Trang chat dùng chung hộp này cho ảnh nhóm: KAAvatar.open({ title, api, data, removeData, now, has, done }).
 */
(() => {
  const dlg = document.getElementById('avatar-dlg');
  if (!dlg) return;
  const $ = (s) => dlg.querySelector(s);
  const canvas = $('[data-avatar-canvas]'), ctx = canvas.getContext('2d');
  const zoomEl = $('[data-avatar-zoom]'), fileEl = $('[data-avatar-file]'), msg = $('[data-avatar-msg]');
  const saveBtn = $('[data-avatar-save]'), empty = $('[data-avatar-empty]'), crop = $('[data-avatar-crop]');
  const N = canvas.width;
  let img = null, z = 1, ox = 0, oy = 0, drag = null;

  const rm = $('[data-avatar-remove]'), title = $('[data-avatar-title]'), nowBox = $('[data-avatar-now]');
  const mine = { title: title.textContent, api: dlg.dataset.api, data: {}, removeData: { action: 'remove' }, now: nowBox.firstElementChild, has: !rm.hidden };
  let job = mine;
  const open = (o) => {
    job = { ...mine, ...o }; title.textContent = job.title; rm.hidden = !job.has; nowBox.replaceChildren(job.now);
    img = null; fileEl.value = ''; crop.classList.remove('has-img'); empty.hidden = false; zoomEl.hidden = true; saveBtn.disabled = true;
    msg.textContent = ''; msg.className = 'avatar-msg'; if (dlg.showModal) dlg.showModal(); else dlg.setAttribute('open', '');
  };
  window.KAAvatar = { open };
  document.querySelectorAll('[data-avatar-open]').forEach((b) => b.addEventListener('click', (e) => { e.preventDefault(); open(); }));
  $('[data-avatar-pick]').addEventListener('click', () => fileEl.click());

  function base() { return N / Math.min(img.width, img.height); }
  function clamp() {
    const s = base() * z, w = img.width * s, h = img.height * s;
    ox = Math.min(0, Math.max(N - w, ox)); oy = Math.min(0, Math.max(N - h, oy));
  }
  function draw() {
    if (!img) return;
    clamp();
    const s = base() * z;
    ctx.fillStyle = '#fff'; ctx.fillRect(0, 0, N, N);
    ctx.drawImage(img, ox, oy, img.width * s, img.height * s);
  }
  fileEl.addEventListener('change', () => {
    const f = fileEl.files && fileEl.files[0];
    if (!f) return;
    if (!/^image\/(jpeg|png|webp)$/.test(f.type)) { msg.textContent = 'Chỉ nhận ảnh JPG, PNG hoặc WebP.'; msg.className = 'avatar-msg err'; return; }
    const url = URL.createObjectURL(f);
    const im = new Image();
    im.onload = () => {
      img = im; z = 1; zoomEl.value = '1';
      const s = base();
      ox = (N - im.width * s) / 2; oy = (N - im.height * s) / 2;
      crop.classList.add('has-img'); empty.hidden = true; zoomEl.hidden = false; saveBtn.disabled = false;
      msg.textContent = ''; draw();
    };
    im.onerror = () => { msg.textContent = 'Không đọc được ảnh này.'; msg.className = 'avatar-msg err'; };
    im.src = url;
  });
  zoomEl.addEventListener('input', () => {
    if (!img) return;
    const nz = parseFloat(zoomEl.value), c = N / 2;
    ox = c - (c - ox) * nz / z; oy = c - (c - oy) * nz / z; z = nz; draw();
  });
  const scale = () => N / canvas.getBoundingClientRect().width;
  canvas.addEventListener('pointerdown', (e) => { if (!img) return; drag = { x: e.clientX, y: e.clientY, ox, oy }; canvas.setPointerCapture(e.pointerId); });
  canvas.addEventListener('pointermove', (e) => { if (!drag) return; const k = scale(); ox = drag.ox + (e.clientX - drag.x) * k; oy = drag.oy + (e.clientY - drag.y) * k; draw(); });
  canvas.addEventListener('pointerup', () => { drag = null; });
  canvas.addEventListener('pointercancel', () => { drag = null; });

  const form = (o) => { const fd = new FormData(); Object.entries(o).forEach(([k, v]) => fd.append(k, v)); return fd; };
  async function send(fd) {
    fd.append('_csrf', document.querySelector('meta[name="csrf-token"]').content);
    try {
      const res = await fetch(job.api, { method: 'POST', body: fd });
      const j = await res.json();
      return j.error ? { ok: false, msg: j.error } : j;
    } catch (err) { return { ok: false, msg: 'Mất kết nối, chưa lưu được ảnh.' }; }
  }
  async function done(j) {
    msg.textContent = (j && j.msg) || 'Có lỗi.';
    msg.className = 'avatar-msg ' + (j && j.ok ? 'ok' : 'err');
    if (j && j.ok) setTimeout(() => { if (job.done) { dlg.close(); job.done(); } else location.reload(); }, 600);
  }
  saveBtn.addEventListener('click', () => {
    if (!img) return;
    saveBtn.disabled = true; msg.textContent = 'Đang lưu...'; msg.className = 'avatar-msg';
    canvas.toBlob(async (blob) => {
      const fd = form(job.data);
      fd.append('file', blob, 'avatar.jpg');
      const j = await send(fd);
      saveBtn.disabled = false;
      done(j);
    }, 'image/jpeg', 0.9);
  });
  rm.addEventListener('click', async () => done(await send(form(job.removeData))));
})();
