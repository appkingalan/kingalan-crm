# Kiểm thử nút "Lấy SKU từ TikTok Shop" trên Sản phẩm / SKU. Chạy sau seed_tiktok.php + test_tiktok_ads.py.
import sys, os, re, subprocess
sys.path.insert(0, os.path.dirname(os.path.abspath(__file__)))
from http_client import *
FAILS=[]
def ok(c,m):
    print(('OK  ' if c else 'FAIL'),m)
    if not c: FAILS.append(m)
subprocess.run(['php',os.path.join(os.path.dirname(os.path.abspath(__file__)),'seed_sp_tiktok.php')],check=True)
def login(u,p):
    cj.clear(); h=get('?p=login'); post('?p=login',{'username':u,'password':p},h)
login('hoang','matkhau123')
h=get('?p=ql&e=products'); ok('Lấy SKU từ TikTok Shop' in h and not bad(h),'button on products list')
r,u=post('?p=sp-tiktok',{},h)
ok('thêm mới 4 sản phẩm, cập nhật 3 sản phẩm có sẵn' in r and '0 SKU đã có đủ' in r,'import counts (new B, K5, SRM-100, SRM-200; QP-COMBO linked; A/C get missing price)')
r,u=post('?p=sp-tiktok',{},r); ok('thêm mới 0 sản phẩm, cập nhật 0' in r,'second run creates no duplicates')
h=get('?p=ql&e=products&q=SKU-B'); ok('Kem chống nắng UmiSun' in h,'new product listed')
m=re.search(r'href="/\?p=ql&amp;e=products&amp;id=(\d+)&amp;',h); pid=m.group(1) if m else '0'
f=get('?p=ql&e=products&id='+pid)
ok('name="cost" value=""' in f or re.search(r'name="cost"[^>]*value=""',f) is not None,'cost left empty')
ok(re.search(r'name="price"[^>]*value="200[.,]?000"',f) is not None,'retail price from TikTok')
ok(re.search(r'name="tiktok_sku"[^>]*value="SKU-B"',f) is not None,'tiktok sku filled')
h=get('?p=ql&e=products&q=K5'); ok('Mặt nạ ngủ ALAN Farm' in h,'empty seller_sku uses TikTok SKU id')
h=get('?p=ql&e=products&q=SRM'); ok('Sữa rửa mặt 100ml – SRM-100' in h and 'Sữa rửa mặt 200ml – SRM-200' in h and 'Ngừng' in h,'variants named, deactivated = Ngừng')
h=get('?p=ql&e=products&q=OLD-1'); ok('Hàng đã xoá' not in h,'deleted TikTok SKU skipped')
h=get('?p=ql&e=products&q=QP-COMBO'); ok('Combo mini (tự nhập)' in h and 'Combo Q.P' not in h,'own product not renamed')
m=re.search(r'href="/\?p=ql&amp;e=products&amp;id=(\d+)&amp;',h); f=get('?p=ql&e=products&id='+(m.group(1) if m else '0'))
ok(re.search(r'name="cost"[^>]*value="70[.,]?000"',f) is not None and re.search(r'name="tiktok_sku"[^>]*value="QP-COMBO"',f) is not None,'own cost kept, tiktok sku linked')
h=get('?p=nhat-ky&e=products'); ok('từ TikTok Shop' in h,'activity log')
# GET không làm gì; nhân viên không có phân hệ kho thì bị chặn
r=get('?p=sp-tiktok'); ok('Sản phẩm / SKU' in r,'GET just redirects')
print('FAILS:',len(FAILS))
sys.exit(1 if FAILS else 0)
