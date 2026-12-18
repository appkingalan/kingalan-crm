/* KING ALAN AI OS – dữ liệu thật: dòng bảng bấm được, xác nhận xoá, dòng hàng của đơn, định dạng số tiền. */
(() => {
  'use strict';
  const $$ = (s, r = document) => Array.from(r.querySelectorAll(s));
  const fmt = (n) => Math.round(n).toLocaleString('vi-VN');
  const parse = (s) => {
    s = String(s || '').trim().toLowerCase();
    let m = 1;
    if (/(tỷ|ty)$/.test(s)) m = 1e9; else if (/(tr|triệu|trieu)$/.test(s)) m = 1e6; else if (/k$/.test(s)) m = 1e3;
    s = s.replace(/[^\d,.-]/g, '');
    if (m === 1) return Number(s.replace(/[.,]/g, '')) || 0;
    return (Number(s.replace(/\./g, '').replace(',', '.')) || 0) * m;
  };

  // Bấm cả dòng để mở
  $$('tr[data-href]').forEach((tr) => tr.addEventListener('click', (e) => {
    if (e.target.closest('a,button,input,select,label')) return;
    location.href = tr.dataset.href;
  }));

  // Xác nhận trước khi xoá
  $$('form[data-confirm]').forEach((f) => f.addEventListener('submit', (e) => { if (!confirm(f.dataset.confirm)) e.preventDefault(); }));

  // Dòng sản phẩm trong đơn hàng
  $$('[data-lines]').forEach((box) => {
    const body = box.querySelector('tbody');
    const sum = box.querySelector('[data-lines-sum]');
    const calc = () => {
      let total = 0;
      $$('[data-line]', body).forEach((tr) => {
        const q = Number(String(tr.querySelector('[name="items[qty][]"]').value).replace(',', '.')) || 0;
        const p = parse(tr.querySelector('[name="items[price][]"]').value);
        const t = q * p;
        total += t;
        tr.querySelector('[data-line-total]').textContent = t ? fmt(t) : '';
      });
      if (sum) sum.textContent = fmt(total) + ' đ';
    };
    const wire = (tr) => {
      const sel = tr.querySelector('select');
      const price = tr.querySelector('[name="items[price][]"]');
      sel.addEventListener('change', () => {
        const o = sel.selectedOptions[0];
        if (o && o.dataset.price && (!price.value || parse(price.value) === 0)) price.value = fmt(Number(o.dataset.price));
        calc();
      });
      tr.querySelectorAll('input').forEach((i) => i.addEventListener('input', calc));
      price.addEventListener('blur', () => { if (price.value) price.value = fmt(parse(price.value)); calc(); });
      const del = tr.querySelector('[data-line-del]');
      if (del) del.addEventListener('click', () => {
        if ($$('[data-line]', body).length > 1) tr.remove(); else { sel.value = ''; price.value = ''; }
        calc();
      });
    };
    $$('[data-line]', body).forEach(wire);
    const add = box.querySelector('[data-line-add]');
    if (add) add.addEventListener('click', () => {
      const last = $$('[data-line]', body).pop();
      const tr = last.cloneNode(true);
      tr.querySelector('select').value = '';
      tr.querySelector('[name="items[qty][]"]').value = '1';
      tr.querySelector('[name="items[price][]"]').value = '';
      tr.querySelector('[data-line-total]').textContent = '';
      body.appendChild(tr);
      wire(tr);
      tr.querySelector('select').focus();
    });
    calc();
  });

  // Ô số tiền: tự thêm dấu chấm phân cách khi rời ô
  $$('input[data-num]').forEach((i) => i.addEventListener('blur', () => {
    if (!i.value || /[a-zA-Zà-ỹ]/.test(i.value)) return;
    if (i.closest('label') && /tiền|giá|ngân sách|phí|chi|thu|lương|doanh|thanh toán|khấu/i.test(i.closest('label').textContent)) i.value = fmt(parse(i.value));
  }));

  // Cấp quyền Quản trị / Quản lý thì không cần chọn phân hệ
  $$('[data-level]').forEach((sel) => {
    const mods = document.querySelector('[data-mods]');
    const sync = () => { if (mods) mods.style.opacity = sel.value === 'staff' ? 1 : 0.45; };
    sel.addEventListener('change', sync);
    sync();
  });
  // Kế hoạch ý tưởng: thêm / bỏ đầu việc
  $$('[data-plan]').forEach((box) => {
    const renum = () => $$('[data-plan-row]', box).forEach((r, i) => { const n = r.querySelector('.plan-no'); if (n) n.textContent = i + 1; });
    const wire = (row) => row.querySelector('[data-plan-del]').addEventListener('click', () => {
      if ($$('[data-plan-row]', box).length > 1) row.remove();
      else row.querySelectorAll('input:not([type=hidden]),textarea').forEach((i) => { i.value = ''; });
      renum();
    });
    $$('[data-plan-row]', box).forEach(wire);
    const add = box.parentElement.querySelector('[data-plan-add]');
    if (add) add.addEventListener('click', () => {
      const last = $$('[data-plan-row]', box).pop();
      const row = last.cloneNode(true);
      row.querySelectorAll('input,textarea').forEach((i) => { i.value = ''; });
      row.querySelectorAll('select').forEach((sel) => { if (sel.name !== 't_dept[]' && sel.name !== 't_pri[]') sel.value = ''; });
      row.querySelectorAll('small.muted').forEach((x) => x.remove());
      box.appendChild(row);
      wire(row);
      renum();
      row.querySelector('input').focus();
    });
  });

  // Trang đang chờ KA AI xử lý: tự tải lại
  const rl = document.querySelector('[data-reload]');
  if (rl) setTimeout(() => location.reload(), (Number(rl.dataset.reload) || 6) * 1000);
})();

// Đổi hàng loạt trên danh sách (quản lý): chọn dòng → chọn trường → giá trị → Áp dụng
(function () {
  const form = document.getElementById('recBulk');
  if (!form) return;
  const rows = Array.from(document.querySelectorAll('[data-bulk-row]'));
  const all = document.querySelector('[data-bulk-all]');
  const count = form.querySelector('[data-bulk-count]');
  const field = form.querySelector('[data-bulk-field]');
  const showValue = () => form.querySelectorAll('[data-bulk-value]').forEach((s) => { const on = s.dataset.bulkValue === field.value; s.hidden = !on; s.disabled = !on; });
  const sync = () => {
    const n = rows.filter((r) => r.checked).length;
    count.textContent = n;
    form.hidden = n === 0;
    if (all) all.checked = n > 0 && n === rows.length;
  };
  rows.forEach((r) => r.addEventListener('change', sync));
  if (all) all.addEventListener('change', () => { rows.forEach((r) => { r.checked = all.checked; }); sync(); });
  field.addEventListener('change', showValue);
  form.querySelector('[data-bulk-clear]').addEventListener('click', () => { rows.forEach((r) => { r.checked = false; }); sync(); });
  form.addEventListener('submit', (e) => {
    const n = rows.filter((r) => r.checked).length;
    const v = form.querySelector('[data-bulk-value]:not([disabled])');
    if (!n || !confirm('Đổi "' + field.options[field.selectedIndex].text + '" thành "' + (v ? v.options[v.selectedIndex].text : '') + '" cho ' + n + ' dòng?')) e.preventDefault();
  });
  showValue();
  sync();
})();
