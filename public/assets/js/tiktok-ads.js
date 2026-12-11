// Trang Quảng cáo TikTok (GMV Max): sắp xếp cột, lọc nhận định, tìm kiếm, phân trang, tự lưu nhóm sản phẩm.
(function () {
  'use strict';
  document.querySelectorAll('[data-tta-table]').forEach(function (panel) {
    var table = panel.querySelector('table');
    if (!table) return;
    var tbody = table.tBodies[0];
    var none = tbody.querySelector('.tta-none');
    var rows = Array.prototype.filter.call(tbody.rows, function (r) { return r.cells.length > 1 && !r.classList.contains('tta-none') && !r.querySelector('.tta-empty'); });
    var pageSize = parseInt(panel.getAttribute('data-page-size') || '0', 10);
    var pager = panel.querySelector('[data-tta-pager]');
    var state = { f: 'all', q: '', page: 1 };

    function render() {
      var shown = rows.filter(function (r) {
        var okF = state.f === 'all' ? r.getAttribute('data-f') !== 'idle' : r.getAttribute('data-f') === state.f;
        var okQ = !state.q || (r.getAttribute('data-q') || r.textContent.toLowerCase()).indexOf(state.q) !== -1;
        return okF && okQ;
      });
      var pages = pageSize ? Math.max(1, Math.ceil(shown.length / pageSize)) : 1;
      if (state.page > pages) state.page = pages;
      rows.forEach(function (r) { r.hidden = true; });
      shown.forEach(function (r, i) { r.hidden = pageSize ? (i < (state.page - 1) * pageSize || i >= state.page * pageSize) : false; });
      if (none) none.hidden = shown.length > 0 || rows.length === 0;
      if (pager) {
        pager.hidden = pages <= 1;
        pager.innerHTML = '';
        for (var p = 1; p <= pages; p++) {
          var b = document.createElement('button');
          b.type = 'button'; b.textContent = p; b.className = p === state.page ? 'on' : '';
          b.addEventListener('click', (function (n) { return function () { state.page = n; render(); }; })(p));
          pager.appendChild(b);
        }
        var info = document.createElement('small');
        info.className = 'muted';
        info.textContent = shown.length + ' sản phẩm';
        pager.appendChild(info);
      }
    }

    // Lọc theo nhận định
    var chips = panel.querySelector('[data-tta-chips]');
    if (chips) chips.addEventListener('click', function (ev) {
      var b = ev.target.closest('button[data-f]');
      if (!b) return;
      chips.querySelectorAll('button').forEach(function (x) { x.classList.toggle('on', x === b); });
      state.f = b.getAttribute('data-f'); state.page = 1; render();
    });
    // Tìm kiếm
    var q = panel.querySelector('[data-tta-q]');
    if (q) q.addEventListener('input', function () { state.q = q.value.trim().toLowerCase(); state.page = 1; render(); });
    // Sắp xếp: bấm tiêu đề cột (lần 2 đảo chiều)
    table.querySelectorAll('th[data-sort]').forEach(function (th, idx) {
      th.tabIndex = 0;
      th.title = 'Bấm để sắp xếp';
      function sort() {
        var dir = th.getAttribute('aria-sort') === 'descending' ? 1 : -1;
        if (th.getAttribute('data-sort') === 's' && !th.hasAttribute('aria-sort')) dir = 1;
        table.querySelectorAll('th[data-sort]').forEach(function (x) { x.removeAttribute('aria-sort'); });
        th.setAttribute('aria-sort', dir === 1 ? 'ascending' : 'descending');
        var num = th.getAttribute('data-sort') === 'n';
        rows.sort(function (a, b) {
          var va = a.cells[idx].getAttribute('data-v'), vb = b.cells[idx].getAttribute('data-v');
          if (va === null) va = a.cells[idx].textContent.trim();
          if (vb === null) vb = b.cells[idx].textContent.trim();
          return num ? (parseFloat(va || 0) - parseFloat(vb || 0)) * dir : va.localeCompare(vb, 'vi') * dir;
        });
        rows.forEach(function (r) { tbody.insertBefore(r, none); });
        state.page = 1; render();
      }
      th.addEventListener('click', sort);
      th.addEventListener('keydown', function (ev) { if (ev.key === 'Enter') sort(); });
    });
    render();
  });

  // Đổi nhóm sản phẩm => lưu ngay
  document.querySelectorAll('form[data-autosubmit] select').forEach(function (s) {
    s.addEventListener('change', function () { s.form.submit(); });
  });
  // Nút đồng bộ: khoá khi đang chạy
  document.querySelectorAll('form[data-busy]').forEach(function (f) {
    f.addEventListener('submit', function () {
      var b = f.querySelector('button[type=submit]');
      if (b) { b.disabled = true; b.textContent = f.getAttribute('data-busy'); }
    });
  });
  // Chỉ mở 1 ô sửa một lúc
  document.addEventListener('toggle', function (ev) {
    var d = ev.target;
    if (!d.classList || !d.classList.contains('tta-edit') || !d.open) return;
    document.querySelectorAll('details.tta-edit[open]').forEach(function (x) { if (x !== d) x.open = false; });
    var inp = d.querySelector('input[name=value]');
    if (inp) inp.focus();
  }, true);
})();
