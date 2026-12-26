/* KING ALAN AI OS – nhận thông báo đẩy khi CRM đang đóng. Không lưu trang nào vào bộ nhớ đệm nên không bao giờ hiện dữ liệu cũ. */
self.addEventListener('install', () => self.skipWaiting());
self.addEventListener('activate', (e) => e.waitUntil(self.clients.claim()));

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
    // Trang CRM đang mở thì cập nhật chuông ngay, không chờ lượt hỏi tiếp theo
    (await self.clients.matchAll({ type: 'window' })).forEach((c) => c.postMessage({ ka: 'thong-bao' }));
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
