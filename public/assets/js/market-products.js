// Quản lý sản phẩm trên sàn: mở rộng SKU, hộp sửa tồn / giá có bước xem lại trước khi đẩy lên sàn.
(() => {
  const fmt = (v) => v.replace(/\D/g, '').replace(/^0+(?=\d)/, '').replace(/\B(?=(\d{3})+$)/g, '.');
  document.querySelectorAll('.spm-toggle').forEach((b) => b.addEventListener('click', () => {
    const open = b.getAttribute('aria-expanded') !== 'true';
    b.setAttribute('aria-expanded', String(open));
    b.querySelector('.spm-t').firstChild.textContent = open ? 'Thu gọn ' : 'Mở rộng ';
    b.closest('tbody').querySelectorAll('.spm-sku').forEach((r) => { r.hidden = !open; });
  }));
  document.querySelectorAll('[data-spm-open]').forEach((b) => b.addEventListener('click', () => document.getElementById(b.dataset.spmOpen).showModal()));
  document.querySelectorAll('[data-spm-wait]').forEach((f) => f.addEventListener('submit', () => { const b = f.querySelector('button'); b.disabled = true; b.textContent = 'Đang tải…'; }));

  document.querySelectorAll('[data-spm-edit]').forEach((form) => {
    const $ = (s) => form.querySelector(s);
    const review = $('.spm-review'), err = $('.spm-err'), next = $('[data-spm-review]'), send = $('[data-spm-send]');
    const reset = () => { review.hidden = true; err.hidden = true; send.hidden = true; next.hidden = false; };
    const check = () => {
      const list = [];
      form.querySelectorAll('input[data-old]').forEach((i) => {
        const v = i.value.replace(/\D/g, ''), old = i.dataset.old;
        if (v === old) return;
        const name = i.closest('.spm-fr').dataset.name;
        if (v === '') throw new Error(`Chưa nhập ${i.dataset.f.toLowerCase()} của ${name}.`);
        if (i.dataset.f === 'Giá' && +v < 1000) throw new Error(`Giá của ${name} phải từ 1.000 ₫ trở lên.`);
        const pct = i.dataset.f === 'Giá' && +old ? Math.round((v / old - 1) * 100) : 0;
        list.push([`${name}: ${i.dataset.f.toLowerCase()} ${old === '' ? '?' : fmt(old)} → ${fmt(v)}${pct ? ` (${pct > 0 ? '+' : ''}${pct}%)` : ''}`, Math.abs(pct) >= 30]);
      });
      if (!list.length) throw new Error('Chưa có ô nào thay đổi.');
      return list;
    };
    const show = () => {
      try {
        const ul = $('.spm-review ul');
        ul.replaceChildren(...check().map(([t, big]) => { const li = document.createElement('li'); li.textContent = t; if (big) li.className = 'bad-t'; return li; }));
        err.hidden = true; review.hidden = false; next.hidden = true; send.hidden = false; send.focus();
      } catch (e) { reset(); err.textContent = e.message; err.hidden = false; }
    };
    form.addEventListener('input', (e) => { if (e.target.dataset.f) { e.target.value = fmt(e.target.value); reset(); } });
    next.addEventListener('click', show);
    form.addEventListener('submit', (e) => { // Enter trong ô nhập = xem lại, chưa gửi
      if (send.hidden) { e.preventDefault(); show(); return; }
      send.disabled = true; send.textContent = 'Đang gửi lên sàn…';
    });
    $('[data-spm-close]').addEventListener('click', () => form.closest('dialog').close());
  });
})();
