# Trung tâm bảo mật: máy lạ phải được quản trị cho phép, chặn => đăng xuất ngay, sai mật khẩu nhiều lần => cảnh báo,
# kho mật khẩu mã hoá (không lưu chữ thường, xem phải nhập lại mật khẩu CRM, nhân viên phải xin quyền), cảnh báo ghi tay.
import sys, os, re, json, subprocess, urllib.request, urllib.parse, http.cookiejar
sys.path.insert(0, os.path.dirname(os.path.abspath(__file__)))
from http_client import *
FAILS=[]
def ok(c,m):
    print(('OK  ' if c else 'FAIL'),m)
    if not c: FAILS.append(m)
class Client:
    def __init__(s):
        s.cj=http.cookiejar.CookieJar(); s.op=urllib.request.build_opener(urllib.request.HTTPCookieProcessor(s.cj))
    def get(s,q=''):
        r=s.op.open(B+q); return r.read().decode(), r.geturl()
    def post(s,q,data,h):
        data=dict(data); data['_csrf']=tok(h)
        r=s.op.open(B+q,urllib.parse.urlencode(data).encode()); return r.read().decode(), r.geturl()
    def login(s,u,p):
        h,_=s.get('?p=login'); return s.post('?p=login',{'username':u,'password':p},h)
def sql(q):
    return subprocess.run(['mysql','-h',os.environ.get('DB_HOST','127.0.0.1'),'-u',os.environ.get('DB_USERNAME','root'),'-p'+os.environ.get('DB_PASSWORD',''),
        os.environ.get('DB_DATABASE','ka_test'),'-N','-e',q],capture_output=True,text=True).stdout.strip()

cj.clear(); h=get('?p=login'); post('?p=login',{'username':'hoang','password':'matkhau123'},h)
for t in ['tong-quan','thiet-bi','kho','canh-bao']:
    h=get('?p=bao-mat&tab='+t); ok('Trung tâm bảo mật' in h and not bad(h),'tab '+t+' renders')
# Mặc định: đúng tài khoản + mật khẩu là vào được từ máy mới, kể cả khi CSDL còn cài đặt cũ device_guard = 1
sql("REPLACE INTO ka_settings (k, v, updated_by) VALUES ('device_guard','1','hoang')")
h=get('?p=bao-mat'); ok('ĐANG TẮT' in h and 'Máy lạ chờ xác nhận' not in h,'approval off by default, old setting ignored')
nw=Client(); r,u=nw.login('thuy','thuypass123'); ok('cho-xac-nhan' not in u and 'name="password"' not in r,'new device logs in directly with correct password')
ok('Thiết bị của bạn' in nw.get('?p=bao-mat&tab=thiet-bi')[0],'new device opens CRM pages')
r,u=Client().login('thuy','sai-mat-khau'); ok('name="password"' in r,'wrong password still refused')
ok('Đăng nhập CRM từ máy mới' in get('?p=bao-mat&tab=canh-bao&kind=thiet-bi-moi'),'new device login logged')
ok('đang chờ xác nhận' not in get('?p=tong-quan'),'no approval banner')
nid=sql("SELECT MAX(id) FROM ka_devices WHERE username='thuy'")
h=get('?p=bao-mat&tab=thiet-bi')
r,u=post('?p=bao-mat-luu',{'op':'thiet-bi','id':nid,'do':'xoa','tab':'thiet-bi'},h); ok('Đã gỡ thiết bị' in r,'admin removes device')
r,u=nw.get('?p=bao-mat'); ok('p=login' in u,'removed device logged out')
r,u=nw.login('thuy','thuypass123'); ok('name="password"' not in r,'removed device logs in again with password')
nid=sql("SELECT MAX(id) FROM ka_devices WHERE username='thuy'")
post('?p=bao-mat-luu',{'op':'thiet-bi','id':nid,'do':'chan','tab':'thiet-bi'},h)
r,u=nw.login('thuy','thuypass123'); ok('đã bị quản trị chặn' in r,'blocked device stays blocked while approval is off')
# Người đang chờ duyệt mà quản trị tắt duyệt => vào luôn
h=get('?p=bao-mat'); post('?p=bao-mat-luu',{'op':'bat-tat','on':'1','tab':'tong-quan'},h)
wt=Client(); r,u=wt.login('thuy','thuypass123'); ok('cho-xac-nhan' in u,'waits while approval on')
h=get('?p=bao-mat'); post('?p=bao-mat-luu',{'op':'bat-tat','on':'0','tab':'tong-quan'},h)
ok(json.loads(wt.get('?p=cho-xac-nhan&poll=1')[0])['st']=='ok','waiting device enters once approval is turned off')

