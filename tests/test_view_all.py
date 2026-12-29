# Nhân viên xem được mọi mục như chủ (doanh số vẫn ***); thao tác, xuất tệp, tiền công ty, giá nhập vẫn theo phân quyền.
import sys, os, re, html, subprocess, urllib.error
from concurrent.futures import ThreadPoolExecutor
sys.path.insert(0, os.path.dirname(os.path.abspath(__file__)))
from http_client import *
ROOT=os.path.join(os.path.dirname(os.path.abspath(__file__)),'..')
FAILS=[]
def ok(c,m):
    print(('OK  ' if c else 'FAIL'),m)
    if not c: FAILS.append(m)
def php(code):
    r=subprocess.run(['php','-d','date.timezone=Asia/Ho_Chi_Minh','-r','chdir("'+ROOT+'"); require "app/bootstrap.php"; '+code],capture_output=True,text=True)
    if r.returncode or 'rror' in r.stderr: print(r.stdout,r.stderr)
    return r.stdout.strip()
def page(q):
    try: return 200,get(q)
    except urllib.error.HTTPError as ex: return ex.code,ex.read().decode()
def send(q,data):
    try: post(q,data); return 200
    except urllib.error.HTTPError as ex: return ex.code
def main(h): return h[h.find('<main'):h.find('<nav class="dock"')]
php('''if (!Users::find("xemnv")) Users::create("xemnv","Nhân Viên Xem","matkhau123","NV","staff");
$p=Records::pdo(); foreach (["orders"=>"code","customers"=>"name","suppliers"=>"name","candidates"=>"name","products"=>"name","stock_moves"=>"code","transactions"=>"code","purchase_orders"=>"code","employees"=>"name"] as $t=>$c) $p->exec("DELETE FROM ka_$t WHERE $c LIKE 'XEM %'");
$p->exec("INSERT INTO ka_customers (name, kind, created_by) VALUES ('XEM Khách','Đại lý','hoang')"); $c=$p->lastInsertId();
$p->exec("INSERT INTO ka_products (name, sku, price, cost, status, created_by) VALUES ('XEM SP','XEM1',50000,23457,'Đang bán','hoang')"); $s=$p->lastInsertId();
$p->prepare("INSERT INTO ka_orders (code, customer_id, order_date, total, paid, items, status, created_by) VALUES ('XEM DH',?,CURDATE(),7654321,0,?,'Đã xác nhận','hoang')")->execute([$c,json_encode([["product_id"=>(int)$s,"qty"=>3,"price"=>2551440]])]);
$p->exec("INSERT INTO ka_suppliers (name, created_by) VALUES ('XEM NCC','hoang')");
$p->exec("INSERT INTO ka_candidates (name, expected_salary, note, created_by) VALUES ('XEM UV','17543210','GHICHURIENG','hoang')");
$p->exec("INSERT INTO ka_stock_moves (code, product_id, kind, qty, unit_cost, created_by) VALUES ('XEM PN',$s,'Nhập',5,23457,'hoang')");
$p->exec("INSERT INTO ka_transactions (code, kind, amount, tx_date, status, note, created_by) VALUES ('XEM PC','Chi',6543217,CURDATE(),'Đã duyệt','Lương','hoang')");
$p->prepare("INSERT INTO ka_purchase_orders (code, order_date, status, total, paid, items, created_by) VALUES ('XEM PO',CURDATE(),'Đã đặt',8642097,0,?,'hoang')")->execute([json_encode([["product_id"=>(int)$s,"qty"=>3,"price"=>2880699]])]);
$p->exec("INSERT INTO ka_employees (name, salary, note, status, created_by) VALUES ('XEM NS',19753086,'GHICHURIENG','Chính thức','hoang')");
Settings::set("rev_pin", ""); $p->exec("DELETE FROM ka_security_events WHERE username = 'xemnv'");''')
SECRET=re.compile(r'(?:7\D?654\D?321|2\D?551\D?440|23\D?457|17543210|6\D?543\D?217|8\D?642\D?097|2\D?880\D?699|19\D?753\D?086|GHICHURIENG)(?!\d)')
ids={t:php(f'echo (int) Records::scalar("SELECT id FROM ka_{t} WHERE {c} LIKE \'XEM %\' LIMIT 1");') for t,c in [('orders','code'),('customers','name'),('candidates','name'),('products','name'),('stock_moves','code'),('transactions','code'),('purchase_orders','code'),('employees','name')]}
cj.clear(); h=get('?p=login'); post('?p=login',{'username':'xemnv','password':'matkhau123'},h); h=get('?p=office')
side=re.search(r'<aside class="sidebar".*?</aside>',h,re.S).group(0)
links=sorted({html.unescape(x) for x in re.findall(r'href="/(\?p=[^"#]+)"',side)})
ok(len(links)>60,'staff sidebar is as full as the owner\'s: %d links'%len(links))
MONEY=re.compile(r'(?<![\d.,])\d[\d.,]*\s*(?:đ|₫|triệu|tỷ)(?![\wÀ-ỹ])')
def one(q):
    c,h=page(q); return q,c,bad(h),h
