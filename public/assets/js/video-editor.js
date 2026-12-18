/* KA Video Editor: trình dựng video chạy hoàn toàn trên trình duyệt.
 * - Tệp người dùng lưu trong IndexedDB của trình duyệt (không tải lên máy chủ).
 * - Xem trước + xuất video bằng <canvas> + WebAudio + MediaRecorder (MP4 nếu trình duyệt hỗ trợ, không thì WebM).
 * Cấu trúc dự án: P.tracks[] (kind: text | overlay | main | audio), mỗi track có clips[].
 * Track 'main' là track hút (clip nối liền nhau, start tự tính). Các track khác đặt tự do.
 */
(function () {
  'use strict';
  var root = document.getElementById('vx');
  if (!root) return;
  var DATA = {};
  try { DATA = JSON.parse(document.getElementById('vx-data').textContent || '{}'); } catch (e) { DATA = {}; }

  // ---------------------------------------------------------------- tiện ích
  var $ = function (s, el) { return (el || document).querySelector(s); };
  var $$ = function (s, el) { return Array.prototype.slice.call((el || document).querySelectorAll(s)); };
  var uid = function () { return Math.random().toString(36).slice(2, 10) + Date.now().toString(36).slice(-4); };
  var clamp = function (v, a, b) { return Math.max(a, Math.min(b, v)); };
  var esc = function (s) { return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]; }); };
  var clone = function (o) { return JSON.parse(JSON.stringify(o)); };
  function fmt(t, short) {
    t = Math.max(0, t || 0);
    var m = Math.floor(t / 60), s = t - m * 60;
    if (short) return m + ':' + String(Math.floor(s)).padStart(2, '0');
    return String(m).padStart(2, '0') + ':' + (s < 10 ? '0' : '') + s.toFixed(1);
  }
  function toast(msg, ms) {
    var el = $('#vx-toast');
    el.textContent = msg; el.hidden = false;
    clearTimeout(toast._t);
    toast._t = setTimeout(function () { el.hidden = true; }, ms || 2600);
  }
  var FPS = 30;
  var RATIOS = { '9:16': [9, 16], '16:9': [16, 9], '1:1': [1, 1], '4:5': [4, 5], '3:4': [3, 4] };

  // ---------------------------------------------------------------- bộ lọc, chữ, sticker
  var FILTERS = [
    { id: 'none', name: 'Gốc', f: {} },
    { id: 'trong', name: 'Sáng trong', f: { brightness: 112, contrast: 105, saturate: 108 } },
    { id: 'am', name: 'Ấm áp', f: { sepia: 22, saturate: 125, brightness: 104 } },
    { id: 'lanh', name: 'Lạnh', f: { hue: -12, saturate: 90, brightness: 104, contrast: 105 } },
    { id: 'dienanh', name: 'Điện ảnh', f: { contrast: 125, saturate: 82, brightness: 94, sepia: 8 } },
    { id: 'hoaico', name: 'Hoài cổ', f: { sepia: 55, contrast: 92, brightness: 102, saturate: 80 } },
    { id: 'denTrang', name: 'Đen trắng', f: { grayscale: 100, contrast: 115 } },
    { id: 'rucro', name: 'Rực rỡ', f: { saturate: 160, contrast: 110 } },
    { id: 'mo', name: 'Mơ màng', f: { brightness: 110, contrast: 88, saturate: 90, blur: 1 } },
    { id: 'da', name: 'Da đẹp', f: { brightness: 108, contrast: 96, saturate: 104, sepia: 6 } },
    { id: 'food', name: 'Đồ ăn', f: { saturate: 140, brightness: 106, sepia: 10, contrast: 106 } },
    { id: 'drama', name: 'Kịch tính', f: { contrast: 145, brightness: 90, saturate: 115 } }
  ];
  var ADJ = [
    ['brightness', 'Độ sáng', 40, 180, 100], ['contrast', 'Tương phản', 40, 180, 100], ['saturate', 'Bão hoà', 0, 220, 100],
    ['sepia', 'Nhiệt độ ấm', 0, 100, 0], ['hue', 'Sắc độ', -180, 180, 0], ['grayscale', 'Trắng đen', 0, 100, 0], ['blur', 'Làm mờ', 0, 12, 0]
  ];
  var FONTS = ['Be Vietnam Pro', 'Montserrat', 'Oswald', 'Roboto Slab', 'Lobster', 'Pacifico', 'Dancing Script'];
  var TEXT_PRESETS = [
    { name: 'Phụ đề TikTok', t: 'Phụ đề của bạn', s: { font: 'Be Vietnam Pro', size: 64, color: '#ffffff', stroke: '#000000', strokeW: 8, bold: true, y: 0.78, anim: 'pop' } },
    { name: 'Tiêu đề vàng', t: 'SẢN PHẨM MỚI', s: { font: 'Montserrat', size: 104, color: '#f2c351', stroke: '#1a1204', strokeW: 10, bold: true, y: 0.22, anim: 'pop', shadow: true } },
    { name: 'Nhãn giá', t: 'CHỈ 99K', s: { font: 'Oswald', size: 96, color: '#ffffff', bg: '#e8223a', pad: 26, bold: true, y: 0.6, anim: 'zoom' } },
    { name: 'Hộp trắng', t: 'Mẹo hay mỗi ngày', s: { font: 'Be Vietnam Pro', size: 58, color: '#111111', bg: '#ffffff', pad: 22, bold: true, y: 0.15, anim: 'up' } },
    { name: 'Neon', t: 'SALE SẬP SÀN', s: { font: 'Montserrat', size: 92, color: '#fff7c2', glow: '#ffcc00', bold: true, y: 0.3, anim: 'flash' } },
    { name: 'Chữ ký', t: 'King Alan', s: { font: 'Dancing Script', size: 90, color: '#ffffff', shadow: true, y: 0.86, anim: 'fade' } },
    { name: 'Kêu gọi mua', t: 'Bấm giỏ hàng 🛒 ngay!', s: { font: 'Be Vietnam Pro', size: 62, color: '#1a1204', bg: '#f2c351', pad: 24, bold: true, y: 0.88, anim: 'bounce' } },
    { name: 'Gõ chữ', t: 'Bạn có biết?', s: { font: 'Roboto Slab', size: 76, color: '#ffffff', stroke: '#000', strokeW: 6, bold: true, y: 0.4, anim: 'type' } },
    { name: 'Chữ thường', t: 'Nhập chữ', s: { font: 'Be Vietnam Pro', size: 70, color: '#ffffff', y: 0.5, anim: 'none' } }
  ];
  var STICKERS = ['🔥', '⭐', '💥', '❤️', '😍', '👍', '👉', '👈', '👇', '✅', '❌', '🎁', '💯', '🛒', '⚡', '🏷️', '📦', '🚚', '💸', '🤩', '😱', '🥰', '🙌', '👏', '✨', '🌿', '🍃', '🌸', '💧', '☀️', '🎉', '🆕', '🔝', '📣', '⏰', '💎', '👑', '🎯', '💪', '😂'];
  var ANIMS = [['none', 'Không'], ['fade', 'Hiện dần'], ['pop', 'Bật nảy'], ['zoom', 'Phóng to'], ['up', 'Trượt lên'], ['left', 'Trượt từ trái'], ['type', 'Gõ chữ'], ['bounce', 'Nhún nhảy'], ['flash', 'Nhấp nháy'], ['shake', 'Rung']];
  var TRANS = [['none', 'Không'], ['dissolve', 'Hoà tan'], ['black', 'Qua màu đen'], ['white', 'Loé trắng'], ['slide', 'Trượt ngang'], ['up', 'Trượt dọc'], ['zoom', 'Phóng to'], ['spin', 'Xoay'], ['blur', 'Nhoè']];
  var MOTION = [['none', 'Đứng yên'], ['zin', 'Zoom vào chậm'], ['zout', 'Zoom ra chậm'], ['panl', 'Lia sang trái'], ['panr', 'Lia sang phải'], ['shake', 'Rung máy']];

  // ---------------------------------------------------------------- IndexedDB
  var DB = null;
  function dbOpen() {
    return new Promise(function (res) {
      if (!window.indexedDB) return res(null);
      var rq = indexedDB.open('ka-video-editor', 1);
      rq.onupgradeneeded = function () {
        var d = rq.result;
        if (!d.objectStoreNames.contains('media')) d.createObjectStore('media', { keyPath: 'id' });
        if (!d.objectStoreNames.contains('projects')) d.createObjectStore('projects', { keyPath: 'id' });
      };
      rq.onsuccess = function () { res(rq.result); };
      rq.onerror = function () { res(null); };
    });
  }
  function dbDo(store, mode, fn) {
    return new Promise(function (res) {
      if (!DB) return res(null);
      try {
        var tx = DB.transaction(store, mode), st = tx.objectStore(store), out = fn(st);
        tx.oncomplete = function () { res(out && 'result' in out ? out.result : null); };
        tx.onerror = tx.onabort = function () { res(null); };
      } catch (e) { res(null); }
    });
  }
  var dbPut = function (store, v) { return dbDo(store, 'readwrite', function (s) { return s.put(v); }); };
  var dbGet = function (store, k) { return dbDo(store, 'readonly', function (s) { return s.get(k); }); };
  var dbDel = function (store, k) { return dbDo(store, 'readwrite', function (s) { return s.delete(k); }); };
  var dbAll = function (store) { return dbDo(store, 'readonly', function (s) { return s.getAll(); }); };

  // ---------------------------------------------------------------- trạng thái
  var P = null;              // dự án đang mở
  var MEDIA = {};            // id -> {id,name,type,url,blob,duration,w,h,img,thumb,wave}
  var sel = null;            // clip đang chọn (id)
  var T = 0;                 // vị trí vạch phát (giây)
  var playing = false, playT0 = 0, playBase = 0;
  var pps = 60;              // pixel / giây trên timeline
  var undoS = [], redoS = [];
  var tab = 'media';
  var exporting = null;

  function newProject(name) {
    return {
      v: 1, id: uid(), name: name || 'Video mới', ratio: '9:16', bg: 'blur', bgColor: '#000000', updated: Date.now(),
      tracks: [{ id: uid(), kind: 'text', clips: [] }, { id: uid(), kind: 'overlay', clips: [] }, { id: uid(), kind: 'main', clips: [] }, { id: uid(), kind: 'audio', clips: [] }]
    };
  }
  function mainTrack() { return P.tracks.filter(function (t) { return t.kind === 'main'; })[0]; }
  function layoutMain() {
    var t = 0;
    mainTrack().clips.forEach(function (c) { c.start = t; t += c.dur; });
  }
  function allClips() { var a = []; P.tracks.forEach(function (tr) { tr.clips.forEach(function (c) { a.push(c); }); }); return a; }
  function findClip(id) {
    for (var i = 0; i < P.tracks.length; i++) {
      var tr = P.tracks[i];
      for (var j = 0; j < tr.clips.length; j++) if (tr.clips[j].id === id) return { clip: tr.clips[j], track: tr, idx: j };
    }
    return null;
  }
  function duration() {
    var d = 0;
    allClips().forEach(function (c) { d = Math.max(d, c.start + c.dur); });
    return d;
  }
  function srcMax(c) { // thời lượng tối đa của clip theo tệp gốc
    var m = MEDIA[c.media];
    if (!m || !(c.kind === 'video' || c.kind === 'audio')) return Infinity;
    return Math.max(0.1, (m.duration - c.in) / (c.speed || 1));
  }

  // ---------------------------------------------------------------- lịch sử + tự lưu
  function snapshot() { return JSON.stringify(P); }
  function commit() { // gọi TRƯỚC khi sửa
    undoS.push(snapshot());
    if (undoS.length > 80) undoS.shift();
    redoS = [];
  }
  function changed(full) {
    layoutMain();
    P.updated = Date.now();
    $('#vx-saved').textContent = 'Đang lưu…';
    clearTimeout(changed._t);
    changed._t = setTimeout(save, 700);
    syncElements();
    renderTimeline();
    if (full !== false) renderProps();
    requestDraw();
  }
  function save() {
    if (!P) return;
    var data = clone(P);
    dbPut('projects', data).then(function () { if (!SYNC.on) $('#vx-saved').textContent = DB ? 'Đã lưu trên máy này' : 'Không lưu được (trình duyệt chặn)'; });
    try { localStorage.setItem('ka-vx-last', P.id); } catch (e) { /* bỏ qua */ }
    if (SYNC.on) { clearTimeout(save._s); save._s = setTimeout(serverSave, 1200); }
  }
  function undo() {
    if (!undoS.length) return toast('Không còn gì để hoàn tác');
    redoS.push(snapshot()); P = JSON.parse(undoS.pop()); afterLoad();
  }
  function redo() {
    if (!redoS.length) return;
    undoS.push(snapshot()); P = JSON.parse(redoS.pop()); afterLoad();
  }
  function afterLoad() {
    if (sel && !findClip(sel)) sel = null;
    $('#vx-name').value = P.name;
    $('#vx-ratio').value = P.ratio;
    sizeCanvas();
    changed();
  }

  // ---------------------------------------------------------------- tệp đa phương tiện
  function kindOf(file) {
    var t = file.type || '';
    if (t.indexOf('video') === 0) return 'video';
    if (t.indexOf('image') === 0) return 'image';
    if (t.indexOf('audio') === 0) return 'audio';
    var n = (file.name || '').toLowerCase();
    if (/\.(mp4|mov|webm|mkv|m4v)$/.test(n)) return 'video';
    if (/\.(png|jpe?g|gif|webp|bmp)$/.test(n)) return 'image';
    if (/\.(mp3|wav|m4a|aac|ogg|flac)$/.test(n)) return 'audio';
    return '';
  }
  function probe(m) { // đọc thời lượng, kích thước
    return new Promise(function (res) {
      if (m.type === 'image') {
        var im = new Image();
        im.onload = function () { m.w = im.naturalWidth; m.h = im.naturalHeight; m.img = im; m.duration = 0; m.thumb = m.url; res(m); };
        im.onerror = function () { res(null); };
        im.src = m.url;
        return;
      }
      var el = document.createElement(m.type === 'audio' ? 'audio' : 'video');
      el.preload = 'metadata'; el.muted = true;
      el.onloadedmetadata = function () {
        m.duration = isFinite(el.duration) ? el.duration : 0; m.w = el.videoWidth || 0; m.h = el.videoHeight || 0;
        if (!m.duration) { // một số tệp ghi âm webm không có thời lượng: tua tới cuối để đọc
          el.currentTime = 1e7;
          el.ontimeupdate = function () { el.ontimeupdate = null; m.duration = el.duration && isFinite(el.duration) ? el.duration : el.currentTime; res(m); };
          return;
        }
        res(m);
      };
      el.onerror = function () { res(null); };
      el.src = m.url;
    });
  }
  function makeThumbs(m) {
    if (m.type !== 'video') return;
    var v = document.createElement('video'), n = 8, i = 0, cv = document.createElement('canvas');
    var h = 48, w = Math.max(24, Math.round(h * (m.w || 16) / (m.h || 9)));
    cv.width = w * n; cv.height = h;
    var cx = cv.getContext('2d');
    v.muted = true; v.preload = 'auto'; v.src = m.url;
    v.onloadeddata = function () { v.currentTime = Math.min(m.duration - 0.05, 0.05); };
    v.onseeked = function () {
      try { cx.drawImage(v, i * w, 0, w, h); } catch (e) { /* bỏ qua */ }
      i++;
      if (i < n) v.currentTime = Math.min(m.duration - 0.05, (m.duration * i) / n);
      else { m.thumb = cv.toDataURL('image/jpeg', 0.7); m.thumbW = w; v.removeAttribute('src'); v.load(); renderTimeline(); renderLib(); }
    };
  }
  function makeWave(m) {
    if (!(m.type === 'audio' || m.type === 'video')) return;
    if (m.blob ? m.blob.size > 250e6 : (m.size || 0) > 80e6) return;
    var AC = window.AudioContext || window.webkitAudioContext;
    if (!AC) return;
    (m.blob ? m.blob.arrayBuffer() : fetch(m.url, { credentials: 'same-origin' }).then(function (r) { return r.arrayBuffer(); })).then(function (buf) {
      var ac = new (window.OfflineAudioContext || AC)(1, 44100, 44100);
      return ac.decodeAudioData(buf);
    }).then(function (ab) {
      var d = ab.getChannelData(0), N = Math.min(2000, Math.max(200, Math.round(ab.duration * 20))), step = Math.floor(d.length / N), peaks = [];
      for (var i = 0; i < N; i++) { var mx = 0; for (var j = i * step, e = j + step; j < e; j += 16) { var a = Math.abs(d[j]); if (a > mx) mx = a; } peaks.push(mx); }
      m.hasAudio = peaks.some(function (p) { return p > 0.01; });
      var cv = document.createElement('canvas'); cv.width = N; cv.height = 40;
      var cx = cv.getContext('2d'); cx.fillStyle = m.type === 'audio' ? 'rgba(130,255,200,.85)' : 'rgba(255,255,255,.55)';
      peaks.forEach(function (p, k) { var hh = Math.max(1, p * 38); cx.fillRect(k, 20 - hh / 2, 1, hh); });
      m.wave = cv.toDataURL('image/png');
      renderTimeline();
    }).catch(function () { m.hasAudio = m.type === 'audio'; });
  }
  function addMediaBlob(blob, name, type, extra) {
    var m = { id: uid(), name: name, type: type, blob: blob, url: URL.createObjectURL(blob), added: Date.now() };
    for (var k in (extra || {})) m[k] = extra[k];
    return probe(m).then(function (ok) {
      if (!ok) { toast('Không đọc được tệp "' + name + '" (định dạng trình duyệt chưa hỗ trợ)'); URL.revokeObjectURL(m.url); return null; }
      MEDIA[m.id] = m;
      dbPut('media', mediaRec(m));
      makeThumbs(m); makeWave(m);
      queueUpload(m);
      return m;
    });
  }
  function importFiles(files, autoAdd) {
    var list = Array.prototype.slice.call(files || []);
    if (!list.length) return;
    toast('Đang nhập ' + list.length + ' tệp…');
    var ps = list.map(function (f) {
      var k = kindOf(f);
      if (!k) { toast('Bỏ qua "' + f.name + '": không phải video / ảnh / nhạc'); return Promise.resolve(null); }
      return addMediaBlob(f, f.name, k);
    });
    Promise.all(ps).then(function (ms) {
      ms = ms.filter(Boolean);
      renderLib();
      if (autoAdd !== false && ms.length) {
        commit();
        ms.forEach(function (m) { placeMedia(m, null, true); });
        changed();
        toast('Đã thêm ' + ms.length + ' tệp vào timeline');
      }
    });
  }
  function loadMediaFromDB() {
    return dbAll('media').then(function (rows) {
      return Promise.all((rows || []).map(function (r) {
        if (MEDIA[r.id]) return null;
        var m = { id: r.id, name: r.name, type: r.type, blob: r.blob, url: URL.createObjectURL(r.blob), duration: r.duration, w: r.w, h: r.h, added: r.added, logo: r.logo, src: r.src, synced: !!r.synced };
        return probe(m).then(function (ok) { if (ok) { MEDIA[m.id] = m; makeThumbs(m); makeWave(m); if (!m.synced) queueUpload(m); } });
      }));
    });
  }
  function fetchAsset(src, name, logo) {
    for (var k in MEDIA) if (MEDIA[k].src === src) return Promise.resolve(MEDIA[k]);
    return fetch(src, { credentials: 'same-origin' }).then(function (r) { return r.blob(); }).then(function (b) {
      return addMediaBlob(b, name, 'image', { src: src, logo: !!logo });
    });
  }

  // ---------------------------------------------------------------- đồng bộ máy chủ (app/VideoStore.php)
  var SYNC = DATA.sync || {};
  SYNC.on = !!(SYNC.api && SYNC.server);
  var REV = {}; // id dự án -> rev máy chủ mà máy này đang giữ
  try { REV = JSON.parse(localStorage.getItem('ka-vx-rev') || '{}') || {}; } catch (e) { REV = {}; }
  function saveRev() { try { localStorage.setItem('ka-vx-rev', JSON.stringify(REV)); } catch (e) { /* bỏ qua */ } }
  function qs(o) { return Object.keys(o).map(function (k) { return encodeURIComponent(k) + '=' + encodeURIComponent(o[k] == null ? '' : o[k]); }).join('&'); }
  function api(method, data) {
    var opt = { method: method, credentials: 'same-origin', headers: { 'X-CSRF-Token': SYNC.csrf || '' } }, url = SYNC.api;
    if (method === 'GET') url += (url.indexOf('?') >= 0 ? '&' : '?') + qs(data);
    else { opt.headers['Content-Type'] = 'application/json'; opt.body = JSON.stringify(data); }
    return fetch(url, opt).then(function (r) { return r.json().catch(function () { return { ok: false, error: 'HTTP ' + r.status }; }); })
      .catch(function () { return { ok: false, error: 'Mất kết nối máy chủ', offline: true }; });
  }
  function fileUrl(id) { return SYNC.file + (SYNC.file.indexOf('?') >= 0 ? '&' : '?') + 'id=' + encodeURIComponent(id); }
  function mediaRec(m) { return { id: m.id, name: m.name, type: m.type, blob: m.blob, duration: m.duration, w: m.w, h: m.h, added: m.added, logo: !!m.logo, src: m.src || '', synced: !!m.synced }; }
  var syncState = { saving: false, err: '', conflict: false };
  function syncLabel() {
    var el = $('#vx-saved'); if (!el) return;
    var up = Object.keys(MEDIA).map(function (k) { return MEDIA[k]; }).filter(function (m) { return m.blob && !m.synced; });
    if (!SYNC.on) return;
    if (syncState.err) { el.textContent = '⚠ ' + syncState.err; el.className = 'vx-saved bad'; return; }
    el.className = 'vx-saved';
    if (up.length) {
      var tot = 0, got = 0; up.forEach(function (m) { tot += m.blob.size; got += (m.up || 0) * m.blob.size; });
      el.textContent = '☁ Đang tải ' + up.length + ' tệp lên ' + Math.floor(got / Math.max(1, tot) * 100) + '%';
    } else el.textContent = syncState.saving ? '☁ Đang lưu…' : '☁ Đã lưu lên máy chủ';
  }
  function serverSave(force) {
    if (!SYNC.on || !P || syncState.conflict) return;
    if (syncState.saving) { serverSave._again = true; return; }
    syncState.saving = true; syncLabel();
    var id = P.id;
    api('POST', { op: 'save', project: P, rev: REV[id] || 0, force: !!force }).then(function (r) {
      syncState.saving = false;
      if (r.ok) { REV[id] = r.rev; saveRev(); syncState.err = ''; }
      else if (r.conflict) { syncState.conflict = true; conflictDialog(r); }
      else { syncState.err = r.offline ? 'Chưa lưu lên máy chủ (mất mạng), sẽ thử lại' : (r.error || 'Lỗi lưu máy chủ'); setTimeout(function () { serverSave(); }, 15000); }
      syncLabel();
      if (serverSave._again) { serverSave._again = false; serverSave(); }
    });
  }
  function conflictDialog(r) {
    modal('<h3>Dự án vừa được sửa ở máy khác</h3><p class="vx-note">' + esc(r.by_name || 'Người khác') + ' vừa lưu bản mới của "' + esc(P.name) + '" trên máy chủ. Chọn giữ bản nào:</p>'
      + '<div class="vx-row end"><button class="vx-btn" id="vx-cf-mine">Giữ bản trên máy này (ghi đè)</button><button class="vx-btn gold" id="vx-cf-srv">Lấy bản mới nhất</button></div>', true);
    $('#vx-cf-mine').onclick = function () { syncState.conflict = false; closeModal(); serverSave(true); };
    $('#vx-cf-srv').onclick = function () {
      syncState.conflict = false; closeModal();
      api('GET', { op: 'get', id: P.id }).then(function (g) { if (g.ok) { REV[g.data.id] = g.rev; saveRev(); openLoaded(g.data); toast('Đã lấy bản mới nhất'); } });
    };
  }
  // tải tệp lên từng phần 4 MB, tiếp tục được khi mất mạng
  var upQ = [], upBusy = false;
  function queueUpload(m) {
    if (!SYNC.on || !m || !m.blob || m.synced || upQ.indexOf(m) >= 0) return;
    upQ.push(m); syncLabel(); pumpUpload();
  }
  function pumpUpload() {
    if (upBusy || !upQ.length) return;
    var m = upQ[0]; upBusy = true;
    var CH = 4 * 1024 * 1024, size = m.blob.size, tries = 0;
    var meta = { id: m.id, size: size, name: m.name, type: m.type, mime: m.blob.type || '', duration: m.duration || 0, w: m.w || 0, h: m.h || 0, logo: m.logo ? 1 : 0, src: m.src || '' };
    function step(off) {
      if (!MEDIA[m.id]) return next(); // đã xoá khỏi thư viện
      var body = m.blob.slice(off, Math.min(size, off + CH));
      meta.offset = off;
      fetch(SYNC.up + (SYNC.up.indexOf('?') >= 0 ? '&' : '?') + qs(meta), { method: 'POST', credentials: 'same-origin', headers: { 'X-CSRF-Token': SYNC.csrf || '', 'Content-Type': 'application/octet-stream' }, body: body })
        .then(function (r) { return r.json(); })
        .then(function (r) {
          if (!r.ok) throw new Error(r.error || 'Lỗi tải lên');
          tries = 0; m.up = r.received / size; syncLabel(); upd();
          if (r.complete) { m.synced = true; m.up = 1; dbPut('media', mediaRec(m)); syncState.err = ''; syncLabel(); upd(); return next(); }
          step(r.received);
        })
        .catch(function (e) {
          tries++;
          if (tries > 4) { syncState.err = 'Tải "' + m.name + '" lên máy chủ lỗi: ' + e.message; syncLabel(); upQ.push(upQ.shift()); upBusy = false; setTimeout(pumpUpload, 30000); return; }
          setTimeout(function () { step(off); }, 1500 * tries);
        });
    }
    function next() { upQ.shift(); upBusy = false; serverSave(); pumpUpload(); }
    function upd() { var el = $('[data-media="' + m.id + '"] .vx-upb', pane); if (el) el.style.width = Math.round((m.up || 0) * 100) + '%'; if (m.synced && el) el.parentNode.remove(); }
    step(0);
  }
  // tệp dự án cần mà máy này chưa có: lấy từ máy chủ (phát trực tiếp, không tải hết về)
  function ensureMedia(p) {
    var need = {};
    (p.tracks || []).forEach(function (tr) { tr.clips.forEach(function (c) { if (c.media && !MEDIA[c.media]) need[c.media] = 1; }); });
    var ids = Object.keys(need);
    if (!ids.length || !SYNC.on) return Promise.resolve();
    return api('GET', { op: 'media', ids: ids.join(',') }).then(function (r) {
      if (!r.ok) return;
      var waiting = 0;
      return Promise.all(ids.map(function (id) {
        var x = r.media[id];
        if (!x) return null;
        if (!x.complete) { waiting++; return null; }
        var m = { id: x.id, name: x.name, type: x.type, url: fileUrl(x.id), duration: x.duration, w: x.w, h: x.h, size: x.size, added: Date.now(), logo: x.logo, src: x.src, synced: true, remote: true };
        return probe(m).then(function (ok) { if (ok) { MEDIA[m.id] = m; makeThumbs(m); makeWave(m); } });
      })).then(function () { if (waiting) toast(waiting + ' tệp của dự án đang được máy khác tải lên, mở lại sau ít phút', 5000); });
    });
  }
  function loadProject(id) {
    var local = dbGet('projects', id);
    if (!SYNC.on) return local;
    return Promise.all([local, api('GET', { op: 'get', id: id })]).then(function (res) {
      var l = res[0], g = res[1];
      if (g && g.ok && (!l || g.rev > (REV[id] || 0))) { REV[id] = g.rev; saveRev(); dbPut('projects', g.data); return g.data; }
      return l || null;
    });
  }
  function openLoaded(p) {
    P = p; undoS = []; redoS = []; sel = null; T = 0;
    return ensureMedia(p).then(function () { afterLoad(); renderLib(); });
  }

  // ---------------------------------------------------------------- phụ đề tự động từ giọng nói (vx-stt-worker.js)
  var sttWorker = null, sttBusy = false, sttSeq = 0, sttWait = {}, pcmCache = {};
  var HALLU = /(subscribe|đăng ký kênh|đăng kí kênh|ghiền mì gõ|cảm ơn các bạn đã (xem|theo dõi|lắng nghe)|hẹn gặp lại các bạn trong những video tiếp theo|thanks for watching)/i;
  function sttLog(t, p) {
    var el = $('#vx-stt-log'); if (el) el.textContent = t;
    var bar = $('#vx-stt-bar'); if (bar) { bar.parentNode.hidden = p == null; bar.style.width = Math.round((p || 0) * 100) + '%'; }
  }
  function getWorker() {
    if (sttWorker) return sttWorker;
    sttWorker = new Worker(window.KAVX_STT_WORKER || DATA.stt, { type: 'module' });
    sttWorker.onmessage = function (ev) {
      var d = ev.data || {}, w = sttWait[d.id]; if (!w) return;
      if (d.type === 'status') sttLog(w.label + ': ' + d.text, null);
      else if (d.type === 'progress') sttLog(w.label + ': tải mô hình AI ' + (d.loaded / 1048576).toFixed(0) + ' / ' + (d.total / 1048576).toFixed(0) + ' MB', d.loaded / Math.max(1, d.total));
      else if (d.type === 'result') { delete sttWait[d.id]; w.res(d); }
      else if (d.type === 'error') { delete sttWait[d.id]; w.rej(new Error(d.error)); }
    };
    sttWorker.onerror = function (e) {
      Object.keys(sttWait).forEach(function (k) { sttWait[k].rej(new Error(e.message || 'Không chạy được AI nhận giọng nói trên trình duyệt này')); delete sttWait[k]; });
      sttWorker = null;
    };
    return sttWorker;
  }
  function getPcm(c) { // âm thanh của clip: 16 kHz mono, đúng đoạn đã cắt
    var m = MEDIA[c.media];
    if (!m) return Promise.reject(new Error('Thiếu tệp'));
    var full = pcmCache[m.id] || (pcmCache[m.id] = (m.blob ? m.blob.arrayBuffer() : fetch(m.url, { credentials: 'same-origin' }).then(function (r) { return r.arrayBuffer(); }))
      .then(function (buf) { return new (window.OfflineAudioContext || window.webkitOfflineAudioContext)(1, 16000, 16000).decodeAudioData(buf); })
      .then(function (ab) {
        var n = ab.length, out = new Float32Array(n), ch = ab.numberOfChannels;
        for (var k = 0; k < ch; k++) { var d = ab.getChannelData(k); for (var i = 0; i < n; i++) out[i] += d[i] / ch; }
        return { pcm: out, rate: ab.sampleRate };
      }));
    return full.then(function (f) {
      var a = Math.floor(c.in * f.rate), b = Math.min(f.pcm.length, Math.floor((c.in + c.dur * (c.speed || 1)) * f.rate));
      return f.pcm.slice(a, Math.max(a, b));
    });
  }
  function splitSub(text, s, e) { // chia câu dài thành đoạn ≤ 8 chữ, thời gian chia theo số chữ
    var words = text.replace(/\s+/g, ' ').trim().split(' '), parts = [], cur = [];
    words.forEach(function (w) {
      cur.push(w);
      if (cur.length >= 8 || (cur.length >= 4 && /[,.!?;:…]$/.test(w))) { parts.push(cur); cur = []; }
    });
    if (cur.length) { if (parts.length && cur.length < 3) parts[parts.length - 1] = parts[parts.length - 1].concat(cur); else parts.push(cur); }
    var total = words.length, t = s, out = [];
    parts.forEach(function (p) { var d = (e - s) * p.length / total; out.push({ text: p.join(' '), s: t, e: t + d }); t += d; });
    return out;
  }
  function runStt() {
    if (sttBusy) return;
    if (!window.Worker || !(window.OfflineAudioContext || window.webkitOfflineAudioContext)) return toast('Trình duyệt chưa hỗ trợ, hãy dùng Chrome / Edge mới');
    var scope = ($('#vx-stt-src') || {}).value || 'all', model = ($('#vx-stt-model') || {}).value || 'onnx-community/whisper-small', lang = ($('#vx-stt-lang') || {}).value || 'vietnamese';
    var list = [];
    if (scope === 'sel') {
      var f = selClip();
      if (!f || !(f.clip.kind === 'video' || f.clip.kind === 'audio')) return toast('Chọn một clip video hoặc âm thanh trên timeline trước');
      list = [f.clip];
    } else {
      allClips().forEach(function (c) {
        var m = MEDIA[c.media];
        if ((c.kind === 'video' || c.kind === 'audio') && m && m.hasAudio !== false && !c.muted && c.volume !== 0) list.push(c);
      });
    }
    if (!list.length) return toast('Không có clip nào có tiếng để tạo phụ đề');
    list.sort(function (a, b) { return a.start - b.start; });
    sttBusy = true;
    var btn = $('[data-act="stt"]'); if (btn) btn.disabled = true;
    var subs = [], idx = 0;
    function next() {
      if (idx >= list.length) return finish();
      var c = list[idx++], label = 'Clip ' + idx + '/' + list.length;
      sttLog(label + ': đang tách âm thanh…', null);
      getPcm(c).then(function (pcm) {
        if (pcm.length < 16000 * 0.4) return null;
        return new Promise(function (res, rej) {
          var id = ++sttSeq; sttWait[id] = { res: res, rej: rej, label: label };
          getWorker().postMessage({ type: 'run', id: id, model: model, lang: lang, audio: pcm }, [pcm.buffer]);
        });
      }).then(function (r) {
        if (r) {
          var sp = c.speed || 1, lenS = c.dur * sp, last = '';
          (r.chunks || []).forEach(function (ch) {
            var txt = String(ch.text || '').trim(), ts = ch.timestamp || [0, null];
            if (!txt || HALLU.test(txt) || txt === last) return;
            last = txt;
            var s0 = Math.max(0, +ts[0] || 0), e0 = ts[1] == null ? Math.min(lenS, s0 + 1 + txt.split(' ').length * 0.45) : Math.min(lenS, +ts[1]);
            if (e0 - s0 < 0.2) e0 = Math.min(lenS, s0 + Math.max(0.8, txt.split(' ').length * 0.3));
            splitSub(txt, s0, e0).forEach(function (pc) { subs.push({ text: pc.text, start: c.start + pc.s / sp, dur: Math.max(0.3, (pc.e - pc.s) / sp) }); });
          });
        }
        next();
      }).catch(function (e) {
        if (/decode|Unable to decode|EncodingError/i.test(e.message || e.name)) { next(); return; } // clip không có tiếng
        sttBusy = false; if (btn) btn.disabled = false;
        var msg = /fetch|network|load/i.test(e.message || '') ? 'Không tải được mô hình AI từ huggingface.co (kiểm tra mạng hoặc tường lửa công ty).' : e.message;
        sttLog('Lỗi: ' + msg, null);
        toast('Không tạo được phụ đề: ' + msg, 7000);
      });
    }
    function finish() {
      sttBusy = false; if (btn) btn.disabled = false;
      if (!subs.length) { sttLog('AI không nghe thấy lời nói nào.', null); return toast('AI không nghe thấy lời nói trong video'); }
      commit();
      var tr = { id: uid(), kind: 'text', clips: [] }; P.tracks.unshift(tr);
      var pre = TEXT_PRESETS[0].s;
      subs.sort(function (a, b) { return a.start - b.start; });
      subs.forEach(function (sb, i) {
        var nx = subs[i + 1]; if (nx && sb.start + sb.dur > nx.start) sb.dur = Math.max(0.2, nx.start - sb.start);
        var c = baseVisual();
        c.id = uid(); c.kind = 'text'; c.text = sb.text; c.start = sb.start; c.dur = sb.dur; c.auto = true;
        c.font = pre.font; c.size = 58; c.color = pre.color; c.stroke = pre.stroke; c.strokeW = pre.strokeW; c.bg = ''; c.pad = 18; c.bold = true; c.italic = false; c.align = 'center'; c.shadow = false; c.glow = '';
        c.y = 0.78; c.animIn = 'fade'; c.animOut = 'none';
        tr.clips.push(c);
      });
      changed();
      sttLog('Đã tạo ' + subs.length + ' phụ đề. Bấm từng phụ đề trên track Chữ để sửa chữ sai.', null);
      toast('Đã tạo ' + subs.length + ' phụ đề tự động');
    }
    next();
  }
  function sttPanel() {
    return '<div class="vx-stt"><h4>🎙 Phụ đề tự động (AI nghe giọng nói)</h4><p class="vx-note">AI nghe lời nói trong video / bản lồng tiếng rồi tự tạo phụ đề khớp thời gian. Chạy ngay trên máy này, âm thanh không gửi ra ngoài.</p>'
      + '<label class="vx-f"><span>Nghe từ</span><select id="vx-stt-src"><option value="all">Cả video (mọi clip có tiếng)</option><option value="sel">Chỉ clip đang chọn</option></select></label>'
      + '<label class="vx-f"><span>Mô hình AI</span><select id="vx-stt-model"><option value="onnx-community/whisper-small">Chính xác (tải ~250 MB lần đầu)</option><option value="onnx-community/whisper-base">Nhanh (tải ~80 MB, kém chính xác hơn)</option></select></label>'
      + '<label class="vx-f"><span>Ngôn ngữ</span><select id="vx-stt-lang"><option value="vietnamese">Tiếng Việt</option><option value="english">Tiếng Anh</option></select></label>'
      + '<button class="vx-btn gold wide" data-act="stt"' + (sttBusy ? ' disabled' : '') + '>Tạo phụ đề tự động</button><div class="vx-prog" hidden><i id="vx-stt-bar"></i></div><div class="vx-stt-log" id="vx-stt-log"></div></div>';
  }

  // ---------------------------------------------------------------- tạo clip
  function baseVisual() {
    return { x: 0.5, y: 0.5, scale: 1, rot: 0, opacity: 1, flip: false, filter: 'none', adj: {}, motion: 'none', trans: 'none', transDur: 0.5, animIn: 'none', animOut: 'none' };
  }
  function trackFor(kind, start, dur, preferId) {
    var cand = P.tracks.filter(function (t) { return t.kind === kind; });
    if (preferId) cand.sort(function (a) { return a.id === preferId ? -1 : 0; });
    for (var i = 0; i < cand.length; i++) {
      var free = cand[i].clips.every(function (c) { return c.start >= start + dur - 0.001 || c.start + c.dur <= start + 0.001; });
      if (free) return cand[i];
    }
    var tr = { id: uid(), kind: kind, clips: [] };
    if (kind === 'text') P.tracks.unshift(tr);
    else if (kind === 'audio') P.tracks.push(tr);
    else P.tracks.splice(P.tracks.indexOf(mainTrack()), 0, tr);
    return tr;
  }
  function placeMedia(m, at, toMain) {
    var c;
    if (m.type === 'audio') {
      c = { id: uid(), kind: 'audio', media: m.id, in: 0, dur: m.duration, speed: 1, volume: 1, fadeIn: 0, fadeOut: 0, start: at == null ? T : at, name: m.name };
      trackFor('audio', c.start, c.dur).clips.push(c);
    } else {
      c = baseVisual();
      c.id = uid(); c.kind = m.type; c.media = m.id; c.in = 0; c.speed = 1; c.volume = 1; c.fadeIn = 0; c.fadeOut = 0; c.name = m.name;
      c.dur = m.type === 'video' ? m.duration : 3;
      if (m.logo) { c.scale = 0.3; c.x = 0.82; c.y = 0.08; c.dur = Math.max(3, duration() || 5); toMain = false; at = 0; }
      if (toMain !== false && at == null) {
        mainTrack().clips.push(c);
      } else if (toMain !== false) {
        var mc = mainTrack().clips, idx = mc.length;
        for (var i = 0; i < mc.length; i++) if (at < mc[i].start + mc[i].dur / 2) { idx = i; break; }
        mc.splice(idx, 0, c);
      } else {
        c.start = at == null ? T : at;
        if (!m.logo) c.scale = 0.6;
        trackFor('overlay', c.start, c.dur).clips.push(c);
      }
    }
    sel = c.id;
    return c;
  }
  function addText(preset, at, dur) {
    var s = preset.s, c = baseVisual();
    c.id = uid(); c.kind = 'text'; c.text = preset.t; c.start = at == null ? T : at; c.dur = dur || 3;
    c.font = s.font; c.size = s.size; c.color = s.color; c.stroke = s.stroke || '#000000'; c.strokeW = s.strokeW || 0;
    c.bg = s.bg || ''; c.pad = s.pad || 18; c.bold = !!s.bold; c.italic = false; c.align = 'center'; c.shadow = !!s.shadow; c.glow = s.glow || '';
    c.y = s.y == null ? 0.5 : s.y; c.animIn = s.anim || 'none'; c.animOut = s.anim && s.anim !== 'none' ? 'fade' : 'none';
    trackFor('text', c.start, c.dur).clips.push(c);
    sel = c.id;
    return c;
  }
  function addSticker(emoji) {
    var c = baseVisual();
    c.id = uid(); c.kind = 'sticker'; c.text = emoji; c.start = T; c.dur = 3; c.size = 220; c.animIn = 'pop'; c.animOut = 'fade';
    trackFor('overlay', c.start, c.dur).clips.push(c);
    sel = c.id;
    return c;
  }

  // ---------------------------------------------------------------- âm thanh + phần tử media
  var AC = null, master = null, exportDest = null;
  var EL = {};  // clip id -> {el, gain, media}
  function audioInit() {
    if (AC) { if (AC.state === 'suspended') AC.resume(); return; }
    var C = window.AudioContext || window.webkitAudioContext;
    if (!C) return;
    AC = new C();
    master = AC.createGain(); master.connect(AC.destination);
    exportDest = AC.createMediaStreamDestination(); master.connect(exportDest);
    Object.keys(EL).forEach(function (k) { hookAudio(EL[k]); });
  }
  function hookAudio(rec) {
    if (!AC || rec.gain) return;
    try {
      var src = AC.createMediaElementSource(rec.el);
      rec.gain = AC.createGain(); src.connect(rec.gain); rec.gain.connect(master);
    } catch (e) { /* bỏ qua */ }
  }
  function syncElements() {
    var need = {};
    allClips().forEach(function (c) {
      if (!(c.kind === 'video' || c.kind === 'audio')) return;
      var m = MEDIA[c.media]; if (!m) return;
      need[c.id] = 1;
      var rec = EL[c.id];
      if (rec && rec.media !== c.media) { rec.el.pause(); rec.el.removeAttribute('src'); delete EL[c.id]; rec = null; }
      if (!rec) {
        var el = document.createElement(c.kind === 'audio' || m.type === 'audio' ? 'audio' : 'video');
        el.preload = 'auto'; el.playsInline = true; el.setAttribute('playsinline', ''); el.src = m.url; el.crossOrigin = 'anonymous';
        if ('preservesPitch' in el) el.preservesPitch = true;
        el.addEventListener('seeked', requestDraw);
        el.addEventListener('loadeddata', requestDraw);
        rec = EL[c.id] = { el: el, media: c.media };
        hookAudio(rec);
      }
    });
    Object.keys(EL).forEach(function (k) { if (!need[k]) { EL[k].el.pause(); EL[k].el.removeAttribute('src'); EL[k].el.load(); delete EL[k]; } });
  }
  function clipVolume(c, t) {
    if (c.muted) return 0;
    var v = c.volume == null ? 1 : c.volume, lt = t - c.start;
    if (c.fadeIn > 0 && lt < c.fadeIn) v *= lt / c.fadeIn;
    if (c.fadeOut > 0 && c.dur - lt < c.fadeOut) v *= Math.max(0, (c.dur - lt) / c.fadeOut);
    return clamp(v, 0, 4);
  }
  function syncMedia(t, isPlaying) {
    allClips().forEach(function (c) {
      var rec = EL[c.id]; if (!rec) return;
      var el = rec.el, on = t >= c.start && t < c.start + c.dur, want = c.in + (t - c.start) * (c.speed || 1);
      if (on) {
        if (rec.gain) rec.gain.gain.value = clipVolume(c, t);
        else el.volume = clamp(clipVolume(c, t), 0, 1);
        if (isPlaying) {
          el.playbackRate = c.speed || 1;
          if (el.paused) { if (Math.abs(el.currentTime - want) > 0.05) el.currentTime = want; var pr = el.play(); if (pr && pr.catch) pr.catch(function () {}); }
          else if (Math.abs(el.currentTime - want) > 0.35) el.currentTime = want;
        } else {
          if (!el.paused) el.pause();
          if (Math.abs(el.currentTime - want) > 0.02) el.currentTime = want;
        }
      } else {
        if (!el.paused) el.pause();
        // chuẩn bị sẵn khung đầu cho clip sắp tới
        if (t < c.start && c.start - t < 1.5 && Math.abs(el.currentTime - c.in) > 0.05 && !el.seeking) el.currentTime = c.in;
      }
    });
  }

  // ---------------------------------------------------------------- vẽ khung hình
  var cv = $('#vx-canvas'), ctx = cv.getContext('2d');
  var W = 540, H = 960, RECTS = {};
  function sizeCanvas(exportH) {
    var r = RATIOS[P.ratio] || RATIOS['9:16'];
    var base = exportH || 960; // cạnh dài
    if (r[0] >= r[1]) { W = base; H = Math.round(base * r[1] / r[0]); } else { H = base; W = Math.round(base * r[0] / r[1]); }
    W -= W % 2; H -= H % 2;
    cv.width = W; cv.height = H;
    var wrap = $('#vx-wrap');
    wrap.style.setProperty('--ar', W + ' / ' + H);
    requestDraw();
  }
  function filterStr(c) {
    var f = {}, k, pre = FILTERS.filter(function (x) { return x.id === c.filter; })[0];
    if (pre) for (k in pre.f) f[k] = pre.f[k];
    var adj = c.adj || {};
    for (k in adj) {
      if (k === 'brightness' || k === 'contrast' || k === 'saturate') f[k] = (f[k] == null ? 100 : f[k]) * adj[k] / 100;
      else f[k] = (f[k] || 0) + adj[k];
    }
    var s = [];
    if (f.brightness != null && f.brightness !== 100) s.push('brightness(' + f.brightness + '%)');
    if (f.contrast != null && f.contrast !== 100) s.push('contrast(' + f.contrast + '%)');
    if (f.saturate != null && f.saturate !== 100) s.push('saturate(' + f.saturate + '%)');
    if (f.sepia) s.push('sepia(' + clamp(f.sepia, 0, 100) + '%)');
    if (f.grayscale) s.push('grayscale(' + clamp(f.grayscale, 0, 100) + '%)');
    if (f.hue) s.push('hue-rotate(' + f.hue + 'deg)');
    if (f.blur) s.push('blur(' + (f.blur * W / 540) + 'px)');
    return s.length ? s.join(' ') : 'none';
  }
  function ease(p) { return 1 - Math.pow(1 - clamp(p, 0, 1), 3); }
  function easeBack(p) { p = clamp(p, 0, 1); var c1 = 1.70158, c3 = c1 + 1; return 1 + c3 * Math.pow(p - 1, 3) + c1 * Math.pow(p - 1, 2); }
  function animState(c, t) { // hiệu ứng vào / ra cho chữ, sticker, lớp phủ
    var lt = t - c.start, st = { a: 1, s: 1, dx: 0, dy: 0, r: 0, chars: Infinity };
    var di = Math.min(0.5, c.dur / 3), pi = lt / di;
    switch (c.animIn) {
      case 'fade': st.a *= ease(pi); break;
      case 'pop': st.s *= pi < 1 ? Math.max(0.01, easeBack(pi)) : 1; st.a *= clamp(pi * 3, 0, 1); break;
      case 'zoom': st.s *= pi < 1 ? 2.2 - 1.2 * ease(pi) : 1; st.a *= ease(pi); break;
      case 'up': st.dy += (1 - ease(pi)) * 0.08 * H; st.a *= ease(pi); break;
      case 'left': st.dx -= (1 - ease(pi)) * 0.6 * W; break;
      case 'type': st.chars = Math.floor(lt * 18); break;
      case 'bounce': st.dy -= Math.abs(Math.sin(lt * 5)) * 0.015 * H; break;
      case 'flash': st.a *= 0.55 + 0.45 * Math.abs(Math.sin(lt * 6)); break;
      case 'shake': st.dx += Math.sin(lt * 40) * 0.008 * W; st.r += Math.sin(lt * 30) * 0.04; break;
    }
    var po = (c.dur - lt) / Math.min(0.4, c.dur / 3);
    if (po < 1) {
      if (c.animOut === 'fade') st.a *= clamp(po, 0, 1);
      else if (c.animOut === 'zoom') { st.s *= 0.3 + 0.7 * clamp(po, 0, 1); st.a *= clamp(po, 0, 1); }
      else if (c.animOut === 'up') { st.dy -= (1 - clamp(po, 0, 1)) * 0.08 * H; st.a *= clamp(po, 0, 1); }
    }
    return st;
  }
  function sourceOf(c) {
    var m = MEDIA[c.media]; if (!m) return null;
    if (c.kind === 'image') return { src: m.img, w: m.w, h: m.h };
    var rec = EL[c.id];
    if (!rec || rec.el.readyState < 2) return null;
    return { src: rec.el, w: rec.el.videoWidth || m.w, h: rec.el.videoHeight || m.h };
  }
  function drawVisual(c, t, isMain, prev) {
    var s = sourceOf(c);
    var lt = t - c.start, p = c.dur > 0 ? lt / c.dur : 0;
    var alpha = c.opacity == null ? 1 : c.opacity, sc = c.scale || 1, dx = 0, dy = 0, rot = (c.rot || 0) * Math.PI / 180, extraBlur = 0;
    if (c.fadeIn > 0 && lt < c.fadeIn && c.kind !== 'audio') alpha *= lt / c.fadeIn;
    if (c.fadeOut > 0 && c.dur - lt < c.fadeOut) alpha *= Math.max(0, (c.dur - lt) / c.fadeOut);
    switch (c.motion) { // chuyển động máy quay (Ken Burns)
      case 'zin': sc *= 1 + 0.15 * p; break;
      case 'zout': sc *= 1.15 - 0.15 * p; break;
      case 'panl': sc *= 1.15; dx += (0.06 - 0.12 * p) * W; break;
      case 'panr': sc *= 1.15; dx += (-0.06 + 0.12 * p) * W; break;
      case 'shake': sc *= 1.06; dx += Math.sin(lt * 23) * 0.006 * W; dy += Math.cos(lt * 19) * 0.006 * H; break;
    }
    if (!isMain) { var an = animState(c, t); alpha *= an.a; sc *= an.s; dx += an.dx; dy += an.dy; rot += an.r; }
    // chuyển cảnh ở đầu clip track chính
    var tr = c.trans || 'none', td = Math.min(c.transDur || 0.5, c.dur / 2), tp = td > 0 ? lt / td : 1, inTrans = isMain && tr !== 'none' && tp < 1 && prev;
    if (inTrans) {
      var e = ease(tp);
      if (tr === 'dissolve' || tr === 'blur') { drawVisual(prev, prev.start + prev.dur - 0.001, true, null); alpha *= e; if (tr === 'blur') extraBlur = (1 - e) * 20; }
      else if (tr === 'black' || tr === 'white') {
        if (tp < 0.5) { drawVisual(prev, prev.start + prev.dur - 0.001, true, null); ctx.fillStyle = tr === 'black' ? '#000' : '#fff'; ctx.globalAlpha = tp * 2; ctx.fillRect(0, 0, W, H); ctx.globalAlpha = 1; return; }
        alpha *= (tp - 0.5) * 2;
      } else if (tr === 'slide') { drawVisual(prev, prev.start + prev.dur - 0.001, true, null); dx += (1 - e) * W; }
      else if (tr === 'up') { drawVisual(prev, prev.start + prev.dur - 0.001, true, null); dy += (1 - e) * H; }
      else if (tr === 'zoom') { drawVisual(prev, prev.start + prev.dur - 0.001, true, null); sc *= 0.2 + 0.8 * e; alpha *= e; }
      else if (tr === 'spin') { drawVisual(prev, prev.start + prev.dur - 0.001, true, null); rot += (1 - e) * Math.PI; sc *= e; }
    }
    if (!s) { RECTS[c.id] = { cx: c.x * W + dx, cy: c.y * H + dy, w: W * 0.3 * sc, h: W * 0.3 * sc, rot: rot }; return; }
    // kích thước gốc: track chính = vừa khung (contain); lớp phủ = theo tỉ lệ chiều rộng
    var bw, bh, fit = Math.min(W / s.w, H / s.h);
    if (isMain && c.fit === 'cover') fit = Math.max(W / s.w, H / s.h);
    bw = s.w * fit; bh = s.h * fit;
    if (isMain && (P.bg === 'blur') && c.fit !== 'cover' && (Math.abs(bw - W) > 2 || Math.abs(bh - H) > 2) && alpha > 0) {
      var cf = Math.max(W / s.w, H / s.h) * 1.1;
      ctx.save(); ctx.globalAlpha = alpha; ctx.filter = 'blur(' + Math.round(W / 22) + 'px) brightness(0.65)';
      try { ctx.drawImage(s.src, (W - s.w * cf) / 2, (H - s.h * cf) / 2, s.w * cf, s.h * cf); } catch (er) { /* khung chưa sẵn */ }
      ctx.restore();
    }
    var w = bw * sc, h = bh * sc, cx = c.x * W + dx, cy = c.y * H + dy;
    ctx.save();
    ctx.globalAlpha = clamp(alpha, 0, 1);
    var fs = filterStr(c);
    if (extraBlur) fs = (fs === 'none' ? '' : fs + ' ') + 'blur(' + extraBlur + 'px)';
    ctx.filter = fs;
    ctx.translate(cx, cy); ctx.rotate(rot);
    if (c.flip) ctx.scale(-1, 1);
    if (c.radius && !isMain) { roundRect(ctx, -w / 2, -h / 2, w, h, c.radius * Math.min(w, h) / 200); ctx.clip(); }
    try { ctx.drawImage(s.src, -w / 2, -h / 2, w, h); } catch (er) { /* bỏ qua */ }
    if (c.border && !isMain) { ctx.filter = 'none'; ctx.lineWidth = W / 140; ctx.strokeStyle = c.border; ctx.strokeRect(-w / 2, -h / 2, w, h); }
    ctx.restore();
    RECTS[c.id] = { cx: cx, cy: cy, w: w, h: h, rot: rot };
  }
  function roundRect(x, l, t, w, h, r) {
    x.beginPath(); x.moveTo(l + r, t); x.arcTo(l + w, t, l + w, t + h, r); x.arcTo(l + w, t + h, l, t + h, r); x.arcTo(l, t + h, l, t, r); x.arcTo(l, t, l + w, t, r); x.closePath();
  }
  function wrapLines(text, maxW) {
    var out = [];
    String(text || '').split('\n').forEach(function (para) {
      var words = para.split(' '), line = '';
      words.forEach(function (wd) {
        var test = line ? line + ' ' + wd : wd;
        if (ctx.measureText(test).width > maxW && line) { out.push(line); line = wd; } else line = test;
      });
      out.push(line);
    });
    return out;
  }
  function drawText(c, t) {
    var k = W / 1080, an = animState(c, t);
    var isSt = c.kind === 'sticker';
    var size = (c.size || 64) * k * (c.scale || 1);
    var txt = String(c.text || '');
    if (an.chars !== Infinity) txt = txt.slice(0, an.chars);
    ctx.save();
    ctx.globalAlpha = clamp((c.opacity == null ? 1 : c.opacity) * an.a, 0, 1);
    var cx = c.x * W + an.dx, cy = c.y * H + an.dy;
    ctx.translate(cx, cy); ctx.rotate((c.rot || 0) * Math.PI / 180 + an.r); ctx.scale(an.s, an.s);
    ctx.font = (c.italic ? 'italic ' : '') + (c.bold ? '800 ' : '500 ') + size + 'px "' + (isSt ? 'Apple Color Emoji","Segoe UI Emoji","Noto Color Emoji' : (c.font || 'Be Vietnam Pro')) + '", sans-serif';
    ctx.textBaseline = 'middle';
    var align = c.align || 'center';
    ctx.textAlign = align;
    var lines = wrapLines(txt, W * 0.88), lh = size * 1.22, tw = 0;
    var full = wrapLines(c.text, W * 0.88); // khung theo toàn bộ chữ để không nhảy khi gõ
    full.forEach(function (l) { tw = Math.max(tw, ctx.measureText(l).width); });
    var th = full.length * lh, top = -th / 2 + lh / 2;
    var ax = align === 'left' ? -tw / 2 : align === 'right' ? tw / 2 : 0;
    if (c.bg) {
      var pd = (c.pad || 18) * k;
      ctx.fillStyle = c.bg;
      roundRect(ctx, -tw / 2 - pd, -th / 2 - pd * 0.6, tw + pd * 2, th + pd * 1.2, pd * 0.8); ctx.fill();
    }
    if (c.shadow) { ctx.shadowColor = 'rgba(0,0,0,.6)'; ctx.shadowBlur = 14 * k; ctx.shadowOffsetY = 5 * k; }
    if (c.glow) { ctx.shadowColor = c.glow; ctx.shadowBlur = 30 * k; }
    lines.forEach(function (l, i) {
      var y = top + i * lh;
      if (c.strokeW > 0 && !isSt) { ctx.lineJoin = 'round'; ctx.lineWidth = c.strokeW * k * 2 * (c.scale || 1); ctx.strokeStyle = c.stroke || '#000'; ctx.strokeText(l, ax, y); }
      ctx.fillStyle = c.color || '#fff';
      ctx.fillText(l, ax, y);
    });
    ctx.restore();
    RECTS[c.id] = { cx: cx, cy: cy, w: (tw + (c.bg ? (c.pad || 18) * k * 2 : 10)) * an.s, h: (th + (c.bg ? (c.pad || 18) * k * 1.2 : 6)) * an.s, rot: (c.rot || 0) * Math.PI / 180 };
  }
  function draw(t) {
    if (!P) return;
    ctx.save();
    ctx.fillStyle = P.bg === 'color' ? (P.bgColor || '#000') : P.bg === 'white' ? '#fff' : '#000';
    ctx.fillRect(0, 0, W, H);
    ctx.restore();
    RECTS = {};
    var mc = mainTrack().clips;
    for (var i = 0; i < mc.length; i++) {
      var c = mc[i];
      if (t >= c.start && t < c.start + c.dur) { drawVisual(c, t, true, mc[i - 1] || null); break; }
    }
    // các track phía trên vẽ sau (track đầu danh sách nằm trên cùng)
    for (var k = P.tracks.length - 1; k >= 0; k--) {
      var tr = P.tracks[k];
      if (tr.kind === 'main' || tr.kind === 'audio' || tr.hidden) continue;
      tr.clips.forEach(function (c) {
        if (t < c.start || t >= c.start + c.dur) return;
        if (c.kind === 'text' || c.kind === 'sticker') drawText(c, t); else drawVisual(c, t, false, null);
      });
    }
    if (!exporting) placeSelBox();
  }
  var drawQueued = false;
  function requestDraw() {
    if (drawQueued || playing) return;
    drawQueued = true;
    requestAnimationFrame(function () { drawQueued = false; if (!playing) draw(T); });
  }

  // ---------------------------------------------------------------- phát
  function tick() {
    if (!playing) return;
    var now = performance.now();
    T = playBase + (now - playT0) / 1000;
    var end = exporting ? exporting.end : duration();
    if (T >= end) {
      T = end;
      if (exporting) { draw(T - 0.001); finishExport(); return; }
      pause(); T = end; updateHead(); requestDraw(); return;
    }
    syncMedia(T, true);
    draw(T);
    updateHead();
    if (exporting) exportProgress();
    requestAnimationFrame(tick);
  }
  function play() {
    if (playing) return;
    audioInit();
    var d = duration();
    if (!d) return toast('Thêm video hoặc ảnh trước đã');
    if (T >= d - 0.05) T = 0;
    playing = true; playBase = T; playT0 = performance.now();
    $('#vx-playbtn').textContent = '❚❚';
    syncMedia(T, true);
    requestAnimationFrame(tick);
  }
  function pause() {
    playing = false;
    $('#vx-playbtn').textContent = '▶';
    syncMedia(T, false);
    requestDraw();
  }
  function seek(t) {
    T = clamp(t, 0, Math.max(duration(), 0));
    if (playing) { playBase = T; playT0 = performance.now(); }
    syncMedia(T, playing);
    updateHead();
    requestDraw();
    if (!playing) renderPropsLive();
  }

  // ---------------------------------------------------------------- khung chọn trên preview
  var selBox = $('#vx-sel');
  function cssScale() { var r = cv.getBoundingClientRect(); return { r: r, k: r.width / W }; }
  function placeSelBox() {
    var f = sel && findClip(sel), R = f && RECTS[sel];
    if (!f || !R || f.track.kind === 'audio' || T < f.clip.start || T >= f.clip.start + f.clip.dur) { selBox.hidden = true; return; }
    var s = cssScale(), wr = $('#vx-wrap').getBoundingClientRect();
    selBox.hidden = false;
    selBox.style.width = Math.max(14, R.w * s.k) + 'px';
    selBox.style.height = Math.max(14, R.h * s.k) + 'px';
    selBox.style.left = (s.r.left - wr.left + R.cx * s.k) + 'px';
    selBox.style.top = (s.r.top - wr.top + R.cy * s.k) + 'px';
    selBox.style.transform = 'translate(-50%,-50%) rotate(' + R.rot + 'rad)';
  }
  function hitTest(px, py) { // tìm clip trên cùng tại điểm
    var order = [];
    P.tracks.forEach(function (tr) { if (tr.kind !== 'audio' && tr.kind !== 'main') tr.clips.forEach(function (c) { order.push(c); }); });
    mainTrack().clips.forEach(function (c) { order.push(c); });
    for (var i = 0; i < order.length; i++) {
      var c = order[i], R = RECTS[c.id];
      if (!R || T < c.start || T >= c.start + c.dur) continue;
      var dx = px - R.cx, dy = py - R.cy, cs = Math.cos(-R.rot), sn = Math.sin(-R.rot);
      var lx = dx * cs - dy * sn, ly = dx * sn + dy * cs;
      if (Math.abs(lx) <= R.w / 2 && Math.abs(ly) <= R.h / 2) return c;
    }
    return null;
  }
  (function previewDrag() {
    var wrap = $('#vx-wrap'), drag = null;
    wrap.addEventListener('pointerdown', function (ev) {
      if (exporting) return;
      audioInit();
      var s = cssScale(), px = (ev.clientX - s.r.left) / s.k, py = (ev.clientY - s.r.top) / s.k;
      var h = ev.target.getAttribute && ev.target.getAttribute('data-h');
      var c = null;
      if (h && sel) c = findClip(sel).clip;
      else {
        c = hitTest(px, py);
        if (c && c.id !== sel) { sel = c.id; renderTimeline(); renderProps(); }
        if (!c) { if (sel) { sel = null; renderTimeline(); renderProps(); } placeSelBox(); return; }
      }
      if (!c) return;
      ev.preventDefault();
      wrap.setPointerCapture(ev.pointerId);
      var R = RECTS[c.id] || { cx: c.x * W, cy: c.y * H };
      drag = { c: c, mode: h || 'move', px: px, py: py, x: c.x, y: c.y, scale: c.scale || 1, size: c.size, rot: c.rot || 0, cx: R.cx, cy: R.cy, d0: Math.hypot(px - R.cx, py - R.cy) || 1, a0: Math.atan2(py - R.cy, px - R.cx), moved: false, snap: snapshot() };
    });
    wrap.addEventListener('pointermove', function (ev) {
      if (!drag) return;
      var s = cssScale(), px = (ev.clientX - s.r.left) / s.k, py = (ev.clientY - s.r.top) / s.k, c = drag.c;
      drag.moved = true;
      if (drag.mode === 'move') {
        var nx = drag.x + (px - drag.px) / W, ny = drag.y + (py - drag.py) / H;
        if (Math.abs(nx - 0.5) < 0.012) nx = 0.5; // hút về giữa
        if (Math.abs(ny - 0.5) < 0.012) ny = 0.5;
        c.x = nx; c.y = ny;
      } else if (drag.mode === 'scale') {
        var f = Math.hypot(px - drag.cx, py - drag.cy) / drag.d0;
        c.scale = clamp(drag.scale * f, 0.05, 8);
      } else if (drag.mode === 'rot') {
        var a = Math.atan2(py - drag.cy, px - drag.cx) - drag.a0, deg = drag.rot + a * 180 / Math.PI;
        deg = Math.round(deg); if (Math.abs(deg % 90) < 4) deg = Math.round(deg / 90) * 90;
        c.rot = deg;
      }
      draw(T);
    });
    var end = function () {
      if (!drag) return;
      if (drag.moved) { undoS.push(drag.snap); redoS = []; changed(); }
      drag = null;
    };
    wrap.addEventListener('pointerup', end);
    wrap.addEventListener('pointercancel', end);
    wrap.addEventListener('wheel', function (ev) {
      if (!sel) return;
      var f = findClip(sel); if (!f || f.track.kind === 'audio') return;
      ev.preventDefault();
      if (!wrap._wheelSnap) { wrap._wheelSnap = snapshot(); }
      f.clip.scale = clamp((f.clip.scale || 1) * (ev.deltaY < 0 ? 1.05 : 0.95), 0.05, 8);
      draw(T);
      clearTimeout(wrap._wt);
      wrap._wt = setTimeout(function () { undoS.push(wrap._wheelSnap); wrap._wheelSnap = null; redoS = []; changed(); }, 400);
    }, { passive: false });
    // kéo thả tệp
    ['dragenter', 'dragover'].forEach(function (n) { root.addEventListener(n, function (ev) { if (ev.dataTransfer && Array.prototype.indexOf.call(ev.dataTransfer.types, 'Files') >= 0) { ev.preventDefault(); $('#vx-drop').hidden = false; } }); });
    root.addEventListener('dragleave', function (ev) { if (ev.target === root || ev.target.id === 'vx-drop') $('#vx-drop').hidden = true; });
    root.addEventListener('drop', function (ev) {
      $('#vx-drop').hidden = true;
      if (ev.dataTransfer && ev.dataTransfer.files && ev.dataTransfer.files.length && !ev.target.closest('.vx-tracks')) { ev.preventDefault(); importFiles(ev.dataTransfer.files); }
    });
  })();

  // ---------------------------------------------------------------- timeline
  var tracksEl = $('#vx-tracks'), rulerEl = $('#vx-ruler'), headEl = $('#vx-head'), scrollEl = $('#vx-tlscroll'), innerEl = $('#vx-tlinner');
  var HEADW = 0;
  var KIND_LABEL = { text: 'Chữ', overlay: 'Lớp phủ', main: 'Video chính', audio: 'Âm thanh' };
  function renderTimeline() {
    if (!P) return;
    var d = duration(), total = Math.max(d + 8, (scrollEl.clientWidth / pps) + 2);
    innerEl.style.width = Math.round(total * pps) + 'px';
    // thước
    var step = pps >= 120 ? 1 : pps >= 50 ? 2 : pps >= 25 ? 5 : pps >= 12 ? 10 : 30, html = '';
    for (var s = 0; s <= total; s += step) html += '<span style="left:' + (s * pps) + 'px">' + fmt(s, true) + '</span>';
    rulerEl.innerHTML = html;
    // track
    var out = '';
    P.tracks.forEach(function (tr) {
      if (tr.kind !== 'main' && !tr.clips.length && P.tracks.filter(function (x) { return x.kind === tr.kind; }).length > 1) return;
      out += '<div class="vx-track k-' + tr.kind + '" data-track="' + tr.id + '"><em class="vx-tlab">' + KIND_LABEL[tr.kind] + (tr.kind !== 'main' ? ' <button class="vx-eye" data-eye="' + tr.id + '" title="' + (tr.hidden ? 'Hiện' : 'Ẩn') + ' track">' + (tr.hidden ? '🙈' : '👁') + '</button>' : '') + '</em>';
      if (tr.kind === 'main' && !tr.clips.length) out += '<div class="vx-empty" data-act="import">＋ Thêm video / ảnh (hoặc kéo thả tệp vào đây)</div>';
      tr.clips.forEach(function (c) {
        var m = MEDIA[c.media], bg = '', label = c.kind === 'text' ? '🔤 ' + c.text : c.kind === 'sticker' ? c.text : (m ? m.name : (c.name || 'Tệp đã xoá'));
        if (m && c.kind === 'video' && m.thumb) bg = 'background-image:url(' + m.thumb + ');background-size:' + Math.round(m.thumbW * 8 * (44 / 48)) + 'px 44px;';
        else if (m && c.kind === 'image') bg = 'background-image:url(' + m.url + ');background-size:auto 100%;';
        else if (m && c.kind === 'audio' && m.wave) bg = 'background-image:url(' + m.wave + ');background-size:' + (m.duration * pps / (c.speed || 1)) + 'px 100%;background-position:' + (-c.in * pps / (c.speed || 1)) + 'px 0;background-repeat:no-repeat;';
        var badges = (c.speed && c.speed !== 1 ? '<b>' + c.speed + 'x</b>' : '') + (c.filter && c.filter !== 'none' ? '<b>🎨</b>' : '') + (c.trans && c.trans !== 'none' ? '<b>⇄</b>' : '') + (c.muted || c.volume === 0 ? '<b>🔇</b>' : '');
        out += '<div class="vx-clip c-' + c.kind + (c.id === sel ? ' sel' : '') + (m || c.kind === 'text' || c.kind === 'sticker' ? '' : ' miss') + '" data-clip="' + c.id + '" style="left:' + (c.start * pps) + 'px;width:' + Math.max(6, c.dur * pps) + 'px;' + bg + '">'
          + '<i class="vx-hl" data-trim="l"></i><span>' + esc(label) + '</span><small>' + fmt(c.dur) + badges + '</small><i class="vx-hr" data-trim="r"></i></div>';
      });
      out += '</div>';
    });
    tracksEl.innerHTML = out;
    $('#vx-dur').textContent = fmt(d);
    updateHead();
  }
  function updateHead() {
    headEl.style.left = (T * pps) + 'px';
    $('#vx-cur').textContent = fmt(T);
    if (playing) { // giữ vạch phát trong khung nhìn
      var x = T * pps - scrollEl.scrollLeft;
      if (x > scrollEl.clientWidth - 40 || x < 0) scrollEl.scrollLeft = T * pps - 60;
    }
  }
  function snapPoints(exceptId) {
    var pts = [0, T];
    allClips().forEach(function (c) { if (c.id !== exceptId) { pts.push(c.start, c.start + c.dur); } });
    return pts;
  }
  function snapT(t, exceptId) {
    if (!$('#vx-snap').checked) return t;
    var pts = snapPoints(exceptId), best = t, bd = 8 / pps;
    pts.forEach(function (p) { if (Math.abs(p - t) < bd) { bd = Math.abs(p - t); best = p; } });
    return best;
  }
  (function timelineEvents() {
    var drag = null;
    function tAt(ev) { var r = innerEl.getBoundingClientRect(); return Math.max(0, (ev.clientX - r.left) / pps); }
    innerEl.addEventListener('pointerdown', function (ev) {
      if (exporting) return;
      audioInit();
      var eye = ev.target.closest('[data-eye]');
      if (eye) { var tr = P.tracks.filter(function (x) { return x.id === eye.getAttribute('data-eye'); })[0]; if (tr) { commit(); tr.hidden = !tr.hidden; changed(); } return; }
      if (ev.target.closest('[data-act="import"]')) { $('#vx-file').click(); return; }
      var clipEl = ev.target.closest('.vx-clip');
      if (!clipEl) { // bấm vào thước / chỗ trống: tua
        drag = { mode: 'seek' };
        innerEl.setPointerCapture(ev.pointerId);
        seek(tAt(ev));
        if (sel && !ev.target.closest('.vx-ruler')) { sel = null; renderTimeline(); renderProps(); }
        return;
      }
      var f = findClip(clipEl.getAttribute('data-clip')); if (!f) return;
      ev.preventDefault();
      if (sel !== f.clip.id) { sel = f.clip.id; $$('.vx-clip.sel', tracksEl).forEach(function (x) { x.classList.remove('sel'); }); clipEl.classList.add('sel'); renderProps(); requestDraw(); }
      innerEl.setPointerCapture(ev.pointerId);
      var trim = ev.target.getAttribute('data-trim');
      drag = { mode: trim ? 'trim' + trim : 'move', f: f, el: clipEl, x0: ev.clientX, y0: ev.clientY, c0: clone(f.clip), snap: snapshot(), moved: false };
    });
    innerEl.addEventListener('pointermove', function (ev) {
      if (!drag) return;
      if (drag.mode === 'seek') { seek(tAt(ev)); return; }
      var dx = (ev.clientX - drag.x0) / pps, c = drag.f.clip, c0 = drag.c0, isMain = drag.f.track.kind === 'main';
      if (!drag.moved && Math.abs(ev.clientX - drag.x0) < 3 && Math.abs(ev.clientY - drag.y0) < 3) return;
      drag.moved = true;
      if (drag.mode === 'triml') {
        var maxD = c0.dur - 0.1, minD = (c.kind === 'video' || c.kind === 'audio') ? -c0.in / (c0.speed || 1) : -Infinity;
        if (!isMain) { minD = Math.max(minD, -c0.start); var ns = snapT(c0.start + dx, c.id); dx = ns - c0.start; }
        dx = clamp(dx, minD, maxD);
        c.dur = c0.dur - dx;
        if (c.kind === 'video' || c.kind === 'audio') c.in = c0.in + dx * (c0.speed || 1);
        if (!isMain) c.start = c0.start + dx;
      } else if (drag.mode === 'trimr') {
        var ne = isMain ? c0.start + c0.dur + dx : snapT(c0.start + c0.dur + dx, c.id);
        c.dur = clamp(ne - c0.start, 0.1, srcMax(c));
      } else if (!isMain) {
        c.start = Math.max(0, snapT(c0.start + dx, c.id));
        var e2 = snapT(c.start + c.dur, c.id); if (e2 !== c.start + c.dur) c.start = Math.max(0, e2 - c.dur);
        // đổi track cùng loại theo chiều dọc
        var row = document.elementFromPoint(ev.clientX, ev.clientY), rowEl = row && row.closest('.vx-track');
        if (rowEl) {
          var tr = P.tracks.filter(function (x) { return x.id === rowEl.getAttribute('data-track'); })[0];
          var okKind = tr && (tr.kind === drag.f.track.kind);
          if (okKind && tr !== drag.f.track) {
            drag.f.track.clips.splice(drag.f.track.clips.indexOf(c), 1); tr.clips.push(c); drag.f.track = tr;
            renderTimeline(); drag.el = $('[data-clip="' + c.id + '"]', tracksEl);
          }
        }
      } else { // track chính: kéo để đổi thứ tự
        drag.el.style.transform = 'translateX(' + (dx * pps) + 'px)';
        drag.el.classList.add('dragging');
        return;
      }
      layoutMain();
      if (drag.el) { drag.el.style.left = (c.start * pps) + 'px'; drag.el.style.width = Math.max(6, c.dur * pps) + 'px'; }
      if (isMain) renderTimeline();
      if (!playing) { syncMedia(T, false); draw(T); }
    });
    var end = function (ev) {
      if (!drag) return;
      var d = drag; drag = null;
      if (d.mode === 'seek' || !d.moved) return;
      if (d.mode === 'move' && d.f.track.kind === 'main') {
        var mc = d.f.track.clips, c = d.f.clip, center = c.start + c.dur / 2 + (ev.clientX - d.x0) / pps;
        mc.splice(mc.indexOf(c), 1);
        var idx = mc.length;
        for (var i = 0; i < mc.length; i++) if (center < mc[i].start + mc[i].dur / 2 - (mc[i].start > c.start ? c.dur : 0)) { idx = i; break; }
        mc.splice(idx, 0, c);
      }
      // track đích bị chồng clip: chuyển clip sang track mới cùng loại
      var tr = d.f.track, c2 = d.f.clip;
      if (tr.kind !== 'main' && tr.clips.some(function (o) { return o !== c2 && o.start < c2.start + c2.dur - 0.001 && o.start + o.dur > c2.start + 0.001; })) {
        tr.clips.splice(tr.clips.indexOf(c2), 1);
        trackFor(tr.kind, c2.start, c2.dur).clips.push(c2);
      }
      undoS.push(d.snap); redoS = [];
      changed();
    };
    innerEl.addEventListener('pointerup', end);
    innerEl.addEventListener('pointercancel', function () { drag = null; renderTimeline(); });
    // thả tệp từ thư viện vào timeline
    tracksEl.addEventListener('dragover', function (ev) { ev.preventDefault(); });
    tracksEl.addEventListener('drop', function (ev) {
      ev.preventDefault(); $('#vx-drop').hidden = true;
      var t = tAt(ev), row = ev.target.closest('.vx-track'), kind = row ? row.className.match(/k-(\w+)/)[1] : 'main';
      var mid = ev.dataTransfer.getData('text/vx-media');
      if (mid && MEDIA[mid]) { commit(); placeMedia(MEDIA[mid], t, kind === 'main'); changed(); return; }
      if (ev.dataTransfer.files && ev.dataTransfer.files.length) importFiles(ev.dataTransfer.files);
    });
    // Ctrl + lăn chuột: phóng to timeline
    scrollEl.addEventListener('wheel', function (ev) { if (ev.ctrlKey || ev.metaKey) { ev.preventDefault(); setZoom(pps * (ev.deltaY < 0 ? 1.15 : 0.87)); } }, { passive: false });
  })();
  function setZoom(v) {
    pps = clamp(v, 8, 300);
    $('#vx-zoom').value = Math.round(pps);
    renderTimeline();
    scrollEl.scrollLeft = Math.max(0, T * pps - scrollEl.clientWidth / 2);
  }

  // ---------------------------------------------------------------- thao tác
  function selClip() { return sel ? findClip(sel) : null; }
  function split() {
    var f = selClip();
    if (!f || T <= f.clip.start + 0.05 || T >= f.clip.start + f.clip.dur - 0.05) {
      // không chọn: cắt clip track chính dưới vạch phát
      var mc = mainTrack().clips.filter(function (c) { return T > c.start + 0.05 && T < c.start + c.dur - 0.05; })[0];
      if (!mc) return toast('Đặt vạch phát lên giữa một clip để cắt');
      f = findClip(mc.id);
    }
    commit();
    var a = f.clip, b = clone(a), cut = T - a.start;
    b.id = uid(); b.start = T; b.dur = a.dur - cut; b.trans = 'none';
    if (a.kind === 'video' || a.kind === 'audio') b.in = a.in + cut * (a.speed || 1);
    a.dur = cut; a.fadeOut = 0; b.fadeIn = 0;
    if (a.animOut) { b.animOut = a.animOut; a.animOut = 'none'; b.animIn = 'none'; }
    f.track.clips.splice(f.idx + 1, 0, b);
    sel = b.id;
    changed();
  }
  function del() {
    var f = selClip(); if (!f) return toast('Chọn một clip để xoá');
    commit();
    f.track.clips.splice(f.idx, 1);
    sel = null;
    changed();
  }
  function duplicate() {
    var f = selClip(); if (!f) return toast('Chọn một clip để nhân đôi');
    commit();
    var b = clone(f.clip); b.id = uid();
    if (f.track.kind === 'main') f.track.clips.splice(f.idx + 1, 0, b);
    else { b.start = f.clip.start + f.clip.dur; trackFor(f.track.kind, b.start, b.dur, f.track.id).clips.push(b); }
    sel = b.id;
    changed();
  }
  function detach() {
    var f = selClip();
    if (!f || f.clip.kind !== 'video') return toast('Chọn một clip video để tách âm thanh');
    commit();
    var c = f.clip, a = { id: uid(), kind: 'audio', media: c.media, in: c.in, dur: c.dur, speed: c.speed || 1, volume: c.volume == null ? 1 : c.volume, fadeIn: 0, fadeOut: 0, start: c.start, name: '🔊 ' + (MEDIA[c.media] ? MEDIA[c.media].name : '') };
    c.muted = true;
    trackFor('audio', a.start, a.dur).clips.push(a);
    sel = a.id;
    changed();
    toast('Đã tách âm thanh ra track riêng, video gốc đã tắt tiếng');
  }
  function freeze() {
    var f = selClip(), c = f && f.clip;
    if (!c || c.kind !== 'video' || f.track.kind !== 'main') {
      var mc = mainTrack().clips.filter(function (x) { return x.kind === 'video' && T >= x.start && T < x.start + x.dur; })[0];
      if (!mc) return toast('Đặt vạch phát lên một clip video ở track chính');
      f = findClip(mc.id); c = f.clip;
    }
    var rec = EL[c.id];
    if (!rec || rec.el.readyState < 2) return toast('Khung hình chưa sẵn sàng, thử lại sau 1 giây');
    var tmp = document.createElement('canvas'); tmp.width = rec.el.videoWidth; tmp.height = rec.el.videoHeight;
    tmp.getContext('2d').drawImage(rec.el, 0, 0);
    tmp.toBlob(function (b) {
      addMediaBlob(b, 'Dừng hình ' + fmt(T), 'image').then(function (m) {
        if (!m) return;
        commit();
        var cut = T - c.start;
        var img = clone(c); img.id = uid(); img.kind = 'image'; img.media = m.id; img.in = 0; img.dur = 2; img.speed = 1; img.trans = 'none'; img.motion = 'zin';
        var rest = clone(c); rest.id = uid(); rest.in = c.in + cut * (c.speed || 1); rest.dur = c.dur - cut; rest.trans = 'none';
        c.dur = cut;
        var mcl = mainTrack().clips, i = mcl.indexOf(c);
        if (cut < 0.05) mcl.splice(i, 1, img, rest);
        else if (rest.dur < 0.05) mcl.splice(i + 1, 0, img);
        else mcl.splice(i + 1, 0, img, rest);
        sel = img.id;
        changed(); renderLib();
      });
    }, 'image/jpeg', 0.92);
  }
  function snapshotPNG() {
    draw(T);
    cv.toBlob(function (b) {
      var a = document.createElement('a'); a.href = URL.createObjectURL(b); a.download = (P.name || 'video') + '-anh-bia-' + fmt(T).replace(/[:.]/g, '-') + '.png'; a.click();
      setTimeout(function () { URL.revokeObjectURL(a.href); }, 4000);
      toast('Đã lưu ảnh khung hình (dùng làm ảnh bìa)');
    }, 'image/png');
  }

  // ---------------------------------------------------------------- thư viện bên trái
  var pane = $('#vx-pane');
  function renderLib() {
    $$('#vx-tabs button').forEach(function (b) { b.classList.toggle('on', b.getAttribute('data-tab') === tab); });
    var h = '';
    if (tab === 'media') {
      var ms = Object.keys(MEDIA).map(function (k) { return MEDIA[k]; }).filter(function (m) { return !m.src; }).sort(function (a, b) { return b.added - a.added; });
      h += '<button class="vx-up" data-act="import">⬆ Tải video / ảnh / nhạc từ máy<small>hoặc kéo thả tệp vào trình dựng</small></button>';
      h += '<p class="vx-note">' + (SYNC.on ? 'Tệp tự tải lên máy chủ CRM (thanh vàng dưới ảnh) để mở được trên máy khác.' : 'Tệp chỉ nằm trên máy này.') + ' Bấm vào tệp để thêm vào cuối video, kéo thả vào timeline để đặt đúng chỗ.</p><div class="vx-grid">';
      ms.forEach(function (m) {
        var th = m.type === 'image' ? m.url : m.thumb;
        h += '<div class="vx-m" draggable="true" data-media="' + m.id + '" title="' + esc(m.name) + '">'
          + (th ? '<img src="' + (m.type === 'video' && m.thumb ? m.thumb : th) + '" alt="" style="' + (m.type === 'video' && m.thumb ? 'object-fit:cover;object-position:0 0;width:800%;max-width:none' : '') + '">' : '<span class="vx-mi">' + (m.type === 'audio' ? '🎵' : '🎞️') + '</span>')
          + '<b>' + esc(m.name) + '</b><small>' + (m.type === 'image' ? 'Ảnh' : fmt(m.duration)) + (m.remote ? ' · ☁' : '') + '</small>'
          + (SYNC.on && m.blob && !m.synced ? '<span class="vx-up-bar" title="Đang tải lên máy chủ"><i class="vx-upb" style="width:' + Math.round((m.up || 0) * 100) + '%"></i></span>' : '')
          + '<button class="vx-mdel" data-mdel="' + m.id + '" title="Xoá khỏi thư viện">×</button>'
          + (m.type !== 'audio' ? '<button class="vx-mov" data-mov="' + m.id + '" title="Thêm làm lớp phủ (chồng hình) tại vạch phát">⧉</button>' : '') + '</div>';
      });
      h += '</div>' + (ms.length ? '' : '<div class="vx-hint">Chưa có tệp nào. Quay video bằng điện thoại rồi tải lên đây để dựng.</div>');
    } else if (tab === 'text') {
      h += '<p class="vx-note">Bấm mẫu để thêm chữ tại vạch phát. Kéo chữ trên khung hình để di chuyển, kéo góc để phóng to, nút tròn để xoay.</p><div class="vx-tp">';
      TEXT_PRESETS.forEach(function (p, i) {
        var s = p.s;
        h += '<button data-tpl="' + i + '" style="font-family:\'' + s.font + '\';color:' + s.color + ';' + (s.bg ? 'background:' + s.bg + ';' : '') + (s.strokeW ? '-webkit-text-stroke:1px ' + s.stroke + ';paint-order:stroke fill;' : '') + (s.glow ? 'text-shadow:0 0 10px ' + s.glow + ';' : '') + 'font-weight:' + (s.bold ? 800 : 500) + '">' + esc(p.t) + '<small>' + esc(p.name) + '</small></button>';
      });
      h += '</div>' + sttPanel() + '<h4>Phụ đề nhanh</h4><p class="vx-note">Dán lời thoại, mỗi dòng thành một phụ đề nối tiếp từ vạch phát (thời lượng theo số chữ).</p><textarea id="vx-subs" rows="5" placeholder="Dòng 1 lời thoại&#10;Dòng 2 lời thoại…"></textarea><button class="vx-btn gold wide" data-act="subs">Tạo phụ đề</button>';
    } else if (tab === 'sticker') {
      h += '<p class="vx-note">Bấm để thêm sticker tại vạch phát.</p><div class="vx-st">';
      STICKERS.forEach(function (s) { h += '<button data-st="' + s + '">' + s + '</button>'; });
      h += '</div>';
    } else if (tab === 'filter') {
      var f = selClip(), ok = f && (f.clip.kind === 'video' || f.clip.kind === 'image');
      h += '<p class="vx-note">' + (ok ? 'Bấm bộ lọc cho clip đang chọn. Chỉnh chi tiết ở khung bên phải.' : 'Chọn một clip video / ảnh trên timeline trước.') + '</p><div class="vx-flt">';
      var th = ok && MEDIA[f.clip.media] ? (MEDIA[f.clip.media].type === 'image' ? MEDIA[f.clip.media].url : MEDIA[f.clip.media].thumb) : null;
      FILTERS.forEach(function (x) {
        var fs = filterStr({ filter: x.id, adj: {} });
        h += '<button data-flt="' + x.id + '" class="' + (ok && f.clip.filter === x.id ? 'on' : '') + '"' + (ok ? '' : ' disabled') + '><span style="filter:' + (fs === 'none' ? 'none' : fs) + ';' + (th ? 'background-image:url(' + th + ')' : '') + '"></span>' + x.name + '</button>';
      });
      h += '</div><button class="vx-btn wide" data-act="filterall"' + (ok ? '' : ' disabled') + '>Áp bộ lọc này cho mọi clip track chính</button>';
    } else if (tab === 'audio') {
      var au = Object.keys(MEDIA).map(function (k) { return MEDIA[k]; }).filter(function (m) { return m.type === 'audio'; });
      h += '<button class="vx-up" data-act="import">⬆ Tải nhạc nền / âm thanh (mp3, m4a, wav)</button>';
      h += '<button class="vx-btn wide rec" data-act="record" id="vx-recbtn">🎙 Thu âm lồng tiếng tại vạch phát</button>';
      h += '<p class="vx-note">Nhạc nền: dùng nhạc có bản quyền hoặc nhạc thư viện của TikTok khi đăng. Bấm vào bài để thêm tại vạch phát.</p><div class="vx-list">';
      au.forEach(function (m) { h += '<div class="vx-li" data-media="' + m.id + '" draggable="true"><span>🎵</span><b>' + esc(m.name) + '</b><small>' + fmt(m.duration) + '</small><button class="vx-mdel" data-mdel="' + m.id + '">×</button></div>'; });
      h += '</div>' + (au.length ? '' : '<div class="vx-hint">Chưa có tệp âm thanh.</div>');
    } else if (tab === 'brand') {
      h += '<p class="vx-note">Logo được đặt góc trên phải suốt video (watermark). Ảnh sản phẩm thêm vào track chính.</p><div class="vx-grid">';
      (DATA.brand || []).forEach(function (b, i) {
        h += '<div class="vx-m brand' + (b.logo ? ' logo' : '') + '" data-brand="' + i + '" title="' + esc(b.name) + '"><img src="' + esc(b.src) + '" alt="" loading="lazy"><b>' + esc(b.name) + '</b><small>' + (b.logo ? 'Logo' : 'Ảnh SP') + '</small></div>';
      });
      h += '</div>';
    } else if (tab === 'script') {
      var sc = DATA.scripts || [];
      h += '<p class="vx-note">Kịch bản lấy từ <a href="' + esc(DATA.contentsUrl || '#') + '" target="_blank">Nội dung &amp; lịch đăng</a> (Đội Media / KA AI viết). Bấm "Tạo phụ đề" để biến lời thoại thành chữ trên video.</p>';
      if (!sc.length) h += '<div class="vx-hint">Chưa có nội dung nào có kịch bản.</div>';
      sc.forEach(function (s) {
        h += '<details class="vx-sc"' + (DATA.open === s.id ? ' open' : '') + '><summary><b>' + esc(s.title) + '</b><small>' + esc(s.channel || '') + ' · ' + esc(s.stage || '') + '</small></summary><pre>' + esc(s.script) + '</pre>'
          + '<div class="vx-row"><button class="vx-btn gold" data-scsub="' + s.id + '">Tạo phụ đề</button><button class="vx-btn" data-scname="' + s.id + '">Đặt tên dự án</button><a class="vx-btn ghost" href="' + esc(s.url) + '" target="_blank">Mở</a></div></details>';
      });
    }
    pane.innerHTML = h;
  }
  function scriptLines(txt) {
    return String(txt || '').split(/\n+/).map(function (l) {
      return l.replace(/^\s*(?:[-*•]|\d+[.)]|cảnh\s*\d+\s*[:.-]?|scene\s*\d+\s*[:.-]?)\s*/i, '').replace(/^(lời thoại|thoại|voice ?over|vo|text|chữ trên màn hình)\s*[:：]\s*/i, '').trim();
    }).filter(function (l) { return l && !/^={2,}|^#{1,}|^\(|^\[/.test(l) && l.length <= 160; });
  }
  function makeSubs(lines) {
    if (!lines.length) return toast('Không có dòng nào để tạo phụ đề');
    commit();
    var t = T, pre = TEXT_PRESETS[0];
    lines.forEach(function (l) {
      var words = l.split(/\s+/).length, d = clamp(words * 0.38, 1.2, 6);
      var c = addText({ t: l, s: pre.s }, t, d);
      c.animIn = 'fade'; c.animOut = 'none'; c.size = 56;
      t += d;
    });
    changed();
    toast('Đã tạo ' + lines.length + ' phụ đề (sửa chữ ở khung bên phải)');
  }
  pane.addEventListener('click', function (ev) {
    audioInit();
    var b;
    if ((b = ev.target.closest('[data-mdel]'))) {
      ev.stopPropagation();
      var id = b.getAttribute('data-mdel');
      if (!b.classList.contains('arm')) { b.classList.add('arm'); b.textContent = 'Xoá?'; setTimeout(function () { b.classList.remove('arm'); b.textContent = '×'; }, 2500); return; }
      commit();
      P.tracks.forEach(function (tr) { tr.clips = tr.clips.filter(function (c) { return c.media !== id; }); });
      if (MEDIA[id]) URL.revokeObjectURL(MEDIA[id].url);
      delete MEDIA[id]; dbDel('media', id);
      if (SYNC.on) setTimeout(function () { serverSave(); api('POST', { op: 'media-del', id: id }); }, 300);
      changed(); renderLib();
      return;
    }
    if ((b = ev.target.closest('[data-mov]'))) { ev.stopPropagation(); commit(); placeMedia(MEDIA[b.getAttribute('data-mov')], T, false); changed(); return; }
    if ((b = ev.target.closest('[data-media]'))) { var m = MEDIA[b.getAttribute('data-media')]; if (m) { commit(); placeMedia(m, null, true); changed(); toast('Đã thêm "' + m.name + '"'); } return; }
    if ((b = ev.target.closest('[data-tpl]'))) { commit(); addText(TEXT_PRESETS[+b.getAttribute('data-tpl')]); changed(); return; }
    if ((b = ev.target.closest('[data-st]'))) { commit(); addSticker(b.getAttribute('data-st')); changed(); return; }
    if ((b = ev.target.closest('[data-flt]'))) { var f = selClip(); if (f) { commit(); f.clip.filter = b.getAttribute('data-flt'); changed(); renderLib(); } return; }
    if ((b = ev.target.closest('[data-brand]'))) {
      var br = DATA.brand[+b.getAttribute('data-brand')];
      fetchAsset(br.src, br.name, br.logo).then(function (mm) { if (mm) { commit(); placeMedia(mm, null, !br.logo); changed(); toast(br.logo ? 'Đã đặt logo góc phải (kéo để đổi vị trí)' : 'Đã thêm ảnh sản phẩm'); } });
      return;
    }
    if ((b = ev.target.closest('[data-scsub]'))) { var s = (DATA.scripts || []).filter(function (x) { return x.id === +b.getAttribute('data-scsub'); })[0]; if (s) makeSubs(scriptLines(s.script)); return; }
    if ((b = ev.target.closest('[data-scname]'))) { var s2 = (DATA.scripts || []).filter(function (x) { return x.id === +b.getAttribute('data-scname'); })[0]; if (s2) { commit(); P.name = s2.title; P.contentId = s2.id; $('#vx-name').value = P.name; changed(false); toast('Đã đặt tên dự án'); } return; }
  });
  pane.addEventListener('dragstart', function (ev) {
    var m = ev.target.closest('[data-media]');
    if (m) ev.dataTransfer.setData('text/vx-media', m.getAttribute('data-media'));
  });
  $('#vx-tabs').addEventListener('click', function (ev) { var b = ev.target.closest('[data-tab]'); if (b) { tab = b.getAttribute('data-tab'); renderLib(); } });

  // ---------------------------------------------------------------- thu âm
  var recState = null;
  function toggleRecord() {
    if (recState) { recState.rec.stop(); return; }
    if (!navigator.mediaDevices || !window.MediaRecorder) return toast('Trình duyệt không hỗ trợ thu âm');
    navigator.mediaDevices.getUserMedia({ audio: true }).then(function (stream) {
      var chunks = [], rec = new MediaRecorder(stream), at = T;
      recState = { rec: rec };
      rec.ondataavailable = function (e) { if (e.data.size) chunks.push(e.data); };
      rec.onstop = function () {
        stream.getTracks().forEach(function (t) { t.stop(); });
        recState = null; if (playing) pause();
        var btn = $('#vx-recbtn'); if (btn) { btn.textContent = '🎙 Thu âm lồng tiếng tại vạch phát'; btn.classList.remove('on'); }
        var blob = new Blob(chunks, { type: rec.mimeType || 'audio/webm' });
        addMediaBlob(blob, 'Lồng tiếng ' + new Date().toLocaleTimeString('vi-VN'), 'audio').then(function (m) {
          if (!m) return;
          commit(); placeMedia(m, at); changed(); renderLib();
          toast('Đã thêm bản thu âm vào track âm thanh');
        });
      };
      rec.start();
      var btn = $('#vx-recbtn'); if (btn) { btn.textContent = '⏹ Dừng thu âm'; btn.classList.add('on'); }
      if (duration() > T) play(); // phát video để vừa xem vừa nói
      toast('Đang thu âm… bấm lần nữa để dừng');
    }).catch(function () { toast('Chưa được phép dùng micro'); });
  }

  // ---------------------------------------------------------------- khung thuộc tính bên phải
  var props = $('#vx-props');
  function slider(key, label, min, max, step, val, unit) {
    return '<label class="vx-f"><span>' + label + '<b data-out="' + key + '">' + val + (unit || '') + '</b></span><input type="range" data-k="' + key + '" min="' + min + '" max="' + max + '" step="' + step + '" value="' + val + '" data-unit="' + (unit || '') + '"></label>';
  }
  function select(key, label, opts, val) {
    return '<label class="vx-f"><span>' + label + '</span><select data-k="' + key + '">' + opts.map(function (o) { return '<option value="' + o[0] + '"' + (String(o[0]) === String(val) ? ' selected' : '') + '>' + o[1] + '</option>'; }).join('') + '</select></label>';
  }
  function color(key, label, val, clearable) {
    return '<label class="vx-f inl"><span>' + label + '</span><input type="color" data-k="' + key + '" value="' + (val || '#000000') + '">' + (clearable ? '<button class="vx-mini" data-clear="' + key + '">' + (val ? 'Bỏ' : 'Chưa dùng') + '</button>' : '') + '</label>';
  }
  function renderProps() {
    var f = selClip(), h = '';
    if (!f) {
      var d = duration();
      h += '<h3>Dự án</h3>' + select('p.ratio', 'Tỉ lệ khung', Object.keys(RATIOS).map(function (k) { return [k, k]; }), P.ratio)
        + select('p.bg', 'Nền khi video không đầy khung', [['blur', 'Làm mờ chính video (đẹp nhất)'], ['black', 'Màu đen'], ['white', 'Màu trắng'], ['color', 'Màu tuỳ chọn']], P.bg)
        + (P.bg === 'color' ? color('p.bgColor', 'Màu nền', P.bgColor) : '')
        + '<div class="vx-stat"><span>Thời lượng</span><b>' + fmt(d) + '</b><span>Số clip</span><b>' + allClips().length + '</b></div>'
        + '<h3>Mẹo nhanh</h3><ul class="vx-tips"><li>Kéo thả nhiều video vào là tự nối thành một.</li><li>Bấm clip trên timeline để sửa: cắt, tốc độ, bộ lọc, âm lượng, chuyển cảnh.</li><li><kbd>S</kbd> cắt tại vạch phát · <kbd>Delete</kbd> xoá · <kbd>Space</kbd> phát.</li><li>Kéo mép trái / phải clip để cắt bớt đầu / đuôi.</li><li>Xuất video: MP4 (hoặc WebM nếu trình duyệt chưa hỗ trợ MP4) để đăng TikTok, Reels, Shopee.</li></ul>';
      props.innerHTML = h;
      return;
    }
    var c = f.clip, k = c.kind, isMain = f.track.kind === 'main';
    var title = { video: '🎞 Video', image: '🖼 Ảnh', text: '🔤 Chữ', sticker: '✨ Sticker', audio: '🎵 Âm thanh' }[k];
    h += '<h3>' + title + (isMain ? ' · track chính' : '') + '</h3>';
    h += '<div class="vx-stat"><span>Bắt đầu</span><b>' + fmt(c.start) + '</b><span>Dài</span><b data-live="dur">' + fmt(c.dur) + '</b></div>';
    if (k === 'text') {
      h += '<label class="vx-f"><span>Nội dung</span><textarea data-k="text" rows="3">' + esc(c.text) + '</textarea></label>'
        + select('font', 'Phông chữ', FONTS.map(function (x) { return [x, x]; }), c.font)
        + slider('size', 'Cỡ chữ', 20, 220, 1, c.size)
        + '<div class="vx-row tg"><button class="vx-tg' + (c.bold ? ' on' : '') + '" data-tg="bold"><b>B</b></button><button class="vx-tg' + (c.italic ? ' on' : '') + '" data-tg="italic"><i>I</i></button><button class="vx-tg' + (c.shadow ? ' on' : '') + '" data-tg="shadow">Bóng</button>'
        + ['left', 'center', 'right'].map(function (a) { return '<button class="vx-tg' + (c.align === a ? ' on' : '') + '" data-align="' + a + '">' + { left: '⟸', center: '≡', right: '⟹' }[a] + '</button>'; }).join('') + '</div>'
        + color('color', 'Màu chữ', c.color) + color('stroke', 'Viền chữ', c.stroke) + slider('strokeW', 'Độ dày viền', 0, 20, 1, c.strokeW || 0)
        + color('bg', 'Nền chữ', c.bg, true) + color('glow', 'Phát sáng', c.glow, true);
    }
    if (k === 'sticker') h += slider('size', 'Kích thước', 40, 600, 1, c.size);
    if (k !== 'audio') {
      h += '<h4>Vị trí</h4>' + slider('scale', 'Phóng to', 0.05, 4, 0.01, +(c.scale || 1).toFixed(2), 'x') + slider('rot', 'Xoay', -180, 180, 1, c.rot || 0, '°')
        + slider('opacity', 'Độ trong', 0, 1, 0.01, c.opacity == null ? 1 : c.opacity)
        + '<div class="vx-row"><button class="vx-mini" data-pos="center">Căn giữa</button><button class="vx-mini" data-pos="top">Trên</button><button class="vx-mini" data-pos="bottom">Dưới</button><button class="vx-mini" data-pos="reset">Đặt lại</button>' + (k === 'video' || k === 'image' ? '<button class="vx-mini" data-tg="flip">Lật ngang</button>' : '') + '</div>';
    }
    if (k === 'video' || k === 'image') {
      if (isMain) h += select('fit', 'Khung hình', [['contain', 'Vừa khung (giữ đủ hình)'], ['cover', 'Lấp đầy (cắt viền)']], c.fit || 'contain');
      else h += slider('radius', 'Bo góc', 0, 100, 1, c.radius || 0) + color('border', 'Viền', c.border, true);
      h += '<h4>Bộ lọc & chỉnh màu</h4>' + select('filter', 'Bộ lọc', FILTERS.map(function (x) { return [x.id, x.name]; }), c.filter || 'none');
      ADJ.forEach(function (a) { h += slider('adj.' + a[0], a[1], a[2], a[3], 1, (c.adj && c.adj[a[0]] != null) ? c.adj[a[0]] : a[4]); });
      h += '<button class="vx-mini" data-act="resetadj">Đặt lại màu</button>';
      h += '<h4>Chuyển động</h4>' + select('motion', 'Hiệu ứng máy quay', MOTION, c.motion || 'none');
      if (isMain) h += select('trans', 'Chuyển cảnh vào clip này', TRANS, c.trans || 'none') + slider('transDur', 'Thời gian chuyển', 0.2, 2, 0.1, c.transDur || 0.5, 's');
      else h += select('animIn', 'Hiệu ứng vào', ANIMS, c.animIn || 'none') + select('animOut', 'Hiệu ứng ra', [['none', 'Không'], ['fade', 'Mờ dần'], ['zoom', 'Thu nhỏ'], ['up', 'Bay lên']], c.animOut || 'none');
      h += slider('fadeIn', 'Hiện dần (đầu)', 0, 3, 0.1, c.fadeIn || 0, 's') + slider('fadeOut', 'Mờ dần (cuối)', 0, 3, 0.1, c.fadeOut || 0, 's');
    }
    if (k === 'text' || k === 'sticker') {
      h += '<h4>Hoạt ảnh</h4>' + select('animIn', 'Hiệu ứng vào', ANIMS, c.animIn || 'none') + select('animOut', 'Hiệu ứng ra', [['none', 'Không'], ['fade', 'Mờ dần'], ['zoom', 'Thu nhỏ'], ['up', 'Bay lên']], c.animOut || 'none');
    }
    if (k === 'image' || k === 'text' || k === 'sticker') h += slider('dur', 'Thời lượng', 0.3, 30, 0.1, +c.dur.toFixed(1), 's');
    if (k === 'video' || k === 'audio') {
      h += '<h4>Tốc độ & âm thanh</h4>'
        + '<div class="vx-row tg">' + [0.25, 0.5, 1, 1.5, 2, 3].map(function (s) { return '<button class="vx-tg' + ((c.speed || 1) === s ? ' on' : '') + '" data-speed="' + s + '">' + s + 'x</button>'; }).join('') + '</div>'
        + slider('volume', 'Âm lượng', 0, 2, 0.01, c.muted ? 0 : (c.volume == null ? 1 : c.volume), '')
        + '<div class="vx-row"><button class="vx-mini' + (c.muted ? ' on' : '') + '" data-tg="muted">' + (c.muted ? '🔇 Đang tắt tiếng' : '🔊 Tắt tiếng') + '</button></div>';
      if (k === 'audio') h += slider('fadeIn', 'Nhỏ dần vào', 0, 5, 0.1, c.fadeIn || 0, 's') + slider('fadeOut', 'Nhỏ dần ra', 0, 5, 0.1, c.fadeOut || 0, 's');
    }
    if (!isMain && k !== 'audio' && k !== 'text' && k !== 'sticker') h += '<div class="vx-row"><button class="vx-mini" data-act="tomain">Đưa xuống track chính</button></div>';
    if (isMain) h += '<div class="vx-row"><button class="vx-mini" data-act="tooverlay">Chuyển thành lớp phủ (chồng hình)</button></div>';
    h += '<div class="vx-row end"><button class="vx-mini" data-act="split">✂ Cắt</button><button class="vx-mini" data-act="duplicate">⧉ Nhân đôi</button><button class="vx-mini danger" data-act="delete">🗑 Xoá</button></div>';
    props.innerHTML = h;
  }
  function renderPropsLive() { var b = $('[data-live="dur"]', props), f = selClip(); if (b && f) b.textContent = fmt(f.clip.dur); }
  function setPath(o, key, v) {
    if (key.indexOf('adj.') === 0) { o.adj = o.adj || {}; o.adj[key.slice(4)] = v; return; }
    o[key] = v;
  }
  var propSnap = null;
  props.addEventListener('input', function (ev) {
    var el = ev.target, key = el.getAttribute('data-k'); if (!key) return;
    if (!propSnap) propSnap = snapshot();
    var v = el.type === 'range' ? parseFloat(el.value) : el.value;
    if (key.indexOf('p.') === 0) { P[key.slice(2)] = v; if (key === 'p.ratio') { $('#vx-ratio').value = v; sizeCanvas(); } }
    else {
      var f = selClip(); if (!f) return;
      if (key === 'dur') v = clamp(v, 0.1, srcMax(f.clip));
      if (key === 'volume') f.clip.muted = false;
      setPath(f.clip, key, v);
      if (key === 'dur') layoutMain();
    }
    var out = $('[data-out="' + key + '"]', props); if (out) out.textContent = v + (el.getAttribute('data-unit') || '');
    if (el.tagName === 'TEXTAREA' || el.type === 'range' || el.type === 'color') { renderTimeline(); draw(T); }
  });
  props.addEventListener('change', function (ev) {
    var el = ev.target, key = el.getAttribute('data-k'); if (!key) return;
    if (!propSnap) propSnap = snapshot();
    var v = el.type === 'range' ? parseFloat(el.value) : el.value;
    if (key.indexOf('p.') === 0) { P[key.slice(2)] = v; if (key === 'p.ratio') { $('#vx-ratio').value = v; sizeCanvas(); } }
    else { var f = selClip(); if (f) setPath(f.clip, key, key === 'dur' ? clamp(v, 0.1, srcMax(f.clip)) : v); }
    undoS.push(propSnap); propSnap = null; redoS = [];
    var rerender = el.tagName === 'SELECT' || key === 'p.ratio';
    changed(rerender);
  });
  props.addEventListener('click', function (ev) {
    var b = ev.target.closest('button'); if (!b) return;
    var f = selClip(), c = f && f.clip;
    if (b.hasAttribute('data-act')) return; // xử lý ở handler chung
    if (!c && !b.hasAttribute('data-clear')) return;
    commit();
    if (b.hasAttribute('data-tg')) { var k = b.getAttribute('data-tg'); c[k] = !c[k]; }
    else if (b.hasAttribute('data-align')) c.align = b.getAttribute('data-align');
    else if (b.hasAttribute('data-speed')) {
      var ns = +b.getAttribute('data-speed'), old = c.speed || 1, src = c.dur * old;
      c.speed = ns; c.dur = Math.max(0.1, src / ns); c.dur = Math.min(c.dur, srcMax(c));
    }
    else if (b.hasAttribute('data-clear')) { var key = b.getAttribute('data-clear'); if (c) c[key] = c[key] ? '' : (key === 'bg' ? '#000000' : key === 'glow' ? '#ffcc00' : '#ffffff'); }
    else if (b.hasAttribute('data-pos')) {
      var p = b.getAttribute('data-pos');
      if (p === 'center') { c.x = 0.5; c.y = 0.5; } else if (p === 'top') { c.x = 0.5; c.y = 0.15; } else if (p === 'bottom') { c.x = 0.5; c.y = 0.82; } else { c.x = 0.5; c.y = 0.5; c.scale = 1; c.rot = 0; c.opacity = 1; }
    }
    changed();
  });

  // ---------------------------------------------------------------- xuất video
  function pickMime() {
    if (!window.MediaRecorder) return '';
    // ưu tiên MP4 H.264 (đăng sàn nào cũng nhận); không có thì WebM; 'video/mp4' trống codec để cuối (có thể ra VP9 trong MP4)
    var list = ['video/mp4;codecs=avc1.640028,mp4a.40.2', 'video/mp4;codecs=avc1.4D0028,mp4a.40.2', 'video/mp4;codecs=avc1.42E01E,mp4a.40.2', 'video/mp4;codecs=avc1,mp4a', 'video/mp4;codecs=avc1,opus', 'video/webm;codecs=vp9,opus', 'video/webm;codecs=vp8,opus', 'video/webm', 'video/mp4'];
    for (var i = 0; i < list.length; i++) if (MediaRecorder.isTypeSupported(list[i])) return list[i];
    return '';
  }
  function openExport() {
    if (!duration()) return toast('Chưa có gì để xuất');
    var mime = pickMime();
    if (!mime || !cv.captureStream) return modal('<h3>Trình duyệt chưa hỗ trợ xuất video</h3><p>Hãy mở CRM bằng Google Chrome hoặc Microsoft Edge bản mới nhất trên máy tính để xuất video.</p><div class="vx-row end"><button class="vx-btn" data-close>Đóng</button></div>');
    var isMp4 = mime.indexOf('mp4') >= 0;
    modal('<h3>Xuất video</h3>'
      + '<label class="vx-f"><span>Tên tệp</span><input id="vx-ex-name" value="' + esc(P.name) + '"></label>'
      + '<label class="vx-f"><span>Độ phân giải</span><select id="vx-ex-res"><option value="1920">1080p Full HD (nên dùng)</option><option value="1280">720p (nhẹ, xuất nhanh)</option><option value="2560">1440p 2K</option></select></label>'
      + '<label class="vx-f"><span>Chất lượng</span><select id="vx-ex-q"><option value="1">Cao</option><option value="0.6">Vừa (tệp nhỏ hơn)</option><option value="1.6">Rất cao</option></select></label>'
      + '<p class="vx-note">Định dạng: <b>' + (isMp4 ? 'MP4' : 'WebM') + '</b> · ' + FPS + ' khung/giây · dài ' + fmt(duration()) + '. Video được dựng theo thời gian thực, giữ tab này mở cho tới khi xong.' + (isMp4 ? '' : ' TikTok / Facebook đều nhận WebM; muốn MP4 hãy dùng Chrome bản mới.') + '</p>'
      + '<div class="vx-row end"><button class="vx-btn ghost" data-close>Huỷ</button><button class="vx-btn gold" id="vx-ex-go">Bắt đầu xuất</button></div>');
    $('#vx-ex-go').onclick = function () { startExport(mime, +$('#vx-ex-res').value, +$('#vx-ex-q').value, $('#vx-ex-name').value || P.name); };
  }
  function startExport(mime, longSide, q, name) {
    audioInit();
    pause();
    sel = null; renderTimeline(); renderProps(); selBox.hidden = true;
    sizeCanvas(longSide);
    var stream = cv.captureStream(FPS);
    if (exportDest) exportDest.stream.getAudioTracks().forEach(function (t) { stream.addTrack(t); });
    var px = W * H, bps = Math.round(clamp(px * FPS * 0.16 * q, 2e6, 40e6));
    var rec;
    try { rec = new MediaRecorder(stream, { mimeType: mime, videoBitsPerSecond: bps, audioBitsPerSecond: 192000 }); }
    catch (e) { rec = new MediaRecorder(stream); }
    var chunks = [];
    rec.ondataavailable = function (e) { if (e.data && e.data.size) chunks.push(e.data); };
    exporting = { rec: rec, chunks: chunks, mime: mime, name: name, end: duration(), t0: Date.now(), cancelled: false };
    modal('<h3>Đang xuất video…</h3><div class="vx-prog"><i id="vx-ex-bar"></i></div><p class="vx-note" id="vx-ex-txt">Chuẩn bị…</p><p class="vx-note">Đừng chuyển sang tab khác hoặc thu nhỏ cửa sổ, video sẽ bị giật.</p><div class="vx-row end"><button class="vx-btn ghost" id="vx-ex-cancel">Huỷ</button></div>', true);
    $('#vx-ex-cancel').onclick = function () { exporting.cancelled = true; finishExport(); };
    T = 0; syncMedia(0, false);
    // đợi khung đầu sẵn sàng rồi mới ghi
    setTimeout(function () {
      if (!exporting || exporting.cancelled) return;
      rec.start(1000);
      playing = true; playBase = 0; playT0 = performance.now();
      syncMedia(0, true);
      requestAnimationFrame(tick);
    }, 700);
  }
  function exportProgress() {
    var p = clamp(T / exporting.end, 0, 1), bar = $('#vx-ex-bar'), tx = $('#vx-ex-txt');
    if (bar) bar.style.width = (p * 100).toFixed(1) + '%';
    if (tx) tx.textContent = Math.round(p * 100) + '% · ' + fmt(T) + ' / ' + fmt(exporting.end);
  }
  function finishExport() {
    var ex = exporting; if (!ex) return;
    playing = false; syncMedia(T, false);
    $('#vx-playbtn').textContent = '▶';
    var done = function () {
      exporting = null;
      sizeCanvas();
      if (ex.cancelled) { closeModal(); toast('Đã huỷ xuất video'); return; }
      var type = ex.mime.split(';')[0] || 'video/webm', ext = type.indexOf('mp4') >= 0 ? 'mp4' : 'webm';
      var blob = new Blob(ex.chunks, { type: type }), url = URL.createObjectURL(blob), fn = (ex.name || 'video').replace(/[\\/:*?"<>|]+/g, '-') + '.' + ext;
      modal('<h3>✅ Xuất xong</h3><video src="' + url + '" controls playsinline class="vx-out"></video><p class="vx-note">' + fn + ' · ' + (blob.size / 1048576).toFixed(1) + ' MB · ' + Math.round((Date.now() - ex.t0) / 1000) + ' giây</p>'
        + '<div class="vx-row end"><button class="vx-btn ghost" data-close>Đóng</button><a class="vx-btn gold" href="' + url + '" download="' + esc(fn) + '">⬇ Tải video về máy</a></div>');
      var a = document.createElement('a'); a.href = url; a.download = fn; document.body.appendChild(a); a.click(); a.remove();
    };
    if (ex.rec.state !== 'inactive') { ex.rec.onstop = done; try { ex.rec.requestData(); } catch (e) { /* bỏ qua */ } ex.rec.stop(); } else done();
  }

  // ---------------------------------------------------------------- hộp thoại, dự án
  function modal(html, locked) {
    $('#vx-modal-box').innerHTML = html;
    $('#vx-modal').hidden = false;
    $('#vx-modal').dataset.locked = locked ? '1' : '';
  }
  function closeModal() { $('#vx-modal').hidden = true; $('#vx-modal-box').innerHTML = ''; }
  $('#vx-modal').addEventListener('click', function (ev) {
    if (ev.target.hasAttribute('data-close') || (ev.target.id === 'vx-modal' && !this.dataset.locked)) closeModal();
  });
  function openProjects() {
    Promise.all([dbAll('projects'), SYNC.on ? api('GET', { op: 'list' }) : Promise.resolve(null)]).then(function (res) {
      var map = {};
      (res[0] || []).forEach(function (p) {
        var n = 0, d = 0; (p.tracks || []).forEach(function (tr) { tr.clips.forEach(function (c) { n++; d = Math.max(d, c.start + c.dur); }); });
        map[p.id] = { id: p.id, name: p.name, ratio: p.ratio, clips: n, duration: d, updated: p.updated, local: true, server: false };
      });
      var srv = res[1] && res[1].ok ? res[1] : null;
      if (srv) srv.projects.forEach(function (p) {
        var l = map[p.id];
        map[p.id] = { id: p.id, name: p.name, ratio: p.ratio, clips: p.clips, duration: p.duration, updated: Math.max(p.updated, l ? l.updated : 0), local: !!l, server: true, by: p.by_name, owner: p.owner_name };
      });
      var rows = Object.keys(map).map(function (k) { return map[k]; }).sort(function (a, b) { return b.updated - a.updated; });
      var h = '<h3>Dự án video</h3><div class="vx-row"><button class="vx-btn gold" data-newp>＋ Dự án mới</button></div><div class="vx-plist">';
      rows.forEach(function (p) {
        var where = p.server ? '☁ ' + (p.by ? 'sửa bởi ' + esc(p.by) : 'trên máy chủ') : (SYNC.on ? '💻 chỉ trên máy này (đang chờ đồng bộ)' : '💻 máy này');
        h += '<div class="vx-pi' + (p.id === P.id ? ' cur' : '') + '"><div><b>' + esc(p.name) + '</b><small>' + esc(p.ratio) + ' · ' + p.clips + ' clip · ' + fmt(p.duration) + ' · ' + new Date(p.updated).toLocaleString('vi-VN') + ' · ' + where + '</small></div>'
          + (p.id === P.id ? '<em>Đang mở</em>' : '<button class="vx-mini" data-openp="' + p.id + '">Mở</button>') + '<button class="vx-mini danger" data-delp="' + p.id + '">Xoá</button></div>';
      });
      if (!rows.length) h += '<div class="vx-hint">Chưa có dự án nào.</div>';
      var us = srv && srv.usage ? '<br>Máy chủ: video đã lưu ' + (srv.usage.used / 1073741824).toFixed(2) + ' GB' + (srv.usage.free != null ? ', ổ còn trống ' + (srv.usage.free / 1073741824).toFixed(1) + ' GB' : '') + '.' : '';
      h += '</div><p class="vx-note">' + (SYNC.on ? 'Dự án và tệp tự đồng bộ lên máy chủ CRM: mở ở máy nào (máy tính, điện thoại) cũng thấy, cả team Media dùng chung.' : 'Dự án lưu trong trình duyệt của máy này.') + us + '</p><div class="vx-row end"><button class="vx-btn ghost" data-close>Đóng</button></div>';
      modal(h);
    });
  }
  $('#vx-modal-box').addEventListener('click', function (ev) {
    var b = ev.target.closest('button'); if (!b) return;
    if (b.hasAttribute('data-newp')) { save(); pause(); P = newProject(); undoS = []; redoS = []; sel = null; T = 0; afterLoad(); closeModal(); toast('Đã tạo dự án mới'); }
    else if (b.hasAttribute('data-openp')) { save(); pause(); loadProject(b.getAttribute('data-openp')).then(function (p) { if (p) { openLoaded(p); closeModal(); } else toast('Không mở được dự án'); }); }
    else if (b.hasAttribute('data-delp')) {
      if (!b.classList.contains('arm')) { b.classList.add('arm'); b.textContent = 'Bấm lần nữa để xoá'; return; }
      var id = b.getAttribute('data-delp');
      Promise.all([dbDel('projects', id), SYNC.on ? api('POST', { op: 'delete', id: id }) : null]).then(function () {
        if (id === P.id) { P = newProject(); sel = null; T = 0; undoS = []; afterLoad(); }
        delete REV[id]; saveRev();
        openProjects();
      });
    }
  });
  function help() {
    modal('<h3>Cách dùng KA Video Editor</h3><ul class="vx-tips">'
      + '<li><b>Thêm tệp:</b> bấm "Tải video / ảnh / nhạc" hoặc kéo thả tệp vào. Nhiều video tự nối thành một.</li>'
      + '<li><b>Cắt:</b> đặt vạch phát rồi bấm ✂ (phím <kbd>S</kbd>). Kéo mép clip để bỏ đầu / đuôi.</li>'
      + '<li><b>Sắp xếp:</b> kéo clip trên track chính sang trái / phải để đổi thứ tự.</li>'
      + '<li><b>Chữ, sticker, logo:</b> chọn ở menu trái; kéo trên khung hình để di chuyển, kéo góc vàng để phóng to, chấm tròn trên để xoay, lăn chuột để phóng to.</li>'
      + '<li><b>Bộ lọc, chỉnh màu, tốc độ, âm lượng, chuyển cảnh:</b> chọn clip, sửa ở cột phải.</li>'
      + '<li><b>Nhạc nền, lồng tiếng:</b> tab Âm thanh. "Tách âm" để chỉnh tiếng video riêng.</li>'
      + '<li><b>Phụ đề:</b> tab Chữ → "Phụ đề tự động" (AI nghe giọng nói), Phụ đề nhanh (dán lời thoại), hoặc tab Kịch bản lấy lời thoại từ Đội Media.</li>'
      + '<li><b>Đồng bộ:</b> dự án và tệp tự lưu lên máy chủ CRM, mở máy khác bấm "Dự án" là thấy.</li>'
      + '<li><b>Xuất:</b> nút "Xuất video" (MP4 1080p). 📷 lưu khung hình làm ảnh bìa.</li>'
      + '<li><b>Phím tắt:</b> <kbd>Space</kbd> phát/dừng · <kbd>S</kbd> cắt · <kbd>Delete</kbd> xoá · <kbd>Ctrl+D</kbd> nhân đôi · <kbd>Ctrl+Z</kbd>/<kbd>Ctrl+Shift+Z</kbd> hoàn tác/làm lại · <kbd>←</kbd><kbd>→</kbd> lùi/tiến 1 khung · <kbd>Ctrl</kbd>+lăn chuột phóng timeline.</li>'
      + '</ul><div class="vx-row end"><button class="vx-btn" data-close>Đã hiểu</button></div>');
  }

  // ---------------------------------------------------------------- nút chung + phím tắt
  root.addEventListener('click', function (ev) {
    var b = ev.target.closest('[data-act]'); if (!b || b.disabled) return;
    audioInit();
    var a = b.getAttribute('data-act');
    if (a === 'import' && ev.target.closest('.vx-tracks')) return; // đã xử lý bằng pointerdown
    switch (a) {
      case 'import': $('#vx-file').click(); break;
      case 'play': playing ? pause() : play(); break;
      case 'start': seek(0); scrollEl.scrollLeft = 0; break;
      case 'end': seek(duration()); break;
      case 'split': split(); break;
      case 'delete': del(); break;
      case 'duplicate': duplicate(); break;
      case 'detach': detach(); break;
      case 'freeze': freeze(); break;
      case 'undo': undo(); break;
      case 'redo': redo(); break;
      case 'zoomin': setZoom(pps * 1.4); break;
      case 'zoomout': setZoom(pps / 1.4); break;
      case 'fit': setZoom((scrollEl.clientWidth - 40) / Math.max(1, duration())); break;
      case 'export': openExport(); break;
      case 'projects': openProjects(); break;
      case 'help': help(); break;
      case 'snapshot': snapshotPNG(); break;
      case 'record': toggleRecord(); break;
      case 'stt': runStt(); break;
      case 'subs': makeSubs(scriptLines(($('#vx-subs') || {}).value)); break;
      case 'resetadj': { var f = selClip(); if (f) { commit(); f.clip.adj = {}; changed(); } break; }
      case 'filterall': { var f2 = selClip(); if (f2) { commit(); mainTrack().clips.forEach(function (c) { c.filter = f2.clip.filter; c.adj = clone(f2.clip.adj || {}); }); changed(); toast('Đã áp bộ lọc cho cả video'); } break; }
      case 'tomain': { var f3 = selClip(); if (f3) { commit(); f3.track.clips.splice(f3.idx, 1); var c3 = f3.clip; c3.x = 0.5; c3.y = 0.5; c3.scale = 1; c3.animIn = 'none'; c3.animOut = 'none'; var mc = mainTrack().clips, ix = mc.length; for (var i = 0; i < mc.length; i++) if (c3.start < mc[i].start + mc[i].dur / 2) { ix = i; break; } mc.splice(ix, 0, c3); changed(); } break; }
      case 'tooverlay': { var f4 = selClip(); if (f4) { commit(); var c4 = f4.clip, st = c4.start; f4.track.clips.splice(f4.idx, 1); c4.start = st; c4.scale = 0.6; c4.trans = 'none'; trackFor('overlay', st, c4.dur).clips.push(c4); changed(); } break; }
    }
  });
  $('#vx-file').addEventListener('change', function () { importFiles(this.files); this.value = ''; });
  $('#vx-name').addEventListener('change', function () { commit(); P.name = this.value.trim() || 'Video mới'; changed(false); });
  $('#vx-ratio').addEventListener('change', function () { commit(); P.ratio = this.value; sizeCanvas(); changed(); });
  $('#vx-zoom').addEventListener('input', function () { setZoom(+this.value); });
  document.addEventListener('keydown', function (ev) {
    if (exporting) return;
    var tg = ev.target.tagName;
    if (tg === 'INPUT' || tg === 'TEXTAREA' || tg === 'SELECT' || ev.target.isContentEditable) return;
    if (!$('#vx-modal').hidden) { if (ev.key === 'Escape' && !$('#vx-modal').dataset.locked) closeModal(); return; }
    var k = ev.key, mod = ev.ctrlKey || ev.metaKey;
    if (k === ' ') { ev.preventDefault(); audioInit(); playing ? pause() : play(); }
    else if (mod && (k === 'z' || k === 'Z')) { ev.preventDefault(); ev.shiftKey ? redo() : undo(); }
    else if (mod && (k === 'y' || k === 'Y')) { ev.preventDefault(); redo(); }
    else if (mod && (k === 'd' || k === 'D')) { ev.preventDefault(); duplicate(); }
    else if (mod && (k === 'b' || k === 'B')) { ev.preventDefault(); split(); }
    else if (!mod && (k === 's' || k === 'S')) { ev.preventDefault(); split(); }
    else if (k === 'Delete' || k === 'Backspace') { if (sel) { ev.preventDefault(); del(); } }
    else if (k === 'ArrowLeft') { ev.preventDefault(); seek(T - (ev.shiftKey ? 1 : 1 / FPS)); }
    else if (k === 'ArrowRight') { ev.preventDefault(); seek(T + (ev.shiftKey ? 1 : 1 / FPS)); }
    else if (k === 'Home') { ev.preventDefault(); seek(0); }
    else if (k === 'End') { ev.preventDefault(); seek(duration()); }
    else if (k === 'Escape') { sel = null; renderTimeline(); renderProps(); requestDraw(); }
  });
  window.addEventListener('resize', function () { renderTimeline(); requestDraw(); });
  window.addEventListener('beforeunload', save);
  document.addEventListener('visibilitychange', function () { if (document.hidden && playing && !exporting) pause(); });

  // ---------------------------------------------------------------- khởi động
  dbOpen().then(function (d) {
    DB = d;
    return loadMediaFromDB();
  }).then(function () {
    var last = null; try { last = localStorage.getItem('ka-vx-last'); } catch (e) { /* bỏ qua */ }
    if (last) return loadProject(last);
    if (!SYNC.on) return null;
    // máy mới: mở dự án sửa gần nhất trên máy chủ
    return api('GET', { op: 'list' }).then(function (r) { return r.ok && r.projects.length ? loadProject(r.projects[0].id) : null; });
  }).then(function (p) {
    P = p && p.tracks ? p : newProject();
    return ensureMedia(P);
  }).then(function () {
    if (DATA.open) { tab = 'script'; }
    afterLoad();
    renderLib();
    if (document.fonts && document.fonts.load) FONTS.forEach(function (f) { document.fonts.load('800 40px "' + f + '"').then(requestDraw, function () {}); });
    syncLabel();
    window.KAVX = { get P() { return P; }, get T() { return T; }, seek: seek, draw: draw, duration: duration, importFiles: importFiles, play: play, pause: pause, media: MEDIA, serverSave: serverSave, rev: REV };
  });
})();
