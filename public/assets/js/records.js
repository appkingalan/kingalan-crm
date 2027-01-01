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

  // Số lượng kiểu Việt: "1.500" = 1500, "1,5" = 1.5 (giống vn_number ở máy chủ)
  const qnum = (s) => {
    s = String(s || '').replace(/\s+/g, '');
    if (/^-?[1-9]\d{0,2}(\.\d{3})+(,\d+)?$/.test(s) || (s.match(/\./g) || []).length > 1 || (s.includes('.') && s.includes(','))) s = s.replace(/\./g, '');
    return Number(s.replace(',', '.')) || 0;
  };

  // Bấm cả dòng để mở
  $$('tr[data-href]').forEach((tr) => tr.addEventListener('click', (e) => {
    if (e.target.closest('a,button,input,select,label')) return;
    location.href = tr.dataset.href;
  }));

  // Xác nhận trước khi xoá
  $$('form[data-confirm]').forEach((f) => f.addEventListener('submit', (e) => { if (!f._ask && !confirm(f.dataset.confirm)) e.preventDefault(); }));

  // Nút chép (mã vận đơn...)
  $$('[data-copy]').forEach((b) => b.addEventListener('click', () => {
    const t = b.dataset.copy; const done = () => { const o = b.innerHTML; b.textContent = b.dataset.open ? 'Đã chép, dán vào Zalo' : 'Đã chép'; setTimeout(() => { b.innerHTML = o; }, 2000); if (b.dataset.open) window.open(b.dataset.open, '_blank', 'noopener'); if (b.dataset.log) { const [e, id, kind] = b.dataset.log.split(':'); const fd = new FormData(); fd.append('e', e); fd.append('id', id); fd.append('kind', kind); const m = document.querySelector('meta[name="csrf-token"]'); fd.append('_csrf', m ? m.content : ''); fetch('/?p=ql-lien-he', { method: 'POST', body: fd, credentials: 'same-origin' }).catch(() => {}); } };
    if (navigator.clipboard && window.isSecureContext) navigator.clipboard.writeText(t).then(done, () => window.prompt('Chép mã:', t));
    else window.prompt('Chép mã:', t);
  }));

  // Đơn mua: bấm "Đã nhận hàng" => mở ô số lô / hạn dùng rồi xác nhận
  $$('[data-toggle-recv]').forEach((b) => b.addEventListener('click', () => {
    const f = b.closest('.panel') && b.closest('.panel').querySelector('.recv-form');
    if (f) { f.hidden = !f.hidden; if (!f.hidden) { const i = f.querySelector('input:not([type=hidden])'); if (i) i.focus(); } }
  }));

  // Ô chọn dài (khách hàng, sản phẩm, NCC... > 15 lựa chọn): thêm ô "Gõ để tìm" lọc theo tên / mã, không phân biệt dấu
  const fold = (t) => String(t || '').toLowerCase().normalize('NFD').replace(/[\u0300-\u036f]/g, '').replace(/đ/g, 'd');
  $$('.rec-form select').forEach((sel) => {
    if (sel.disabled || sel.multiple || sel.options.length <= 15) return;
    const f = document.createElement('input');
    f.type = 'search'; f.className = 'sel-find'; f.placeholder = 'Gõ để tìm…'; f.setAttribute('aria-label', 'Tìm trong danh sách'); f.autocomplete = 'off';
    (sel.parentElement.classList.contains('rec-ref') ? sel.parentElement : sel).before(f);
  });
  document.addEventListener('input', (e) => {
    const f = e.target.closest && e.target.closest('.sel-find');
    if (!f) return;
    const nx = f.nextElementSibling;
    const sel = nx && (nx.tagName === 'SELECT' ? nx : nx.querySelector('select'));
    if (!sel) return;
    const words = fold(f.value).split(/\s+/).filter(Boolean);
    let first = null;
    Array.from(sel.options).forEach((o) => {
      if (!o.value) { o.hidden = false; return; }
      const t = fold(o.textContent);
      const hit = words.every((w) => t.includes(w));
      o.hidden = !hit;
      if (hit && !first) first = o;
    });
    const cur = sel.selectedOptions[0];
    if (words.length && first && (!cur || !cur.value || cur.hidden)) {
      sel.value = first.value;
      sel.dispatchEvent(new Event('change', { bubbles: true }));
    }
  });
  document.addEventListener('keydown', (e) => { // Enter trong ô tìm: không gửi form, chuyển sang ô kế tiếp
    if (e.key === 'Enter' && e.target.classList && e.target.classList.contains('sel-find')) { e.preventDefault(); const nx = e.target.nextElementSibling; const sel = nx && (nx.tagName === 'SELECT' ? nx : nx.querySelector('select')); if (sel) sel.focus(); }
  });

  // Dòng sản phẩm trong đơn hàng
  $$('[data-lines]').forEach((box) => {
    const body = box.querySelector('tbody');
    const sum = box.querySelector('[data-lines-sum]');
    const calc = () => {
      let total = 0;
      $$('[data-line]', body).forEach((tr) => {
        const q = qnum(tr.querySelector('[name="items[qty][]"]').value);
        const p = parse(tr.querySelector('[name="items[price][]"]').value);
        const t = q * p;
        total += t;
        tr.querySelector('[data-line-total]').textContent = t ? fmt(t) : '';
        // Đơn bán: số lượng vượt tồn kho => tô đỏ ô SL + gợi ý (vẫn cho lưu: có thể hàng sắp về)
        const sel = tr.querySelector('[name="items[product_id][]"]'), qi = tr.querySelector('[name="items[qty][]"]');
        const o = sel && sel.selectedOptions[0];
        const st = form && fi('status') ? fi('status').value : '';
        const over = !!(form && fi('discount') && st !== 'Đã giao' && st !== 'Đã huỷ' && o && o.value && o.dataset.stock !== undefined && q > Number(o.dataset.stock));
        qi.classList.toggle('over-stock', over);
        qi.title = over ? 'Vượt tồn kho: còn ' + fmt(Number(o.dataset.stock)) : '';
      });
      if (sum) sum.textContent = fmt(total) + ' đ';
      summary(total);
      cross();
    };
    // Khách hay mua kèm: sản phẩm thường nằm chung đơn với các món đã chọn => nút thêm nhanh
    let crossMap = null;
    try { crossMap = box.dataset.cross ? JSON.parse(box.dataset.cross) : null; } catch (e) { crossMap = null; }
    let crossBox = null;
    const cross = () => {
      if (!crossMap) return;
      const chosen = new Set($$('[data-line] select', body).map((s) => s.value).filter(Boolean));
      const score = {};
      chosen.forEach((id) => (crossMap[id] || []).forEach(([q, n]) => { if (!chosen.has(String(q))) score[q] = (score[q] || 0) + n; }));
      const anySel = $$('[data-line] select', body)[0];
      const top = Object.entries(score).sort((a, b) => b[1] - a[1]).slice(0, 3)
        .map(([q, n]) => [q, n, anySel && anySel.querySelector('option[value="' + q + '"]')]).filter((x) => x[2]);
      if (!top.length) { if (crossBox) { crossBox.remove(); crossBox = null; } return; }
      if (!crossBox) { crossBox = document.createElement('div'); crossBox.className = 'line-cross'; box.appendChild(crossBox); }
      crossBox.textContent = '';
      const lb = document.createElement('small'); lb.className = 'muted'; lb.textContent = 'Khách hay mua kèm:'; crossBox.appendChild(lb);
      top.forEach(([q, n, o]) => {
        const b = document.createElement('button'); b.type = 'button'; b.className = 'btn-ghost sm';
        b.textContent = '+ ' + o.textContent.trim(); b.title = n + ' đơn trước có mua chung';
        b.addEventListener('click', () => {
          let tr = $$('[data-line]', body).find((r) => !r.querySelector('select').value);
          if (!tr) { const ad = box.querySelector('[data-line-add]'); if (!ad) return; ad.click(); tr = $$('[data-line]', body).pop(); }
          const sel = tr.querySelector('select'); sel.value = q; sel.dispatchEvent(new Event('change'));
        });
        crossBox.appendChild(b);
      });
    };
    // Đơn hàng: tóm tắt tiền ngay khi gõ (tạm tính − chiết khấu + phí ship = tổng; đã trả; còn phải thu)
    const form = box.closest('form');
    const fi = (n) => form && form.querySelector('[name="' + n + '"]');
    let sumBox = null;
    const summary = (sub) => {
      const disc = fi('discount'), ship = fi('shipping');
      if (!disc || !ship) return;
      if (!sumBox) {
        sumBox = document.createElement('div');
        sumBox.className = 'order-sum';
        sumBox.setAttribute('aria-live', 'polite');
        box.after(sumBox);
      }
      const d = parse(disc.value), sh = parse(ship.value), paid = fi('paid') ? parse(fi('paid').value) : 0;
      const tot = Math.max(0, sub - d + sh), owe = tot - paid;
      const promo = fi('promo_id');
      const cell = (k, v, c) => '<span' + (c ? ' class="' + c + '"' : '') + '><small>' + k + '</small><b>' + v + '</b></span>';
      sumBox.innerHTML = cell('Tạm tính', fmt(sub) + ' đ')
        + (d ? cell('Chiết khấu', '− ' + fmt(d) + ' đ') : '')
        + (sh ? cell('Phí vận chuyển', '+ ' + fmt(sh) + ' đ') : '')
        + cell('Tổng cộng', fmt(tot) + ' đ', 'tot')
        + (paid ? cell('Đã thanh toán', fmt(paid) + ' đ') : '')
        + cell(owe > 0 ? 'Còn phải thu' : (owe < 0 ? 'Trả thừa' : 'Còn phải thu'), fmt(Math.abs(owe)) + ' đ', owe > 0 ? 'owe' : 'ok')
        + (promo && promo.value ? '<em>Khuyến mãi đã chọn sẽ được CRM tự trừ / thêm quà khi lưu.</em>' : '');
    };
    if (form) ['discount', 'shipping', 'paid', 'promo_id', 'status'].forEach((n) => { const el = fi(n); if (el) { el.addEventListener('input', calc); el.addEventListener('change', calc); } });
    // Giá lần trước của khách / NCC đang chọn: tự điền khi chọn sản phẩm + ghi chú nhỏ dưới ô sản phẩm
    let hist = {};
    let best = {}; // đơn mua: NCC khác có giá nhập gần nhất rẻ hơn
    let tier = null; // chính sách giá theo loại khách: {kind, base: 'le'|'si', pct}
    const tierPrice = (o) => {
      if (!o || !o.value) return 0;
      if (!tier) return Number(o.dataset.price) || 0;
      const le = Number(o.dataset.retail) || 0, si = Number(o.dataset.whole) || 0;
      const b = tier.base === 'le' ? le : (si || le);
      return b > 0 ? Math.round(b * (100 - (Number(tier.pct) || 0)) / 100 / 100) * 100 : 0;
    };
    // Giá tự điền cho 1 dòng: giá lần trước của khách > chính sách giá theo loại khách > giá sỉ / lẻ mặc định
    const autoPrice = (tr) => {
      const sel = tr.querySelector('select');
      const o = sel.selectedOptions[0];
      const x = hist[sel.value];
      return x ? x.price : tierPrice(o);
    };
    const reprice = (tr, force) => {
      const price = tr.querySelector('[name="items[price][]"]');
      const cur = parse(price.value);
      if (!force && price.value && cur !== 0 && String(cur) !== tr.dataset.auto) return; // người dùng đã tự sửa giá
      const v = autoPrice(tr);
      if (v > 0) { price.value = fmt(v); tr.dataset.auto = String(v); }
    };
    const refSel = box.dataset.hist ? box.closest('form').querySelector('select[name="' + box.dataset.histRef + '"]') : null;
    const hint = (tr) => {
      const sel = tr.querySelector('select');
      let h = tr.querySelector('.line-hist');
      const x = hist[sel.value];
      const bx = best[sel.value];
      if (!x && !bx) { if (h) h.remove(); return; }
      if (!h) { h = document.createElement('small'); h.className = 'line-hist muted'; sel.parentNode.appendChild(h); }
      h.textContent = (x ? 'Lần trước ' + fmt(x.price) + ' đ · ' + x.code + ' ' + x.date : '')
        + (bx ? (x ? ' · ' : '') + 'NCC ' + bx.name + ' rẻ hơn: ' + fmt(bx.price) + ' đ (' + bx.date + ')' : '');
    };
    const loadHist = () => {
      hist = {}; best = {};
      if (!refSel || !refSel.value) { $$('[data-line]', body).forEach(hint); return; }
      fetch(box.dataset.hist + '&id=' + encodeURIComponent(refSel.value), { headers: { Accept: 'application/json' } })
        .then((r) => r.ok ? r.json() : {}).then((j) => {
          hist = j.items || {};
          best = j.best || {};
          tier = j.tier || null;
          $$('[data-line]', body).forEach((tr) => { hint(tr); reprice(tr, false); });
          let tip = box.querySelector('.line-tier');
          if (tier && tier.kind) {
            if (!tip) { tip = document.createElement('small'); tip.className = 'line-tier muted'; box.insertBefore(tip, box.firstChild); }
            tip.textContent = 'Khách ' + tier.kind + ': ' + (tier.base === 'le' ? 'giá lẻ' : 'giá sỉ') + (Number(tier.pct) > 0 ? ' − ' + tier.pct + '%' : '') + ' (giá lần trước của khách được ưu tiên)';
          } else if (tip) tip.remove();
          let warn = box.querySelector('.line-alert');
          if (j.note) {
            if (!warn) { warn = document.createElement('p'); warn.className = 'line-alert'; box.insertBefore(warn, box.firstChild); }
            warn.textContent = '⚠ Lưu ý khách: ' + j.note;
          } else if (warn) warn.remove();
          calc();
        }).catch(() => {});
    };
    if (refSel) { refSel.addEventListener('change', loadHist); loadHist(); }
    const wire = (tr) => {
      const sel = tr.querySelector('select');
      const price = tr.querySelector('[name="items[price][]"]');
      sel.addEventListener('change', () => {
        reprice(tr, !price.value || parse(price.value) === 0 || String(parse(price.value)) === tr.dataset.auto);
        hint(tr);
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
      const fd = tr.querySelector('.sel-find'); if (fd) fd.value = '';
      Array.from(tr.querySelector('select').options).forEach((o) => { o.hidden = false; });
      tr.querySelector('[name="items[qty][]"]').value = '1';
      tr.querySelector('[name="items[price][]"]').value = '';
      delete tr.dataset.auto;
      tr.querySelector('[data-line-total]').textContent = '';
      const oldHint = tr.querySelector('.line-hist'); if (oldHint) oldHint.remove();
      body.appendChild(tr);
      wire(tr);
      (tr.querySelector('.sel-find') || tr.querySelector('select')).focus();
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

  // Cấp quyền: mục lớn có các mục nhỏ, tích mục lớn = tích hết mục nhỏ bên trong
  $$('[data-mods]').forEach((box) => {
    const groups = $$('[data-mods-g]', box);
    const subs = (g) => $$('input[type=checkbox][name="subs[]"], input[data-mods-fix]', g);
    // Hai dòng menu chung một quyền: tích dòng này thì dòng kia theo
    const same = (i) => { if (i.name) subs(box).forEach((x) => { if (x !== i && x.name && x.value === i.value && !x.disabled) x.checked = i.checked; }); };
    const count = (g) => {
      const all = subs(g);
      const n = all.filter((i) => i.checked).length;
      const head = g.querySelector('[data-mods-all]');
      head.checked = n === all.length;
      head.indeterminate = n > 0 && n < all.length;
      head.disabled = all.every((i) => i.disabled);
      g.querySelector('[data-mods-n]').textContent = n + '/' + all.length;
    };
    // Bỏ cả mục lớn thì không bỏ các dòng thuộc mục lớn khác
    const set = (g, on) => { subs(g).forEach((i) => { if (!i.disabled && (on || !i.hasAttribute('data-mods-link'))) { i.checked = on; same(i); } }); groups.forEach(count); };
    groups.forEach((g) => {
      g.querySelector('[data-mods-all]').addEventListener('change', (ev) => { set(g, ev.target.checked); });
      subs(g).forEach((i) => i.addEventListener('change', () => { same(i); groups.forEach(count); }));
      count(g);
    });
    $$('[data-mods-set]', box).forEach((b) => b.addEventListener('click', () => groups.forEach((g) => set(g, b.dataset.modsSet === '1'))));
    const open = box.querySelector('[data-mods-open]');
    if (open) open.addEventListener('click', () => {
      const to = !groups.every((g) => g.open);
      groups.forEach((g) => { g.open = to; });
      open.textContent = to ? 'Thu gọn' : 'Mở hết mục nhỏ';
    });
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
    if (!n || !confirm('Đổi "' + field.options[field.selectedIndex].text + '" thành "' + (v ? (v.options ? v.options[v.selectedIndex].text : (v.value || '(bỏ trống)')) : '') + '" cho ' + n + ' dòng?')) e.preventDefault();
  });
  showValue();
  sync();
})();

// Gõ @ trong ô bình luận để chọn đồng nghiệp cần nhắc (chèn @username; người đó nhận thông báo riêng)
(() => {
  const ta = document.querySelector('textarea[data-mention]');
  if (!ta) return;
  let users = [];
  try { users = JSON.parse(ta.dataset.mention || '[]'); } catch (_) { return; }
  const fold = s => s.normalize('NFD').replace(/[\u0300-\u036f]/g, '').replace(/đ/gi, 'd').toLowerCase();
  const box = document.createElement('div');
  box.className = 'mention-box';
  box.hidden = true;
  ta.parentElement.style.position = 'relative';
  ta.parentElement.appendChild(box);
  let at = -1, sel = 0, list = [];
  const close = () => { box.hidden = true; at = -1; };
  const pick = u => {
    const caret = ta.selectionStart;
    ta.value = ta.value.slice(0, at) + '@' + u[0] + ' ' + ta.value.slice(caret);
    const pos = at + u[0].length + 2;
    ta.setSelectionRange(pos, pos);
    close();
    ta.focus();
  };
  const render = () => {
    box.innerHTML = '';
    list.forEach((u, i) => {
      const b = document.createElement('button');
      b.type = 'button';
      b.className = i === sel ? 'on' : '';
      const n = document.createElement('b'); n.textContent = u[1];
      const s = document.createElement('small'); s.textContent = '@' + u[0];
      b.append(n, s);
      b.addEventListener('mousedown', ev => { ev.preventDefault(); pick(u); });
      box.appendChild(b);
    });
    box.hidden = !list.length;
  };
  ta.addEventListener('input', () => {
    const before = ta.value.slice(0, ta.selectionStart);
    const m = before.match(/(^|[\s(])@([^\s@]{0,30})$/);
    if (!m) { close(); return; }
    at = before.length - m[2].length - 1;
    const q = fold(m[2]);
    list = users.filter(u => fold(u[0]).includes(q) || fold(u[1]).includes(q)).slice(0, 6);
    sel = 0;
    render();
  });
  ta.addEventListener('keydown', ev => {
    if (box.hidden) return;
    if (ev.key === 'ArrowDown' || ev.key === 'ArrowUp') { ev.preventDefault(); sel = (sel + (ev.key === 'ArrowDown' ? 1 : list.length - 1)) % list.length; render(); }
    else if (ev.key === 'Enter' || ev.key === 'Tab') { ev.preventDefault(); pick(list[sel]); }
    else if (ev.key === 'Escape') { close(); }
  });
  ta.addEventListener('blur', () => setTimeout(close, 150));
})();

// Dạng thẻ (kanban): kéo thẻ sang cột khác => đổi giai đoạn / trạng thái ngay, lỗi thì trả thẻ về chỗ cũ
(() => {
  const kb = document.querySelector('[data-kb]');
  if (!kb) return;
  let drag = null, from = null;
  const short = v => v >= 1e9 ? (Math.round(v / 1e8) / 10).toLocaleString('vi-VN') + ' tỷ' : v >= 1e6 ? Math.round(v / 1e6).toLocaleString('vi-VN') + ' tr' : v > 0 ? Math.round(v).toLocaleString('vi-VN') + ' đ' : '';
  const count = col => {
    const cards = col.querySelectorAll('.kb-card');
    const p = col.querySelector('header .pill'); if (p) p.textContent = cards.length;
    const s = col.querySelector('[data-kb-sum]'); if (s) s.textContent = short([...cards].reduce((a, c) => a + (+c.dataset.kbVal || 0), 0));
    const em = col.querySelector('.kb-empty'); if (em) em.hidden = cards.length > 0;
  };
  kb.addEventListener('dragstart', ev => {
    const c = ev.target.closest('.kb-card'); if (!c) return;
    drag = c; from = c.parentElement; c.classList.add('drag');
    ev.dataTransfer.effectAllowed = 'move';
    ev.dataTransfer.setData('text/plain', c.dataset.kbId);
  });
  kb.addEventListener('dragend', () => { if (drag) drag.classList.remove('drag'); kb.querySelectorAll('.kb-col.over').forEach(c => c.classList.remove('over')); });
  kb.addEventListener('dragover', ev => { const col = ev.target.closest('.kb-col'); if (!col || !drag) return; ev.preventDefault(); kb.querySelectorAll('.kb-col.over').forEach(c => c !== col && c.classList.remove('over')); col.classList.add('over'); });
  const move = async (card, col) => {
    const list = col.querySelector('.kb-list'), back = card.parentElement;
    if (!list || list === back) return;
    list.prepend(card); count(col); count(back.closest('.kb-col'));
    const fd = new FormData();
    fd.append('_csrf', kb.dataset.csrf); fd.append('e', kb.dataset.kb); fd.append('id', card.dataset.kbId); fd.append('to', col.dataset.kbCol);
    try {
      const r = await fetch(kb.dataset.kbUrl, { method: 'POST', body: fd, credentials: 'same-origin' });
      const j = await r.json();
      if (!j.ok) throw new Error(j.error || 'Không đổi được.');
      card.classList.add('moved'); setTimeout(() => card.classList.remove('moved'), 900);
      const sel = card.querySelector('.kb-move'); if (sel) sel.value = '';
    } catch (err) {
      back.prepend(card); count(col); count(back.closest('.kb-col'));
      alert(err.message);
    }
  };
  kb.addEventListener('drop', ev => {
    const col = ev.target.closest('.kb-col'); if (!col || !drag) return;
    ev.preventDefault(); col.classList.remove('over');
    move(drag, col);
  });
  // Điện thoại / máy tính bảng không kéo thả được: mỗi thẻ có ô "Chuyển sang…" để đổi cột
  if (window.matchMedia('(hover: none), (pointer: coarse)').matches) {
    const cols = [...kb.querySelectorAll('.kb-col')];
    kb.querySelectorAll('.kb-card').forEach(card => {
      const sel = document.createElement('select');
      sel.className = 'kb-move'; sel.setAttribute('aria-label', 'Chuyển sang cột khác');
      sel.add(new Option('Chuyển sang…', ''));
      cols.forEach(c => sel.add(new Option(c.dataset.kbCol, c.dataset.kbCol)));
      sel.addEventListener('click', ev => { ev.stopPropagation(); });
      sel.addEventListener('change', () => { const c = cols.find(x => x.dataset.kbCol === sel.value); if (c && c !== card.closest('.kb-col')) move(card, c); else sel.value = ''; });
      card.appendChild(sel);
    });
    kb.addEventListener('click', ev => { if (ev.target.closest('.kb-move')) ev.preventDefault(); }, true);
  }
})();

// Ô nhiều người (Người tham dự): bấm chip để thêm tên vào ô chữ, bấm lại để bỏ
(() => {
  document.addEventListener('click', (ev) => {
    const b = ev.target.closest('.pick-chips [data-pick]');
    if (!b) return;
    ev.preventDefault();
    const wrap = b.closest('.pick-chips');
    const input = wrap.closest('form')?.querySelector('[name="' + wrap.dataset.pickFor + '"]');
    if (!input) return;
    const v = b.dataset.pick;
    const cur = input.value;
    const at = cur.toLowerCase().indexOf(v.toLowerCase());
    input.value = (at >= 0 ? cur.slice(0, at) + cur.slice(at + v.length) : (cur.trim() ? cur.trim() + ', ' : '') + v)
      .replace(/\s*,\s*(,\s*)+/g, ', ').replace(/^\s*,\s*|\s*,\s*$/g, '').trim();
    input.dispatchEvent(new Event('input', { bubbles: true }));
    sync(wrap, input);
  });
  const sync = (wrap, input) => {
    const have = input.value.toLowerCase();
    wrap.querySelectorAll('[data-pick]').forEach((c) => c.classList.toggle('on', have.includes(c.dataset.pick.toLowerCase())));
  };
  document.querySelectorAll('.pick-chips').forEach((wrap) => {
    const input = wrap.closest('form')?.querySelector('[name="' + wrap.dataset.pickFor + '"]');
    if (input) { sync(wrap, input); input.addEventListener('input', () => sync(wrap, input)); }
  });
})();
