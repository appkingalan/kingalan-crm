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
print('FAIL' if FAILS else 'ALL OK'); sys.exit(1 if FAILS else 0)
