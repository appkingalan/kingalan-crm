# Trang Kênh aff của công ty (chạy sau test_aff_channels.php).
import sys, os, re
sys.path.insert(0, os.path.dirname(os.path.abspath(__file__)))
from http_client import *
FAILS=[]
def ok(c,m):
    print(('OK  ' if c else 'FAIL'),m)
    if not c: FAILS.append(m)
cj.clear(); h=get('?p=login'); post('?p=login',{'username':'hoang','password':'matkhau123'},h)
h=get('?p=kenh-aff')
ok('KÊNH A' in h and 'Đăng đều' in h and 'Chưa kết nối' in h and '12.345' in h and not bad(h),'channel list')
ok('sandbox-secret' not in h and 'sbkey12345' not in h and 'rf2-' not in h,'no key or token on the page')
i=re.search(r'\?p=kenh-aff&(?:amp;)?kenh=(\d+)"><span class="kaf-av">K',h).group(1)
d=get('?p=kenh-aff&kenh='+i); ok('Video số 65' in d and 'Trang sau' in d and '1.000.000' in d and not bad(d),'channel page')
d=get('?p=kenh-aff&tab=video&q=Video+s%E1%BB%91+1&xep=xem&chieu=tang'); ok('Video số 1' in d and not bad(d),'video tab')
r,u=post('?p=kenh-aff-luu',{'op':'sua','id':i,'name':'KÊNH A','manager':'Trần Bình','note':'','back':'/?p=kenh-aff'},h); ok('Trần Bình' in r and 'Đã lưu' in r and not bad(r),'manager saved')
r=get('?p=kenh-aff&ql=Tr%E1%BA%A7n+B%C3%ACnh'); ok(r.count('class="kaf-ch"')==1,'filter by manager')
d=get('?p=kenh-aff&tab=ngay'); ok('Số video đăng mỗi ngày' in d and 'Nhắc tự động mỗi ngày' in d and 'Chưa đăng' in d and not bad(d),'daily report tab')
r,u=post('?p=kenh-aff-luu',{'op':'dat-nhac','on':'1','time':'16:30','target':'2','back':'/?p=kenh-aff&tab=ngay'},h); ok('value="16:30"' in r and 'Đã lưu' in r,'reminder settings')
r,u=post('?p=kenh-aff-luu',{'op':'nhac','id':i},h); ok('chưa có tài khoản' in r,'remind button')
r,u=post('?p=kenh-aff-luu',{'op':'them','ds':'Kênh D | https://www.tiktok.com/@kenh.d | Lê Chi'},h); ok('Đã thêm 1 kênh' in r and 'Lê Chi' in r,'add channel')
r=op.open(B+'tiktok-kenh-callback.php?code=code-kenh.a&state=gia-mao').read().decode(); ok('không hợp lệ' in r,'forged callback refused')
print('FAIL' if FAILS else 'ALL OK'); sys.exit(1 if FAILS else 0)