h=get('?p=bao-mat')
r,u=post('?p=bao-mat-luu',{'op':'bat-tat','on':'1','tab':'tong-quan'},h)
ok('ĐANG BẬT' in r,'admin turns device guard on')
ok('Trung tâm bảo mật' in get('?p=bao-mat'),'admin still logged in after turning on (own device trusted)')

# Máy lạ: nhân viên đúng mật khẩu vẫn phải chờ
st=Client(); r,u=st.login('thuy','thuypass123')
ok('cho-xac-nhan' in u and 'chưa được xác nhận' in r,'new device waits for approval')
ok(json.loads(st.get('?p=cho-xac-nhan&poll=1')[0])['st']=='cho','poll says waiting')
r,u=st.get('?p=bao-mat'); ok('p=login' in u or 'name="password"' in r,'waiting device cannot open CRM pages')
h=get('?p=tong-quan'); ok('máy lạ đang chờ xác nhận' in h,'red banner on every page for admin')
ok('Máy lạ đăng nhập CRM' in get('?p=thong-bao'),'admin notified about new device')
h=get('?p=bao-mat&tab=thiet-bi')
dev=re.search(r'name="id" value="(\d+)"><input type="hidden" name="do" value="cho-phep"',h).group(1)
r,u=post('?p=bao-mat-luu',{'op':'thiet-bi','id':dev,'do':'cho-phep','tab':'thiet-bi'},h); ok('Đã cho phép' in r,'admin approves device')
ok(json.loads(st.get('?p=cho-xac-nhan&poll=1')[0])['st']=='ok','approved device logs in automatically')
r,u=st.get('?p=bao-mat&tab=thiet-bi'); ok('Thiết bị của bạn' in r,'staff can open own devices')
# Chặn => đăng xuất ngay
r,u=post('?p=bao-mat-luu',{'op':'thiet-bi','id':dev,'do':'chan','tab':'thiet-bi'},h); ok('Đã chặn' in r,'admin blocks device')
r,u=st.get('?p=bao-mat'); ok('p=login' in u and 'bị quản trị chặn' in r,'blocked device kicked out immediately')
r,u=st.login('thuy','thuypass123'); ok('đã bị quản trị chặn' in r,'blocked device cannot log in again')
r,u=post('?p=bao-mat-luu',{'op':'thiet-bi','id':dev,'do':'cho-phep','tab':'thiet-bi'},h)
r,u=st.login('thuy','thuypass123'); ok('cho-xac-nhan' not in u and 'name="password"' not in r,'unblocked device logs in directly')

# Sai mật khẩu 5 lần
at=Client()
for i in range(5): at.login('hoang','sai-mat-khau-%d'%i)
h=get('?p=bao-mat&tab=canh-bao&kind=sai-mat-khau'); ok('bị nhập sai mật khẩu 5 lần' in h,'5 wrong passwords => high alert')

