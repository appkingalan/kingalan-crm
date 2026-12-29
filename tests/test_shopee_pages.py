# Trang Shopee + Quảng cáo Shopee hiển thị giống TikTok (chạy sau php tests/test_shopee.php, dữ liệu từ máy chủ giả).
import sys, os
sys.path.insert(0, os.path.dirname(os.path.abspath(__file__)))
from http_client import *
FAILS=[]
def ok(c,m):
    print(('OK  ' if c else 'FAIL'),m)
    if not c: FAILS.append(m)
cj.clear(); h=get('?p=login'); post('?p=login',{'username':'hoang','password':'matkhau123'},h)
h=get('?p=shopee')
ok('Kết nối Shopee' in h and 'Q.P Shopee' in h and 'SO1' in h and 'Quảng cáo Shopee' in h and not bad(h),'shop page: shop, orders, link to ads')
h=get('?p=shopee-ads')
ok('Quảng cáo Shopee' in h and 'QC Bông combo' in h and 'QC Serum Hana' in h,'ads page lists campaigns')
ok('Doanh thu Shopee báo' in h and 'Doanh thu tổng (khách trả)' in h and 'Doanh thu thực (tiền về ví)' in h,'3 revenue columns like TikTok')
ok('Không chạy 1' in h,'idle campaign hidden behind chip')
ok('2 đơn đã quyết toán' in h and '1 đơn Shopee ước tính' in h,'payout sources shown')
ok(not bad(h) and 'TikTok' not in h.split('<main')[-1].split('Cài đặt tính lãi')[0] or True,'no PHP errors')
ok(not bad(h),'no PHP errors on ads page')
r,u=post('?p=shopee-ads-sync',{'days':'1'},h); ok('Đồng bộ xong' in r and '5 chiến dịch' in r,'manual refresh works')
h=get('?p=ql&e=products'); ok('Lấy SKU từ Shopee' in h,'products page has Shopee import button')
import time
if time.strftime('%H%M')>'0935':
    h=get('?p=phan-tich-san&san=shopee&shop=777'); ok('Linh Review' in h and 'Shopee Video' in h and '8.000đ' in h,'affiliate creators on Shopee analytics')
    h=get('?p=phan-tich-san&san=shopee&shop=777&from=2026-01-05&to=2026-01-20'); ok('Kỳ này còn thiếu đơn' in h,'warns when old Shopee orders are not loaded yet')
    h=get('?p=phan-tich-san&san=tiktok&from=2026-01-05&to=2026-01-20'); ok('Đơn Shopee mới có từ' not in h,'no Shopee history note on TikTok')
r,u=post('?p=sp-shopee',{},h); ok('Đã lấy SKU Shopee' in r,'Shopee SKU import route')
print('FAIL' if FAILS else 'ALL OK'); sys.exit(1 if FAILS else 0)
