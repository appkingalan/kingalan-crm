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
ok('thêm mới 7 sản phẩm, cập nhật 3 sản phẩm có sẵn' in r and '1 SKU đã có đủ' in r,'import counts (new B, K5, SRM-100, SRM-200; QP-COMBO linked; A/C get missing price)')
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
# Giá vốn theo quy cách: mặc định 13.000đ/gói, 23.000đ/hộp, tự áp khi lấy SKU
def cost_of(q):
    h=get('?p=ql&e=products&q='+q); m=re.search(r'href="/\?p=ql&amp;e=products&amp;id=(\d+)&amp;',h)
    f=get('?p=ql&e=products&id='+(m.group(1) if m else '0')); m=re.search(r'name="cost"[^>]*value="([^"]*)"',f); return m.group(1) if m else None
ok(cost_of('BTT-G1')=='13.000' and cost_of('BTT-C4')=='52.000','auto cost: 1 gói from order item model, combo 4 gói x13k')
ok(cost_of('SRM-100')=='','non-cotton product left empty')
h=get('?p=ql&e=products'); ok('Giá vốn tự tính theo quy cách' in h and 'Phân loại TikTok' in h and 'Combo 4 gói' in h,'cost rule panel with preview')
r,u=post('?p=gia-von-quy-cach',{'scope':'bông tẩy trang','unit[]':['gói','hộp',''],'unit_cost[]':['15.000','23.000','']},h)
ok('Điền giá vốn cho 2 SKU' in r and cost_of('BTT-C4')=='60.000','new unit cost re-applied to auto-filled SKUs')
# giá sửa tay được giữ
h=get('?p=ql&e=products&q=BTT-G1'); pid=re.search(r'href="/\?p=ql&amp;e=products&amp;id=(\d+)&amp;',h).group(1)
f=get('?p=ql&e=products&id='+pid)
data={k:v for k,v in re.findall(r'<input[^>]*name="([a-z_]+)"[^>]*value="([^"]*)"',f)}
data.update({'e':'products','id':pid,'name':'Bông Tẩy Trang Quốc Dân','cost':'11.000','status':'Đang bán'})
r,u=post('?p=ql-save',data,f)
r,u=post('?p=gia-von-quy-cach',{'scope':'bông tẩy trang','unit[]':['gói','hộp'],'unit_cost[]':['14.000','23.000']},get('?p=ql&e=products'))
ok(cost_of('BTT-G1')=='11.000' and cost_of('BTT-C4')=='56.000' and 'giữ nguyên 1 SKU' in r,'manual cost kept, auto ones updated')
ok(cost_of('DUP-1')=='23.000','2in1 box auto cost 23k (multi-product cost table)')
h=get('?p=ql&e=products'); ok('name="ckey[]"' in h and 'nước tẩy trang' in h and 'giấy thấm dầu' in h,'cost table lists product types')
r,u=post('?p=gia-von-quy-cach',{'ckey[]':['bông tẩy trang','bông tẩy trang','hộp 2in1','sữa rửa mặt'],'unit[]':['gói','hộp','hộp','chai'],'unit_cost[]':['14.000','23.000','23.000','40.000']},h)
ok(cost_of('SRM-100')=='40.000' and cost_of('BTT-C4')=='56.000' and cost_of('BTT-G1')=='11.000','new product type added from the table, manual cost kept')
h=get('?p=ql&e=products&q=DUP-1'); ok('HỘP 510 MIẾNG 2IN1' in h and 'BKLIVE' not in h and 'Đang bán' in h,'same SKU in 2 listings: active listing wins (name + status)')
# Tin đang bán bị tắt trên TikTok => Ngừng; bật lại => Đang bán
php=lambda code: subprocess.run(['php','-r',"require 'app/bootstrap.php'; "+code],capture_output=True,text=True)
php("TikTokShop::db()->exec(\"UPDATE tiktok_products SET product_status='SELLER_DEACTIVATED' WHERE sku_id='K13'\");")
h=get('?p=ql&e=products'); r,u=post('?p=sp-tiktok',{},h); ok('cập nhật trạng thái 1 sản phẩm' in r,'status follows TikTok (off)')
h=get('?p=ql&e=products&q=DUP-1'); ok('Ngừng' in h,'now Ngừng')
php("TikTokShop::db()->exec(\"UPDATE tiktok_products SET product_status='ACTIVATE' WHERE sku_id='K13'\");")
r,u=post('?p=sp-tiktok',{},h); h=get('?p=ql&e=products&q=DUP-1'); ok('Đang bán' in h,'back to Đang bán')
h=get('?p=ql&e=products&q=BTT-C4'); ok('Bán 30 ngày (các sàn)' in h and '258.000' in h,'per-SKU 30-day sales (cancelled excluded)')
h=get('?p=thuong-hieu&kp=30d'); ok('BTT-C4' in h and 'skr-ch tt' in h and h.index('skr-rank') < h.index('BTT-C4') and not bad(h),'sku ranking includes TikTok sales')
h=get('?p=thuong-hieu&kp=30d&ks=sl'); ok('BTT-C4' in h and not bad(h),'sku ranking by units')
h=get('?p=thuong-hieu&kp=30d&kq=btt-c4'); sk=h[h.index('id="xep-hang-sku"'):h.index('class="tabs"')]; ok('BTT-C4' in sk and 'BTT-G1' not in sk,'sku ranking search')
h=get('?p=thuong-hieu&tab=sku'); h=h[h.index('class="tabs"'):]; ok('pchip on' in h and 'SRM-100' in h and 'SRM-200' not in h and not bad(h),'SKU tab shows Đang bán by default')
h=get('?p=thuong-hieu&tab=sku&tt=Ng%E1%BB%ABng'); h=h[h.index('class="tabs"'):]; ok('SRM-200' in h and 'SRM-100' not in h,'status tag filter')
h=get('?p=thuong-hieu&tab=sku&tt=all'); h=h[h.index('class="tabs"'):]; ok('SRM-200' in h and 'SRM-100' in h,'all tag')
# GET không làm gì; nhân viên không có phân hệ kho thì bị chặn
r=get('?p=sp-tiktok'); ok('Sản phẩm / SKU' in r,'GET just redirects')
print('FAILS:',len(FAILS))
sys.exit(1 if FAILS else 0)
