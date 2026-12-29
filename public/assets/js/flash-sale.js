// Form tạo flash sale: bật ô nhập của SKU đã chọn, giảm % hàng loạt, lãi ước tính, xác nhận trước khi gửi.
(function () {
  var f = document.querySelector('[data-fs]');
  if (!f) return;
  var ratio = parseFloat(f.getAttribute('data-ratio')) || 0;
  var rows = Array.prototype.slice.call(f.querySelectorAll('[data-fs-row]'));
  var int = function (s) { return parseInt(String(s).replace(/\D/g, ''), 10) || 0; };
  var fmt = function (n) { return Math.round(n).toLocaleString('vi-VN'); };
  var on = function (r) { return r.querySelector('[name="sku[]"]').checked; };
  var price = function (r) { return r.querySelector('[data-fs-price]'); };
  // null = không tính được (thiếu giá vốn, giá hoặc tỉ lệ tiền về ví)
  var profit = function (r) {
    var c = parseFloat(r.getAttribute('data-cost')), p = int(price(r).value);
    return c && p && ratio ? p * ratio - c : null;
  };
  var sync = function () {
    var n = 0;
    rows.forEach(function (r) {
      var ck = on(r); if (ck) n++;
      r.querySelectorAll('input:not([type=checkbox])').forEach(function (i) { i.disabled = !ck; });
      price(r).required = ck;
      var v = profit(r), cell = r.querySelector('[data-fs-profit]');
      if (!r.getAttribute('data-cost')) return;
      cell.textContent = ck && v !== null ? (v < 0 ? '-' : '') + fmt(Math.abs(v)) + 'đ' : '—';
      cell.style.color = ck && v !== null ? (v < 0 ? 'var(--bad)' : 'var(--ok)') : '';
    });
    f.querySelector('[data-fs-count]').textContent = n + ' đã chọn';
    return n;
  };
  rows.forEach(function (r) { var p = price(r); if (p.value) p.value = fmt(int(p.value)); });
  var slots = Array.prototype.slice.call(f.querySelectorAll('[name="slot[]"]')), max = parseInt(f.getAttribute('data-max-slots'), 10) || 12;
  var slotN = function () {
    var n = slots.filter(function (s) { return s.checked; }).length, out = f.querySelector('[data-fs-slots]');
    if (out) out.textContent = n ? 'Đã chọn ' + n + ' khung.' : '';
    return n;
  };
  f.addEventListener('change', function (ev) {
    if (ev.target.name === 'slot[]' && slotN() > max) { ev.target.checked = false; slotN(); window.alert('Mỗi lần tạo tối đa ' + max + ' khung giờ.'); }
    sync();
  });
  f.addEventListener('input', function (ev) {
    if (ev.target.matches('[data-fs-price]')) { var v = int(ev.target.value); ev.target.value = v ? fmt(v) : ''; sync(); }
  });
  f.querySelector('[data-fs-q]').addEventListener('input', function () {
    var s = this.value.trim().toLowerCase();
    rows.forEach(function (r) { r.hidden = !!s && r.getAttribute('data-fs-row').indexOf(s) < 0; });
  });
  f.querySelector('[data-fs-apply]').addEventListener('click', function () {
    var pct = int(f.querySelector('[data-fs-pct]').value);
    if (pct < 1 || pct > 90) { window.alert('Nhập phần trăm giảm từ 1 đến 90.'); return; }
    if (!sync()) { window.alert('Tích chọn SKU trước.'); return; }
    rows.filter(on).forEach(function (r) { price(r).value = fmt(Math.floor(parseFloat(r.getAttribute('data-price')) * (100 - pct) / 100 / 1000) * 1000); });
    sync();
  });
  f.addEventListener('keydown', function (ev) { if (ev.key === 'Enter' && ev.target.matches('input')) ev.preventDefault(); });
  f.addEventListener('submit', function (ev) {
    var n = sync();
    if (!n) { ev.preventDefault(); window.alert('Chọn ít nhất 1 SKU.'); return; }
    var k = slotN();
    if (slots.length && !k) { ev.preventDefault(); window.alert('Chọn ít nhất 1 khung giờ.'); return; }
    var loss = rows.filter(function (r) { return on(r) && profit(r) !== null && profit(r) < 0; }).length;
    var msg = 'Tạo flash sale với ' + n + ' SKU' + (k ? ' cho ' + k + ' khung giờ' : '') + ' lên sàn?' + (loss ? '\n\nCHÚ Ý: ' + loss + ' SKU đang LỖ theo ước tính.' : '');
    if (!window.confirm(msg)) { ev.preventDefault(); return; }
    var b = f.querySelector('button[type=submit]'); b.disabled = true; b.textContent = 'Đang gửi lên sàn…';
  });
  slotN();
  sync();
})();
