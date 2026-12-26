# Kiểm thử phân quyền nhân viên: kích hoạt qua link mời, chặn phân hệ không được cấp, quyền sửa/xoá.
# Chạy sau test_business.py.
import sys, os, re
sys.path.insert(0, os.path.dirname(os.path.abspath(__file__)))
from http_client import *
FAILS=[]
def ok(c,m):
    print(('OK  ' if c else 'FAIL'),m)
    if not c: FAILS.append(m)
inv=open(os.path.join(os.environ.get('TMPDIR','/tmp'),'ka_invite.txt')).read().split('/?',1)[1]
inv='?'+inv
h=get(inv); ok('Đặt mật khẩu' in h,'invite page')
t=re.search(r'name="t" value="([^"]+)"',h).group(1)
r,u=post('?p=kich-hoat',{'t':t,'password':'thuypass123','password_confirm':'thuypass123'},h)
ok('Văn phòng' in r or u.endswith('/'),'activated+logged in')
h=get('?p=ung-dung'); ok('data-noperm' in h and 'href="/?p=nhan-su"' not in h and 'href="/?p=tmdt"' in h,'apps grid locks modules staff cannot open')
h=get('?p=huong-dan'); ok('href="/?p=ql&amp;e=employees"' not in h,'guide links to locked entities are disabled')
h=get('?p=office'); ok('group-brand" href="/"' in h,'brand link goes to office when no dashboard permission')
dock=re.search(r'<nav class="dock".*?</nav>',h,re.S).group(0)
ok('dock-strong" href="/?p=cham-cong"' in dock and 'Giao việc' not in dock,'staff dock shows bold Chấm công instead of Giao việc')
h=get('?p=thong-bao'); ok('giao việc cho bạn' in h,'staff got assign notification')
for p,expect in [('tai-chinh',403),('kinh-doanh',200),('nhan-su',403),('tai-khoan',403),('ql&e=transactions',403),('cong-viec',200)]:
    try: op.open(B+'?p='+p); code=200
    except Exception as ex: code=getattr(ex,'code',0)
    ok(code==expect,f'{p} -> {code}')
h=get('?p=tong-quan') if False else None
h=get('?p=cong-viec'); ok('Tài chính' not in re.search(r'<aside class="sidebar".*?</aside>',h,re.S).group(0),'sidebar hides finance')
# staff cannot delete others' task
h=get('?p=ql&e=tasks'); tid=re.search(r'e=tasks&amp;id=(\d+)',h).group(1)
h=get('?p=ql&e=tasks&id='+tid); ok('Xoá công việc' not in h,'no delete for assigned task')
r,u=post('?p=ql-save',{'e':'tasks','id':tid,'title':'Chuẩn bị flash sale 12.12','assignee':'thuy','status':'Đang làm','priority':'Cao','progress':'50'},h); ok('Đã lưu' in r,'assignee can update')

sys.exit(1 if FAILS else 0)