# Kho mật khẩu
h=get('?p=bao-mat&tab=kho&them=1')
r,u=post('?p=bao-mat-luu',{'op':'luu-tk','tab':'kho','platform':'Kênh TikTok (live)','label':'TikTok @kenhthu','login':'kenh@example.com','password':'S3cret!Xyz-987','twofa':'','assignee':'thuy','extra':'MA-DU-PHONG-111'},h)
ok('Đã lưu tài khoản' in r and '@kenhthu' in r,'add vault entry')
ok('S3cret!Xyz-987' not in r and 'MA-DU-PHONG' not in r,'list never shows password')
ok('Chưa bật xác minh 2 bước' in r,'risk shown when 2FA missing')
raw=sql("SELECT CONCAT(secret,'|',extra) FROM ka_vault WHERE label='TikTok @kenhthu'")
ok(raw.startswith('v1:') and 'S3cret' not in raw and 'MA-DU-PHONG' not in raw,'stored encrypted in DB')
vid=sql("SELECT id FROM ka_vault WHERE label='TikTok @kenhthu'")
r,u=post('?p=bao-mat',{'op':'xem','id':vid,'me_password':'sai'},r); ok('Mật khẩu CRM không đúng' in r and 'S3cret!Xyz-987' not in r,'reveal needs correct CRM password')
r,u=post('?p=bao-mat',{'op':'xem','id':vid,'me_password':'matkhau123'},r); ok('S3cret!Xyz-987' in r and 'MA-DU-PHONG-111' in r,'admin reveals with CRM password')
# Nhân viên được giao: phải xin quyền
r,u=st.get('?p=bao-mat&tab=kho'); ok('@kenhthu' in r and 'Xin quyền xem' in r and 'S3cret' not in r,'assigned staff sees entry, must request')
r,u=st.post('?p=bao-mat',{'op':'xem','id':vid,'me_password':'thuypass123'},r); ok('S3cret' not in r and 'xin quyền' in r,'staff cannot reveal without approval')
r,u=st.post('?p=bao-mat-luu',{'op':'xin-xem','id':vid,'tab':'kho','reason':'Lên live tối'},r); ok('Đã gửi yêu cầu' in r,'staff requests access')
h=get('?p=bao-mat&tab=kho'); ok('Lên live tối' in h,'admin sees request')
rid=re.search(r'name="op" value="duyet-xem"><input type="hidden" name="tab" value="kho"><input type="hidden" name="id" value="(\d+)"',h).group(1)
r,u=post('?p=bao-mat-luu',{'op':'duyet-xem','id':rid,'do':'duyet','minutes':'15','tab':'kho'},h)
r,u=st.get('?p=bao-mat&tab=kho'); ok('Được duyệt đến' in r,'staff sees approval')
r,u=st.post('?p=bao-mat',{'op':'xem','id':vid,'me_password':'thuypass123'},r); ok('S3cret!Xyz-987' in r,'approved staff reveals')
ok('vừa xem mật khẩu' in get('?p=thong-bao'),'admin notified when staff views password')
# Nhân viên không được làm thao tác quản trị
r,u=st.post('?p=bao-mat-luu',{'op':'luu-tk','tab':'kho','platform':'Shopee','label':'Hack'},r); ok('Chỉ quản trị' in r,'staff cannot add vault entries')
# Cảnh báo ghi tay
h=get('?p=bao-mat&tab=canh-bao')
r,u=post('?p=bao-mat-luu',{'op':'ghi-canh-bao','tab':'canh-bao','platform':'Kênh TikTok (live)','title':'Đăng nhập mới từ iPhone 15 Pro Max','detail':'TP.HCM'},h)
ok('Đăng nhập mới từ iPhone 15 Pro Max' in r,'manual platform alert recorded')
eid=sql("SELECT id FROM ka_security_events WHERE title LIKE '%iPhone 15 Pro Max%'")
r,u=post('?p=bao-mat-luu',{'op':'xu-ly','id':eid,'note':'Đã xoá thiết bị, đổi mật khẩu','tab':'canh-bao'},r); ok('Đã xoá thiết bị, đổi mật khẩu' in r,'alert resolved with note')
h=get('?p=huong-dan&m=bao-mat'); ok('Trung tâm bảo mật' in h and not bad(h),'user guide page')
# Tắt lại cho các kiểm thử khác
h=get('?p=bao-mat'); r,u=post('?p=bao-mat-luu',{'op':'bat-tat','on':'0','tab':'tong-quan'},h); ok('ĐANG TẮT' in r,'guard off again')
if FAILS: print('FAILED',len(FAILS)); sys.exit(1)
print('SECURITY OK')
