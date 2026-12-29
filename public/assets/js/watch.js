// Báo về máy chủ lỗi trang và trang tải quá lâu để biết lỗi trước khi nhân viên phải nhắn.
(() => {
    const url = document.currentScript.dataset.url, token = document.querySelector('meta[name="csrf-token"]')?.content;
    const q = new URLSearchParams(location.search), page = [q.get('p') || 'office', q.get('e')].filter(Boolean).join(' ');
    const seen = new Set();
    const send = (loai, loi) => {
        if (!token || seen.has(loi) || seen.size > 4) return;
        seen.add(loi);
        fetch(url, { method: 'POST', keepalive: true, headers: { 'X-CSRF-Token': token }, body: new URLSearchParams({ loai, loi, trang: page }) }).catch(() => {});
    };
    const at = (f, l) => (f ? ' @ ' + String(f).split('?')[0].split('/').pop() + ':' + (l || 0) : '');
    addEventListener('error', (e) => {
        // Chỉ lỗi của CRM, bỏ lỗi do tiện ích trình duyệt chèn vào
        if (e.message && !e.message.startsWith('ResizeObserver') && e.filename && e.filename.startsWith(location.origin)) send('loi', e.message.slice(0, 120) + at(e.filename, e.lineno));
    });
    addEventListener('unhandledrejection', (e) => {
        const r = e.reason, where = String(r?.stack || '');
        if (r instanceof Error && r.name !== 'AbortError' && where.includes(location.origin) && !/fetch|network|load failed|transition/i.test(r.message)) send('loi', (r.name + ' ' + r.message).slice(0, 120));
    });
    addEventListener('load', () => setTimeout(() => {
        const n = performance.getEntriesByType('navigation')[0];
        // Tính từ lúc bắt đầu tải trang này: lượt đồng bộ bấm tay (chuyển trang sau vài chục giây) không phải trang chậm
        const ms = n ? n.domContentLoadedEventEnd - n.fetchStart : 0;
        if (n && n.type !== 'back_forward' && ms > 5000 && document.visibilityState === 'visible') {
            send('cham', 'hiện sau ' + (ms / 1000).toFixed(1) + 's, máy chủ ' + ((n.responseStart - n.requestStart) / 1000).toFixed(1) + 's');
        }
    }, 0));
})();
