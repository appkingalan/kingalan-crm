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
h=get('?p=ung-dung'); ok('href="/?p=tai-chinh"' in h and 'href="/?p=nhan-su"' in h and 'href="/?p=tmdt"' in h,'apps grid opens every module for viewing')
h=get('?p=huong-dan'); ok('href="/?p=ql&amp;e=employees"' in h,'guide links to viewable lists work')
h=get('?p=office'); ok('group-brand" href="/?p=tong-quan"' in h,'brand link opens the dashboard like the owner')
dock=re.search(r'<nav class="dock".*?</nav>',h,re.S).group(0)
ok('dock-strong" href="/?p=cham-cong"' in dock and 'Giao việc' not in dock,'staff dock shows bold Chấm công instead of Giao việc')
h=get('?p=thong-bao'); ok('giao việc cho bạn' in h,'staff got assign notification')
for p,expect in [('tai-chinh',200),('kinh-doanh',200),('nhan-su',200),('tai-khoan',200),('ql&e=transactions',200),('ql&e=transactions&new=1',403),('tiktok-check',403),('cong-viec',200)]:
    try: op.open(B+'?p='+p); code=200
    except Exception as ex: code=getattr(ex,'code',0)
    ok(code==expect,f'{p} -> {code}')
h=get('?p=tong-quan') if False else None
h=get('?p=cong-viec'); ok('Tài chính' in re.search(r'<aside class="sidebar".*?</aside>',h,re.S).group(0),'sidebar shows finance')
# staff cannot delete others' task
h=get('?p=ql&e=tasks'); tid=re.search(r'e=tasks&amp;id=(\d+)',h).group(1)
h=get('?p=ql&e=tasks&id='+tid); ok('Xoá công việc' not in h,'no delete for assigned task')
r,u=post('?p=ql-save',{'e':'tasks','id':tid,'title':'Chuẩn bị flash sale 12.12','assignee':'thuy','status':'Đang làm','priority':'Cao','progress':'50'},h); ok('Đã lưu' in r,'assignee can update')

# Kịch bản & ý tưởng: ai cũng viết, gửi được dù không có phân hệ Marketing; hiện tên người viết; không sửa được bài người khác
h=get('?p=ql&e=contents&stage=%C3%9D+t%C6%B0%E1%BB%9Fng'); ok('Viết kịch bản / nội dung' in h and 'Người viết' in h,'staff opens ideas & scripts')
oid=re.search(r'e=contents&amp;id=(\d+)',get('?p=ql&e=contents&q=Video+review+serum')).group(1)
h=get('?p=ql&e=contents&id='+oid); ok('Bạn chỉ xem được mục này' in h and 'Xoá nội dung' not in h,"others' content is read only")
try: post('?p=ql-save',{'e':'contents','id':oid,'title':'Sửa trộm'},h); code=200
except Exception as ex: code=getattr(ex,'code',0)
ok(code==403,"cannot save others' content")
h=get('?p=ql&e=contents&new=1'); ok('value="gui"' in h,'submit button')
r,u=post('?p=ql-save',{'e':'contents','id':'0','title':'Kịch bản của Thuỷ','owner':'thuy','stage':'Ý tưởng','after':'gui'},h); ok('Viết kịch bản hoặc đính kèm tệp' in r and 'Kịch bản của Thuỷ' in r,'empty script is not submitted, text kept')
r,u=post('?p=ql-save',{'e':'contents','id':'0','title':'Kịch bản của Thuỷ','owner':'thuy','stage':'Ý tưởng','script':'Cảnh 1: mở hộp bông','after':'gui'},h); ok('Đã gửi duyệt' in r and 'người viết: Trần Thị Lệ Thuỷ' in r,'staff writes and submits a script')
r=get('?p=ql&e=contents&q='+urllib.parse.quote('Kịch bản của Thuỷ')); ok('data-l="Người viết"' in r and 'Chờ duyệt' in r,'list shows the writer')
for p in ['ql&e=kols&new=1','ql&e=campaigns&new=1']:
    try: op.open(B+'?p='+p); code=200
    except Exception as ex: code=getattr(ex,'code',0)
    ok(code==403,f'other marketing data stays closed: {p}')

sys.exit(1 if FAILS else 0)
