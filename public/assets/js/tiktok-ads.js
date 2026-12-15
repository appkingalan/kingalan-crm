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
    var state = { f: 'all', q: '', page: 1, t: 'all' };

    function render() {
      var shown = rows.filter(function (r) {
        var okF = state.f === 'all' ? r.getAttribute('data-f') !== 'idle' : r.getAttribute('data-f') === state.f;
        var okQ = !state.q || (r.getAttribute('data-q') || r.textContent.toLowerCase()).indexOf(state.q) !== -1;
        var okT = state.t === 'all' || r.getAttribute('data-t') === state.t;
        return okF && okQ && okT;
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
        info.textContent = shown.length + ' ' + (panel.getAttribute('data-unit') || 'sản phẩm');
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
    // Lọc loại GMV Max: sản phẩm / LIVE (cả từ 2 thẻ tổng phía trên)
    var types = panel.querySelector('[data-tta-types]');
    function pickType(t) {
      state.t = t; state.page = 1;
      if (types) types.querySelectorAll('button').forEach(function (x) { x.classList.toggle('on', x.getAttribute('data-t') === t); });
      document.querySelectorAll('[data-type-pick]').forEach(function (x) { x.classList.toggle('on', x.getAttribute('data-type-pick') === t); });
      render();
    }
    if (types) {
      types.addEventListener('click', function (ev) {
        var b = ev.target.closest('button[data-t]');
        if (b) pickType(b.getAttribute('data-t'));
      });
      document.querySelectorAll('[data-type-pick]').forEach(function (x) {
        x.addEventListener('click', function () {
          var t = x.getAttribute('data-type-pick');
          pickType(state.t === t ? 'all' : t);
          panel.scrollIntoView({ behavior: 'smooth', block: 'start' });
        });
      });
    }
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
  // Hỏi xác nhận trước khi gửi thay đổi lên TikTok ({v} = giá trị mới, {n} = số video đã chọn)
  document.querySelectorAll('form[data-confirm]').forEach(function (f) {
    f.addEventListener('submit', function (ev) {
      if (f._ok) return;
      var inp = f.querySelector('input[name=value]:not([type=hidden])');
      var v = inp ? inp.value.trim() : '';
      if (f.hasAttribute('data-money') && v) v = (parseInt(v.replace(/\D/g, ''), 10) || 0).toLocaleString('vi-VN');
      if (!window.confirm(f.getAttribute('data-confirm').replace('{v}', v))) ev.preventDefault();
    });
  });
  // Video: chọn nhiều, loại / thêm lại (gắn theo sự kiện chung vì bảng được thay tại chỗ)
  function vform(el) { return el.closest('form[data-video-form]'); }
  function boxes(f) { return Array.prototype.slice.call(f.querySelectorAll('input[name="item[]"]')); }
  document.addEventListener('change', function (ev) {
    var all = ev.target.closest('[data-check-all]');
    var f = all && vform(all);
    if (f) boxes(f).forEach(function (b) { b.checked = all.checked; });
  });
  document.addEventListener('click', function (ev) {
    var b = ev.target.closest('button[data-bulk]');
    var f = b && vform(b);
    if (f) {
      var n = boxes(f).filter(function (x) { return x.checked; }).length;
      if (!n) { ev.preventDefault(); window.alert('Chọn ít nhất 1 video (ô vuông đầu dòng).'); return; }
      if (!window.confirm(b.getAttribute('data-confirm').replace('{n}', n))) { ev.preventDefault(); return; }
      f._ok = true;
      return;
    }
    var one = ev.target.closest('button[data-one]');
    f = one && vform(one);
    if (f) {
      if (!window.confirm(one.getAttribute('data-confirm'))) return;
      boxes(f).forEach(function (x) { x.checked = x.value === one.getAttribute('data-one'); });
      f.querySelector('input[type=hidden][name=action]').value = one.getAttribute('data-act');
      f.querySelectorAll('button[data-bulk]').forEach(function (x) { x.disabled = true; });
      f._ok = true;
      f.submit();
    }
  });
  // Lọc / sắp xếp / sang trang / tìm video: lấy bảng mới tại chỗ (máy chủ chỉ trả 20 dòng)
  var pending = null, waitN = 0, waitT = null;
  // Đang lấy đủ video của 1 trạng thái: tự lấy lại bảng vài lần
  function watchWait(href) {
    clearTimeout(waitT);
    if (!document.querySelector('[data-vid-wait]') || waitN >= 10) return;
    waitN++;
    waitT = setTimeout(function () { loadVid(href || location.href, false, true); }, 4000);
  }
  function loadVid(href, push, auto) {
    if (!auto) waitN = 0;
    var pane = document.querySelector('[data-vid-pane]');
    if (!pane) { location.href = href; return; }
    if (pending) pending.abort();
    pending = window.AbortController ? new AbortController() : null;
    pane.classList.add('is-loading');
    fetch(href + (href.indexOf('?') < 0 ? '?' : '&') + 'frag=vid', { credentials: 'same-origin', signal: pending ? pending.signal : undefined })
      .then(function (r) { if (!r.ok) throw new Error(r.status); return r.text(); })
      .then(function (html) {
        var box = document.createElement('div');
        box.innerHTML = html;
        var fresh = box.querySelector('[data-vid-pane]');
        if (!fresh) throw new Error('empty');
        var focusQ = document.activeElement && document.activeElement.name === 'vq';
        pane.replaceWith(fresh);
        if (focusQ) { var q = fresh.querySelector('input[name=vq]'); if (q) { q.focus(); q.setSelectionRange(q.value.length, q.value.length); } }
        if (push) history.replaceState(null, '', href);
        watchWait(href);
      })
      .catch(function (e) { if (e.name !== 'AbortError') location.href = href; });
  }
  document.addEventListener('click', function (ev) {
    var a = ev.target.closest('a[data-vnav]');
    if (!a || ev.ctrlKey || ev.metaKey || ev.shiftKey) return;
    ev.preventDefault();
    loadVid(a.getAttribute('href'), true);
  });
  watchWait();
  var qTimer = null;
  function searchUrl(f) {
    var p = new URLSearchParams(new FormData(f));
    if (!p.get('vq')) p.delete('vq');
    return '/?' + p.toString();
  }
  document.addEventListener('input', function (ev) {
    var f = ev.target.name === 'vq' && ev.target.closest('form[data-vsearch]');
    if (!f) return;
    clearTimeout(qTimer);
    qTimer = setTimeout(function () { loadVid(searchUrl(f), true); }, 300);
  });
  document.addEventListener('submit', function (ev) {
    var f = ev.target.closest('form[data-vsearch]');
    if (!f) return;
    ev.preventDefault();
    loadVid(searchUrl(f), true);
  });
  // Số TikTok đang lấy nền: tự mở lại trang khi xong (tối đa vài lần, không lặp mãi)
  var upd = document.querySelector('[data-tta-updating]');
  if (!upd && /[?&]w=\d/.test(location.search)) {
    var u0 = new URL(location.href); u0.searchParams.delete('w'); history.replaceState(null, '', u0.toString());
  }
  if (upd) {
    var u = new URL(location.href);
    var w = parseInt(u.searchParams.get('w') || '0', 10);
    var pend = upd.getAttribute('data-tta-updating') === 'pending';
    if (w < (pend ? 6 : 1)) {
      setTimeout(function () { u.searchParams.set('w', String(w + 1)); location.replace(u.toString()); }, pend ? 4000 : 9000);
    }
  }
  // Thẻ Video / Sản phẩm / Lịch sử
  document.querySelectorAll('[data-tta-tabs]').forEach(function (nav) {
    var root = nav.parentElement;
    nav.addEventListener('click', function (ev) {
      var b = ev.target.closest('button[data-tab]');
      if (!b) return;
      nav.querySelectorAll('button').forEach(function (x) { x.classList.toggle('on', x === b); });
      root.querySelectorAll('[data-tab-pane]').forEach(function (p) { p.hidden = p.getAttribute('data-tab-pane') !== b.getAttribute('data-tab'); });
    });
  });
})();
