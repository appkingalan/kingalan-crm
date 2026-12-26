# Rà soát giao diện: Lịch làm việc chọn ngày, Phê duyệt nhanh ngay trên trang Phê duyệt.
import sys, os, re
sys.path.insert(0, os.path.dirname(os.path.abspath(__file__)))
from http_client import *
from datetime import date
FAILS=[]
def ok(c,m):
    print(('OK  ' if c else 'FAIL'),m)
    if not c: FAILS.append(m)
cj.clear(); h=get('?p=login'); post('?p=login',{'username':'hoang','password':'matkhau123'},h)
h=get('?p=lich-lam-viec&ngay='+date.today().isoformat()); ok('cal-legend' in h and 'Thêm lịch ngày' in h and not bad(h),'calendar with day agenda')
h=get('?p=lich-lam-viec&thang=2020-01&ngay=2020-01-15'); ok('15/01/2020' in h and not bad(h),'calendar other month + day')
h=get('?p=ql&e=approvals&new=1')
r,u=post('?p=ql-save',{'e':'approvals','title':'Đề xuất thử duyệt nhanh','kind':'Khác','amount':'1000','level':'Cao'},h)
h=get('?p=phe-duyet'); m=re.search(r'Đề xuất thử duyệt nhanh.*?name="id" value="(\d+)"',h,re.S)
ok(m is not None and 'ap-ok' in h,'pending approval has quick buttons')
r,u=post('?p=ql-duyet',{'id':m.group(1),'decision':'Đã duyệt','back':'/?p=phe-duyet','note':'ok'},h)
ok('Đã cập nhật: Đã duyệt' in r and 'Đề xuất thử duyệt nhanh' not in r.split('Vừa xử lý')[0].split('Đề xuất chờ duyệt')[-1],'quick approve from list')
# Menu trái: trang nằm ở nhiều nhóm thì sáng đúng nhóm vừa bấm (cookie ka_nav), không nhảy sang Quản trị chiến lược.
def nav_here(q,group):
    op.addheaders=[('Cookie','ka_nav='+group+'; '+'; '.join(c.name+'='+c.value for c in cj))]
    try: h=get(q)
    finally: op.addheaders=[]
    return re.findall(r'data-group="([^"]+)" data-current',h)
for q,g in [('?p=phe-duyet','thu-ky-ceo'),('?p=phe-duyet','quan-tri-chien-luoc'),('?p=ql&e=customers','tai-chinh'),('?p=ql&e=ecom_settlements','tmdt')]:
    ok(nav_here(q,g)==[g],'sidebar stays in clicked group '+g+' '+q)
# Bảng giao việc trên trang Dự án + thông báo hiện ngay bên máy nhân viên
import json
h=get('?p=du-an'); ok('data-assign-board' in h and 'gv-person' in h and not bad(h),'assign board on projects page')
who=[u for u in re.findall(r'gv-person" data-user="([^"]+)"',h) if u!='hoang'][0]
due=str(date.today().year+1)+'-01-15T17:30'
r,u=post('?p=giao-viec-api',{'op':'giao','title':'Việc thử bảng giao','nguoi[]':[who],'deadline':due,'priority':'Cao'},h); ok(json.loads(r).get('ok') is True,'assign from board')
h=get('?p=du-an'); m=re.search(r'gv-task[^>]*data-id="(\d+)" data-user="'+who+r'" data-title="Việc thử bảng giao"',h); ok(m is not None and 'Chưa xem' in h,'new task card shown as not seen')
r,u=post('?p=giao-viec-api',{'op':'chuyen','id':m.group(1),'to':'hoang'},h); ok(json.loads(r).get('ok') is True,'move by drag')
r,u=post('?p=giao-viec-api',{'op':'chuyen','id':m.group(1),'to':who},h); ok(json.loads(r).get('ok') is True,'move back')
j=json.loads(get('?p=thong-bao-moi&sau=-1')); ok({'unread','last','items','push'}<=set(j),'poll returns new notifications')
h=get('?p=thong-bao'); ok('data-push-panel' in h and not bad(h),'push panel on notifications page')
# Điện thoại: thanh dưới, bộ lọc gấp gọn, danh sách dạng thẻ có nhãn cột
h=get('?p=ql&e=orders'); ok('class="mnav"' in h and 'data-flt' in h and 'data-l="Khách hàng"' in h and 'css/vip.css' in h and not bad(h),'mobile bar, folded filters, card labels')
h=get('?p=chat'); ok('class="mnav"' not in h,'chat keeps full screen on phones')
print('FAIL' if FAILS else 'ALL OK'); sys.exit(1 if FAILS else 0)
