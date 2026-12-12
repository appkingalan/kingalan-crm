/* KA Game Center: Cờ vua, Cờ tướng (đấu với máy), Bóng bàn, Bida, Đua xe chibi.
   Mỗi trò là hàm (ctx) => cleanup. ctx = { body, status, report(result, moves) }. game.js gọi qua window.KAGames. */
(() => {
  'use strict';
  const el = (tag, cls, txt) => { const n = document.createElement(tag); if (cls) n.className = cls; if (txt !== undefined) n.textContent = txt; return n; };

  // ======================================================== Cờ vua
  // Bàn 8x8, hàng 0 = phía máy (đen). Quân: 'wP','bK'... Người cầm trắng.
  const CH = { P: 100, N: 320, B: 330, R: 500, Q: 900, K: 0 };
  const CH_GLYPH = { wK: '♔', wQ: '♕', wR: '♖', wB: '♗', wN: '♘', wP: '♙', bK: '♚', bQ: '♛', bR: '♜', bB: '♝', bN: '♞', bP: '♟' };
  function chessStart() {
    const b = Array.from({ length: 8 }, () => Array(8).fill(null));
    const back = ['R', 'N', 'B', 'Q', 'K', 'B', 'N', 'R'];
    for (let x = 0; x < 8; x++) { b[0][x] = 'b' + back[x]; b[1][x] = 'bP'; b[6][x] = 'wP'; b[7][x] = 'w' + back[x]; }
    return { b, moved: {}, turn: 'w' };
  }
  const inB = (x, y) => x >= 0 && y >= 0 && x < 8 && y < 8;
  function chessAttacked(b, x, y, by) { // ô (x,y) có bị bên `by` tấn công không
    const dirP = by === 'w' ? 1 : -1; // tốt trắng ở hàng y+1 tấn công lên
    for (const dx of [-1, 1]) { const p = inB(x + dx, y + dirP) && b[y + dirP][x + dx]; if (p === by + 'P') return true; }
    for (const [dx, dy] of [[1, 2], [2, 1], [-1, 2], [-2, 1], [1, -2], [2, -1], [-1, -2], [-2, -1]]) { if (inB(x + dx, y + dy) && b[y + dy][x + dx] === by + 'N') return true; }
    for (let dx = -1; dx <= 1; dx++) for (let dy = -1; dy <= 1; dy++) { if ((dx || dy) && inB(x + dx, y + dy) && b[y + dy][x + dx] === by + 'K') return true; }
    const ray = (dirs, kinds) => dirs.some(([dx, dy]) => { let i = x + dx, j = y + dy; while (inB(i, j)) { const p = b[j][i]; if (p) return p[0] === by && kinds.includes(p[1]); i += dx; j += dy; } return false; });
    return ray([[1, 0], [-1, 0], [0, 1], [0, -1]], 'RQ') || ray([[1, 1], [1, -1], [-1, 1], [-1, -1]], 'BQ');
  }
  function chessKing(b, c) { for (let y = 0; y < 8; y++) for (let x = 0; x < 8; x++) if (b[y][x] === c + 'K') return [x, y]; return null; }
  function chessPseudo(s, c) {
    const b = s.b, out = [], opp = c === 'w' ? 'b' : 'w';
    for (let y = 0; y < 8; y++) for (let x = 0; x < 8; x++) {
      const p = b[y][x]; if (!p || p[0] !== c) continue;
      const add = (tx, ty) => { if (!inB(tx, ty)) return false; const t = b[ty][tx]; if (t && t[0] === c) return false; out.push([x, y, tx, ty]); return !t; };
      const k = p[1];
      if (k === 'P') {
        const d = c === 'w' ? -1 : 1, start = c === 'w' ? 6 : 1;
        if (inB(x, y + d) && !b[y + d][x]) { out.push([x, y, x, y + d]); if (y === start && !b[y + 2 * d][x]) out.push([x, y, x, y + 2 * d]); }
        for (const dx of [-1, 1]) { const t = inB(x + dx, y + d) && b[y + d][x + dx]; if (t && t[0] === opp) out.push([x, y, x + dx, y + d]); }
      } else if (k === 'N') {
        for (const [dx, dy] of [[1, 2], [2, 1], [-1, 2], [-2, 1], [1, -2], [2, -1], [-1, -2], [-2, -1]]) add(x + dx, y + dy);
      } else if (k === 'K') {
        for (let dx = -1; dx <= 1; dx++) for (let dy = -1; dy <= 1; dy++) if (dx || dy) add(x + dx, y + dy);
        const row = c === 'w' ? 7 : 0;
        if (y === row && x === 4 && !s.moved[c + 'K'] && !chessAttacked(b, 4, row, opp)) {
          if (b[row][7] === c + 'R' && !s.moved[c + 'R7'] && !b[row][5] && !b[row][6] && !chessAttacked(b, 5, row, opp)) out.push([4, row, 6, row, 'O-O']);
          if (b[row][0] === c + 'R' && !s.moved[c + 'R0'] && !b[row][1] && !b[row][2] && !b[row][3] && !chessAttacked(b, 3, row, opp)) out.push([4, row, 2, row, 'O-O-O']);
        }
      } else {
        const dirs = k === 'R' ? [[1, 0], [-1, 0], [0, 1], [0, -1]] : k === 'B' ? [[1, 1], [1, -1], [-1, 1], [-1, -1]] : [[1, 0], [-1, 0], [0, 1], [0, -1], [1, 1], [1, -1], [-1, 1], [-1, -1]];
        for (const [dx, dy] of dirs) { let i = x + dx, j = y + dy; while (add(i, j)) { i += dx; j += dy; } }
      }
    }
    return out;
  }
  function chessApply(s, m) {
    const b = s.b.map((r) => r.slice()), moved = { ...s.moved };
    const [x, y, tx, ty, special] = m; const p = b[y][x];
    b[ty][tx] = p; b[y][x] = null;
    if (p[1] === 'P' && (ty === 0 || ty === 7)) b[ty][tx] = p[0] + 'Q';
    if (special === 'O-O') { b[ty][5] = b[ty][7]; b[ty][7] = null; }
    if (special === 'O-O-O') { b[ty][3] = b[ty][0]; b[ty][0] = null; }
    if (p[1] === 'K') moved[p[0] + 'K'] = 1;
    if (p[1] === 'R') moved[p[0] + 'R' + x] = 1;
    return { b, moved, turn: s.turn === 'w' ? 'b' : 'w' };
  }
  function chessLegal(s, c) {
    const opp = c === 'w' ? 'b' : 'w';
    return chessPseudo(s, c).filter((m) => { const n = chessApply(s, m); const k = chessKing(n.b, c); return k && !chessAttacked(n.b, k[0], k[1], opp); });
  }
  function chessEval(b) { // dương = có lợi cho đen (máy)
    let v = 0;
    for (let y = 0; y < 8; y++) for (let x = 0; x < 8; x++) {
      const p = b[y][x]; if (!p) continue;
      let s = CH[p[1]];
      if (p[1] === 'P') s += (p[0] === 'b' ? y : 7 - y) * 6;
      if (p[1] === 'N' || p[1] === 'B') s += 12 - (Math.abs(3.5 - x) + Math.abs(3.5 - y)) * 3;
      v += p[0] === 'b' ? s : -s;
    }
    return v;
  }
  function chessSearch(s, depth, alpha, beta, c) {
    const moves = chessLegal(s, c);
    if (!moves.length) { const k = chessKing(s.b, c); const inCheck = k && chessAttacked(s.b, k[0], k[1], c === 'w' ? 'b' : 'w'); return inCheck ? (c === 'b' ? -1e6 - depth : 1e6 + depth) : 0; }
    if (depth === 0) return chessEval(s.b);
    moves.sort((a, d) => (s.b[d[3]][d[2]] ? CH[s.b[d[3]][d[2]][1]] : 0) - (s.b[a[3]][a[2]] ? CH[s.b[a[3]][a[2]][1]] : 0));
    if (c === 'b') { let best = -Infinity; for (const m of moves) { best = Math.max(best, chessSearch(chessApply(s, m), depth - 1, alpha, beta, 'w')); alpha = Math.max(alpha, best); if (alpha >= beta) break; } return best; }
    let best = Infinity; for (const m of moves) { best = Math.min(best, chessSearch(chessApply(s, m), depth - 1, alpha, beta, 'b')); beta = Math.min(beta, best); if (alpha >= beta) break; } return best;
  }
  function chessBot(s) {
    const moves = chessLegal(s, 'b'); let best = null, bestV = -Infinity;
    for (const m of moves) { const v = chessSearch(chessApply(s, m), 2, -Infinity, Infinity, 'w') + Math.random() * 8; if (v > bestV) { bestV = v; best = m; } }
    return best;
  }
  function chess(ctx) {
    let s = chessStart(), sel = null, targets = [], over = false, plies = 0, last = null;
    const grid = el('div', 'chess'); const cells = [];
    for (let y = 0; y < 8; y++) for (let x = 0; x < 8; x++) {
      const c = el('button', ((x + y) % 2 ? 'dk' : 'lt')); c.type = 'button'; c.setAttribute('aria-label', 'abcdefgh'[x] + (8 - y));
      c.addEventListener('click', () => click(x, y)); grid.appendChild(c); cells.push(c);
    }
    ctx.body.replaceChildren(grid);
    function draw() {
      for (let y = 0; y < 8; y++) for (let x = 0; x < 8; x++) {
        const c = cells[y * 8 + x], p = s.b[y][x];
        c.textContent = p ? CH_GLYPH[p] : ''; c.classList.toggle('w', !!p && p[0] === 'w'); c.classList.toggle('b', !!p && p[0] === 'b');
        c.classList.toggle('sel', !!sel && sel[0] === x && sel[1] === y);
        c.classList.toggle('tg', targets.some((m) => m[2] === x && m[3] === y));
        c.classList.toggle('last', !!last && ((last[0] === x && last[1] === y) || (last[2] === x && last[3] === y)));
      }
    }
    function end(result, msg) { over = true; ctx.status.textContent = msg; ctx.report(result, plies); }
    function after(c) { // kiểm tra kết thúc sau nước đi; c = bên vừa đến lượt
      const k = chessKing(s.b, c), opp = c === 'w' ? 'b' : 'w';
      const check = k && chessAttacked(s.b, k[0], k[1], opp);
      if (!chessLegal(s, c).length) { if (check) end(c === 'b' ? 'win' : 'lose', c === 'b' ? 'Chiếu hết! Bạn thắng 🎉' : 'Máy chiếu hết, bạn thua'); else end('draw', 'Hết nước đi: hoà'); return true; }
      if (plies >= 200) { end('draw', 'Quá 100 nước: hoà'); return true; }
      ctx.status.textContent = c === 'w' ? (check ? 'Bạn đang bị chiếu!' : 'Lượt của bạn (Trắng)') : 'Máy đang nghĩ...';
      return false;
    }
    function click(x, y) {
      if (over || s.turn !== 'w') return;
      const mv = targets.find((m) => m[2] === x && m[3] === y);
      if (sel && mv) {
        s = chessApply(s, mv); last = mv; plies++; sel = null; targets = []; draw();
        if (after('b')) return;
        setTimeout(() => { const m = chessBot(s); if (!m) return; s = chessApply(s, m); last = m; plies++; draw(); after('w'); }, 60);
        return;
      }
      const p = s.b[y][x];
      if (p && p[0] === 'w') { sel = [x, y]; targets = chessLegal(s, 'w').filter((m) => m[0] === x && m[1] === y); } else { sel = null; targets = []; }
      draw();
    }
    ctx.status.textContent = 'Lượt của bạn (Trắng)';
    draw();
    return () => { over = true; };
  }

  // ======================================================== Cờ tướng
  // 9 cột x 10 hàng; hàng 0 = phía máy (đen), hàng 9 = người (đỏ). Quân: 'rK','bR'... K tướng, A sĩ, E tượng, H mã, R xe, C pháo, P tốt.
  const XQ_V = { K: 0, A: 20, E: 20, H: 40, R: 90, C: 45, P: 10 };
  const XQ_GLYPH = { rK: '帥', rA: '仕', rE: '相', rH: '傌', rR: '俥', rC: '炮', rP: '兵', bK: '將', bA: '士', bE: '象', bH: '馬', bR: '車', bC: '砲', bP: '卒' };
  const xIn = (x, y) => x >= 0 && y >= 0 && x < 9 && y < 10;
  function xqStart() {
    const b = Array.from({ length: 10 }, () => Array(9).fill(null));
    const back = ['R', 'H', 'E', 'A', 'K', 'A', 'E', 'H', 'R'];
    for (let x = 0; x < 9; x++) { b[0][x] = 'b' + back[x]; b[9][x] = 'r' + back[x]; }
    b[2][1] = b[2][7] = 'bC'; b[7][1] = b[7][7] = 'rC';
    for (let x = 0; x < 9; x += 2) { b[3][x] = 'bP'; b[6][x] = 'rP'; }
    return b;
  }
  const palace = (c, x, y) => x >= 3 && x <= 5 && (c === 'r' ? y >= 7 : y <= 2);
  function xqPseudo(b, c) {
    const out = [];
    for (let y = 0; y < 10; y++) for (let x = 0; x < 9; x++) {
      const p = b[y][x]; if (!p || p[0] !== c) continue;
      const add = (tx, ty) => { if (!xIn(tx, ty)) return; const t = b[ty][tx]; if (t && t[0] === c) return; out.push([x, y, tx, ty]); };
      switch (p[1]) {
        case 'K': for (const [dx, dy] of [[1, 0], [-1, 0], [0, 1], [0, -1]]) if (palace(c, x + dx, y + dy)) add(x + dx, y + dy); break;
        case 'A': for (const [dx, dy] of [[1, 1], [1, -1], [-1, 1], [-1, -1]]) if (palace(c, x + dx, y + dy)) add(x + dx, y + dy); break;
        case 'E': for (const [dx, dy] of [[2, 2], [2, -2], [-2, 2], [-2, -2]]) {
          const tx = x + dx, ty = y + dy;
          if (!xIn(tx, ty) || (c === 'r' ? ty < 5 : ty > 4) || b[y + dy / 2][x + dx / 2]) continue; add(tx, ty);
        } break;
        case 'H': for (const [dx, dy] of [[1, 2], [-1, 2], [1, -2], [-1, -2], [2, 1], [2, -1], [-2, 1], [-2, -1]]) {
          const lx = Math.abs(dx) === 2 ? x + dx / 2 : x, ly = Math.abs(dy) === 2 ? y + dy / 2 : y;
          if (xIn(x + dx, y + dy) && !b[ly][lx]) add(x + dx, y + dy);
        } break;
        case 'R': for (const [dx, dy] of [[1, 0], [-1, 0], [0, 1], [0, -1]]) { let i = x + dx, j = y + dy; while (xIn(i, j)) { add(i, j); if (b[j][i]) break; i += dx; j += dy; } } break;
        case 'C': for (const [dx, dy] of [[1, 0], [-1, 0], [0, 1], [0, -1]]) {
          let i = x + dx, j = y + dy, jumped = false;
          while (xIn(i, j)) {
            const t = b[j][i];
            if (!jumped) { if (!t) out.push([x, y, i, j]); else jumped = true; } else if (t) { if (t[0] !== c) out.push([x, y, i, j]); break; }
            i += dx; j += dy;
          }
        } break;
        case 'P': {
          const d = c === 'r' ? -1 : 1; add(x, y + d);
          if (c === 'r' ? y <= 4 : y >= 5) { add(x - 1, y); add(x + 1, y); }
        } break;
      }
    }
    return out;
  }
  function xqApply(b, m) { const n = b.map((r) => r.slice()); n[m[3]][m[2]] = n[m[1]][m[0]]; n[m[1]][m[0]] = null; return n; }
  function xqKing(b, c) { for (let y = 0; y < 10; y++) for (let x = 3; x <= 5; x++) if (b[y][x] === c + 'K') return [x, y]; return null; }
  function xqInCheck(b, c) {
    const k = xqKing(b, c); if (!k) return true;
    const o = xqKing(b, c === 'r' ? 'b' : 'r');
    if (o && o[0] === k[0]) { let clear = true; for (let y = Math.min(k[1], o[1]) + 1; y < Math.max(k[1], o[1]); y++) if (b[y][k[0]]) { clear = false; break; } if (clear) return true; } // lộ mặt tướng
    return xqPseudo(b, c === 'r' ? 'b' : 'r').some((m) => m[2] === k[0] && m[3] === k[1]);
  }
  const xqLegal = (b, c) => xqPseudo(b, c).filter((m) => !xqInCheck(xqApply(b, m), c));
  function xqEval(b) {
    let v = 0;
    for (let y = 0; y < 10; y++) for (let x = 0; x < 9; x++) {
      const p = b[y][x]; if (!p) continue;
      let s = XQ_V[p[1]];
      if (p[1] === 'P' && (p[0] === 'b' ? y >= 5 : y <= 4)) s += 10;
      if (p[1] === 'H' || p[1] === 'R' || p[1] === 'C') s += 2 - Math.abs(4 - x) * 0.4;
      v += p[0] === 'b' ? s : -s;
    }
    return v;
  }
  function xqSearch(b, depth, alpha, beta, c) {
    const moves = xqLegal(b, c);
    if (!moves.length) return c === 'b' ? -1e5 - depth : 1e5 + depth; // hết nước = thua (luật cờ tướng)
    if (depth === 0) return xqEval(b);
    moves.sort((a, d) => (b[d[3]][d[2]] ? XQ_V[b[d[3]][d[2]][1]] : 0) - (b[a[3]][a[2]] ? XQ_V[b[a[3]][a[2]][1]] : 0));
    if (c === 'b') { let best = -Infinity; for (const m of moves) { best = Math.max(best, xqSearch(xqApply(b, m), depth - 1, alpha, beta, 'r')); alpha = Math.max(alpha, best); if (alpha >= beta) break; } return best; }
    let best = Infinity; for (const m of moves) { best = Math.min(best, xqSearch(xqApply(b, m), depth - 1, alpha, beta, 'b')); beta = Math.min(beta, best); if (alpha >= beta) break; } return best;
  }
  function xqBot(b) {
    let best = null, bestV = -Infinity;
    for (const m of xqLegal(b, 'b')) { const v = xqSearch(xqApply(b, m), 1, -Infinity, Infinity, 'r') + Math.random() * 2; if (v > bestV) { bestV = v; best = m; } }
    return best;
  }
  function xiangqi(ctx) {
    let b = xqStart(), sel = null, targets = [], over = false, plies = 0, last = null, myTurn = true;
    const grid = el('div', 'xq'); const cells = [];
    for (let y = 0; y < 10; y++) for (let x = 0; x < 9; x++) {
      const c = el('button'); c.type = 'button'; c.setAttribute('aria-label', `Cột ${x + 1} hàng ${10 - y}`);
      if (y === 4) c.classList.add('river-top'); if (y === 5) c.classList.add('river-bot');
      if (palace('r', x, y) || palace('b', x, y)) c.classList.add('pal');
      c.addEventListener('click', () => click(x, y)); grid.appendChild(c); cells.push(c);
    }
    const wrap = el('div', 'xq-wrap'); wrap.append(grid, el('div', 'xq-river', 'SỞ HÀ  ·  HÁN GIỚI'));
    ctx.body.replaceChildren(wrap);
    function draw() {
      for (let y = 0; y < 10; y++) for (let x = 0; x < 9; x++) {
        const c = cells[y * 9 + x], p = b[y][x];
        c.innerHTML = ''; if (p) { const s = el('span', 'pc ' + p[0], XQ_GLYPH[p]); c.appendChild(s); }
        c.classList.toggle('sel', !!sel && sel[0] === x && sel[1] === y);
        c.classList.toggle('tg', targets.some((m) => m[2] === x && m[3] === y));
        c.classList.toggle('last', !!last && ((last[0] === x && last[1] === y) || (last[2] === x && last[3] === y)));
      }
    }
    function check(c) {
      if (!xqLegal(b, c).length) { over = true; const win = c === 'b'; ctx.status.textContent = win ? 'Máy hết nước: bạn thắng 🎉' : 'Bạn hết nước: máy thắng'; ctx.report(win ? 'win' : 'lose', plies); return true; }
      if (plies >= 240) { over = true; ctx.status.textContent = 'Quá 120 nước: hoà'; ctx.report('draw', plies); return true; }
      ctx.status.textContent = c === 'r' ? (xqInCheck(b, 'r') ? 'Bạn đang bị chiếu tướng!' : 'Lượt của bạn (Đỏ)') : 'Máy đang nghĩ...';
      return false;
    }
    function click(x, y) {
      if (over || !myTurn) return;
      const mv = targets.find((m) => m[2] === x && m[3] === y);
      if (sel && mv) {
        b = xqApply(b, mv); last = mv; plies++; sel = null; targets = []; draw();
        if (check('b')) return;
        myTurn = false;
        setTimeout(() => { const m = xqBot(b); if (m) { b = xqApply(b, m); last = m; plies++; } myTurn = true; draw(); check('r'); }, 60);
        return;
      }
      const p = b[y][x];
      if (p && p[0] === 'r') { sel = [x, y]; targets = xqLegal(b, 'r').filter((m) => m[0] === x && m[1] === y); } else { sel = null; targets = []; }
      draw();
    }
    ctx.status.textContent = 'Lượt của bạn (Đỏ)';
    draw();
    return () => { over = true; };
  }

  // ======================================================== Canvas tiện ích
  function canvas(ctx, w, h) {
    const cv = el('canvas', 'game-cv'); cv.width = w; cv.height = h;
    ctx.body.replaceChildren(cv);
    return [cv, cv.getContext('2d')];
  }
  const pos = (cv, e) => { const r = cv.getBoundingClientRect(); const t = e.touches ? e.touches[0] : e; return [(t.clientX - r.left) * cv.width / r.width, (t.clientY - r.top) * cv.height / r.height]; };

  // ======================================================== Bóng bàn
  function pong(ctx) {
    const W = 520, H = 320, PH = 64, PW = 10, WIN = 5;
    const [cv, g] = canvas(ctx, W, H);
    let py = H / 2, ay = H / 2, ball, me = 0, bot = 0, raf = 0, over = false, keys = {}, hits = 0;
    const serve = (dir) => { const a = (Math.random() - 0.5) * 0.9; ball = { x: W / 2, y: H / 2, vx: Math.cos(a) * 4.2 * dir, vy: Math.sin(a) * 4.2 }; };
    serve(Math.random() < 0.5 ? 1 : -1);
    const move = (e) => { py = pos(cv, e)[1]; if (e.cancelable) e.preventDefault(); };
    cv.addEventListener('mousemove', move); cv.addEventListener('touchmove', move, { passive: false }); cv.addEventListener('touchstart', move, { passive: false });
    const kd = (e) => { if (['ArrowUp', 'ArrowDown'].includes(e.key)) { keys[e.key] = e.type === 'keydown'; e.preventDefault(); } };
    window.addEventListener('keydown', kd); window.addEventListener('keyup', kd);
    ctx.status.textContent = `Rê chuột / chạm để đỡ bóng · ai được ${WIN} điểm trước thắng`;
    function step() {
      if (keys.ArrowUp) py -= 7; if (keys.ArrowDown) py += 7;
      py = Math.max(PH / 2, Math.min(H - PH / 2, py));
      const target = ball.vx > 0 ? ball.y : H / 2;
      ay += Math.max(-3.6, Math.min(3.6, target - ay)); ay = Math.max(PH / 2, Math.min(H - PH / 2, ay));
      ball.x += ball.vx; ball.y += ball.vy;
      if (ball.y < 6 || ball.y > H - 6) { ball.vy *= -1; ball.y = Math.max(6, Math.min(H - 6, ball.y)); }
      const paddle = (px, pyy, dir) => {
        if (Math.abs(ball.x - px) < PW && Math.abs(ball.y - pyy) < PH / 2 + 6 && Math.sign(ball.vx) === -dir) {
          const off = (ball.y - pyy) / (PH / 2), sp = Math.min(9, Math.hypot(ball.vx, ball.vy) * 1.05);
          ball.vx = Math.cos(off * 0.9) * sp * dir; ball.vy = Math.sin(off * 0.9) * sp; ball.x = px + dir * PW; if (dir > 0) hits++;
        }
      };
      paddle(20, py, 1); paddle(W - 20, ay, -1);
      if (ball.x < -10) { bot++; serve(1); } else if (ball.x > W + 10) { me++; serve(-1); }
      if (me >= WIN || bot >= WIN) { over = true; const win = me > bot; ctx.status.textContent = win ? `Bạn thắng ${me}-${bot} 🎉` : `Máy thắng ${bot}-${me}`; ctx.report(win ? 'win' : 'lose', hits); }
    }
    function draw() {
      g.fillStyle = '#0b3d2e'; g.fillRect(0, 0, W, H);
      g.strokeStyle = 'rgba(255,255,255,.5)'; g.setLineDash([8, 8]); g.beginPath(); g.moveTo(W / 2, 0); g.lineTo(W / 2, H); g.stroke(); g.setLineDash([]);
      g.fillStyle = '#ffd36b'; g.fillRect(20 - PW / 2, py - PH / 2, PW, PH);
      g.fillStyle = '#59c3ff'; g.fillRect(W - 20 - PW / 2, ay - PH / 2, PW, PH);
      g.fillStyle = '#fff'; g.beginPath(); g.arc(ball.x, ball.y, 6, 0, 7); g.fill();
      g.font = 'bold 28px system-ui'; g.textAlign = 'center'; g.fillStyle = 'rgba(255,255,255,.8)'; g.fillText(me, W / 2 - 40, 36); g.fillText(bot, W / 2 + 40, 36);
    }
    const loop = () => { if (!over) step(); draw(); if (!over) raf = requestAnimationFrame(loop); };
    raf = requestAnimationFrame(loop);
    return () => { over = true; cancelAnimationFrame(raf); window.removeEventListener('keydown', kd); window.removeEventListener('keyup', kd); };
  }

  // ======================================================== Bida (đánh hết 6 bi trong 12 cơ)
  function billiards(ctx) {
    const W = 560, H = 300, R = 9, M = 22, PR = 15, LIMIT = 12, MAXSHOT = 25;
    const [cv, g] = canvas(ctx, W, H);
    const pockets = [[M, M], [W / 2, M - 4], [W - M, M], [M, H - M], [W / 2, H - M + 4], [W - M, H - M]];
    const colors = ['#ffd23f', '#2f80ff', '#e63946', '#8e44ad', '#ff7a45', '#2ecc71'];
    const balls = [{ x: W * 0.25, y: H / 2, vx: 0, vy: 0, c: '#fff', cue: true, in: false }];
    let k = 0;
    for (let col = 0; col < 3; col++) for (let row = 0; row <= col; row++) balls.push({ x: W * 0.68 + col * R * 1.8, y: H / 2 + (row - col / 2) * R * 2.05, vx: 0, vy: 0, c: colors[k++], in: false });
    let shots = 0, aim = null, raf = 0, over = false, moving = false;
    const cue = balls[0];
    const left = () => balls.filter((b) => !b.cue && !b.in).length;
    const upd = () => { ctx.status.textContent = `Cơ thứ ${shots} · còn ${left()} bi · đánh hết trong ${LIMIT} cơ để thắng`; };
    const down = (e) => { if (moving || over) return; const [x, y] = pos(cv, e); if (Math.hypot(x - cue.x, y - cue.y) < 40) aim = [x, y]; if (e.cancelable) e.preventDefault(); };
    const mv = (e) => { if (aim) { aim = pos(cv, e); if (e.cancelable) e.preventDefault(); } };
    const up = () => {
      if (!aim) return;
      const dx = cue.x - aim[0], dy = cue.y - aim[1], d = Math.hypot(dx, dy);
      if (d > 8) { const p = Math.min(15, d / 9); cue.vx = dx / d * p; cue.vy = dy / d * p; shots++; moving = true; upd(); }
      aim = null;
    };
    cv.addEventListener('mousedown', down); cv.addEventListener('touchstart', down, { passive: false });
    window.addEventListener('mousemove', mv); cv.addEventListener('touchmove', mv, { passive: false });
    window.addEventListener('mouseup', up); cv.addEventListener('touchend', up);
    function physics() {
      let any = false;
      for (const b of balls) {
        if (b.in) continue;
        b.x += b.vx; b.y += b.vy; b.vx *= 0.987; b.vy *= 0.987;
        if (Math.hypot(b.vx, b.vy) < 0.04) { b.vx = b.vy = 0; } else any = true;
        if (b.x < M + R) { b.x = M + R; b.vx = Math.abs(b.vx) * 0.85; } if (b.x > W - M - R) { b.x = W - M - R; b.vx = -Math.abs(b.vx) * 0.85; }
        if (b.y < M + R) { b.y = M + R; b.vy = Math.abs(b.vy) * 0.85; } if (b.y > H - M - R) { b.y = H - M - R; b.vy = -Math.abs(b.vy) * 0.85; }
        for (const [px, py] of pockets) if (Math.hypot(b.x - px, b.y - py) < PR) { b.in = true; b.vx = b.vy = 0; }
      }
      for (let i = 0; i < balls.length; i++) for (let j = i + 1; j < balls.length; j++) {
        const a = balls[i], c = balls[j]; if (a.in || c.in) continue;
        const dx = c.x - a.x, dy = c.y - a.y, d = Math.hypot(dx, dy);
        if (d > 0 && d < 2 * R) {
          const nx = dx / d, ny = dy / d, ov = (2 * R - d) / 2;
          a.x -= nx * ov; a.y -= ny * ov; c.x += nx * ov; c.y += ny * ov;
          const p = (a.vx - c.vx) * nx + (a.vy - c.vy) * ny;
          if (p > 0) { a.vx -= p * nx; a.vy -= p * ny; c.vx += p * nx; c.vy += p * ny; }
        }
      }
      if (moving && !any) {
        moving = false;
        if (cue.in) { cue.in = false; cue.x = W * 0.25; cue.y = H / 2; shots++; ctx.status.textContent = 'Bi cái rơi lỗ: phạt thêm 1 cơ'; }
        else upd();
        if (!left()) { over = true; const r = shots <= LIMIT ? 'win' : 'draw'; ctx.status.textContent = r === 'win' ? `Sạch bàn sau ${shots} cơ! 🎉` : `Sạch bàn sau ${shots} cơ (quá ${LIMIT} cơ): hoà`; ctx.report(r, shots); }
        else if (shots >= MAXSHOT) { over = true; ctx.status.textContent = `Hết ${MAXSHOT} cơ, còn ${left()} bi: thua`; ctx.report('lose', shots); }
      }
    }
    function draw() {
      g.fillStyle = '#5a3412'; g.fillRect(0, 0, W, H);
      g.fillStyle = '#0f7a43'; g.fillRect(M - 8, M - 8, W - 2 * M + 16, H - 2 * M + 16);
      g.fillStyle = '#05120a'; for (const [px, py] of pockets) { g.beginPath(); g.arc(px, py, PR, 0, 7); g.fill(); }
      for (const b of balls) { if (b.in) continue; g.fillStyle = b.c; g.beginPath(); g.arc(b.x, b.y, R, 0, 7); g.fill(); g.fillStyle = 'rgba(255,255,255,.55)'; g.beginPath(); g.arc(b.x - 3, b.y - 3, 2.6, 0, 7); g.fill(); }
      if (aim) {
        const dx = cue.x - aim[0], dy = cue.y - aim[1], d = Math.hypot(dx, dy) || 1;
        g.strokeStyle = 'rgba(255,255,255,.55)'; g.setLineDash([6, 6]); g.beginPath(); g.moveTo(cue.x, cue.y); g.lineTo(cue.x + dx / d * 220, cue.y + dy / d * 220); g.stroke(); g.setLineDash([]);
        g.strokeStyle = '#e7b64a'; g.lineWidth = 5; g.beginPath(); g.moveTo(cue.x - dx / d * (R + 4), cue.y - dy / d * (R + 4)); g.lineTo(cue.x - dx / d * (R + 4 + Math.min(140, d)), cue.y - dy / d * (R + 4 + Math.min(140, d))); g.stroke(); g.lineWidth = 1;
      } else if (!moving && !over) { g.strokeStyle = 'rgba(255,211,107,.8)'; g.beginPath(); g.arc(cue.x, cue.y, R + 5, 0, 7); g.stroke(); }
    }
    const loop = () => { physics(); draw(); if (!over || moving) raf = requestAnimationFrame(loop); else draw(); };
    ctx.status.textContent = 'Bấm giữ vào bi trắng, kéo ngược để ngắm và lấy lực, thả để đánh';
    raf = requestAnimationFrame(loop);
    return () => { over = true; cancelAnimationFrame(raf); window.removeEventListener('mousemove', mv); window.removeEventListener('mouseup', up); };
  }

  // ======================================================== Đua xe chibi (3 làn, né chướng ngại, về nhất để thắng)
  function race(ctx) {
    const W = 300, H = 440, LANES = 3, LW = W / LANES, GOAL = 4200;
    const [cv, g] = canvas(ctx, W, H);
    cv.classList.add('tall');
    let lane = 1, speed = 0, dist = 0, obs = [], raf = 0, over = false, t0 = performance.now(), lastT = t0, crashes = 0, scroll = 0, finishedAt = null;
    const bots = [{ n: 'Xe xanh', c: '#59c3ff', d: 0, v: 5.2 + Math.random() * 0.6 }, { n: 'Xe đỏ', c: '#ff6b6b', d: 0, v: 5.0 + Math.random() * 0.8 }, { n: 'Xe tím', c: '#b07cff', d: 0, v: 4.8 + Math.random() * 0.9 }];
    const go = (dir) => { if (!over) lane = Math.max(0, Math.min(LANES - 1, lane + dir)); };
    const kd = (e) => { if (e.key === 'ArrowLeft') { go(-1); e.preventDefault(); } if (e.key === 'ArrowRight') { go(1); e.preventDefault(); } };
    window.addEventListener('keydown', kd);
    const tap = (e) => { const [x] = pos(cv, e); go(x < W / 2 ? -1 : 1); if (e.cancelable) e.preventDefault(); };
    cv.addEventListener('mousedown', tap); cv.addEventListener('touchstart', tap, { passive: false });
    ctx.status.textContent = 'Phím ← → hoặc chạm trái/phải để đổi làn · né cọc · về nhất để thắng';
    function step(dt) {
      const k = dt / 16.7;
      speed = Math.min(7.2, speed + 0.045 * k);
      dist += speed * k; scroll = (scroll + speed * k * 2) % 40;
      for (const b of bots) { b.v += (Math.random() - 0.5) * 0.08; b.v = Math.max(4.6, Math.min(6.6, b.v)); b.d += b.v * k; }
      if (Math.random() < 0.028 * k && dist < GOAL - 300) obs.push({ lane: Math.floor(Math.random() * LANES), y: -30 });
      for (const o of obs) o.y += speed * k * 2;
      obs = obs.filter((o) => o.y < H + 40);
      for (const o of obs) if (!o.hit && o.lane === lane && o.y > H - 110 && o.y < H - 50) { o.hit = true; crashes++; speed *= 0.35; }
      if (dist >= GOAL) {
        over = true;
        const place = 1 + bots.filter((b) => b.d >= GOAL).length;
        const r = place === 1 ? 'win' : place === 2 ? 'draw' : 'lose';
        ctx.status.textContent = `Về đích hạng ${place}/4 sau ${((performance.now() - t0) / 1000).toFixed(1)} giây` + (r === 'win' ? ' 🏆' : '');
        ctx.report(r, crashes);
      }
    }
    function car(x, y, c) {
      g.fillStyle = c; g.beginPath(); g.roundRect ? g.roundRect(x - 16, y - 26, 32, 52, 9) : g.rect(x - 16, y - 26, 32, 52); g.fill();
      g.fillStyle = 'rgba(255,255,255,.75)'; g.fillRect(x - 11, y - 16, 22, 10);
      g.fillStyle = '#ffe0bd'; g.beginPath(); g.arc(x, y + 4, 8, 0, 7); g.fill();
      g.fillStyle = '#222'; g.fillRect(x - 19, y - 20, 4, 12); g.fillRect(x + 15, y - 20, 4, 12); g.fillRect(x - 19, y + 10, 4, 12); g.fillRect(x + 15, y + 10, 4, 12);
    }
    function draw() {
      g.fillStyle = '#2a2f3a'; g.fillRect(0, 0, W, H);
      g.strokeStyle = 'rgba(255,255,255,.55)'; g.lineWidth = 3; g.setLineDash([20, 20]); g.lineDashOffset = -scroll;
      for (let i = 1; i < LANES; i++) { g.beginPath(); g.moveTo(i * LW, 0); g.lineTo(i * LW, H); g.stroke(); }
      g.setLineDash([]); g.lineWidth = 1;
      const fy = H - 80 - (GOAL - dist) * 2; if (fy > -20 && fy < H) { for (let i = 0; i < 15; i++) { g.fillStyle = i % 2 ? '#fff' : '#111'; g.fillRect(i * 20, fy, 20, 10); } }
      for (const o of obs) { g.fillStyle = o.hit ? '#888' : '#ff8c1a'; g.beginPath(); g.moveTo(o.lane * LW + LW / 2, o.y - 14); g.lineTo(o.lane * LW + LW / 2 - 12, o.y + 12); g.lineTo(o.lane * LW + LW / 2 + 12, o.y + 12); g.fill(); }
      for (const [i, b] of bots.entries()) { const y = H - 80 - (b.d - dist) * 2; if (y > -40 && y < H + 40) car((i % LANES) * LW + LW / 2, y, b.c); }
      car(lane * LW + LW / 2, H - 80, '#ffd36b');
      // thanh tiến độ
      const all = [{ n: 'Bạn', c: '#ffd36b', d: dist }, ...bots];
      all.forEach((b, i) => { g.fillStyle = 'rgba(0,0,0,.45)'; g.fillRect(8, 8 + i * 12, 110, 8); g.fillStyle = b.c; g.fillRect(8, 8 + i * 12, Math.min(110, 110 * b.d / GOAL), 8); });
      g.fillStyle = '#fff'; g.font = 'bold 13px system-ui'; g.textAlign = 'right'; g.fillText(`${Math.round(speed * 30)} km/h`, W - 8, 20);
    }
    const loop = (t) => { const dt = Math.min(50, t - lastT); lastT = t; if (!over) step(dt); draw(); if (!over) raf = requestAnimationFrame(loop); };
    raf = requestAnimationFrame(loop);
    return () => { over = true; cancelAnimationFrame(raf); window.removeEventListener('keydown', kd); };
  }

  window.KAGames = {
    'co-vua': ['Cờ vua', chess],
    'co-tuong': ['Cờ tướng', xiangqi],
    'bong-ban': ['Bóng bàn', pong],
    bida: ['Bida', billiards],
    'dua-xe': ['Đua xe chibi', race],
  };
  // Luật cờ để kiểm thử tự động (không dùng trong giao diện).
  window.KAGameRules = { chessStart, chessLegal, chessApply, chessBot, chessKing, chessAttacked, xqStart, xqLegal, xqApply, xqBot, xqInCheck };
})();
