# Trang Phòng Live: 5 tab mở được, thêm người live / quy định / đăng ký ca qua form, không lỗi PHP.
import sys, os, re
sys.path.insert(0, os.path.dirname(os.path.abspath(__file__)))
from http_client import *
FAILS=[]
def ok(c,m):
    print(('OK  ' if c else 'FAIL'),m)
    if not c: FAILS.append(m)
cj.clear(); h=get('?p=login'); post('?p=login',{'username':'hoang','password':'matkhau123'},h)
for t in ['hoat-dong','ket-qua','lich','bao-cao','vi-pham','nguoi-live']:
    h=get('?p=phong-live&tab='+t); ok('Phòng Live' in h and 'Hỏi KA AI về phòng live' in h and not bad(h),'tab '+t+' renders + AI asks')
h=get('?p=phong-live&tab=nguoi-live')
r,u=post('?p=phong-live-luu',{'op':'host','name':'Mỹ Duyên Web','wage_hour':'100000','commission_pct':'1'},h)
ok('Đã lưu người live' in r and 'Mỹ Duyên Web' in r,'add host via form')
r,u=post('?p=phong-live-luu',{'op':'rule','title':'Tự ý vắng mặt','body':'Không báo trước','fine':'200000'},h)
ok('Đã lưu quy định' in r and 'Tự ý vắng mặt' in r and '200.000' in r,'add rule via form')
hid=re.search(r'<option value="(\d+)"[^>]*>Mỹ Duyên Web',get('?p=phong-live&tab=lich')).group(1)
from datetime import date, timedelta
d=(date.today()+timedelta(days=1)).isoformat()
r,u=post('?p=phong-live-luu',{'op':'register','host_id':hid,'date':d,'mode':'co-dinh','slot':'1200-1380'},h)
ok('Đã đăng ký ca' in r,'register shift via form')
r,u=post('?p=phong-live-luu',{'op':'register','host_id':hid,'date':d,'mode':'tuy-chon','from':'21:00','to':'22:00'},h)
ok('đã có' in r,'overlapping custom shift rejected')
h=get('?p=phong-live&tab=lich&w=1') if date.today().weekday()==6 else get('?p=phong-live&tab=lich')
ok('Mỹ Duyên Web' in h and 'Copy ca trống' in h,'calendar shows registered host + copy empty slots')
h=get('?p=phong-live-api'); ok(h.startswith('{') and '"runs"' in h,'live api json')
h=get('?p=phong-live&tab=bao-cao&moi=1'); ok('Tạo báo cáo phiên Live' in h and not bad(h),'manual report form')
h=get('?p=studio-live'); ok(not bad(h),'studio page still ok')
r,u=post('?p=phong-live-luu',{'op':'kpi','kpi':'1.500.000'},h); ok('1.500.000' in r,'set revenue target per hour')
h=get('?p=phong-live&tab=bao-cao&from=2020-01-01&to='+date.today().isoformat()); ok(not bad(h),'report with target renders')
h=get('?p=office'); ok(not bad(h),'office ok with live widget')
c=get('?p=phong-live-csv&from=2020-01-01&to='+date.today().isoformat()); ok(c.startswith('\ufeff"Người live"') and 'TỔNG THEO NGƯỜI LIVE' in c,'export CSV payroll')
h=get('?p=phong-live&tab=bao-cao&host='+hid); ok('Tất cả người live' in h and not bad(h),'report host filter')
h=get('?p=phong-live&tab=ket-qua&ban=h'+hid); ok('Mỹ Duyên Web' in h and 'Target tháng' in h and '200.000.000' in h and not bad(h),'results tab: host + monthly target')
h=get('?p=studio-live'); ok('Kết quả live từng bạn (30 ngày)' in h and not bad(h),'studio shows per-host results')
r,u=post('?p=phong-live-luu',{'op':'goal','target':'0','pct':'6'},h); ok('Nhập target lớn hơn 0' in r,'zero target rejected')
c=get('?p=phong-live-csv&kieu=ket-qua&from=2020-01-01&to='+date.today().isoformat()); ok('TỔNG TỪNG BẠN' in c,'results CSV')
print('FAIL' if FAILS else 'ALL OK'); sys.exit(1 if FAILS else 0)
