# Trang Phân tích từng sàn (chạy sau tests/test_market_analytics.php).
import sys, os, re, datetime
sys.path.insert(0, os.path.dirname(os.path.abspath(__file__)))
from http_client import *
FAILS=[]
def ok(c,m):
    print(('OK  ' if c else 'FAIL'),m)
    if not c: FAILS.append(m)
cj.clear(); h=get('?p=login'); post('?p=login',{'username':'hoang','password':'matkhau123'},h)
h=get('?p=tong-quan'); ok('p=phan-tich-san&amp;san=tiktok' in h and 'p=phan-tich-san&amp;san=shopee' in h and not bad(h),'platforms on the overview open the analytics page')
d=(datetime.date.today()-datetime.timedelta(days=3)).isoformat(); b=(datetime.date.today()-datetime.timedelta(days=4)).isoformat()
u='?p=phan-tich-san&san=tiktok&shop=PA&from=%s&to=%s'
h=get(u%(d,d))
ok('510.000đ' in h and 'Số thực CRM tính' in h and '40.000đ' in h and 'Liên kết · LIVE' in h and '1.000.000đ' in h and not bad(h),'day view: Seller Center numbers, real numbers, sources, content')
h=get(u%(b,d)); ok('610.000đ' in h and 'Từng ngày' in h and not bad(h),'range view')
h=get('?p=phan-tich-san&san=tiktok&shop=PN'); ok('data.shop_analytics.public.read' in h and not bad(h),'missing permission explained, no invented numbers')
h=get('?p=phan-tich-san&san=shopee&shop=779&from=%s&to=%s'%(d,d)); ok('120.000đ' in h and 'Phân tích GMV' not in h and not bad(h),'Shopee separate')
ok(not bad(get('?p=phan-tich-san&san[]=x&from=abc&to[]=2099-01-01&shop[]=1')),'bad parameters ignored')
c=get('?p=phan-tich-san-csv&san=tiktok&shop=PA&from=%s&to=%s'%(b,d)); ok('GMV (gồm đơn huỷ)' in c and d+',510000,6,5,4,1,100000,350000' in c,'CSV export')
ok('Phân tích Shop phân tích' in get('?p=nhat-ky'),'export logged')
print('FAIL' if FAILS else 'ALL OK'); sys.exit(1 if FAILS else 0)
