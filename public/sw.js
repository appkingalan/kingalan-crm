/* KING ALAN AI OS – nhận thông báo đẩy khi CRM đang đóng + trang báo mất mạng khi mở app lúc không có Internet.
   Chỉ lưu đúng trang báo mất mạng, KHÔNG lưu trang CRM nào nên không bao giờ hiện dữ liệu cũ. */
const OFFLINE = 'ka-offline-1'; // sửa offline.html thì tăng số này
self.addEventListener('install', (e) => {
  self.skipWaiting();
  // Lưu không được (mạng chập chờn) vẫn cài tiếp để nhận thông báo đẩy
  e.waitUntil(caches.open(OFFLINE).then((c) => c.addAll(['/offline.html', '/assets/img/app/icon-192.png'])).catch(() => {}));
});
self.addEventListener('activate', (e) => e.waitUntil((async () => {
  await Promise.all((await caches.keys()).filter((k) => k.startsWith('ka-offline-') && k !== OFFLINE).map((k) => caches.delete(k)));
  await self.clients.claim();
})()));

self.addEventListener('fetch', (e) => {
  const r = e.request;
  if (r.method === 'GET' && r.mode === 'navigate') {
    e.respondWith(fetch(r).catch(async () => (await caches.match('/offline.html')) || Response.error()));
  } else if (new URL(r.url).pathname === '/assets/img/app/icon-192.png') { // logo trên trang báo mất mạng
    e.respondWith(fetch(r).catch(async () => (await caches.match('/assets/img/app/icon-192.png')) || Response.error()));
  }
});

self.addEventListener('push', (e) => {
  let d = {};
  try { d = e.data ? e.data.json() : {}; } catch (err) { /* nội dung hỏng: vẫn báo chung chung bên dưới */ }
  e.waitUntil((async () => {
    await self.registration.showNotification(d.title || 'KING ALAN AI OS', {
      body: d.body || 'Bạn có thông báo mới, bấm để xem.',
      icon: '/assets/img/app/icon-192.png',
      badge: '/assets/img/app/badge-96.png',
      tag: d.tag || 'ka',
      renotify: true,
      requireInteraction: !!d.keep, // việc mới được giao: giữ trên màn hình tới khi bấm
      vibrate: [180, 80, 180],
      data: { url: d.url || '/?p=thong-bao' },
    });
    // Báo máy chủ: điện thoại đã nhận (chat hiện "Đã nhận"). Lỗi mạng thì bỏ qua
    const got = fetch('/?p=hop-goi&nhan=1', { credentials: 'same-origin' }).catch(() => {});
    // Trang CRM đang mở thì cập nhật chuông ngay, không chờ lượt hỏi tiếp theo
    (await self.clients.matchAll({ type: 'window' })).forEach((c) => c.postMessage({ ka: 'thong-bao' }));
    await got;
  })());
});

self.addEventListener('notificationclick', (e) => {
  e.notification.close();
  const url = new URL((e.notification.data && e.notification.data.url) || '/', self.location.origin);
  if (url.origin !== self.location.origin) return;
  e.waitUntil((async () => {
    const open = await self.clients.matchAll({ type: 'window' });
    // Chỉ dùng lại tab khi đang ẩn: người dùng có thể đang gõ dở ở tab đang mở
    const idle = open.find((c) => c.visibilityState === 'hidden' && 'navigate' in c);
    if (idle) {
      try { const c = await idle.navigate(url.href); if (c) { await c.focus(); return; } } catch (err) { /* mở cửa sổ mới */ }
    }
    await self.clients.openWindow(url.href);
  })());
});
