# Kiểm thử nghiệp vụ: tạo dữ liệu ở mọi phân hệ, đơn hàng trừ kho, công nợ, phê duyệt, chat, xuất Excel.
# Chạy trên CSDL TRỐNG (tạo tài khoản quản trị hoang / matkhau123).
import sys, os, re, json, urllib.parse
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
h=get('?p=tai-khoan'); ok('ka014' in h and 'ka001' in h and 'ka000' not in h,'staff accounts auto-created, CEO linked to admin')
r,u=post('?p=tai-khoan-moi-all',{},h); ok(r.count('?p=kich-hoat')>=14,'bulk invite links for all staff')
h=get('?p=ho-so'); ok('KA000' in h and 'Quyền truy cập theo vai trò' in h,'own profile linked to KA000')
h=get('?p=ho-so&u=ka002'); ok('Phạm Nhật Hoàng' in h and 'Ecommerce' in h and 'Công việc được giao' in h,'staff profile page')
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
# Dashboard CFO: CEO đặt hạn mức, khoản trong hạn mức tự chuyển CFO duyệt
r,u=post('?p=tc-han-muc',{'limit':'20tr'}); ok('20.000.000' in r and 'Duyệt chi' in r,'CFO limit set')
r,u=post('?p=ql-save',{'e':'approvals','id':'0','title':'Thanh toán in bao bì','kind':'Thanh toán','amount':'5tr','level':'Bình thường'})
ok('value="ka014" selected' in r and 'trong hạn mức' in r,'small payment routed to CFO')
r,u=post('?p=ql-save',{'e':'approvals','id':'0','title':'Thanh toán máy đóng gói','kind':'Thanh toán','amount':'90tr','level':'Cao'})
ok('cần <b>CEO</b>' in r,'large payment needs CEO')
h=get('?p=tai-chinh'); ok('Cần CEO' in h and 'CFO duyệt' in h and 'Biên lợi nhuận gộp' in h,'CFO dashboard lists payments')
# Ý tưởng CEO -> kế hoạch -> gửi duyệt -> CEO duyệt -> tự tạo dự án, việc, hồ sơ
r,u=post('?p=ql-save',{'e':'ideas','id':'0','title':'Mở kênh livestream ALAN Farm','brand':'ALAN Farm','budget':'80tr','priority':'Cao','status':'Mới','description':'Bán rau hữu cơ qua live mỗi tối'})
ok('y-tuong' in u,'idea saved -> workspace')
iid=re.search(r'id=(\d+)',u).group(1)
ok('KA AI phân tích' in r and 'ANTHROPIC_API_KEY' in r,'idea page shows AI not connected honestly')
r,u=post('?p=y-tuong-ai&id='+iid,{}); ok('ANTHROPIC_API_KEY' in r,'AI plan refused without key')
r,u=post('?p=y-tuong-luu&id='+iid,{'strategy':'Giai đoạn 1: thử 2 tuần','objectives':'100 đơn/tuần','kpis':'Đơn/tuần: 100','risks':'Rau dập khi giao',
  't_title[]':['Dựng kịch bản live','Chuẩn bị kho lạnh'],'t_dept[]':['',''],'t_user[]':['thuy',''],'t_due[]':['2026-12-20',''],'t_pri[]':['Cao','Bình thường'],'t_desc[]':['Kịch bản 60 phút',''],'t_suggest[]':['',''],'then':'gui'})
ok('Đã gửi kế hoạch' in r and 'Chờ CEO duyệt' in r,'plan submitted for approval')
aid2=re.search(r'e=approvals&amp;id=(\d+)',r).group(1)
r,u=post('?p=ql-duyet',{'id':aid2,'decision':'Đã duyệt','note':'Làm luôn','back':'/?p=y-tuong&id='+iid},r)
ok('Đang triển khai' in r and 'Theo dõi triển khai' in r and 'Dựng kịch bản live' in r,'approval deploys project + tasks')
h=get('?p=ql&e=docs'); ok('Hồ sơ kế hoạch: Mở kênh livestream ALAN Farm' in h,'plan doc created')
h=get('?p=ql&e=projects'); ok('Mở kênh livestream ALAN Farm' in h,'project created')
r,u=post('?p=y-tuong-bao-cao&id='+iid,{}); ok('Tiến độ (số liệu thật' in r and 'hoàn thành 0/2' in r,'progress report')
h=get('?p=quan-tri-chien-luoc'); ok('Mở kênh livestream ALAN Farm' in h and 'Doanh thu 2027 50 tỷ' in h,'strategy page real data')
# KA AI chưa có khoá: trả lời bằng số liệu thật, lưu lịch sử
j=json.loads(get('?p=ai-api&a=history')); ok(j['ready'] is False and 'ANTHROPIC_API_KEY' in (j['problem'] or ''),'ai status honest')
r,u=post('?p=ai-api',{'a':'ask','q':'Có gì cần tôi phê duyệt?'}); j=json.loads(r); ok('chưa được kết nối' in j.get('text',''),'ai offline answer')
j=json.loads(get('?p=ai-api&a=history')); ok(len(j['messages'])==2,'ai history saved')
r,u=post('?p=ai-api',{'a':'reset'}); j=json.loads(get('?p=ai-api&a=history')); ok(len(j['messages'])==0,'ai reset')
# Thương hiệu & Sản phẩm, TMĐT: chỉ số thật, không còn số mẫu
r,u=post('?p=ql-save',{'e':'products','id':'0','sku':'AF-GR150','name':'Granola ALAN Farm 150g','brand':'ALAN Farm','unit':'Gói','price':'90.000','status':'Chuẩn bị ra mắt','launch_date':'2027-01-15'})
h=get('?p=thuong-hieu'); ok('Serum Q.P 30ml' in h and '9 tr' in h and 'Dữ liệu mẫu' not in h,'brand page real top products')
h=get('?p=thuong-hieu&tab=phat-trien'); ok('Granola ALAN Farm 150g' in h and '15/01/2027' in h,'brand page dev products')
h=get('?p=thuong-hieu&tab=sku'); ok('QP-SR30' in h and 'AF-GR150' in h,'brand page sku list')
for p in ['tmdt','ka-ket-noi','lich-lam-viec','giao-viec','thong-bao','bao-cao','tri-thuc','thuong-hieu','kho','tong-quan']:
    h=get('?p='+p); ok('Dữ liệu mẫu' not in h and 'data-demo' not in h,'no sample data on '+p)
for p in ['ho-so&u=ka009','y-tuong&id='+iid,'tong-quan','cong-viec','du-an','kinh-doanh','kho','tai-chinh','nhan-su','marketing','kol-koc','noi-dung','tri-thuc','quan-tri-chien-luoc','thu-ky-ceo','bao-cao','phe-duyet','lich-lam-viec','giao-viec','thong-bao','danh-ba','ho-tro','cai-dat','thuong-hieu','tmdt','office','ka-ai','khu-thu-gian','ql&e=activity']:
    try:
        h=get('?p='+p); b=bad(h)
        if b: print('ERR',p,b[:2]); FAILS.append(p)
    except Exception as ex: print('HTTPERR',p,ex); FAILS.append(p)
open(os.path.join(os.environ.get('TMPDIR','/tmp'),'ka_invite.txt'),'w').write(invite)
sys.exit(1 if FAILS else 0)
