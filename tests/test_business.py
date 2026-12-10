# Kiểm thử nghiệp vụ: tạo dữ liệu ở mọi phân hệ, đơn hàng trừ kho, công nợ, phê duyệt, chat, xuất Excel.
# Chạy trên CSDL TRỐNG (tạo tài khoản quản trị hoang / matkhau123).
import sys, os, re, json
sys.path.insert(0, os.path.dirname(os.path.abspath(__file__)))
from http_client import *
FAILS=[]
def ok(c,m):
    print(('OK  ' if c else 'FAIL'),m)
    if not c: FAILS.append(m)
h=get('?p=setup')
post('?p=setup',{'name':'CEO Hoàng','username':'hoang','password':'matkhau123','password_confirm':'matkhau123','setup_key':os.environ.get('DB_PASSWORD','')},h)
h=get('?p=du-lieu'); ok('Dữ liệu các phân hệ' in h,'hub')
h=get('?p=ql&e=employees'); ok('Nguyễn Tấn Tú' in h and 'KA013' in h,'15 staff seeded')
h=get('?p=ql&e=departments'); ok('Ecommerce' in h,'departments')
# create staff account with invite for employee
emp=re.search(r'e=employees&amp;id=(\d+)[^"]*"><[^>]*>?KA004',h)
h=get('?p=tai-khoan&new=1')
r,u=post('?p=tai-khoan-luu',{'name':'Trần Thị Lệ Thuỷ','username':'thuy','role':'Nhân viên Ecommerce','level':'staff','modules[]':['kinh-doanh','tmdt'],'active':'1','password':'','password_confirm':''},h)
m=re.search(r'value="(http[^"]+kich-hoat[^"]+)"',r); ok(bool(m),'invite link shown')
invite=m.group(1).replace('&amp;','&') if m else ''
# product + stock in
h=get('?p=ql&e=products&new=1')
r,u=post('?p=ql-save',{'e':'products','id':'0','sku':'QP-SR30','name':'Serum Q.P 30ml','brand':'Q.P Cosmétique','unit':'Chai','price':'450.000','wholesale_price':'300.000','cost':'120000','min_stock':'20','status':'Đang bán'},h)
pid=re.search(r'id=(\d+)',u).group(1); ok('Đã lưu' in r,'product saved id '+pid)
r,u=post('?p=ql-save',{'e':'stock_moves','id':'0','move_date':'2026-12-10','kind':'Nhập','product_id':pid,'warehouse_id':'1','qty':'100','unit_cost':'120000'})
ok('Đã lưu' in r,'stock in')
r,u=post('?p=ql-save',{'e':'customers','id':'0','name':'NPP Miền Trung An Khang','kind':'Nhà phân phối','province':'Đà Nẵng','status':'Đang hoạt động'})
cid=re.search(r'id=(\d+)',u).group(1)
r,u=post('?p=ql-save',{'e':'orders','id':'0','customer_id':cid,'order_date':'2026-12-10','channel':'Đại lý / NPP','items[product_id][]':[pid,''],'items[qty][]':['30','1'],'items[price][]':['300.000',''],'discount':'','shipping':'50.000','paid':'5tr','status':'Đã giao'})
oid=re.search(r'id=(\d+)',u).group(1)
ok('9.050.000' in r,'order total 9.050.000')
h=get('?p=ql&e=products&id='+pid); ok('Tồn kho: 70' in h,'stock auto-out to 70')
h=get('?p=ql&e=customers&id='+cid); ok('4.050.000' in h,'debt 4.050.000')
# task assign -> notification to thuy
r,u=post('?p=ql-save',{'e':'tasks','id':'0','title':'Chuẩn bị flash sale 12.12','assignee':'thuy','priority':'Cao','status':'Cần làm','deadline':'2026-12-12T17:00'})
tid=re.search(r'id=(\d+)',u).group(1); ok('Đã lưu' in r,'task')
r,u=post('?p=ql-comment',{'e':'tasks','id':tid,'body':'Em làm gấp nhé'}); ok('Em làm gấp nhé' in r,'comment')
r,u=post('?p=ql-save',{'e':'approvals','id':'0','title':'Ngân sách quảng cáo Tết','kind':'Ngân sách','amount':'350tr','level':'Khẩn cấp'})
aid=re.search(r'id=(\d+)',u).group(1); ok('Chờ duyệt' in r,'approval pending')
r,u=post('?p=ql-duyet',{'id':aid,'decision':'Đã duyệt','note':'OK'}); ok('Đã duyệt' in r,'approved')
r,u=post('?p=ql-save',{'e':'transactions','id':'0','tx_date':'2026-12-10','kind':'Chi','category':'Quảng cáo','amount':'2.000.000','account':'Ngân hàng','status':'Đã ghi sổ'})
ok('PC' in r,'transaction PC code')
for e,d in [('contents',{'title':'Video review serum','channel':'TikTok','stage':'Ý tưởng'}),('goals',{'name':'Doanh thu 2027 50 tỷ','target':'50','current':'10','status':'Đúng tiến độ'}),('events',{'title':'Họp BGĐ','start_at':'2026-12-10T15:00','kind':'Họp'}),('kols',{'name':'Thu Hà Review','platform':'TikTok','status':'Đang hợp tác'}),('campaigns',{'name':'Tết Q.P','channel':'TikTok Ads','budget':'50tr','spend':'10tr','revenue':'45tr','status':'Đang chạy'}),('docs',{'title':'SOP chốt đơn','category':'Quy trình (SOP)','content':'B1...'}),('kpis',{'metric':'Doanh số','target':'100','actual':'80','period':'2026-12'}),('projects',{'name':'Ra mắt serum Tết','status':'Đúng tiến độ','brand':'Q.P Cosmétique'})]:
    d=dict(d); d.update({'e':e,'id':'0'})
    r,u=post('?p=ql-save',d); ok('Đã lưu' in r, 'save '+e)
h=get('?p=ql-csv&e=orders'); ok('Mã đơn' in h and 'NPP Miền Trung' in h,'csv')
# chat
h=get('?p=chat'); room=re.search(r'data-live-chat="(\d+)"',h).group(1)
r,u=post('?p=chat-api&a=send',{'a':'send','room':room,'body':'Xin chào cả nhà','after':'0'},h); ok('Xin chào' in r,'chat send')
r=get('?p=chat-api&a=messages&room='+room); ok('Xin chào' in r,'chat read')
for p in ['tong-quan','cong-viec','du-an','kinh-doanh','kho','tai-chinh','nhan-su','marketing','kol-koc','noi-dung','tri-thuc','quan-tri-chien-luoc','thu-ky-ceo','bao-cao','phe-duyet','lich-lam-viec','giao-viec','thong-bao','danh-ba','ho-tro','cai-dat','thuong-hieu','tmdt','office','ka-ai','khu-thu-gian','ql&e=activity']:
    try:
        h=get('?p='+p); b=bad(h)
        if b: print('ERR',p,b[:2]); FAILS.append(p)
    except Exception as ex: print('HTTPERR',p,ex); FAILS.append(p)
open(os.path.join(os.environ.get('TMPDIR','/tmp'),'ka_invite.txt'),'w').write(invite)
sys.exit(1 if FAILS else 0)
