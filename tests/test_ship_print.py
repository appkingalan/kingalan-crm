# Trang In đơn sàn (chạy sau tests/test_ship_print.php).
import sys, os, re, json
sys.path.insert(0, os.path.dirname(os.path.abspath(__file__)))
from http_client import *
FAILS=[]
def ok(c,m):
    print(('OK  ' if c else 'FAIL'),m)
    if not c: FAILS.append(m)
cj.clear(); h=get('?p=login'); post('?p=login',{'username':'hoang','password':'matkhau123'},h)
h=get('?p=tong-quan'); ok('Mở trang in đơn' in h and 'p=in-don-san' in h and not bad(h),'strip on the overview and menu item')
B='?p=in-don-san&shop=tiktok%3AIN'
h=get(B+'&tt=cho'); ok('Kho Bình Tân (' in h and 'Kho Hà Nội (' in h and 'giống nhau' in h and 'Khách xin huỷ' in h and 'Giao giờ hành chính' in h and 'Quá hạn' in h and not bad(h),'groups, warehouses, flags')
n=lambda t: len(re.findall(r'data-shp-u ',t))
w=get(B+'&tt=cho&kho=Kho+H%C3%A0+N%E1%BB%99i'); ok(n(w)==2 and 'tiktok:IN|PK4' in w and 'tiktok:IN|PK2' not in w,'warehouse filter')
ok(n(get(B+'&tt=cho&q=IN3'))==1 and 'Không có đơn nào khớp' in get(B+'&tt=cho&q=zzz'),'search')
i=get(B+'&tt=in'); ok('tiktok:IN|PK7' in i and 'IN7 + IN8' in i and 'Đơn gộp' in i and n(get(B+'&tt=in&loai=mot'))==0 and n(get(B+'&tt=in&loai=nhieu'))==1 and not bad(i),'arranged tab, combined order, one-product filter')
ok('Fulfillment Basic' in h,'permission steps while a shop lacks it')
ok(not bad(get('?p=in-don-san&tt[]=x&shop[]=1&kho[]=2&q[]=3&loai=zz')),'bad parameters ignored')
K=json.dumps(['tiktok:IN|PK7'])
def raw(p,d):
    d=dict(d,_csrf=tok(i))
    try: r=op.open(B_+p,urllib.parse.urlencode(d).encode())
    except urllib.error.HTTPError as e: r=e
    return r.status, r.read()
import urllib.error; B_=os.environ.get('BASE_URL','http://127.0.0.1:8080/')
s,b=raw('?p=in-don-san-nhan',{'keys':K,'loai':'SHIPPING_LABEL','kho_giay':'A6'}); ok(s==200 and b.startswith(b'%PDF') and b'(PK7)' in b,'label through the CRM')
s,b=raw('?p=in-don-san-nhan',{'keys':json.dumps(['tiktok:IX|PX1'])}); ok(s==422 and json.loads(b)['scope'] is True,'missing permission stops the batch')
s,b=raw('?p=in-don-san-da-in',{'keys':K,'on':'1'}); ok(s==200 and json.loads(b)['n']==1 and 'tiktok:IN|PK7' not in get(B+'&tt=in') and 'Đã in ' in get(B+'&tt=in&in=roi'),'printed orders move to Đã in')
p,_=post('?p=in-don-san-nhat',{'keys':json.dumps(['tiktok:IN|PK2','tiktok:IN|PK4','tiktok:IN|PK7'])},h); ok('Phiếu nhặt hàng' in p and 'Kho Hà Nội: cần lấy' in p and 'IN7, IN8' in p and not bad(p),'pick list')
ok('In nhãn đơn sàn' in get('?p=nhat-ky'),'activity log')
s,b=raw('?p=in-don-san-giao',{'keys':json.dumps(['tiktok:IN|PK7'])}); ok(s==200 and json.loads(b)['ok']==[],'already arranged is not sent again')
print('FAIL' if FAILS else 'ALL OK'); sys.exit(1 if FAILS else 0)
