// In đơn sàn: chọn theo nhóm, lấy nhãn từng kiện qua máy chủ, ghép thành 1 PDF theo đúng thứ tự nhóm rồi mở hộp in.
(() => {
  const root = document.querySelector('[data-shp]');
  if (!root) return;
  const $ = (s, r = root) => r.querySelector(s), $$ = (s, r = root) => [...r.querySelectorAll(s)];
  const csrf = document.querySelector('meta[name="csrf-token"]').content;
  const MAX = +root.dataset.max, SHIP_MAX = +root.dataset.shipMax, toShip = root.dataset.state === 'cho';
  const wait = (ms) => new Promise((r) => setTimeout(r, ms));
  $$('[data-shp-wait]').forEach((f) => f.addEventListener('submit', () => { const b = $('button', f); b.disabled = true; b.textContent = 'Đang tải…'; }));

  const bar = $('[data-shp-bar]');
  if (!bar) return;
  const units = $$('[data-shp-u]'), groups = $$('[data-shp-g]'), all = $('[data-shp-all]');
  const picked = () => units.filter((u) => u.checked);
  const can = (u) => !('skip' in u.dataset);
  const mark = (c, list) => { // đủ = mọi đơn in được đã chọn, để bấm lần nữa thì bỏ chọn được
    const n = list.filter((u) => u.checked).length, full = n > 0 && list.every((u) => u.checked || !can(u));
    c.checked = full; c.indeterminate = n > 0 && !full;
    return n;
  };
  const sync = () => {
    groups.forEach((g) => g.classList.toggle('on', mark($('[data-shp-group]', g), $$('[data-shp-u]', g)) > 0));
    const n = mark(all, units);
    bar.hidden = !n;
    $('[data-shp-count]').textContent = `Đã chọn ${n} đơn`;
  };
  // Chọn cả nhóm / tất cả bỏ qua đơn khách xin huỷ và đơn shop tự giao; vẫn tick tay từng đơn được
  const pick = (list, on) => { list.forEach((u) => { u.checked = on && can(u); }); sync(); };
  all.addEventListener('change', () => pick(units, all.checked));
  groups.forEach((g) => {
    $('[data-shp-group]', g).addEventListener('change', (e) => pick($$('[data-shp-u]', g), e.target.checked));
    const t = $('[data-shp-toggle]', g), rows = $('.shp-rows', g);
    t.addEventListener('click', () => { rows.hidden = !rows.hidden; t.setAttribute('aria-expanded', String(!rows.hidden)); });
  });
  units.forEach((u) => u.addEventListener('change', sync));

  ['type', 'size', 'sep'].forEach((k) => { // nhớ lựa chọn giấy in trên máy này
    const el = $(`[data-shp-${k}]`), key = 'ka_shp_' + k, box = el.type === 'checkbox';
    try { const v = localStorage.getItem(key); if (v !== null) { if (box) el.checked = v === '1'; else if ([...el.options].some((o) => o.value === v)) el.value = v; } } catch (e) { /* trình duyệt chặn lưu */ }
    el.addEventListener('change', () => { try { localStorage.setItem(key, box ? (el.checked ? '1' : '0') : el.value); } catch (e) { /* bỏ qua */ } });
  });

  const send = async (page, data) => {
    const body = new FormData();
    Object.entries(data).forEach(([k, v]) => body.append(k, typeof v === 'string' ? v : JSON.stringify(v)));
    const r = await fetch('/?p=' + page, { method: 'POST', body, headers: { 'X-CSRF-Token': csrf } });
    if ((r.headers.get('content-type') || '').includes('application/pdf')) return r.arrayBuffer();
    let j;
    try { j = await r.json(); } catch (e) { throw new Error('Máy chủ không phản hồi đúng, tải lại trang rồi thử lại.'); }
    if (j.error) { const e = new Error(j.error); e.scope = j.scope; throw e; }
    return j;
  };
  const tooMany = () => { const n = picked().length; if (n > MAX) window.KA.toast(`Mỗi lần tối đa ${MAX} đơn, đang chọn ${n}.`); return n > MAX; };

  $('[data-shp-copy]').addEventListener('click', async () => {
    const ids = picked().flatMap((u) => u.dataset.orders.split('\n'));
    try { await navigator.clipboard.writeText(ids.join('\n')); window.KA.toast(`Đã sao chép ${ids.length} mã đơn`); } catch (e) { window.KA.toast('Trình duyệt không cho sao chép.'); }
  });
  $('[data-shp-pick]').addEventListener('submit', (e) => {
    if (tooMany()) { e.preventDefault(); return; }
    $('input[name=keys]', e.target).value = JSON.stringify(picked().map((u) => u.value));
  });
  $('[data-shp-unmark]')?.addEventListener('click', async () => {
    if (tooMany()) return;
    try { await send('in-don-san-da-in', { keys: picked().map((u) => u.value), on: '0' }); location.reload(); } catch (e) { window.KA.toast(e.message); }
  });

  // ---- Lấy nhãn, ghép, in ----
  const dlg = $('[data-shp-run]'), title = $('[data-shp-title]'), msg = $('[data-shp-msg]'), errs = $('[data-shp-errs]'), prog = $('[data-shp-prog]');
  const file = $('[data-shp-file]'), again = $('[data-shp-again]'), close = $('[data-shp-close]');
  let busy = false, dirty = false, frame = null;
  const addErr = (who, why) => { const li = document.createElement('li'); li.textContent = who ? `${who}: ${why}` : why; errs.append(li); };
  const step = (t, i, n) => { msg.textContent = `${t} ${i}/${n}`; prog.style.width = `${n ? (i / n) * 100 : 0}%`; };
  const leave = (e) => { if (busy) e.preventDefault(); };
  window.addEventListener('beforeunload', leave);
  dlg.addEventListener('cancel', leave);
  close.addEventListener('click', () => dlg.close());
  dlg.addEventListener('close', () => { if (dirty) location.reload(); });

  // Tờ phân nhóm vẽ bằng canvas để giữ đúng dấu tiếng Việt
  const sheet = async (pdf, name, wh, n, w, h) => {
    const c = document.createElement('canvas'), x = c.getContext('2d'), k = 3;
    c.width = w * k; c.height = h * k; x.scale(k, k);
    x.fillStyle = '#fff'; x.fillRect(0, 0, w, h); x.fillStyle = '#000';
    x.font = 'bold 54px Arial'; x.fillText(`${n} đơn`, 20, 72);
    x.font = '16px Arial'; x.fillText(wh, 20, 100, w - 40);
    x.font = 'bold 20px Arial';
    let y = 140, line = '';
    name.split(' ').forEach((s) => { if (line && x.measureText(line + ' ' + s).width > w - 40) { x.fillText(line, 20, y); y += 27; line = s; } else line = line ? line + ' ' + s : s; });
    x.fillText(line, 20, y);
    pdf.addPage([w, h]).drawImage(await pdf.embedPng(c.toDataURL('image/png')), { x: 0, y: 0, width: w, height: h });
  };
  const merge = async (jobs) => {
    const { PDFDocument } = window.PDFLib, pdf = await PDFDocument.create(), done = [];
    let last = null;
    for (const j of jobs) {
      if (!j.pdf) continue;
      try {
        const src = await PDFDocument.load(j.pdf, { ignoreEncryption: true });
        const pages = await pdf.copyPages(src, src.getPageIndices());
        if ($('[data-shp-sep]').checked && j.group !== last) {
          const { width, height } = pages[0].getSize();
          await sheet(pdf, j.group.dataset.name, j.group.dataset.wh, jobs.filter((x) => x.pdf && x.group === j.group).length, width, height);
        }
        last = j.group;
        pages.forEach((p) => pdf.addPage(p));
        done.push(j);
      } catch (e) { addErr(j.name, 'tệp nhãn bị lỗi'); }
    }
    return [done.length ? new Blob([await pdf.save()], { type: 'application/pdf' }) : null, done];
  };
  const openPrint = (url) => {
    frame?.remove();
    frame = document.createElement('iframe');
    frame.className = 'shp-frame';
    frame.src = url;
    frame.addEventListener('load', () => { try { frame.contentWindow.focus(); frame.contentWindow.print(); } catch (e) { window.open(url, '_blank'); } });
    document.body.append(frame);
  };

  const run = async (ship) => {
    let jobs = picked().map((u) => ({ key: u.value, name: u.dataset.orders.split('\n')[0], group: u.closest('[data-shp-g]') }));
    const total = jobs.length;
    busy = true; dirty = false; errs.textContent = ''; file.hidden = again.hidden = true; close.disabled = true; prog.style.width = '0';
    dlg.showModal();
    try {
      if (ship) {
        title.textContent = 'Đang chuẩn bị hàng';
        const ok = new Set();
        for (let i = 0; i < total; i += SHIP_MAX) {
          step('Đã gửi', i, total);
          const part = jobs.slice(i, i + SHIP_MAX);
          try {
            const r = await send('in-don-san-giao', { keys: part.map((j) => j.key), cach: $('[data-shp-how]').value });
            r.ok.forEach((k) => ok.add(k));
            if (r.ok.length) dirty = true;
            const why = new Map();
            part.forEach((j) => { const m = r.bad[j.key]; if (m) why.set(m, [...(why.get(m) || []), j.name]); });
            why.forEach((names, m) => addErr(names.length > 3 ? `${names.length} đơn` : names.join(', '), m));
          } catch (e) { // không rõ sàn đã nhận chưa: dừng, không tự gửi lại
            dirty = true;
            addErr('', `${e.message} Dừng tại đây, bấm "Tải đơn mới" để xem đơn nào đã nhận.`);
            break;
          }
        }
        jobs = jobs.filter((j) => ok.has(j.key));
        if (jobs.length) await wait(2500); // sàn cần vài giây để tạo mã vận đơn
      }
      title.textContent = 'Đang lấy nhãn';
      let i = 0, n = 0, stop = null;
      const opts = { loai: $('[data-shp-type]').value, kho_giay: $('[data-shp-size]').value };
      const worker = async () => {
        while (i < jobs.length && !stop) {
          const j = jobs[i++];
          for (let t = ship ? 6 : 2; t > 0 && !stop; t--) {
            try { j.pdf = await send('in-don-san-nhan', { keys: [j.key], ...opts }); break; } catch (e) {
              if (e.scope) { stop = e.message; } else if (t === 1) { addErr(j.name, e.message); } else { await wait(3000); }
            }
          }
          step('Đã lấy', ++n, jobs.length);
        }
      };
      await Promise.all([worker(), worker(), worker()]);
      if (stop) addErr('', stop);
      const [blob, done] = await merge(jobs);
      if (blob) {
        const url = URL.createObjectURL(blob);
        file.href = url; file.hidden = again.hidden = false; again.onclick = () => openPrint(url);
        title.textContent = `Đã ghép ${done.length} nhãn`;
        msg.textContent = done.length < total ? `${total - done.length} đơn chưa in được, xem lý do bên dưới.` : 'Hộp in đang mở. Các đơn này được đánh dấu đã in.';
        openPrint(url);
        dirty = true;
        try { await send('in-don-san-da-in', { keys: done.map((j) => j.key), on: '1' }); } catch (e) { addErr('', 'Chưa đánh dấu được đã in: ' + e.message); }
      } else {
        title.textContent = 'Chưa in được nhãn';
        msg.textContent = ship && jobs.length ? 'Đơn đã chuẩn bị hàng xong, vào mục "Chờ lấy hàng" để in lại.' : '';
      }
    } catch (e) {
      title.textContent = 'Chưa in được nhãn'; addErr('', e.message);
    }
    prog.style.width = '100%'; busy = false; close.disabled = false;
  };

  const ask = $('[data-shp-ship]');
  $('[data-shp-print]').addEventListener('click', () => {
    if (tooMany()) return;
    if (!toShip) { run(false); return; }
    $('[data-shp-n]').textContent = picked().length;
    ask.showModal();
  });
  $('[data-shp-no]').addEventListener('click', () => ask.close());
  $('[data-shp-yes]').addEventListener('click', () => { ask.close(); run(true); });
  sync();
})();
