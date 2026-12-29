# Khoá doanh thu bằng mã PIN: chủ thấy số, người khác thấy *** tới khi nhập đúng mã; số không được có trong trang gửi về.
import sys, os, re, json, subprocess
sys.path.insert(0, os.path.dirname(os.path.abspath(__file__)))
from http_client import *
ROOT=os.path.join(os.path.dirname(os.path.abspath(__file__)),'..')
FAILS=[]
def ok(c,m):
    print(('OK  ' if c else 'FAIL'),m)
    if not c: FAILS.append(m)
def php(code):
    r=subprocess.run(['php','-d','date.timezone=Asia/Ho_Chi_Minh','-r','chdir("'+ROOT+'"); require "app/bootstrap.php"; '+code],capture_output=True,text=True)
    if r.returncode: print(r.stdout,r.stderr)
    return r.stdout
def login(u,p):
    cj.clear(); h=get('?p=login'); post('?p=login',{'username':u,'password':p},h); return get('?p=office')
def main(h): return h[h.find('<main'):h.find('<nav class="dock"')]
php('''Security::events([]); Settings::set("rev_pin", ""); Records::query("SELECT 1");
foreach ([["pinql","Quản Lý","manager"],["pinad","Quản Trị Hai","admin"],["pinnv","Nhân Viên","staff"]] as [$u,$n,$l]) { if (!Users::find($u)) Users::create($u,$n,"matkhau123",$n,$l); }
Records::pdo()->exec("DELETE FROM ka_security_events WHERE kind LIKE 'pin%'");
$p = Records::pdo();
$p->exec("DELETE FROM ka_customers WHERE name = 'Khách PIN'"); $p->exec("DELETE FROM ka_orders WHERE code LIKE 'DH-PIN%'");
$p->exec("INSERT INTO ka_customers (name, kind, created_by) VALUES ('Khách PIN', 'Đại lý', 'hoang')"); $c = $p->lastInsertId();
$p->prepare("INSERT INTO ka_orders (code, customer_id, order_date, total, paid, status, created_by) VALUES ('DH-PIN', ?, ?, 7654321, 0, 'Đã xác nhận', 'hoang')")->execute([$c, date("Y-m-d")]);
$p->exec("INSERT INTO ka_orders (code, customer_id, order_date, total, paid, status, created_by) SELECT 'DH-PIN2', customer_id, order_date, 1111000, 0, status, created_by FROM ka_orders WHERE code = 'DH-PIN'");
$p->exec("DELETE FROM ka_campaigns WHERE name = 'CD PIN'"); $p->exec("INSERT INTO ka_campaigns (name, channel, revenue, spend, status, created_by) VALUES ('CD PIN', 'Facebook Ads', 8765432, 1000000, 'Đang chạy', 'hoang')");
$p->exec("DELETE FROM ka_notifications WHERE body LIKE '%PINTEST%'"); Notify::send("pinql", "chart", "PINTEST doanh số 9.876.543 đ, đơn DH1 giá 45.000đ", "/");''')
cid=php('echo (int) Records::scalar("SELECT id FROM ka_customers WHERE name = \'Khách PIN\'");')
kid=php('echo (int) Records::scalar("SELECT id FROM ka_campaigns WHERE name = \'CD PIN\'");')
REV=['tong-quan','bao-cao','kinh-doanh','tmdt','tai-chinh','marketing','phan-tich-san','phan-tich-video','tiktok-ads','shopee-ads','tiktok','shopee','kol-koc','hoa-hong','thuong-hieu','phong-live','bao-cao-quang-cao']
MONEY=re.compile(r'(?<![\d.,])\d[\d.,]*\s*(?:đ|₫|triệu|tr|tỷ)(?![\wÀ-ỹ])')
def visible(h):
    h=re.sub(r'<(script|style|textarea|option|svg)\b.*?</\1>|<input\b[^>]*>','',main(h),flags=re.S)
    return re.sub(r'\b(?:href|src|action)="[^"]*"','',h)
# 1) chủ thấy bình thường, chưa đặt mã thì không ai mở được
login('hoang','matkhau123')
h=get('?p=kinh-doanh'); ok('***' not in main(h) and MONEY.search(visible(h)) is not None,'owner sees figures without PIN')
ok('Đặt mã PIN' in get('?p=ma-pin'),'owner can set PIN')
login('pinad','matkhau123')
h=get('?p=kinh-doanh'); ok('***' in main(h) and 'chưa đặt mã PIN' in h,'second admin is locked too, no PIN yet')
r,u=post('?p=ma-pin-luu',{'op':'dat','pin':'482915','pin2':'482915'}); ok('Chỉ tài khoản của anh Hoàng' in r,'only the owner sets the PIN')
r,u=post('?p=ma-pin-luu',{'op':'mo','pin':'482915'}); ok('chưa đặt mã PIN' in r,'cannot open before a PIN exists')
login('hoang','matkhau123')
r,u=post('?p=ma-pin-luu',{'op':'dat','pin':'123456','pin2':'123456'}); ok('dễ đoán' in r,'weak PIN rejected')
r,u=post('?p=ma-pin-luu',{'op':'dat','pin':'482915','pin2':'482916'}); ok('không khớp' in r,'PIN mismatch rejected')
r,u=post('?p=ma-pin-luu',{'op':'dat','pin':'482915','pin2':'482915'}); ok('Đã lưu mã PIN' in r,'PIN saved')
ok('482915' not in php('echo Settings::get("rev_pin");'),'PIN stored hashed')
# 2) quản lý: mọi trang số liệu không còn số tiền
login('pinql','matkhau123')
for p in REV:
    h=get('?p='+p); m=MONEY.findall(visible(h)); ok(not m and 'Doanh thu đang khoá' in h and '"fmt":"vnd"' not in h,'locked: '+p+(' '+str(m[:3]) if m else ''))
