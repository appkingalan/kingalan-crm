# Dữ liệu không bị sai âm thầm: số ≥ 1.000, mất dòng hàng khi có cảnh báo, bấm đúp, hai người sửa cùng lúc, tự duyệt đề xuất, trang lỗi.
# Chạy sau test_staff.py (đã có nhân viên thuy).
import sys, os, re, urllib.request, urllib.parse, urllib.error, http.cookiejar
sys.path.insert(0, os.path.dirname(os.path.abspath(__file__)))
from http_client import B, tok, bad
FAILS=[]
def ok(c,m):
    print(('OK  ' if c else 'FAIL'),m)
    if not c: FAILS.append(m)
class U:
    def __init__(s,u,pw):
        s.op=urllib.request.build_opener(urllib.request.HTTPCookieProcessor(http.cookiejar.CookieJar()))
        h=s.get('?p=login'); s.post('?p=login',{'username':u,'password':pw},h)
    def go(s,q,body=None):
        try: r=s.op.open(B+q,body); s.code=r.status
        except urllib.error.HTTPError as ex: r=ex; s.code=ex.code
        s.url=r.geturl(); return r.read().decode()
    def get(s,q): return s.go(q)
    def post(s,q,d,h=None):
        d=dict(d); d['_csrf']=tok(h or s.get('?p=huong-dan')); return s.go(q,urllib.parse.urlencode(d,doseq=True).encode())
    def rid(s): return re.search(r'[?&]id=(\d+)',s.url).group(1)
def val(h,n):
    m=re.search(r'name="'+re.escape(n)+r'"[^>]*? value="([^"]*)"',h); return m.group(1) if m else None
def flash(h): return ' '.join(re.findall(r'class="rec-flash[^>]*>.*?</svg>(.*?)</div>',h,re.S))
A=U('hoang','matkhau123'); T=U('thuy','thuypass123')

# 1. Sản phẩm + đơn 1.500 cái: mở ra lưu lại vẫn 1.500
h=A.post('?p=ql-save',{'e':'products','id':0,'sku':'ITG-1','name':'ITG sản phẩm','status':'Đang bán','price':'12.000','min_stock':'1.500'}); pid=A.rid()
h=A.get('?p=ql&e=products&id='+pid); ok(val(h,'min_stock')=='1.500','min stock shown 1.500')
A.post('?p=ql-save',{'e':'products','id':pid,'sku':'ITG-1','name':'ITG sản phẩm','status':'Đang bán','price':val(h,'price'),'min_stock':val(h,'min_stock')})
h=A.get('?p=ql&e=products&id='+pid); ok(val(h,'min_stock')=='1.500' and val(h,'price')=='12.000','re-save keeps 1.500: '+str(val(h,'min_stock')))
A.post('?p=ql-save',{'e':'customers','id':0,'name':'ITG khách','phone':'0912000111','status':'Đang hoạt động'}); cid=A.rid()
o={'e':'orders','id':0,'customer_id':cid,'order_date':'2026-12-20','status':'Mới','items[product_id][]':[pid],'items[qty][]':['1.500'],'items[price][]':['12.000']}
h=A.post('?p=ql-save',o); oid=A.rid(); ok('18.000.000' in h,'order 1.500 x 12.000 = 18.000.000')

# 2. Bấm đúp: gửi y hệt lần nữa => về đúng đơn cũ, không có đơn thứ hai
orders=lambda: set(re.findall(r'e=orders&amp;id=(\d+)',A.get('?p=ql&e=orders')))
n0=len(orders()); h=A.post('?p=ql-save',o); ok(A.rid()==oid,'double submit returns the same order')
ok(len(orders())==n0,'no second order created')

# 3. Có cảnh báo trùng đơn => bảng hàng đang nhập vẫn còn, bấm Lưu lần nữa thì lưu được
o2=dict(o,note='ITG lần hai'); h=A.post('?p=ql-save',o2)
ok('e=orders&new=1' in A.url and val(h,'items[qty][]')=='1.500' and val(h,'items[price][]')=='12.000' and re.search(r'<option value="'+pid+r'"[^>]*selected',h) is not None,'order lines survive a warning')
h=A.post('?p=ql-save',o2); ok('Đã lưu' in flash(h) and A.rid()!=oid,'second save after warning goes through')
h=A.post('?p=ql-save',{'e':'products','id':pid,'_ver':'999999999','sku':'ITG-1','name':'ITG sản phẩm','min_stock':'mười'}); ok('phải là số' in flash(h),'text in a number field is refused, not blanked')

