# Trang Văn hóa công ty: quản trị và nhân viên (chạy sau tests/test_culture.php). Tên trong test là tên giả / tên mẫu có sẵn.
import sys, os, re, datetime
sys.path.insert(0, os.path.dirname(os.path.abspath(__file__)))
from http_client import *
FAILS=[]
def ok(c,m):
    print(('OK  ' if c else 'FAIL'),m)
    if not c: FAILS.append(m)
cj.clear(); h=get('?p=login'); post('?p=login',{'username':'hoang','password':'matkhau123'},h)
h=get('?p=van-hoa'); ok('Khen đồng nghiệp' in h and 'Giá trị cốt lõi' in h and 'Tết' in h and not bad(h),'page opens')
h=get('?p=van-hoa&tab=ho-so'); ok('Dán cả danh sách' in h and not bad(h),'staff form')
t=datetime.date.today()
r,u=post('?p=van-hoa-dan',{'text':'KA001 - %s/1996 - 0900000001\nKhông Có Ai - 1/1/1990'%t.strftime('%d/%m')},h)
ok('Xem trước, chưa lưu' in r and t.strftime('%d/%m')+'/1996' in r and 'không tìm thấy nhân viên' in r and not bad(r),'paste preview')
r,u=post('?p=van-hoa-luu',{'paste':'1'},r); ok('Đã lưu 2 thông tin của 1 người' in r and 'value="0900000001"' in r and 'Xem trước, chưa lưu' not in r,'paste saved')
eid=re.search(r'name="hs\[(\d+)\]\[birthday\]" value="1996',r).group(1)
# mã bảo mật (chuỗi hex ngẫu nhiên) và ?v=<giờ file> thỉnh thoảng cũng chứa "1996": bỏ ra trước khi tìm năm sinh
year=lambda x: '1996' in re.sub(r'[0-9a-f]{32,}|\?v=\d+','',x)
h=get('?p=van-hoa'); ok('Hôm nay có gì vui' in h and 'top-joy' in h and not year(h) and not bad(h),'birthday today shown without the year')
ev=re.search(r'name="emp" value="%s"><input type="hidden" name="event" value="(sn-\d+)"'%eid,h).group(1)
r,u=post('?p=van-hoa-chuc',{'emp':eid,'event':ev,'body':'Chúc mừng <b>sinh nhật</b>'},h); ok('Đã gửi lời chúc' in r and 'Chúc mừng &lt;b&gt;' in r and '1 lời chúc' in r,'wish sent, escaped')
r,u=post('?p=van-hoa-khen',{'emp':eid,'value':'Chủ động','body':'Hỗ trợ cả đội xong việc sớm'},h); ok('Đã gửi lời khen' in r and 'Hỗ trợ cả đội' in r,'praise sent')
r,u=post('?p=van-hoa-khen',{'emp':eid,'value':'Bịa','body':'Giữ lại chữ này'},h); ok('Chọn một giá trị' in r and 'Giữ lại chữ này' in r,'refused praise keeps the text')
pid=re.search(r'<li id="p(\d+)"><(?:span|img)',r).group(1)
r,u=post('?p=van-hoa-tim',{'id':pid,'back':'/?p=van-hoa'},h); ok('cul-like on' in r,'like')
r,u=post('?p=van-hoa-cai-dat',{'mission':'Sứ mệnh thử','values':'Chính trực\nChủ động','days':'Ngày thử - 07/02/2020','holidays':'1'},h); ok('Đã lưu cài đặt' in r and 'Sứ mệnh thử' in r and 'Ngày thử (' in r,'settings saved')
post('?p=van-hoa-cai-dat',{'mission':'','values':'Chính trực\nPhát triển\nHiệu quả\nĐổi mới\nChủ động','days':'','holidays':'1'},h)
ok('van-hoa' in get('?p=nhan-su') and not bad(get('?p=van-hoa&gt[]=1&nv[]=2&trang=99&q[]=x')),'menu link, bad parameters ignored')
post('?p=van-hoa-go',{'id':pid},h); ok('Hỗ trợ cả đội xong việc sớm' not in get('?p=van-hoa'),'removed')
# nhân viên không có quyền nhân sự
cj.clear(); h=get('?p=login'); r,u=post('?p=login',{'username':'thuy','password':'thuypass123'},h)
if 'p=logout' in r:
    h=get('?p=van-hoa'); ok('Khen đồng nghiệp' in h and 'tab=ho-so' not in h and 'van-hoa-cai-dat' not in h and not bad(h),'staff sees the page, no admin tools')
    codes=[]
    for q,d in (('?p=van-hoa&tab=ho-so',None),('?p=van-hoa-luu',{'hs[%s][phone]'%eid:'0911111111'}),('?p=van-hoa-cai-dat',{'values':'X'})):
        try: get(q) if d is None else post(q,d,h); codes.append(200)
        except urllib.error.HTTPError as e: codes.append(e.code)
    ok(codes==[403,403,403],'staff cannot open or save staff data: %s'%codes)
else: ok(False,'staff login')
print('FAIL' if FAILS else 'ALL OK'); sys.exit(1 if FAILS else 0)