with ThreadPoolExecutor(4) as ex: res=list(ex.map(one,links))
ok(not [(q,c,b) for q,c,b,h in res if c!=200 or b],'every sidebar link opens: '+str([(q,c,b[:1]) for q,c,b,h in res if c!=200 or b]))
for q in ['tong-quan','bao-cao','kinh-doanh','tmdt','thuong-hieu','kho','nhan-su','marketing','kol-koc','quan-tri-chien-luoc','cskh','phan-tich-san','tiktok-ads','ql&e=orders','ql&e=customers','ql&e=products','ql&e=employees','ql&e=candidates','ql&e=stock_moves','tai-chinh','ql&e=transactions','ql&e=purchase_orders','ql&e=suppliers','ql&e=ecom_settlements','tai-khoan','nhat-ky','ncc-trung','kiem-ke','chuyen-kho']:
    c,h=page('?p='+q); ok(c==200 and 'view-only' in h and not SECRET.search(h),'staff views '+q+str(re.findall('.{50}'+SECRET.pattern,h)[:2]))
for e,i in ids.items():
    c,h=page(f'?p=ql&e={e}&id={i}'); m=main(h)
    ok(c==200 and not SECRET.search(h),'staff opens one of '+e+' '+i+' '+str(c)+' without hidden figures'+str([h[max(0,x.start()-80):x.end()] for x in SECRET.finditer(h)][:2]))
for q in ['so-quy','gia-von-quy-cach','sp-tiktok','ql&e=products&new=1','ql&e=transactions&new=1','ql-csv&e=transactions','in-phieu&id='+ids['transactions'],'ql-nhap&e=products','ql-csv&e=customers','ql-csv&e=products','in-don&id='+ids['orders'],'tep&e=candidates&f=cv&id='+ids['candidates']]:
    c,h=page('?p='+q); ok(c==403 or 'chưa được cấp' in h or 'mã pin' in h.lower() and 'csv' in q,'still closed: '+q+' '+str(c))
ok(send('?p=ql-save',{'e':'products','name':'XEM MỚI','price':'1'})==403 and php('echo (int) Records::scalar("SELECT COUNT(*) FROM ka_products WHERE name = \'XEM MỚI\'");')=='0','cannot create')
send('?p=ql-save',{'e':'products','id':ids['products'],'name':'XEM HACK','price':'1'}); send('?p=ql-delete',{'e':'products','id':ids['products']})
ok(php('echo Records::find("products",'+ids['products']+')["name"] ?? "";')=='XEM SP','cannot edit or delete')
send('?p=ql-comment',{'e':'customers','id':ids['customers'],'body':'XEMCMT'}); ok(php('echo (int) Records::scalar("SELECT COUNT(*) FROM ka_comments WHERE body = \'XEMCMT\'");')=='0','cannot comment')
h=page('?p=tai-khoan&new=1&id=1')[1]; ok('name="password"' not in main(h),'account list has no edit form')
uid=php('echo (int) Users::find("xemnv")["id"];'); ok(send('?p=tai-khoan-luu',{'id':uid,'name':'X','username':'xemnv','level':'admin','active':'1'})==403 and php('echo Users::find("xemnv")["level"];')=='staff','cannot raise own level')
send('?p=ma-pin-luu',{'op':'dat','pin':'735192','pin2':'735192'}); ok(php('echo Settings::get("rev_pin");')=='','cannot set the PIN')
send('?p=bao-mat-luu',{'op':'bat-tat','on':'1'}); ok(php('echo Settings::get("device_confirm","0");')!='1','cannot change security settings')
php('Settings::set("rev_pin", password_hash("735192", PASSWORD_DEFAULT)); RevLock::closeAll();'); post('?p=ma-pin-luu',{'op':'mo','pin':'735192','back':'/?p=ql&e=orders'})
ok('7.654.321' in page('?p=ql&e=orders')[1] or '7.654.321' in page('?p=ql&e=orders&id='+ids['orders'])[1] or 'Khoá doanh thu' in page('?p=kinh-doanh')[1],'PIN opens sales')
for q in ['tai-chinh','ql&e=transactions','ql&e=transactions&id='+ids['transactions'],'ql&e=purchase_orders&id='+ids['purchase_orders'],'ql&e=stock_moves','ql&e=employees&id='+ids['employees'],'kho']:
    h=page('?p='+q)[1]; ok(not re.search(r'6\D?543\D?217|8\D?642\D?097|2\D?880\D?699|19\D?753\D?086|23\D?457(?!\d)',h),'still hidden with PIN: '+q)
