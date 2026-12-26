/* Cuộc họp KING ALAN: WebRTC nối thẳng từng cặp trình duyệt, máy chủ chỉ chuyển tín hiệu bắt tay qua hop-api. */
(() => {
  'use strict';
  const CFG = JSON.parse(document.getElementById('meet-cfg').textContent);
  const $ = (s, r = document) => r.querySelector(s);
  const $$ = (s, r = document) => Array.from(r.querySelectorAll(s));
  const lobby = $('[data-lobby]'), roomEl = $('[data-room]'), bye = $('[data-bye]'), tiles = $('[data-tiles]');
  const lobbyMsg = $('[data-lobby-msg]'), note = $('[data-note]'), side = $('[data-side]');
  const STORE = 'ka_meet_' + CFG.t;
  const canScreen = !!(navigator.mediaDevices && navigator.mediaDevices.getDisplayMedia);

  let me = null;            // { pid, key, name }
  let ice = [];
  let running = false, polling = false, again = false, timer = null, fails = 0, busyUntil = 0, startedAt = 0;
  let out = [], ack = [];
  const seen = new Set();
  const peers = new Map();  // pid => { pc, offerer, name, tile, ... }
  const local = { mic: null, cam: null, screen: null, facing: 'user' };
  const want = { mic: true, cam: !CFG.audio };
  let pinned = 0, autoPin = 0, myTile = null, wake = null, lastPeople = [], lastNote = '';

  // ------------------------------------------------------------ Gọi máy chủ
  async function api(a, data = {}) {
    const fd = new FormData();
    fd.append('a', a); fd.append('t', CFG.t); fd.append('_csrf', CFG.csrf);
    if (me) { fd.append('pid', me.pid); fd.append('key', me.key); }
    Object.entries(data).forEach(([k, v]) => (Array.isArray(v) ? v.forEach((x) => fd.append(k + '[]', x)) : fd.append(k, v)));
    const ctl = new AbortController(), to = setTimeout(() => ctl.abort(), 15000);
    try {
      const r = await fetch(CFG.api, { method: 'POST', body: fd, credentials: 'same-origin', signal: ctl.signal });
      const j = await r.json().catch(() => ({ error: 'Máy chủ trả lời không hợp lệ (mã ' + r.status + ').' }));
      if (!r.ok || j.error) { const e = new Error(j.error || 'Lỗi ' + r.status); e.code = r.status; throw e; }
      return j;
    } finally { clearTimeout(to); }
  }

  // ------------------------------------------------------------ Micro, camera
  const mediaErr = (e, what) => {
    const n = e && e.name;
    if (n === 'NotAllowedError' || n === 'SecurityError') return 'Trình duyệt đang chặn ' + what + '. Bấm biểu tượng ổ khoá cạnh địa chỉ web, cho phép ' + what + ' rồi bật lại.';
    if (n === 'NotFoundError' || n === 'OverconstrainedError') return 'Máy này không có ' + what + '.';
    if (n === 'NotReadableError') return 'Ứng dụng khác đang dùng ' + what + '. Tắt ứng dụng đó rồi bật lại.';
    return 'Không mở được ' + what + '.';
  };
  const noMedia = () => !navigator.mediaDevices || !navigator.mediaDevices.getUserMedia;
  const NO_MEDIA = 'Trình duyệt trong Zalo / Facebook không cho gọi. Bấm dấu ba chấm ở góc rồi chọn "Mở bằng trình duyệt" (Chrome hoặc Safari).';
  function say(msg, bad = true) {
    if (!roomEl.hidden) { note.textContent = msg; note.hidden = !msg; lastNote = 'say'; clearTimeout(say.t); say.t = setTimeout(() => { lastNote = ''; status(); }, 7000); }
    else { lobbyMsg.textContent = msg; lobbyMsg.classList.toggle('bad', bad); }
  }
  async function openMic() {
    if (noMedia()) throw new Error(NO_MEDIA);
    const s = await navigator.mediaDevices.getUserMedia({ audio: { echoCancellation: true, noiseSuppression: true, autoGainControl: true } });
    local.mic = s.getAudioTracks()[0];
    local.mic.onended = () => { local.mic = null; sync(); };
  }
  async function openCam() {
    if (noMedia()) throw new Error(NO_MEDIA);
    const s = await navigator.mediaDevices.getUserMedia({ video: { facingMode: local.facing, width: { ideal: 1280 }, height: { ideal: 720 }, frameRate: { ideal: 24, max: 30 } } });
    local.cam = s.getVideoTracks()[0];
    local.cam.onended = () => { local.cam = null; sync(); };
  }
  let mediaBusy = Promise.resolve();
  const serial = (fn) => (mediaBusy = mediaBusy.then(fn, fn)); // bấm nhanh nhiều lần: làm lần lượt
  const toggleMic = () => serial(async () => {
    if (local.mic) { local.mic.enabled = !local.mic.enabled; } else {
      try { await openMic(); } catch (e) { say(e.name === 'Error' ? e.message : mediaErr(e, 'micro')); }
    }
    want.mic = micOn(); sync();
  });
  const toggleCam = () => serial(async () => {
    if (local.cam) { local.cam.onended = null; local.cam.stop(); local.cam = null; } else {
      try { await openCam(); } catch (e) { say(e.name === 'Error' ? e.message : mediaErr(e, 'camera')); }
    }
    want.cam = !!local.cam; sync();
  });
  const flip = () => serial(async () => {
    if (!local.cam) return;
    local.facing = local.facing === 'user' ? 'environment' : 'user';
    local.cam.onended = null; local.cam.stop(); local.cam = null; // điện thoại chỉ mở được một camera một lúc
    try { await openCam(); } catch (e) { say(mediaErr(e, 'camera')); }
    sync();
  });
  const toggleScreen = () => serial(async () => {
    if (local.screen) { stopScreen(); } else {
      try {
        const s = await navigator.mediaDevices.getDisplayMedia({ video: { frameRate: { ideal: 12, max: 15 } } });
        local.screen = s.getVideoTracks()[0];
        local.screen.contentHint = 'detail';
        local.screen.onended = () => { stopScreen(); sync(); };
      } catch (e) { if (e.name !== 'NotAllowedError') say('Không chia sẻ được màn hình trên máy này.'); }
    }
    sync();
  });
  function stopScreen() { if (local.screen) { local.screen.onended = null; local.screen.stop(); local.screen = null; } }
  const micOn = () => !!(local.mic && local.mic.enabled);
  const outVideo = () => local.screen || local.cam;

  /** Đưa trạng thái micro / camera ra giao diện và tới mọi người đang nối. */
  function sync() {
    $$('[data-act="mic"]').forEach((b) => b.classList.toggle('is-off', !micOn()));
    $$('[data-act="cam"]').forEach((b) => b.classList.toggle('is-off', !local.cam));
    $$('[data-act="screen"]').forEach((b) => b.classList.toggle('on', !!local.screen));
    $('[data-act="flip"]').hidden = !(local.cam && /Android|iPhone|iPad|Mobile/i.test(navigator.userAgent));
    const pv = $('[data-preview]');
    setStream(pv, lobby.hidden ? null : local.cam); pv.hidden = !local.cam; $('[data-preview-off]').hidden = !!local.cam;
    if (myTile) {
      setStream(myTile.video, outVideo());
      myTile.el.classList.toggle('cam', !!outVideo()); myTile.el.classList.toggle('scr', !!local.screen);
      myTile.el.classList.toggle('mirror', !local.screen && local.facing === 'user'); myTile.el.classList.toggle('nomic', !micOn());
    }
    peers.forEach(applyTracks);
    if (running) kick();
  }
  function setStream(v, track) {
    const cur = v.srcObject && v.srcObject.getTracks()[0];
    if (cur === (track || undefined)) return;
    v.srcObject = track ? new MediaStream([track]) : null;
    if (track) v.play().catch(() => {});
  }

  // ------------------------------------------------------------ Ô hình
  const initial = (n) => (n.trim().split(/\s+/).pop() || '?').charAt(0).toUpperCase();
  function makeTile(id, name, mine) {
    const el = document.createElement('div'); el.className = 'tile'; el.dataset.id = id;
    const video = document.createElement('video'); video.autoplay = true; video.playsInline = true; video.muted = true; // tiếng phát ở thẻ audio riêng
    const ava = document.createElement('div'); ava.className = 'ava'; ava.textContent = initial(name);
    const tag = document.createElement('div'); tag.className = 'tag';
    const mic = $('.ctls [data-act="mic"] .off').cloneNode(true); mic.setAttribute('class', 'ico xs muted-ico');
    const nm = document.createElement('span'); nm.textContent = name + (mine ? ' (bạn)' : '');
    tag.append(mic, nm);
    const st = document.createElement('div'); st.className = 'st';
    el.append(video, ava, tag, st);
    el.addEventListener('click', () => { pinned = pinned === id ? 0 : id; autoPin = 0; layout(); });
    tiles.appendChild(el);
    return { el, video, st, name: nm };
  }
  function layout() {
    const all = $$('.tile', tiles), n = all.length, tall = tiles.clientHeight > tiles.clientWidth;
    const pin = all.find((t) => Number(t.dataset.id) === (pinned || autoPin));
    tiles.classList.toggle('pinned', !!pin && n > 1);
    all.forEach((t) => t.classList.toggle('pin', t === pin));
    tiles.style.setProperty('--rest', Math.max(1, n - 1));
    tiles.style.setProperty('--cols', n < 2 ? 1 : n === 2 ? (tall ? 1 : 2) : n <= 4 ? 2 : tall ? 2 : n <= 6 ? 3 : 4);
  }
  window.addEventListener('resize', layout);

  // ------------------------------------------------------------ Kết nối từng cặp
  // Người vào sau (số lớn hơn) là bên mời nối; luôn mở sẵn đường tiếng + hình nên bật / tắt camera không phải bắt tay lại.
  const send = (to, data) => { out.push({ to, data }); kick(120); };
  function addPeer(p) {
    const peer = { id: p.id, name: p.name, offerer: me.pid > p.id, tile: makeTile(p.id, p.name), audio: new Audio(), tries: 0, chain: Promise.resolve(), since: Date.now() };
    peer.audio.autoplay = true;
    peers.set(p.id, peer);
    newPc(peer);
    if (peer.offerer) offer(peer);
    layout();
    return peer;
  }
  function newPc(peer) {
    const pc = new RTCPeerConnection({ iceServers: ice });
    peer.pc = pc; peer.cands = []; peer.early = [];
    pc.onicecandidate = (e) => { if (e.candidate) send(peer.id, { k: 'ice', c: e.candidate.toJSON() }); };
    pc.ontrack = (e) => {
      if (e.track.kind === 'audio') {
        peer.audio.srcObject = new MediaStream([e.track]);
        peer.audio.play().catch(needTap);
      } else { setStream(peer.tile.video, e.track); }
    };
    pc.onconnectionstatechange = () => {
      const s = pc.connectionState;
      if (peer.pc !== pc) return;
      clearTimeout(peer.wait);
      if (s === 'connected') { peer.tries = 0; peer.since = 0; tune(); }
      else if (s === 'failed') retry(peer);
      else if (s === 'disconnected') { peer.since = Date.now(); peer.wait = setTimeout(() => retry(peer), 5000); }
      paint(peer);
    };
    if (peer.offerer) { pc.addTransceiver('audio', { direction: 'sendrecv' }); pc.addTransceiver('video', { direction: 'sendrecv' }); }
    applyTracks(peer);
  }
  function applyTracks(peer) {
    const t = peer.pc.getTransceivers();
    if (t.length < 2) return; // bên nhận: chờ lời mời nối tới
    t[0].sender.replaceTrack(local.mic).catch(() => {});
    t[1].sender.replaceTrack(outVideo()).catch(() => {});
    tune();
  }
  function offer(peer, restart) {
    peer.chain = peer.chain.then(async () => {
      const pc = peer.pc;
      if (pc.signalingState === 'have-local-offer') await pc.setLocalDescription({ type: 'rollback' });
      await pc.setLocalDescription(await pc.createOffer({ iceRestart: !!restart }));
      send(peer.id, { k: 'offer', sdp: pc.localDescription.sdp });
    }).catch((e) => console.warn('offer', e));
    clearTimeout(peer.guard);
    peer.guard = setTimeout(() => { if (peers.get(peer.id) === peer && peer.pc.connectionState !== 'connected') retry(peer); }, 15000);
  }
  function retry(peer) {
    if (peers.get(peer.id) !== peer || peer.pc.connectionState === 'connected') return;
    if (peer.tries >= 6) return;
    peer.tries++;
    if (!peer.since) peer.since = Date.now();
    if (peer.offerer) offer(peer, true); else send(peer.id, { k: 'again' });
    paint(peer);
  }
  function onSignal(from, d) {
    if (d.k === 'chat') { const p = peers.get(from); addMsg(p ? p.name : 'Khách', String(d.text || '')); return; }
    const peer = peers.get(from);
    if (!peer) return;
    if (d.k === 'again') { if (peer.offerer) offer(peer, true); return; }
    peer.chain = peer.chain.then(async () => {
      const pc = peer.pc;
      if (d.k === 'offer' && !peer.offerer) {
        await pc.setRemoteDescription({ type: 'offer', sdp: d.sdp });
        pc.getTransceivers().forEach((t) => { t.direction = 'sendrecv'; });
        applyTracks(peer);
        await pc.setLocalDescription(await pc.createAnswer());
        send(from, { k: 'answer', sdp: pc.localDescription.sdp });
      } else if (d.k === 'answer' && pc.signalingState === 'have-local-offer') {
        await pc.setRemoteDescription({ type: 'answer', sdp: d.sdp });
      } else if (d.k === 'ice') {
        if (!pc.remoteDescription) { peer.early.push(d.c); return; }
        await pc.addIceCandidate(d.c).catch(() => {}); // địa chỉ của lần nối trước: bỏ qua
        return;
      } else { return; }
      for (const c of peer.early.splice(0)) await pc.addIceCandidate(c).catch(() => {});
    }).catch((e) => console.warn('signal', d.k, e));
  }
  function dropPeer(id) {
    const p = peers.get(id);
    if (!p) return;
    clearTimeout(p.wait); clearTimeout(p.guard);
    peers.delete(id); p.pc.close(); p.audio.srcObject = null; p.tile.el.remove();
    if (pinned === id) pinned = 0;
    layout(); tune();
  }
  function paint(p) {
    const s = p.pc.connectionState;
    p.tile.st.textContent = s === 'connected' ? '' : p.tries >= 3
      ? 'Chưa nối được với ' + p.name + '. Mạng một bên đang chặn cuộc gọi, thử đổi wifi / 4G.'
      : p.tries ? 'Đang nối lại…' : 'Đang kết nối…';
  }
  /** Càng đông thì hình gửi cho mỗi người càng nhẹ, để mạng và máy yếu vẫn nghe rõ. */
  function tune() {
    const n = peers.size, scr = !!local.screen;
    const kbps = scr ? (n <= 3 ? 1200 : 500) : n <= 1 ? 1500 : n <= 3 ? 600 : n <= 5 ? 300 : 160;
    const scale = scr ? 1 : n <= 1 ? 1 : n <= 3 ? 1.5 : n <= 5 ? 2 : 3;
    peers.forEach((p) => {
      const s = (p.pc.getTransceivers()[1] || {}).sender;
      if (!s || !s.track) return;
      const prm = s.getParameters();
      if (!prm.encodings || !prm.encodings.length) return;
      if (prm.encodings[0].maxBitrate === kbps * 1000 && prm.encodings[0].scaleResolutionDownBy === scale) return;
      prm.encodings[0].maxBitrate = kbps * 1000; prm.encodings[0].scaleResolutionDownBy = scale;
      s.setParameters(prm).catch(() => {});
    });
  }
  function needTap() {
    say('Trình duyệt đang chặn tiếng. Chạm vào màn hình để nghe.');
    document.addEventListener('click', () => peers.forEach((p) => p.audio.play().catch(() => {})), { once: true });
  }

  // ------------------------------------------------------------ Nhịp hỏi máy chủ
  function kick(ms = 0) {
    if (!running) return;
    if (polling) { again = true; return; }
    clearTimeout(timer); timer = setTimeout(poll, ms);
  }
  async function poll() {
    if (!running || polling) return;
    polling = true; again = false;
    clearTimeout(timer);
    const sent = out, acked = ack; out = []; ack = [];
    try {
      const j = await api('nhip', { ack: acked.join(','), out: JSON.stringify(sent), mic: micOn() ? 1 : 0, cam: local.cam && !local.screen ? 1 : 0, screen: local.screen ? 1 : 0, need_ice: roomEl.hidden ? 1 : 0 });
      if (fails > 2) { lastNote = ''; status(); }
      fails = 0;
      if (running) await handle(j);
    } catch (e) {
      out = sent.concat(out); ack = acked.concat(ack);
      if (e.code === 403 || e.code === 404) { finish('Đã rời cuộc họp', e.message); } else if (++fails === 3) { say('Mất kết nối mạng, đang thử lại…'); }
    } finally {
      polling = false;
      if (running) {
        const connecting = Array.from(peers.values()).some((p) => p.pc.connectionState !== 'connected' && p.tries < 3);
        if (connecting) busyUntil = Date.now() + 3000;
        kick(fails ? Math.min(8000, 1000 * fails) : again || out.length ? 120 : Date.now() < busyUntil ? 700 : 2500);
      }
    }
  }
  async function handle(j) {
    if (j.ended) return finish('Cuộc họp đã kết thúc', '');
    if (j.kicked) return finish(j.kicked === 'tu-choi' ? 'Chưa được vào họp' : 'Bạn đã rời cuộc họp', j.kicked === 'tu-choi' ? 'Người trong cuộc họp chưa cho vào. Anh/chị liên hệ người mời để được hỗ trợ.' : 'Người trong công ty đã kết thúc lượt tham gia của bạn.');
    if (j.left) return finish('Đã rời cuộc họp', '');
    if (j.rejoin) { Array.from(peers.keys()).forEach(dropPeer); out = []; ack = []; await join(me.name, true); return; }
    if (j.wait) return;
    if (j.ice) ice = j.ice;
    if (roomEl.hidden) enterRoom();
    const ids = new Set(j.people.map((p) => p.id));
    peers.forEach((_, id) => { if (!ids.has(id)) dropPeer(id); });
    j.people.forEach((p) => {
      if (p.id === me.pid) return;
      const peer = peers.get(p.id) || addPeer(p), c = peer.tile.el.classList;
      peer.info = p;
      c.toggle('cam', !!(p.cam || p.screen)); c.toggle('scr', !!p.screen); c.toggle('nomic', !p.mic);
      paint(peer);
    });
    const scr = j.people.find((p) => p.screen && p.id !== me.pid);
    if ((scr ? scr.id : 0) !== autoPin) { autoPin = scr ? scr.id : 0; layout(); }
    j.signals.forEach((s) => {
      ack.push(s.id);
      if (seen.has(s.id) || !s.data) return;
      seen.add(s.id); busyUntil = Date.now() + 3000;
      onSignal(s.from, s.data);
    });
    lastPeople = j.people;
    status(j);
  }

  // ------------------------------------------------------------ Trạng thái, người tham gia, khách chờ
  let lastRings = [], knockKey = '', peopleKey = '';
  function status(j) {
    if (j && j.rings) lastRings = j.rings;
    $('[data-count]').textContent = lastPeople.length + '/' + CFG.max + ' người';
    if (lastNote !== 'say') {
      let t = '';
      if (lastPeople.length <= 1 && lastRings.length) {
        const by = (s) => lastRings.filter((r) => r.state === s).map((r) => r.name);
        const a = by('reo'), b = by('tu-choi'), c = by('khong-nghe');
        t = [a.length ? 'Đang gọi ' + a.join(', ') + '…' : '', b.length ? b.join(', ') + ' đã từ chối' : '', c.length ? c.join(', ') + ' chưa nghe máy' : ''].filter(Boolean).join(' · ');
      } else if (lastPeople.length <= 1 && startedAt) { t = 'Chưa có ai khác trong cuộc họp.'; }
      note.textContent = t; note.hidden = !t;
    }
    if (j && CFG.staff) {
      const w = j.waiting || [], k = w.map((x) => x.id).join();
      if (k !== knockKey) {
        const fresh = w.length > (knockKey ? knockKey.split(',').length : 0);
        knockKey = k; const box = $('[data-knock]'); box.textContent = '';
        w.forEach((x) => {
          const d = document.createElement('div'), s = document.createElement('span'); s.textContent = x.name + ' xin vào họp';
          const mk = (txt, cls, ok) => { const b = document.createElement('button'); b.type = 'button'; b.className = cls; b.textContent = txt; b.onclick = async () => { b.disabled = true; await act('duyet', { id: x.id, ok }); kick(); }; return b; };
          d.append(s, mk('Từ chối', 'btn-ghost sm', 0), mk('Cho vào', 'btn-gold sm', 1)); box.appendChild(d);
        });
        if (fresh) chime();
      }
      const g = $('[data-guest]'); if (g && document.activeElement !== g) g.checked = !!j.guest_on;
    }
    const pk = JSON.stringify(lastPeople);
    if (pk !== peopleKey) {
      peopleKey = pk; const ul = $('[data-people]'); ul.textContent = '';
      lastPeople.forEach((p) => {
        const li = document.createElement('li'), s = document.createElement('span');
        s.textContent = p.name + (p.id === me.pid ? ' (bạn)' : '') + (p.guest ? ' · khách' : ''); li.append(s);
        if (CFG.staff && p.guest) { const b = document.createElement('button'); b.type = 'button'; b.className = 'btn-ghost sm'; b.textContent = 'Mời ra'; b.onclick = async () => { b.disabled = true; await act('moi-ra', { id: p.id }); kick(); }; li.append(b); }
        ul.appendChild(li);
      });
    }
  }
  async function act(a, d) { try { return await api(a, d); } catch (e) { knockKey = peopleKey = ''; say(e.message); return null; } }
  function chime() {
    try {
      const ac = new (window.AudioContext || window.webkitAudioContext)(), o = ac.createOscillator(), g = ac.createGain();
      o.frequency.value = 740; g.gain.value = 0.12; o.connect(g); g.connect(ac.destination); o.start(); o.stop(ac.currentTime + 0.25); o.onended = () => ac.close();
    } catch (e) { /* không có tiếng cũng không sao */ }
  }
  setInterval(() => {
    if (!running || roomEl.hidden) return;
    const s = Math.floor((Date.now() - startedAt) / 1000), z = (n) => String(n).padStart(2, '0');
    $('[data-time]').textContent = (s >= 3600 ? z(Math.floor(s / 3600)) + ':' : '') + z(Math.floor(s / 60) % 60) + ':' + z(s % 60);
  }, 1000);
  setInterval(() => peers.forEach((p) => { // viền xanh quanh người đang nói
    const r = p.pc.getReceivers().find((x) => x.track && x.track.kind === 'audio');
    const l = r && r.getSynchronizationSources ? (r.getSynchronizationSources()[0] || {}).audioLevel || 0 : 0;
    p.tile.el.classList.toggle('talk', l > 0.02);
  }), 400);

  // ------------------------------------------------------------ Nhắn tin trong cuộc họp
  function addMsg(name, text, mine) {
    const box = $('[data-msgs]'), p = document.createElement('p'), b = document.createElement('b'); b.textContent = name; p.appendChild(b);
    text.split(/(https?:\/\/[^\s<>"]+)/).forEach((x, i) => {
      if (i % 2) { const a = document.createElement('a'); a.href = x; a.target = '_blank'; a.rel = 'noopener noreferrer'; a.textContent = x; p.appendChild(a); } else if (x) p.appendChild(document.createTextNode(x));
    });
    const em = $('[data-empty]'); if (em) em.remove();
    box.appendChild(p); box.scrollTop = box.scrollHeight;
    if (!mine && (side.hidden || $('[data-pane="chat"]').hidden)) $('[data-dot]').hidden = false;
  }
  $('[data-chat]').addEventListener('submit', (e) => {
    e.preventDefault(); const i = $('input', e.target), v = i.value.trim();
    if (!v) return;
    i.value = ''; addMsg('Bạn', v, true); send(0, { k: 'chat', text: v });
  });
  function pane(name) {
    const open = side.hidden || $('[data-pane="' + name + '"]').hidden;
    side.hidden = !open;
    $$('[data-pane]').forEach((p) => { p.hidden = p.dataset.pane !== name; });
    $('[data-side-title]').textContent = name === 'chat' ? 'Tin nhắn' : 'Người tham gia';
    if (open && name === 'chat') $('[data-dot]').hidden = true;
    layout();
  }
  $('[data-side-close]').addEventListener('click', () => { side.hidden = true; layout(); });

  // ------------------------------------------------------------ Vào / rời
  async function join(name, silent) {
    const cur = me;
    me = me || JSON.parse(sessionStorage.getItem(STORE) || 'null'); // tải lại trang / rớt mạng: báo chỗ cũ để khỏi xin vào lại
    let j;
    try { j = await api('vao', { name }); } catch (e) { me = cur; throw e; }
    me = { pid: j.pid, key: j.key, name };
    try { sessionStorage.setItem(STORE, JSON.stringify(me)); } catch (e) { /* trình duyệt chặn lưu */ }
    ice = j.ice || [];
    running = true;
    if (j.state === 'vao') { if (silent && !roomEl.hidden) { myTile.el.dataset.id = me.pid; } else enterRoom(); } else {
      roomEl.hidden = true; lobby.hidden = false;
      say('Đã xin vào. Vui lòng chờ người trong cuộc họp cho vào, giữ nguyên trang này…', false);
      $('[data-join] button').disabled = true;
    }
    kick();
  }
  function enterRoom() {
    lobby.hidden = true; bye.hidden = true; roomEl.hidden = false;
    $('[data-act="screen"]').hidden = !canScreen;
    if (!startedAt) startedAt = Date.now();
    if (!myTile) myTile = makeTile(me.pid, CFG.name || me.name, true);
    myTile.el.dataset.id = me.pid;
    sync(); layout();
    if (navigator.wakeLock) navigator.wakeLock.request('screen').then((w) => { wake = w; }).catch(() => {});
    if (noMedia()) say(NO_MEDIA); else if (!local.mic) say('Micro đang tắt nên mọi người chưa nghe được bạn. Bấm nút micro để bật.');
  }
  function finish(title, text) {
    running = false; clearTimeout(timer);
    Array.from(peers.keys()).forEach(dropPeer);
    ['mic', 'cam'].forEach((k) => { if (local[k]) { local[k].onended = null; local[k].stop(); local[k] = null; } });
    stopScreen();
    if (wake) { wake.release().catch(() => {}); wake = null; }
    if (myTile) { myTile.el.remove(); myTile = null; }
    try { sessionStorage.removeItem(STORE); } catch (e) { /* bỏ qua */ }
    me = null; out = []; ack = []; startedAt = 0; lastPeople = []; knockKey = peopleKey = ''; $('[data-knock]').textContent = '';
    lobby.hidden = true; roomEl.hidden = true; side.hidden = true; bye.hidden = false;
    $('[data-bye-title]').textContent = title; $('[data-bye-text]').textContent = text;
  }
  $('[data-again]').addEventListener('click', () => location.reload());

  $('[data-join]').addEventListener('submit', async (e) => {
    e.preventDefault();
    const b = $('button', e.target), n = $('input', e.target);
    b.disabled = true;
    await mediaBusy.catch(() => {});
    try { await join(CFG.staff ? CFG.name : n.value.trim()); if (n) try { localStorage.setItem('ka_meet_name', n.value.trim()); } catch (x) { /* bỏ qua */ } }
    catch (err) { say(err.message); b.disabled = false; }
  });
  const ACT = {
    mic: toggleMic, cam: toggleCam, flip, screen: toggleScreen, chat: () => pane('chat'), people: () => pane('people'),
    leave: () => { act('roi', { han: 1 }); finish('Đã rời cuộc họp', ''); },
    end: async () => { if (await act('ket-thuc')) finish('Cuộc họp đã kết thúc', 'Đã kết thúc cho mọi người.'); },
  };
  $$('[data-act]').forEach((b) => b.addEventListener('click', () => ACT[b.dataset.act]()));
  const guest = $('[data-guest]');
  if (guest) guest.addEventListener('change', () => { const on = guest.checked; guest.blur(); act('khach', { on: on ? 1 : 0 }).then((r) => { if (!r) guest.checked = !on; }); });
  const copy = $('[data-copy]');
  if (copy) copy.addEventListener('click', async () => {
    if (!guest.checked) { guest.checked = true; await act('khach', { on: 1 }); } // chép link là để mời khách
    try { await navigator.clipboard.writeText(copy.dataset.copy); say('Đã chép link mời. Dán vào Zalo gửi đối tác.'); } catch (e) { window.prompt('Chép link này gửi đối tác:', copy.dataset.copy); }
  });
  const rf = $('[data-ringform]');
  if (rf) rf.addEventListener('submit', async (e) => {
    e.preventDefault();
    const users = $$('input:checked', rf).map((x) => x.value);
    if (!users.length) return say('Chọn người cần gọi trước.');
    const r = await act('goi-them', { users });
    if (r) { rf.reset(); say('Đang gọi ' + r.n + ' người.'); }
  });
  document.addEventListener('visibilitychange', () => {
    if (document.hidden || !running) return;
    kick();
    if (navigator.wakeLock && !roomEl.hidden) navigator.wakeLock.request('screen').then((w) => { wake = w; }).catch(() => {});
  });
  window.addEventListener('pagehide', () => {
    if (!running || !me) return;
    const fd = new FormData(); fd.append('a', 'roi'); fd.append('t', CFG.t); fd.append('pid', me.pid); fd.append('key', me.key);
    navigator.sendBeacon(CFG.api, fd);
  });
  window.addEventListener('pageshow', (e) => { if (e.persisted) location.reload(); });

  (async () => {
    const n = $('[data-join] input');
    if (n) try { n.value = localStorage.getItem('ka_meet_name') || ''; } catch (e) { /* bỏ qua */ }
    await serial(async () => {
      if (noMedia()) { say(NO_MEDIA); return; }
      try { await openMic(); } catch (e) { say(mediaErr(e, 'micro')); }
      if (want.cam) try { await openCam(); } catch (e) { say(mediaErr(e, 'camera')); }
    });
    sync();
    if (CFG.auto) { try { await join(CFG.name); } catch (e) { say(e.message); } }
  })();
})();
