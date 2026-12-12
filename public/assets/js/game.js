/* KA Game Center: Cờ caro (đấu với máy) và Lật thẻ trí nhớ. Kết quả + KA COIN lưu ở máy chủ (game-api). */
(() => {
  'use strict';
  const cfgEl = document.getElementById('game-data');
  const modal = document.getElementById('game-modal');
  if (!cfgEl || !modal) return;
  const CFG = JSON.parse(cfgEl.textContent);
  const $ = (s, r = document) => r.querySelector(s);
  const toast = (m) => window.KA && window.KA.toast(m);
  const body = $('[data-game-body]', modal), title = $('[data-game-title]', modal), status = $('[data-game-status]', modal);
  let current = null, started = 0;

  async function api(data) {
    const fd = new FormData();
    fd.append('_csrf', CFG.csrf);
    Object.entries(data).forEach(([k, v]) => fd.append(k, v));
    try {
      const r = await fetch(CFG.api, { method: 'POST', body: fd, credentials: 'same-origin' });
      return await r.json();
    } catch (e) {
      return { ok: false, msg: 'Mất kết nối, kết quả chưa được lưu.' };
    }
  }
  function setBalance(b) { if (typeof b === 'number') document.querySelectorAll('[data-coin-balance]').forEach((n) => { n.textContent = b.toLocaleString('vi-VN'); }); }
  async function report(game, result, moves) {
    if (!CFG.db) { toast('Chưa kết nối cơ sở dữ liệu nên kết quả chưa được lưu.'); return; }
    const res = await api({ action: 'result', game, result, moves, seconds: Math.round((Date.now() - started) / 1000) });
    toast(res.msg || (res.ok ? 'Đã lưu kết quả' : 'Không lưu được'));
    if (res.ok) {
      setBalance(res.balance);
      const st = document.querySelector(`[data-stat="${game}"]`);
      if (st) {
        const m = /Thắng (\d+) · Hoà (\d+) · Thua (\d+)/.exec(st.textContent) || [0, 0, 0, 0];
        const n = { win: +m[1], draw: +m[2], lose: +m[3] }; n[result]++;
        st.textContent = `Thắng ${n.win} · Hoà ${n.draw} · Thua ${n.lose}`;
      }
    }
  }

  // ---------- Nhận KA COIN hằng ngày ----------
  const daily = document.querySelector('[data-coin-daily]');
  if (daily) daily.addEventListener('click', async () => {
    daily.disabled = true;
    const res = await api({ action: 'daily' });
    toast(res.msg);
    setBalance(res.balance);
    daily.querySelector('span').textContent = 'Đã nhận hôm nay';
  });

  // ---------- Cửa hàng vật phẩm, giải đấu ----------
  document.querySelectorAll('[data-redeem]').forEach((b) => b.addEventListener('click', async () => {
    if (!window.confirm(`Đổi "${b.dataset.name}" với ${(+b.dataset.cost).toLocaleString('vi-VN')} KA COIN?`)) return;
    b.disabled = true;
    const res = await api({ action: 'redeem', id: b.dataset.redeem });
    toast(res.msg);
    setBalance(res.balance);
    if (res.ok) setTimeout(() => window.location.reload(), 900); else b.disabled = false;
  }));
  document.querySelectorAll('[data-tour-join],[data-tour-award]').forEach((b) => b.addEventListener('click', async () => {
    const join = b.hasAttribute('data-tour-join');
    b.disabled = true;
    const res = await api({ action: join ? 'join' : 'award', id: join ? b.dataset.tourJoin : b.dataset.tourAward });
    toast(res.msg);
    if (res.ok) setTimeout(() => window.location.reload(), 900); else b.disabled = false;
  }));

  // ---------- Cờ caro 15x15, 5 quân liên tiếp ----------
  const N = 15, DIRS = [[1, 0], [0, 1], [1, 1], [1, -1]];
  function caro() {
    const b = new Array(N * N).fill(0); // 1 = người (X), 2 = máy (O)
    let over = false, moves = 0, lastEl = null;
    const grid = document.createElement('div'); grid.className = 'caro';
    const cells = [];
    for (let i = 0; i < N * N; i++) {
      const c = document.createElement('button'); c.type = 'button'; c.setAttribute('aria-label', `Ô ${Math.floor(i / N) + 1}-${i % N + 1}`);
      c.addEventListener('click', () => play(i)); grid.appendChild(c); cells.push(c);
    }
    body.replaceChildren(grid);
    status.textContent = 'Lượt của bạn (X)';
    const at = (x, y) => (x < 0 || y < 0 || x >= N || y >= N ? -1 : b[y * N + x]);
    function line(i, who) {
      const x = i % N, y = Math.floor(i / N);
      for (const [dx, dy] of DIRS) {
        const run = [i];
        for (let k = 1; at(x + dx * k, y + dy * k) === who; k++) run.push((y + dy * k) * N + x + dx * k);
        for (let k = 1; at(x - dx * k, y - dy * k) === who; k++) run.push((y - dy * k) * N + x - dx * k);
        if (run.length >= 5) return run;
      }
      return null;
    }
    function put(i, who) {
      b[i] = who; moves++;
      const c = cells[i]; c.textContent = who === 1 ? 'X' : 'O'; c.classList.add(who === 1 ? 'x' : 'o'); c.disabled = true;
      if (lastEl) lastEl.classList.remove('last'); lastEl = c; c.classList.add('last');
      const win = line(i, who);
      if (win) { win.forEach((k) => cells[k].classList.add('win')); return finish(who === 1 ? 'win' : 'lose'); }
      if (!b.includes(0)) return finish('draw');
      return false;
    }
    function finish(result) {
      over = true; cells.forEach((c) => { c.disabled = true; });
      status.textContent = { win: 'Bạn thắng! 🎉', lose: 'Máy thắng ván này', draw: 'Hoà' }[result];
      report('caro', result, moves);
      return true;
    }
    // Điểm một ô cho một bên: dựa trên độ dài chuỗi và số đầu bị chặn theo 4 hướng
    function score(i, who) {
      const x = i % N, y = Math.floor(i / N); let s = 0;
      for (const [dx, dy] of DIRS) {
        let len = 1, open = 0;
        let k = 1; while (at(x + dx * k, y + dy * k) === who) { len++; k++; } if (at(x + dx * k, y + dy * k) === 0) open++;
        k = 1; while (at(x - dx * k, y - dy * k) === who) { len++; k++; } if (at(x - dx * k, y - dy * k) === 0) open++;
        if (len >= 5) s += 1e7;
        else if (open === 0) continue;
        else s += [0, 1, 12, 160, 4000][len] * (open === 2 ? 4 : 1);
      }
      return s;
    }
    function botMove() {
      let best = -1, bestS = -1;
      for (let i = 0; i < N * N; i++) {
        if (b[i]) continue;
        const x = i % N, y = Math.floor(i / N); let near = false;
        for (let dy = -2; dy <= 2 && !near; dy++) for (let dx = -2; dx <= 2; dx++) if (at(x + dx, y + dy) > 0) { near = true; break; }
        if (!near) continue;
        const s = score(i, 2) * 1.1 + score(i, 1) + Math.random();
        if (s > bestS) { bestS = s; best = i; }
      }
      if (best < 0) best = Math.floor(N * N / 2);
      return best;
    }
    function play(i) {
      if (over || b[i]) return;
      if (put(i, 1)) return;
      status.textContent = 'Máy đang nghĩ...';
      grid.style.pointerEvents = 'none';
      setTimeout(() => { grid.style.pointerEvents = ''; if (!put(botMove(), 2)) status.textContent = 'Lượt của bạn (X)'; }, 280);
    }
  }

  // ---------- Lật thẻ trí nhớ: 8 cặp ----------
  function memo() {
    const faces = ['K', 'A', '★', '♛', '♦', '☀', '❀', '✿'];
    const deck = faces.concat(faces).map((f) => ({ f, r: Math.random() })).sort((a, c) => a.r - c.r).map((o) => o.f);
    const grid = document.createElement('div'); grid.className = 'memo';
    let open = [], done = 0, flips = 0, lock = false;
    status.textContent = 'Lật 2 thẻ giống nhau';
    deck.forEach((f) => {
      const c = document.createElement('button'); c.type = 'button'; c.textContent = f; c.setAttribute('aria-label', 'Thẻ úp');
      c.addEventListener('click', () => {
        if (lock || c.classList.contains('open') || c.classList.contains('done')) return;
        c.classList.add('open'); c.setAttribute('aria-label', f); open.push(c);
        if (open.length < 2) return;
        flips++; status.textContent = `${flips} lượt lật`;
        const [a, d] = open; open = [];
        if (a.textContent === d.textContent) {
          a.classList.add('done'); d.classList.add('done'); done += 2;
          if (done === deck.length) { status.textContent = `Hoàn thành sau ${flips} lượt! 🎉`; report('lat-the', 'win', flips); }
        } else {
          lock = true;
          setTimeout(() => { a.classList.remove('open'); d.classList.remove('open'); a.setAttribute('aria-label', 'Thẻ úp'); d.setAttribute('aria-label', 'Thẻ úp'); lock = false; }, 700);
        }
      });
      grid.appendChild(c);
    });
    body.replaceChildren(grid);
  }

  const GAMES = { caro: ['Cờ caro', caro], 'lat-the': ['Lật thẻ trí nhớ', memo] };
  // Trò trong game-more.js: hàm (ctx) => dọn dẹp (dừng vòng lặp vẽ, gỡ phím).
  Object.entries(window.KAGames || {}).forEach(([id, [name, fn]]) => {
    GAMES[id] = [name, () => { cleanup = fn({ body, status, report: (result, moves) => report(id, result, moves) }) || null; }];
  });
  let cleanup = null;
  function stop() { if (cleanup) { try { cleanup(); } catch (e) { /* bỏ qua */ } cleanup = null; } }
  function open(id) {
    const g = GAMES[id]; if (!g) return;
    stop();
    current = id; started = Date.now();
    title.textContent = g[0];
    g[1]();
    if (!modal.open) modal.showModal();
  }
  document.querySelectorAll('[data-game]').forEach((btn) => btn.addEventListener('click', () => open(btn.dataset.game)));
  modal.addEventListener('close', stop);
  $('[data-game-close]', modal).addEventListener('click', () => modal.close());
  $('[data-game-restart]', modal).addEventListener('click', () => current && open(current));
  modal.addEventListener('click', (e) => { if (e.target === modal) modal.close(); });
})();
