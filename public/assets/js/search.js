// Tìm nhanh toàn CRM: Ctrl+K / phím "/" / nút kính lúp trên thanh trên cùng. Kết quả từ ?p=tim-api (đã lọc theo quyền).
(function () {
  'use strict';
  var box, input, list, timer, ctrl, items = [], sel = -1, lastQ = '';

  function el(tag, cls, text) {
    var n = document.createElement(tag);
    if (cls) n.className = cls;
    if (text != null) n.textContent = text;
    return n;
  }

  function build() {
    box = el('div', 'ks-overlay');
    box.hidden = true;
    box.setAttribute('role', 'dialog');
    box.setAttribute('aria-label', 'Tìm nhanh');
    var panel = el('div', 'ks-box');
    var row = el('div', 'ks-input');
    input = el('input');
    input.type = 'search';
    input.placeholder = 'Tìm khách, số điện thoại, mã đơn, SKU, việc, dự án, mục menu…';
    input.setAttribute('aria-label', 'Từ khoá tìm');
    input.autocomplete = 'off';
    var esc = el('kbd', '', 'Esc');
    row.appendChild(input);
    row.appendChild(esc);
    list = el('div', 'ks-list');
    var foot = el('div', 'ks-foot', '↑ ↓ chọn · Enter mở · Ctrl + Enter xem trang kết quả đầy đủ');
    panel.appendChild(row);
    panel.appendChild(list);
    panel.appendChild(foot);
    box.appendChild(panel);
    document.body.appendChild(box);
    box.addEventListener('mousedown', function (e) { if (e.target === box) close(); });
    input.addEventListener('input', function () { clearTimeout(timer); timer = setTimeout(search, 220); });
    input.addEventListener('keydown', key);
    hint('Gõ ít nhất 2 ký tự.');
  }

  function hint(t) {
    list.textContent = '';
    list.appendChild(el('div', 'ks-hint', t));
    items = []; sel = -1;
  }

  function open() {
    if (!box) build();
    box.hidden = false;
    input.focus();
    input.select();
  }

  function close() {
    if (box) box.hidden = true;
  }

  function full() {
    var q = input.value.trim();
    location.href = '/?p=tim' + (q ? '&q=' + encodeURIComponent(q) : '');
  }

  function search() {
    var q = input.value.trim();
    if (q === lastQ) return;
    lastQ = q;
    if (q.length < 2) { hint('Gõ ít nhất 2 ký tự.'); return; }
    if (ctrl) ctrl.abort();
    ctrl = window.AbortController ? new AbortController() : null;
    list.classList.add('is-loading');
    fetch('/?p=tim-api&q=' + encodeURIComponent(q), { credentials: 'same-origin', signal: ctrl ? ctrl.signal : undefined, headers: { Accept: 'application/json' } })
      .then(function (r) { return r.json(); })
      .then(function (d) { if (input.value.trim() === q) render(d.groups || [], q); })
      .catch(function (e) { if (!e || e.name !== 'AbortError') hint('Không tìm được lúc này, thử lại sau.'); })
      .finally(function () { list.classList.remove('is-loading'); });
  }

  function render(groups, q) {
    list.textContent = '';
    items = []; sel = -1;
    if (!groups.length) { hint('Không thấy kết quả cho “' + q + '”.'); return; }
    groups.forEach(function (g) {
      var h = el('div', 'ks-gh', g.title);
      if (g.more) {
        var m = el('a', '', 'Xem tất cả ›');
        m.href = g.more;
        h.appendChild(m);
      }
      list.appendChild(h);
      g.items.forEach(function (it) {
        var a = el(it.url ? 'a' : 'div', 'ks-item');
        if (it.url) a.href = it.url;
        a.appendChild(el('b', '', it.label));
        if (it.sub) a.appendChild(el('small', '', it.sub));
        list.appendChild(a);
        if (it.url) {
          var i = items.length;
          items.push(a);
          a.addEventListener('mousemove', function () { pick(i); });
        }
      });
    });
    var all = el('a', 'ks-item ks-all', 'Xem trang kết quả đầy đủ cho “' + q + '”');
    all.href = '/?p=tim&q=' + encodeURIComponent(q);
    list.appendChild(all);
    items.push(all);
    pick(0);
  }

  function pick(i) {
    if (!items.length) return;
    if (sel >= 0 && items[sel]) items[sel].classList.remove('on');
    sel = (i + items.length) % items.length;
    items[sel].classList.add('on');
    items[sel].scrollIntoView({ block: 'nearest' });
  }

  function key(e) {
    if (e.key === 'Escape') { close(); return; }
    if (e.key === 'ArrowDown') { e.preventDefault(); pick(sel + 1); }
    else if (e.key === 'ArrowUp') { e.preventDefault(); pick(sel - 1); }
    else if (e.key === 'Enter') {
      e.preventDefault();
      if (e.ctrlKey || e.metaKey || !items.length) { full(); return; }
      clearTimeout(timer);
      if (input.value.trim() !== lastQ) { search(); return; }
      if (items[sel]) location.href = items[sel].href;
    }
  }

  document.addEventListener('keydown', function (e) {
    var t = e.target, typing = t && (t.isContentEditable || /^(INPUT|TEXTAREA|SELECT)$/.test(t.tagName));
    if ((e.ctrlKey || e.metaKey) && (e.key === 'k' || e.key === 'K')) { e.preventDefault(); open(); }
    else if (e.key === '/' && !typing && !e.ctrlKey && !e.metaKey && !e.altKey) { e.preventDefault(); open(); }
  });
  document.addEventListener('click', function (e) {
    var b = e.target.closest && e.target.closest('[data-ks-open]');
    if (b && !e.ctrlKey && !e.metaKey && !e.shiftKey) { e.preventDefault(); open(); }
  });
})();