php('Settings::set("rev_pin", ""); RevLock::closeAll(); foreach (["orders"=>"code","customers"=>"name","suppliers"=>"name","candidates"=>"name","products"=>"name","stock_moves"=>"code","transactions"=>"code","purchase_orders"=>"code","employees"=>"name"] as $t=>$c) Records::pdo()->exec("DELETE FROM ka_$t WHERE $c LIKE \'XEM %\'");')
# Người được anh uỷ quyền cấp tài khoản
php('foreach (["xemnv2"=>["","staff"],"xemkt"=>["tai-chinh","staff"],"xemql"=>["","manager"]] as $u=>[$m,$l]) { if (!Users::find($u)) Users::create($u,$u,"matkhau123","NV",$l); Users::update((int)Users::find($u)["id"],["modules"=>$m,"level"=>$l,"active"=>1]); } Users::update((int)Users::find("xemnv")["id"],["level"=>"staff","modules"=>"","active"=>1]); Settings::set("account_granters",""); Records::pdo()->exec("DELETE FROM ka_notifications WHERE body LIKE \'%xemnv2%\'");')
def uid(u): return php('echo (int) Users::find("'+u+'")["id"];')
def row(u,c): return php('echo Users::find("'+u+'")["'+c+'"];')
def login(u):
    cj.clear(); h=get('?p=login'); post('?p=login',{'username':u,'password':'matkhau123'},h)
base={'name':'xemnv','level':'staff','active':'1'}
ok(send('?p=tai-khoan-luu',{**base,'id':uid('xemnv'),'granter_form':'1','granter':'1'})==403 and php('echo Settings::get("account_granters","");')=='','staff cannot make self granter')
login('hoang'); send('?p=tai-khoan-luu',{**base,'id':uid('xemnv'),'granter_form':'1','granter':'1'}); ok(php('echo Settings::get("account_granters","");')=='xemnv','owner delegates account granting')
login('xemnv'); h=page('?p=tai-khoan&id='+uid('xemnv2'))[1]; ok('name="subs[]"' in h and 'view-only' not in h and 'name="granter"' not in h and 'value="admin"' not in main(h),'granter edits a staff account')
send('?p=tai-khoan-luu',{'id':uid('xemnv2'),'name':'xemnv2','level':'admin','modules[]':['tmdt','tai-chinh','kho'],'active':'1','granter_form':'1','granter':'1'})
ok(row('xemnv2','level')=='staff' and row('xemnv2','modules')=='cong-viec,tri-thuc,tmdt' and php('echo Settings::get("account_granters","");')=='xemnv','only safe modules, never a higher level: '+row('xemnv2','modules'))
ok('vừa sửa tài khoản xemnv2' in php('echo Records::query("SELECT body FROM ka_notifications WHERE username = ? ORDER BY id DESC LIMIT 1", [RevLock::owner()])[0]["body"] ?? "";'),'owner is told')
for u in ['hoang','xemql','xemkt','xemnv']:
    old=php('echo md5(json_encode(array_diff_key(Users::find("'+u+'"),["last_seen"=>1])));'); c=[send('?p=tai-khoan-luu',{'id':uid(u),'name':'HACK','password':'matkhau999','password_confirm':'matkhau999','active':'1'}),send('?p=tai-khoan-moi',{'id':uid(u)})]
    ok(c==[403,403] and php('echo md5(json_encode(array_diff_key(Users::find("'+u+'"),["last_seen"=>1])));')==old and 'name="password"' not in main(page('?p=tai-khoan&id='+uid(u))[1]),'granter cannot touch '+u)
