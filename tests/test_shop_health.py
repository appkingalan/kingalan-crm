# Trang Tình trạng tài khoản shop Shopee (chạy sau test_shop_health.php, dùng máy chủ giả Shopee).
import sys, os
sys.path.insert(0, os.path.dirname(os.path.abspath(__file__)))
from http_client import *
FAILS=[]
def ok(c,m):
    print(('OK  ' if c else 'FAIL'),m)
    if not c: FAILS.append(m)
cj.clear(); h=get('?p=login'); post('?p=login',{'username':'hoang','password':'matkhau123'},h)
h=get('?p=tmdt'); ok(h.count('?p=tinh-trang-shop')>=2 and not bad(h),'menu and card under TMĐT')
h=get('?p=tinh-trang-shop&shop=780')
ok('Shop sức khoẻ' in h and 'Cần cải thiện' in h and '12,5%' in h and 'Chưa đạt' in h and not bad(h),'metrics')
ok('Bông cần sửa' in h and 'SOTRE1' in h and 'Không được tham gia chương trình khuyến mãi' in h,'lists')
h2=get('?p=tinh-trang-shop&shop=781'); ok('Account Health' in h2 and not bad(h2),'permission steps')
h2=get('?p=tinh-trang-shop&shop=782'); ok('Shopee chưa trả về điểm phạt' in h2 and 'Quý này shop chưa bị' not in h2 and not bad(h2),'missing part explained')
r,u=post('?p=tinh-trang-shop-tai',{'shop':'780'},h); ok('Đã cập nhật' in r and 'shop=780' in u and not bad(r),'refresh button')
print('FAIL' if FAILS else 'ALL OK'); sys.exit(1 if FAILS else 0)
