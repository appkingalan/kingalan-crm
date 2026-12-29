/* Mở CRM bằng khuôn mặt / vân tay của điện thoại (WebAuthn): bật ở ?p=mo-khoa hoặc khung mời, dùng ở trang đăng nhập. Máy chủ: app/Passkey.php */
(() => {
  'use strict';
  const $ = (s, r = document) => r.querySelector(s);
  const dec = (s) => Uint8Array.from(atob(s.replace(/-/g, '+').replace(/_/g, '/')), (c) => c.charCodeAt(0));
  const enc = (b) => btoa(String.fromCharCode(...new Uint8Array(b))).replace(/\+/g, '-').replace(/\//g, '_').replace(/=+$/, '');
  const csrf = () => ($('meta[name="csrf-token"]') || {}).content || ($('input[name="_csrf"]') || {}).value || '';
  const ready = async () => { try { return !!window.PublicKeyCredential && await PublicKeyCredential.isUserVerifyingPlatformAuthenticatorAvailable(); } catch (e) { return false; } };
  async function send(page, data) {
    const fd = new FormData();
    Object.entries({ _csrf: csrf(), ...data }).forEach(([k, v]) => fd.append(k, v));
    try { return await (await fetch('/?p=' + page, { method: 'POST', body: fd, credentials: 'same-origin' })).json(); } catch (e) { return { error: 'Không kết nối được máy chủ, kiểm tra mạng rồi thử lại.' }; }
  }

  // ---- Trang đăng nhập ----
  const box = $('[data-pk-login]');
  if (box) {
    const o = JSON.parse(box.dataset.pkLogin), at = Date.now(), msg = $('[data-pk-err]', box), go = $('[data-pk-go]', box);
    const other = $('[data-pk-other]');
    const say = (t) => { msg.textContent = t; msg.hidden = !t; };
    let busy = false;
    const scan = async (auto) => {
      if (busy) return;
      if (Date.now() - at > 9 * 60e3) { location.replace('/?p=login'); return; } // trang mở lâu: lấy câu hỏi mới
      busy = true; go.disabled = true; say('');
      try {
        const c = await navigator.credentials.get({ publicKey: { ...o, challenge: dec(o.challenge), allowCredentials: o.allowCredentials.map((x) => ({ ...x, id: dec(x.id) })) } });
        const j = await send('khuon-mat-vao', { id: enc(c.rawId), client: enc(c.response.clientDataJSON), auth: enc(c.response.authenticatorData), sig: enc(c.response.signature) });
        if (j.ok) { location.replace(j.to); return; }
        say(j.error); if (other) other.open = true;
        o.used = true;
      } catch (e) {
        // Tự hiện mà máy chưa cho phép thì im lặng, người dùng bấm nút là được
        if (!auto) { say('Chưa quét được. Bấm để thử lại hoặc dùng mật khẩu.'); }
      }
      busy = false; go.disabled = false;
      if (o.used) go.onclick = () => location.replace('/?p=login&ra=1');
    };
    go.onclick = () => scan(false);
    if (window.PublicKeyCredential) { if ('auto' in box.dataset && document.visibilityState === 'visible') scan(true); }
    else { box.hidden = true; if (other) other.open = true; }
    return;
  }

  // ---- Bật trên máy này ----
  document.querySelectorAll('[data-pk-create]').forEach((f) => f.addEventListener('submit', async (e) => {
    e.preventDefault();
    const o = JSON.parse(f.dataset.pkCreate), err = $('[data-pk-err]', f), b = $('button[type="submit"]', f);
    err.hidden = true; b.disabled = true;
    const fail = (t) => { err.textContent = t; err.hidden = false; b.disabled = false; };
    let c;
    try {
      c = await navigator.credentials.create({ publicKey: { ...o, challenge: dec(o.challenge), user: { ...o.user, id: dec(o.user.id) } } });
      if (!c.response.getPublicKey || !c.response.getPublicKey()) { fail('Điện thoại này chưa hỗ trợ, hãy cập nhật hệ điều hành.'); return; }
    } catch (x) { fail('Chưa bật được. Kiểm tra điện thoại đã cài Face ID, vân tay hoặc mã khoá màn hình rồi thử lại.'); return; }
    const j = await send('khuon-mat-luu', { id: enc(c.rawId), client: enc(c.response.clientDataJSON), auth: enc(c.response.getAuthenticatorData()), key: enc(c.response.getPublicKey()), password: f.password ? f.password.value : '' });
    if (j.ok) {
      const d = f.closest('dialog');
      if (!d) { location.reload(); return; }
      d.close(); window.KA.toast('Đã bật. Lần sau mở app chỉ cần quét khuôn mặt / vân tay.'); return;
    }
    // Câu hỏi chỉ dùng một lần: tải lại để bấm bật lần nữa
    fail(j.error); b.disabled = true; setTimeout(() => location.reload(), 2500);
  }));
  document.querySelectorAll('[data-pk-off]').forEach((b) => b.addEventListener('click', async () => {
    b.disabled = true;
    const j = await send('khuon-mat-luu', { op: 'tat', id: b.dataset.pkOff });
    if (j.ok) location.reload(); else { b.disabled = false; window.KA.toast(j.error); }
  }));
  const KEY = 'ka_pk_later';
  function store(v) { try { localStorage.setItem(KEY, v); } catch (e) { /* chặn lưu */ } }

  ready().then((ok) => {
    const no = $('[data-pk-no]'), yes = $('[data-pk-yes]');
    if (no && !ok) { no.hidden = false; yes.hidden = true; }
    const dlg = $('[data-pk-ask]');
    if (!dlg || !ok) return;
    let later = 0; try { later = +localStorage.getItem(KEY) || 0; } catch (e) { /* chặn lưu */ }
    if (later > Date.now()) return;
    dlg.showModal();
    dlg.addEventListener('close', () => store(Date.now() + 7 * 864e5));
    $('[data-pk-later]', dlg).addEventListener('click', () => dlg.close());
  });
})();
