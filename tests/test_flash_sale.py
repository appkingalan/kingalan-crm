# Trang Flash sale & chương trình sàn (chạy sau test_flash_sale.php, dùng máy chủ giả TikTok / Shopee).
import sys, os, time, datetime
sys.path.insert(0, os.path.dirname(os.path.abspath(__file__)))
from http_client import *
FAILS=[]
def ok(c,m):
    print(('OK  ' if c else 'FAIL'),m)
    if not c: FAILS.append(m)
cj.clear(); h=get('?p=login'); post('?p=login',{'username':'hoang','password':'matkhau123'},h)
h=get('?p=flash-sale&shop=tiktok:FL')
ok('Đợt 1' in h and 'Đã dừng' in h and 'Tạo flash sale' in h and not bad(h),'list page')
ok('Cổng CFV A' in h and 'Hạn đăng ký' in h,'platform campaigns listed')
h=get('?p=flash-sale&shop=tiktok:FN'); ok('Manage API' in h and 'tao=1' not in h and not bad(h),'missing permission guide')
h=get('?p=flash-sale&shop=tiktok:FL&tao=1'); ok('Combo 2' in h and 'data-fs-price' in h and not bad(h),'create form')
b=datetime.datetime.now()+datetime.timedelta(hours=3); f='%Y-%m-%dT%H:%M'
d={'shop':'tiktok:FL','title':'Đợt web','begin':b.strftime(f),'end':(b+datetime.timedelta(hours=5)).strftime(f),'sku[]':'1:11','price[1:11]':'60.000'}
r,u=post('?p=flash-sale-tao',d,h); ok('thấp hơn giá đang bán' in r and 'value="60.000"' in r and 'Đợt web' in r,'error keeps the form')
d['price[1:11]']='39.000'
r,u=post('?p=flash-sale-tao',d,h); ok('Đã tạo flash sale' in r and '39.000' in r and 'Sắp chạy' in r and not bad(r),'created from web')
m=re.search(r'chep=(\d+)',r); h2=get('?p=flash-sale&shop=tiktok:FL&tao=1&chep='+m.group(1)); ok('value="39000"' in h2,'copy a past flash sale')
m=re.search(r'flash-sale-dung.*?name="id" value="(\d+)"',r,re.S)
r,u=post('?p=flash-sale-dung',{'shop':'tiktok:FL','id':m.group(1)},r); ok('Đã dừng flash sale' in r,'stopped from web')
h=get('?p=flash-sale&shop=shopee:777&tao=1'); ok('12:00 - 18:00' in h and '18:00 - 21:00' in h and 'Điều kiện của Shopee' in h and not bad(h),'Shopee slot form')
r,u=post('?p=flash-sale-tao',{'shop':'shopee:777','slot[]':'5002','sku[]':'101:1011','price[101:1011]':'70.000','qty[101:1011]':'10'},h); ok('Đã tạo flash sale' in r and '18:00' in r and not bad(r),'Shopee created from web')
t=open(os.path.join(os.path.dirname(os.path.abspath(__file__)),'fixtures/tiktok-chien-dich.txt'),encoding='utf8').read()
r,u=post('?p=flash-sale-ct',{'shop':'tiktok:FL','text':t}); ok('Đã cập nhật 6 chiến dịch' in r,'paste campaigns')
print('FAIL' if FAILS else 'ALL OK'); sys.exit(1 if FAILS else 0)