h=get('?p=ql&e=orders'); ok('7.654.321' in h and 'DH-PIN' in h,'order amount stays visible for work')
f=re.search(r'<tr class="rec-sum">.*?</tr>',h,re.S); ok(f is not None and '***' in f.group(0) and not MONEY.search(f.group(0)),'order list total hidden')
h=get('?p=ql&e=customers&id='+cid); ok('7.654.321 đ' in h and re.search(r'Doanh số: <b class="gold">\*\*\*',h) is not None,'customer revenue hidden, their order visible')
h=get('?p=ql&e=campaigns&id='+kid); ok('8765432' not in h and '8.765.432' not in h and 'name="spend"' in h,'campaign revenue not in edit form')
t=dict(re.findall(r'name="(_ver|name|channel|spend)" value="([^"]*)"',h))
r,u=post('?p=ql-save',{'e':'campaigns','id':kid,'name':'CD PIN','channel':'Facebook Ads','spend':'2000000','status':'Đang chạy'},h)
ok(php('echo (int) Records::scalar("SELECT revenue FROM ka_campaigns WHERE id = '+kid+'"), "/", (int) Records::scalar("SELECT spend FROM ka_campaigns WHERE id = '+kid+'");')=='8765432/2000000','saving while locked keeps the real revenue')
h=get('?p=thong-bao'); ok('PINTEST' in h and '9.876.543' not in h,'notification: revenue hidden')
r=op.open(B+'?p=ql-csv&e=orders'); ok('ma-pin' in r.geturl(),'orders export needs PIN')
for p in ['phan-tich-san-csv','phan-tich-video-csv','phong-live-csv','tien-san-csv']:
    r=op.open(B+'?p='+p); ok('ma-pin' in r.geturl(),p+' needs PIN')
r=get('?p=ql-csv&e=campaigns'); ok('8765432' not in r and '***' in r,'campaign export masks revenue column')
r,u=post('?p=ai-api',{'a':'ask','q':'Doanh thu tháng này thế nào?'}); ok(not MONEY.search(json.loads(r).get('text','')),'KA AI does not tell revenue')
# 3) nhập mã
r,u=post('?p=ma-pin-luu',{'op':'mo','pin':'000001','back':'/?p=kinh-doanh'}); ok('Mã PIN không đúng, còn 4 lần' in r,'wrong PIN')
r,u=post('?p=ma-pin-luu',{'op':'mo','pin':'482915','back':'/?p=kinh-doanh'}); ok('p=kinh-doanh' in u and '***' not in main(r) and MONEY.search(visible(r)) is not None and 'Khoá doanh thu' in r,'right PIN opens and returns to page')
ok('Mã đơn' in get('?p=ql-csv&e=orders'),'export works when open')
r,u=post('?p=ma-pin-luu',{'op':'khoa','back':'/?p=kinh-doanh'}); ok('Doanh thu đang khoá' in r,'lock again by hand')
r,u=post('?p=ma-pin-luu',{'op':'mo','pin':'482915','back':'/?p=kinh-doanh'})
php('RevLock::closeAll();'); ok('Doanh thu đang khoá' in get('?p=kinh-doanh'),'owner can lock everyone')
for i in range(5): r,u=post('?p=ma-pin-luu',{'op':'mo','pin':'000002'})
ok('hết lượt' in r,'5 wrong tries')
r,u=post('?p=ma-pin-luu',{'op':'mo','pin':'482915'}); ok('Nhập sai quá nhiều' in r and 'Doanh thu đang khoá' in get('?p=kinh-doanh'),'right PIN refused after too many tries')
login('pinql','matkhau123'); r,u=post('?p=ma-pin-luu',{'op':'mo','pin':'482915'}); ok('Nhập sai quá nhiều' in r,'logging in again does not reset the limit')
login('hoang','matkhau123'); ok('nhập sai mã PIN' in get('?p=thong-bao'),'owner is told about wrong tries')
h=get('?p=ma-pin'); ok('Quản Lý' in main(h) and 'Đổi mã PIN' in h,'owner sees who opened')
login('pinnv','matkhau123'); h=get('?p=office'); ok('Đăng xuất' in h and not bad(h),'staff office page ok')
php('foreach (["pinql","pinad","pinnv"] as $u) Records::pdo()->prepare("DELETE FROM users WHERE username = ?")->execute([$u]); Records::pdo()->exec("DELETE FROM ka_orders WHERE code LIKE \'DH-PIN%\'"); Records::pdo()->exec("DELETE FROM ka_customers WHERE name = \'Khách PIN\'"); Records::pdo()->exec("DELETE FROM ka_campaigns WHERE name = \'CD PIN\'"); Settings::set("rev_pin", "");')
if FAILS: print('FAILS:',len(FAILS))
sys.exit(1 if FAILS else 0)
