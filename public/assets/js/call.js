/* Chuông cuộc gọi đến, chạy ở mọi trang CRM (trừ trang họp). Hỏi máy chủ mỗi 4 giây; tab ẩn thì thưa hơn. */
(() => {
  'use strict';
  const api = document.currentScript.dataset.api;
  const csrf = document.querySelector('meta[name="csrf-token"]').content;
  let pop = null, shown = 0, timer = null, ring = null, fails = 0;
  const done = new Set(); // đã bấm Nghe / Từ chối ở tab này

  function startTone() {
    try {
      const ac = new (window.AudioContext || window.webkitAudioContext)();
      const beep = () => [0, 0.45].forEach((at) => {
        const o = ac.createOscillator(), g = ac.createGain(), t = ac.currentTime + at;
        o.frequency.value = at ? 660 : 880; o.connect(g); g.connect(ac.destination);
        g.gain.setValueAtTime(0, t); g.gain.linearRampToValueAtTime(0.18, t + 0.03); g.gain.linearRampToValueAtTime(0, t + 0.38);
        o.start(t); o.stop(t + 0.4);
      });
      beep();
      const iv = setInterval(beep, 2000);
      return () => { clearInterval(iv); ac.close().catch(() => {}); };
    } catch (e) { return () => {}; }
  }
  const el = (t, c, x) => { const n = document.createElement(t); if (c) n.className = c; if (x) n.textContent = x; return n; };
  function hide() { if (pop) pop.remove(); if (ring) ring(); pop = ring = null; shown = 0; }
  function show(c) {
    if (shown === c.id) return;
    hide(); shown = c.id;
    pop = el('div', 'call-pop'); pop.setAttribute('role', 'alertdialog'); pop.setAttribute('aria-label', 'Cuộc gọi đến');
    const h = el('header'), who = el('div');
    h.append(el('span', 'call-ava', c.from.trim().split(/\s+/).pop().charAt(0).toUpperCase()), who);
    who.append(el('strong', '', c.from), el('small', '', (c.mode === 'audio' ? 'đang gọi thoại' : 'đang gọi video') + ' · ' + c.title));
    const acts = el('div', 'acts'), no = el('button', 'no', 'Từ chối'), yes = el('a', 'yes', 'Nghe');
    no.type = 'button'; yes.href = c.url + '&vao=1' + (c.mode === 'audio' ? '&thoai=1' : ''); yes.target = '_blank';
    no.addEventListener('click', () => {
      done.add(c.id); hide();
      const fd = new FormData(); fd.append('id', c.id); fd.append('_csrf', csrf);
      fetch(api, { method: 'POST', body: fd, credentials: 'same-origin' }).catch(() => {});
    });
    yes.addEventListener('click', () => { done.add(c.id); setTimeout(hide, 0); });
    acts.append(no, yes); pop.append(h, acts); document.body.appendChild(pop);
    ring = startTone();
  }
  async function poll() {
    clearTimeout(timer);
    try {
      const r = await fetch(api, { credentials: 'same-origin' });
      if (r.status === 401) return; // đã đăng xuất ở tab khác
      const j = await r.json();
      fails = 0;
      if (j.call && !done.has(j.call.id)) show(j.call); else hide();
    } catch (e) { fails++; hide(); }
    timer = setTimeout(poll, Math.min(60000, (document.hidden ? 10000 : 4000) * (1 + fails)));
  }
  document.addEventListener('visibilitychange', () => { if (!document.hidden) poll(); });
  setTimeout(poll, 1200);
})();
