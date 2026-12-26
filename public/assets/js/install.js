/* Cài CRM lên điện thoại như app: nút cài của Chrome / Android, trang hướng dẫn ?p=cai-app, nút quay lại khi đang mở dạng app. */
(() => {
  'use strict';
  const ua = navigator.userAgent;
  const ios = /iPhone|iPad|iPod/.test(ua) || (navigator.platform === 'MacIntel' && navigator.maxTouchPoints > 1);
  const android = /Android/i.test(ua);
  const inApp = /Zalo|FBAN|FBAV|Instagram|musical_ly|TikTok|BytedanceWebview|; wv\)/i.test(ua); // trình duyệt nhúng: không cài được
  const isApp = document.documentElement.classList.contains('is-app');

  // notify.js cũng đăng ký tệp này trong CRM; ở đây để trang đăng nhập / trang cài cũng có
  if ('serviceWorker' in navigator) navigator.serviceWorker.register('/sw.js').catch(() => {});

  document.querySelectorAll('[data-app-back]').forEach((b) => b.addEventListener('click', () => {
    if (history.length > 1) history.back(); else location.href = '/';
  }));

  const page = document.querySelector('[data-install-page]');
  const show = (name, on = true) => { const n = page && page.querySelector('[data-ia="' + name + '"]'); if (n) n.hidden = !on; };

  // ---- Nút cài: có lời mời của trình duyệt thì hiện khung cài ngay, không thì link vẫn mở trang hướng dẫn ----
  let ask = null;
  addEventListener('beforeinstallprompt', (e) => { e.preventDefault(); ask = e; show('prompt'); });
  addEventListener('appinstalled', () => { ask = null; show('prompt', false); show('done'); });
  document.querySelectorAll('[data-install]').forEach((b) => b.addEventListener('click', async (e) => {
    if (!ask) return;
    e.preventDefault();
    const p = ask; ask = null; // mỗi lời mời chỉ dùng được một lần
    show('prompt', false);
    await p.prompt();
  }));
  if (!page) return;

  // ---- Trang hướng dẫn ----
  const tab = (t) => {
    page.querySelectorAll('[data-ia-tab]').forEach((b) => b.setAttribute('aria-pressed', String(b.dataset.iaTab === t)));
    page.querySelectorAll('[data-ia-steps]').forEach((s) => { s.hidden = s.dataset.iaSteps !== t; });
  };
  page.querySelectorAll('[data-ia-tab]').forEach((b) => b.addEventListener('click', () => tab(b.dataset.iaTab)));
  tab(android ? 'android' : 'ios');
  const link = location.origin + '/?p=cai-app';
  if (isApp) show('done');
  else if (inApp) {
    show('inapp');
    page.querySelectorAll('[data-ia-browser]').forEach((n) => { n.textContent = ios ? 'Safari' : 'Chrome'; });
    if (android) {
      const a = page.querySelector('[data-ia-chrome]');
      a.href = 'intent://' + location.host + '/?p=cai-app#Intent;scheme=' + location.protocol.slice(0, -1) + ';package=com.android.chrome;end';
      a.hidden = false;
    }
  } else if (!ios && !android) show('desktop');

  const toast = document.getElementById('toast');
  const say = (t) => { toast.textContent = t; toast.classList.add('show'); setTimeout(() => toast.classList.remove('show'), 3500); };
  page.querySelectorAll('[data-ia-copy]').forEach((b) => b.addEventListener('click', async () => {
    try { await navigator.clipboard.writeText(link); say('Đã sao chép link.'); } catch (e) { say('Link: ' + link); }
  }));
})();