# 4. Hai người mở cùng một khách: người lưu sau được báo trước
h1=A.get('?p=ql&e=customers&id='+cid); v=val(h1,'_ver')
A.post('?p=ql-save',{'e':'customers','id':0,'name':'ITG khách 2','phone':'0912000222','status':'Đang hoạt động','owner':'thuy'}); c2=A.rid()
h1=A.get('?p=ql&e=customers&id='+c2); v=val(h1,'_ver'); ok(v is not None and int(v)>0,'form carries record version')
h=T.post('?p=ql-save',{'e':'customers','id':c2,'_ver':v,'name':'ITG khách 2 sửa','phone':'0912000222','status':'Đang hoạt động','owner':'thuy'}); ok('Đã lưu' in flash(h),'staff edits first: '+flash(h))
d={'e':'customers','id':c2,'_ver':v,'name':'ITG khách 2 quản trị','phone':'0912000222','status':'Đang hoạt động','owner':'thuy'}
h=A.post('?p=ql-save',d); ok('vừa sửa mục này' in flash(h) and val(h,'name')=='ITG khách 2 quản trị','later save warned, typing kept')
d['_ver']=val(h,'_ver'); h=A.post('?p=ql-save',d); ok('Đã lưu' in flash(h),'second save overwrites on purpose')

# 5. Nhân viên không tự duyệt đề xuất của mình; có quyết định rồi thì không đổi nội dung
T.post('?p=ql-save',{'e':'approvals','id':0,'title':'ITG tự duyệt','kind':'Khác','amount':'5.000.000','approver':'thuy','level':'Cao'}); aid=T.rid()
T.post('?p=ql-duyet',{'id':aid,'decision':'Đã duyệt'}); ok(T.code==403,'self approval blocked: '+str(T.code))
h=A.post('?p=ql-duyet',{'id':aid,'decision':'Đã duyệt'}); ok('Đã duyệt' in h,'admin approves')
h=T.post('?p=ql-save',{'e':'approvals','id':aid,'title':'ITG tự duyệt','kind':'Khác','amount':'500.000.000','approver':'thuy','level':'Cao'}); ok('Đã lưu' not in flash(h),'amount locked after decision: '+flash(h)[:80])

# 5b. Đề xuất (lương, tạm ứng, khoản chi) của người khác: nhân viên không thấy ở danh sách, trang Phê duyệt, CSV, mở thẳng theo id
A.post('?p=ql-save',{'e':'approvals','id':0,'title':'ITG ứng lương mật','kind':'Khác','amount':'7.777.000','level':'Cao'}); sid=A.rid()
for q in ['ql&e=approvals','phe-duyet','ql-csv&e=approvals','ql&e=approvals&id='+sid,'tim&q=ITG+%E1%BB%A9ng']:
    h=T.get('?p='+q); ok(T.code in (200,403) and 'ITG ứng lương mật' not in h,'staff cannot see others\' proposal: '+q)
h=T.get('?p=ql&e=approvals'); ok('ITG tự duyệt' in h or T.code==403,'staff still sees own proposal')
h=A.get('?p=ql&e=approvals'); ok('ITG ứng lương mật' in h,'admin sees all')

# 6. Đường dẫn bậy không làm trang vỡ
for q in ['bang-diem&tuan=2026-13-45','so-quy&tu=2026-02-31&den=2026-99-99','cong-no-kh&id='+cid+'&tu=2026-13-01','ka-ai&agent[]=1','bao-mat&tab[]=x','quan-tri-chien-luoc&mau[]=x','ql&e=tickets&new=1&back[]=x']:
    h=A.get('?p='+q); ok(A.code in (200,404) and not bad(h),'?p='+q+' -> '+str(A.code))
# 7. Xuất CSV: có dấu vết, không để công thức Excel chạy
A.post('?p=ql-save',{'e':'customers','id':0,'name':'=1+1 ITG','phone':'0912000333','status':'Đang hoạt động'})
h=A.get('?p=ql-csv&e=customers&q=ITG'); ok("'=1+1 ITG" in h and 'ITG khách' in h,'csv is formula safe')
print('FAIL' if FAILS else 'ALL OK'); sys.exit(1 if FAILS else 0)
