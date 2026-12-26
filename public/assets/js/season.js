/* Trang trí theo mùa: nguồn duy nhất quyết định HÔM NAY trang trí gì (giờ Việt Nam). Dùng chung cho Trung tâm điều hành và Khu thư giãn.
   Thêm / đổi ngày lễ thì sửa ở đây. Xem trước: ?mua=noel|nam-moi|tet|sale|none hoặc ?ngay=2027-02-06 */
(function (root) {
  'use strict';
  // mùng 1 Tết Nguyên Đán theo lịch Việt Nam (2030 lệch lịch Trung Quốc 1 ngày); phải khớp app/Office.php
  const TET = ['2027-02-06', '2028-01-26', '2029-02-13', '2030-02-02', '2031-01-23', '2032-02-11', '2033-01-31', '2034-02-19', '2035-02-08', '2036-01-28'];

  /** @returns {{y:number,m:number,d:number,kind:?string}} */
  function of(y, m, d) {
    const info = { y, m, d, kind: null };
    const today = Date.UTC(y, m - 1, d);
    // 14 ngày trước Tết đến hết mùng 10
    if (TET.some((t) => { const n = (today - Date.parse(t)) / 864e5; return n >= -14 && n <= 9; })) info.kind = 'tet';
    else if (m === 12 && d <= 25) info.kind = 'noel';                        // 1/12 đến hết 25/12
    else if ((m === 12 && d >= 26) || (m === 1 && d <= 3)) info.kind = 'nam-moi'; // 26/12 đến hết 3/1
    else if (m === d) info.kind = 'sale';                                    // ngày đôi của sàn: 2.2 … 11.11
    return info;
  }

  function vnToday() {
    const pp = Object.fromEntries(new Intl.DateTimeFormat('en-GB', { timeZone: 'Asia/Ho_Chi_Minh', year: 'numeric', month: '2-digit', day: '2-digit' }).formatToParts(new Date()).map((x) => [x.type, x.value]));
    return [+pp.year, +pp.month, +pp.day];
  }

  /** Mùa đang hiển thị, tính cả tham số xem trước trên địa chỉ. */
  function current() {
    const qs = new URLSearchParams(root.location ? root.location.search : '');
    const day = /^(\d{4})-(\d{2})-(\d{2})$/.exec(qs.get('ngay') || '');
    const s = of(...(day ? day.slice(1).map(Number) : vnToday()));
    const q = qs.get('mua');
    if (q) {
      s.kind = q === 'none' ? null : q;
      if (q === 'sale' && s.m !== s.d) { s.m = 11; s.d = 11; }
    }
    s.preview = !!(q || day);
    return s;
  }

  /** Màn hình mở qua đêm: sang mùa mới thì tự tải lại trang, đợi lúc không ai thao tác. */
  function autoRefresh() {
    const now = current();
    if (now.preview) return;
    const key = (s) => s.kind + (s.kind === 'sale' ? s.m : '');
    let last = Date.now();
    ['pointerdown', 'pointermove', 'keydown', 'wheel', 'touchstart'].forEach((ev) => root.addEventListener(ev, () => { last = Date.now(); }, { passive: true }));
    setInterval(() => {
      if (key(current()) !== key(now) && Date.now() - last > 120000 && navigator.onLine) root.location.reload();
    }, 60000);
  }

  root.KASeason = { of, current, autoRefresh };
  if (typeof module !== 'undefined') module.exports = root.KASeason;
})(typeof window !== 'undefined' ? window : globalThis);
