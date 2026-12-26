# Trang Quản lý sản phẩm trên sàn (chạy sau tests/test_market_products.php).
import sys, os, re
sys.path.insert(0, os.path.dirname(os.path.abspath(__file__)))
from http_client import *
FAILS=[]
def ok(c,m):
    print(('OK  ' if c else 'FAIL'),m)
    if not c: FAILS.append(m)
cj.clear(); h=get('?p=login'); post('?p=login',{'username':'hoang','password':'matkhau123'},h)
h=get('?p=thuong-hieu'); ok('san-pham-san' in h and not bad(h),'link on brand page')
B='san=tiktok&shop=MP'
h=get('?p=san-pham-san&'+B)
ok('Bông quản lý' in h and '11 món bán ra' in h and '865.000' in h and '312.000' in h and '12.000' in h and 'Serum bị gỡ' not in h and not bad(h),'TikTok list like Seller Center')
h2=get('?p=san-pham-san&'+B+'&tt=warn'); ok('Serum bị gỡ' in h2 and 'Bị sàn gỡ' in h2 and 'Bông quản lý' not in h2,'needs-attention tab')
ok('Bông quản lý' in get('?p=san-pham-san&'+B+'&q=mp-b') and 'Không có sản phẩm nào khớp' in get('?p=san-pham-san&'+B+'&q=zzz'),'search by SKU')
ok('Product Edit' not in h and 'Analytics' in get('?p=san-pham-san&san=tiktok&shop=MN'),'permission steps only when missing')
d={'shop_key':'tiktok:MP','product_id':'9001','back':B,'stock[91]':'33','old_stock[91]':'20','price[91]':'95.000','old_price[91]':'95000'}
r,u=post('?p=san-pham-san-luu',d,h); ok('Đã cập nhật lên sàn' in r and '20 → 33' in r and 'shop=MP' in u,'edit stock, keeps filter')
r,u=post('?p=san-pham-san-luu',dict(d,**{'stock[91]':'20'}),h); ok('Chưa có ô nào thay đổi' in r,'no change')
ok('Sửa tồn / giá trên sàn' in get('?p=nhat-ky'),'activity log')
h=get('?p=san-pham-san&san=shopee&shop=778'); ok('9.100' in h and '4,9★' in h and 'Bông quản lý' not in h and not bad(h),'Shopee separate')
print('FAIL' if FAILS else 'ALL OK'); sys.exit(1 if FAILS else 0)