send('?p=tai-khoan-luu',{'name':'Người Mới','username':'xemmoi','level':'admin','modules[]':['marketing','nhan-su'],'active':'1'}); ok(row('xemmoi','level')=='staff' and row('xemmoi','modules')=='cong-viec,tri-thuc,marketing','granter creates a staff account')
eid=php('echo (int) Records::scalar("SELECT id FROM ka_employees WHERE code = \'KA014\'");'); php('Records::query("SELECT 1"); file_put_contents("/tmp/ka014", (string) (Records::find("employees",'+eid+')["username"] ?? "")); Records::pdo()->exec("UPDATE ka_employees SET username = NULL WHERE id = '+eid+'");')
ok(send('?p=tai-khoan-luu',{'id':uid('xemnv2'),'name':'xemnv2','active':'1','employee_id':eid})==403,'granter cannot link the CFO profile')
php('Records::pdo()->prepare("UPDATE ka_employees SET username = ? WHERE id = '+eid+'")->execute([file_get_contents("/tmp/ka014") ?: null]);')
send('?p=ma-pin-luu',{'op':'dat','pin':'735192','pin2':'735192'}); ok(php('echo Settings::get("rev_pin");')=='','granter cannot set the PIN')
login('hoang'); send('?p=tai-khoan-luu',{'id':uid('xemql'),'name':'xemql','level':'manager','active':'1','granter_form':'1','granter':'1'}); login('xemql')
send('?p=tai-khoan-luu',{'id':uid('xemnv2'),'name':'xemnv2','level':'manager','modules[]':['kinh-doanh'],'active':'1'}); ok(row('xemnv2','modules')=='cong-viec,tri-thuc,kinh-doanh' and row('xemnv2','level')=='staff' and send('?p=tai-khoan-moi',{'id':uid('hoang')})==403,'a manager can be a granter too, with the same limits')
login('xemnv')
login('hoang')
h=main(page('?p=tai-khoan&id='+uid('xemnv2'))[1]); ok(h.count('data-mods-all')>=14 and h.count('name="subs[]"')>60,'account form lists every section with its small items')
def grant(*s): login('hoang'); send('?p=tai-khoan-luu',{'id':uid('xemnv2'),'name':'xemnv2','level':'staff','active':'1','subs_form':'1','subs[]':list(s)}); login('xemnv2')
grant('suppliers','tasks'); ok(row('xemnv2','modules')=='' and set(row('xemnv2','subs').split(','))=={'suppliers','tasks'},'small items saved: '+row('xemnv2','subs'))
ok(send('?p=ql-save',{'e':'suppliers','name':'XEM NCC NHO'})==200 and php('echo (int) Records::scalar("SELECT COUNT(*) FROM ka_suppliers WHERE name = \'XEM NCC NHO\'");')=='1','granted item can create')
ok(send('?p=ql-save',{'e':'warehouses','name':'XEM KHO NHO'})==403 and send('?p=ql-save',{'e':'customers','name':'XEM K NHO'})==403 and send('?p=ql-save',{'e':'projects','name':'XEM DA NHO'})==403 and send('?p=kiem-ke-luu',{'kho':'1'})==403,'items next to it cannot')
c,h=page('?p=ql&e=warehouses'); ok(c==200 and 'view-only' in h and 'view-only' not in page('?p=ql&e=suppliers')[1],'other items are view only')
login('hoang'); h=main(page('?p=tai-khoan&id='+uid('xemnv2'))[1]); ok(re.search(r'value="suppliers" checked',h) and not re.search(r'value="warehouses" checked',h),'form shows the saved ticks')
grant(); ok(send('?p=ql-save',{'e':'suppliers','name':'XEM NCC NHO 2'})==403,'unticked: right removed at once')
php('Records::pdo()->exec("DELETE FROM ka_suppliers WHERE name LIKE \'XEM %\'");'); login('xemnv')
php('Settings::set("account_granters",""); Records::pdo()->exec("DELETE FROM users WHERE username IN (\'xemnv2\',\'xemkt\',\'xemql\',\'xemmoi\')");')
ok('view-only' in page('?p=tai-khoan')[1],'right removed at once')
print('FAILS:',len(FAILS)); sys.exit(1 if FAILS else 0)
