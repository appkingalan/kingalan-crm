// Đo nhanh giao diện ở mọi cỡ màn hình (4K tới điện thoại 320px): thanh trên không tràn, trang không cuộn ngang, nội dung không bị bó hẹp.
// Chạy tay (cần Playwright, máy chủ đang chạy): node tests/screen-fit.js http://127.0.0.1:8080 hoang matkhau123
const { chromium } = require('playwright');
const [, , base = 'http://127.0.0.1:8080', user = 'hoang', pass = 'matkhau123'] = process.argv;
const PAGES = ['office', 'tong-quan', 'bao-cao', 'kinh-doanh', 'shopee', 'tiktok', 'du-an', 'ql&e=orders', 'ql&e=tasks', 'tai-chinh', 'kho', 'nhan-su', 'kol-koc', 'thuong-hieu', 'phong-live&tab=nguoi-live', 'studio-live', 'doi-mat-khau'];
const SIZES = [[3840, 2000], [2560, 1300], [2200, 900], [1920, 940], [1680, 900], [1536, 730], [1440, 780], [1366, 650], [1280, 640], [1190, 700], [1024, 700], [844, 390], [768, 1024], [600, 960], [430, 932], [390, 844], [360, 740], [320, 568]];
(async () => {
    const b = await chromium.launch(), p = await b.newPage();
    await p.goto(base + '/?p=login');
    await p.fill('[name=username]', user);
    await p.fill('[name=password]', pass);
    await Promise.all([p.waitForNavigation(), p.press('[name=password]', 'Enter')]);
    let bad = 0;
    for (const page of PAGES) {
        await p.goto(base + '/?p=' + page);
        for (const [width, height] of SIZES) {
            await p.setViewportSize({ width, height });
            await p.waitForTimeout(180);
            const err = await p.evaluate(() => {
                const o = [], t = document.querySelector('.topbar'), m = document.querySelector('.main');
                if (t.scrollWidth > t.clientWidth + 1) o.push('thanh trên tràn');
                if (t.getBoundingClientRect().right > innerWidth + 1 || document.querySelector('.user-chip').getBoundingClientRect().right > innerWidth + 1) o.push('nút tài khoản ngoài màn hình');
                if (m.scrollWidth > m.clientWidth + 1 && document.body.dataset.page !== 'office') o.push('nội dung tràn ngang ' + (m.scrollWidth - m.clientWidth));
                const w = Math.max(...[...m.children].map((e) => e.getBoundingClientRect().width));
                if (w < m.getBoundingClientRect().width * .8) o.push('nội dung bó hẹp');
                return o;
            });
            if (err.length) { bad++; console.log('LỖI', page, width + 'x' + height, err.join('; ')); }
        }
    }
    console.log(bad ? bad + ' lỗi' : 'ĐẠT ' + PAGES.length + ' trang x ' + SIZES.length + ' cỡ màn hình');
    await b.close();
    process.exit(bad ? 1 : 0);
})();
