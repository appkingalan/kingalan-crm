# Cấp tài khoản theo danh sách: đăng nhập bằng số điện thoại, lần đầu phải đổi mật khẩu, người đang dùng giữ mật khẩu cũ. (Tên và số đều là dữ liệu giả.)
import sys, os, re, urllib.request, urllib.parse, http.cookiejar
sys.path.insert(0, os.path.dirname(os.path.abspath(__file__)))
from http_client import *
FAILS=[]
def ok(c,m):
    print(('OK  ' if c else 'FAIL'),m)
    if not c: FAILS.append(m)
class Client:
    def __init__(s):
        s.op=urllib.request.build_opener(urllib.request.HTTPCookieProcessor(http.cookiejar.CookieJar()))
    def get(s,q=''):
        r=s.op.open(B+q); return r.read().decode(), r.geturl()
    def post(s,q,data,h):
        data=dict(data); data['_csrf']=tok(h)
        r=s.op.open(B+q,urllib.parse.urlencode(data).encode()); return r.read().decode(), r.geturl()
    def login(s,u,p):
        h,_=s.get('?p=login'); return s.post('?p=login',{'username':u,'password':p},h)
a=Client(); a.login('hoang','matkhau123')
h,_=a.get('?p=tai-khoan'); ok('Cấp theo danh sách' in h and not bad(h),'accounts page has bulk button')
T='CÔNG TY THỬ\t\t\t\t\t\nSTT\tHọ và tên\tSố CCCD\tSố điện thoại\tPhòng ban / Bộ phận\tChức danh\n' \
  '1\tNgười Thử Một\t099999999991\t900000101\tXưởng thử\tNhân viên\n2\tNgười Thử Hai\t099999999992\t0900 000 102\tCSKH\tNhân viên\n' \
  '3\tNgười Thử Ba\t\t\t\t\n4\tNgười Thử Bốn\t\t0900000101\tMedia\tNhân viên\nTỔNG CỘNG\t\t\t\t\t\n'
def bulk(text,pw,force=True):
    h,_=a.get('?p=tai-khoan&ds=1')
    p,_=a.post('?p=tai-khoan-danh-sach',{'op':'xem','text':text},h)
    d={'op':'luu','password':pw}
    if force: d['force']='1'
    r,_=a.post('?p=tai-khoan-danh-sach',d,p); return p,r
r,_=a.post('?p=tai-khoan-danh-sach',{'op':'xem','text':'linh tinh'},h); ok('Chưa đọc được danh sách' in r,'bad paste explained')
p,r=bulk(T,'123456')
ok('Tạo tài khoản mới' in p and '0900000101' in p and 'Chưa có số điện thoại' in p and 'Trùng số điện thoại' in p and not bad(p),'preview: leading zero restored, missing and duplicate phone flagged')
ok('099999999991' not in p,'ID card column ignored')
ok('Đã cấp 2 tài khoản' in r and '2 người mới' in r and not bad(r),'two accounts created')
c=Client(); r,u=c.login('+84 900 000 101','123456'); ok('mật khẩu ban đầu' in r,'phone login (+84 form), first password screen')
r,u=c.get('?p=cong-viec'); ok('doi-mat-khau' in u and 'mật khẩu ban đầu' in r,'other pages closed until password changed')
x,_=c.post('?p=doi-mat-khau',{'password':'123456','password_confirm':'123456'},r); ok('ít nhất 8' in x,'short password refused')
x,u=c.post('?p=doi-mat-khau',{'password':'matkhaurieng1','password_confirm':'matkhaurieng1'},r); ok('mật khẩu ban đầu' not in x and not bad(x),'enters after change')
r,u=c.get('?p=cong-viec'); ok('p=cong-viec' in u and not bad(r),'pages open')
r,_=Client().login('0900000101','123456'); ok('không đúng' in r,'initial password no longer works')
p,r=bulk(T,'123456'); ok('giữ mật khẩu cũ' in p and '1 người đã dùng CRM' in r and '0 người mới' in r,'second run keeps used account, no duplicate staff')
r,u=Client().login('0900000101','matkhaurieng1'); ok('name="password"' not in r,'own password kept')
bulk('Họ và tên\tSố điện thoại\nNgười Thử Hai\t0900000102','654321',False)
r,u=Client().login('0900000102','654321'); ok('name="password"' not in r and not bad(r),'no forced change when unticked')
try:
    h,_=c.get('?p=cong-viec'); r,_=c.post('?p=tai-khoan-danh-sach',{'op':'xem','text':T},h); ok('Xem trước' not in r and 'Cấp mật khẩu' not in r,'staff refused')
except urllib.error.HTTPError as ex: ok(ex.code==403,'staff refused')
if FAILS: print('FAILED',len(FAILS)); sys.exit(1)
print('STAFF ACCOUNTS OK')
