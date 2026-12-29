# Nhân viên live (phòng Livestream hoặc người live) tự có đủ mục Studio Live; thu nhập, vi phạm, sửa số của người khác vẫn đóng.
import sys, os, re, subprocess, urllib.error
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
    try: return get(q)
    except urllib.error.HTTPError as ex: return ex.read().decode()
def send(q,data):
    try: return post(q,data,page('?p=phong-live'))[0]
    except urllib.error.HTTPError as ex: return str(ex.code)
def main(h): return h[h.find('<main'):h.find('<nav class="dock"')]
def login(u):
    cj.clear(); h=get('?p=login'); post('?p=login',{'username':u,'password':'matkhau123'},h)
CLEAN='''$p=Records::pdo(); LiveRoom::hosts(); foreach (["shifts","runs","violations"] as $t) $p->exec("DELETE FROM ka_live_$t WHERE host_id IN (SELECT id FROM ka_live_hosts WHERE name LIKE 'TLS %')"); $p->exec("DELETE FROM ka_live_hosts WHERE name LIKE 'TLS %'"); $p->exec("DELETE FROM ka_live_sessions WHERE title LIKE 'TLS %'"); $p->exec("DELETE FROM users WHERE username LIKE 'tls_%'");'''
php(CLEAN+'''$d=(int)Records::scalar("SELECT id FROM ka_departments WHERE name='Livestream'"); foreach (["tls_a"=>$d,"tls_b"=>null,"tls_c"=>null] as $u=>$dep) { Users::create($u,"TLS ".$u,"matkhau123","NV","staff"); Users::update((int)Users::find($u)["id"],["modules"=>"","department_id"=>$dep]); }
foreach (["tls_a"=>41111,"tls_b"=>52222] as $u=>$w) $p->prepare("INSERT INTO ka_live_hosts (name,username,wage_hour,commission_pct) VALUES (?,?,?,1)")->execute(["TLS $u",$u,$w]);
$h=(int)Records::scalar("SELECT id FROM ka_live_hosts WHERE username='tls_b'"); $p->prepare("INSERT INTO ka_live_runs (host_id,kind,started_at,ended_at,m_tiktok_orders,m_tiktok_revenue,wage_hour,commission_pct,created_by) VALUES (?,'manual',?,?,5,7654321,52222,1,'tls_b')")->execute([$h,time()-7200,time()-3600]);
$p->prepare("INSERT INTO ka_live_violations (host_id,vdate,fine,note,created_by) VALUES (?,CURDATE(),63333,'TLS lỗi riêng','hoang')")->execute([$h]);''')
hid={u:php(f'echo (int) Records::scalar("SELECT id FROM ka_live_hosts WHERE username=\'{u}\'");') for u in ('tls_a','tls_b')}
run=php(f'echo (int) Records::scalar("SELECT id FROM ka_live_runs WHERE host_id={hid["tls_b"]}");')
TABS=['phong-live','phong-live&tab=lich','phong-live&tab=bao-cao','phong-live&tab=vi-pham','phong-live&tab=nguoi-live','phong-live&tab=ket-qua','studio-live','ql&e=live_sessions']
SECRET=re.compile(r'7\.654\.321|52\.222|63\.333|TLS lỗi riêng')
for u in ('tls_a','tls_b'):
    login(u); b=[q for q in TABS if 'view-only' in page('?p='+q) or bad(page('?p='+q))]
    ok(not b,u+' uses every Studio Live page: '+str(b))
login('tls_a')
leak=[(q,SECRET.findall(main(page('?p='+q)))) for q in TABS]; ok(not [x for x in leak if x[1]],'does not see another host\'s pay, sales, fines: '+str([x for x in leak if x[1]]))
ok('"rev":7654321' not in page('?p=phong-live-api') and '7654321' not in page('?p=phong-live-csv'),'nor in the live feed / export')
import datetime
d=(datetime.datetime.now()+datetime.timedelta(days=20)).strftime('%Y-%m-%d')
reg=lambda h: send('?p=phong-live-luu',{'op':'register','host_id':h,'date':d,'mode':'tuy-chon','from':'03:10','to':'04:10'})
n=lambda u: php(f'echo (int) Records::scalar("SELECT COUNT(*) FROM ka_live_shifts WHERE host_id={hid[u]}");')
reg(hid['tls_b']); ok(n('tls_b')=='0','cannot book a shift for someone else'); reg(hid['tls_a']); ok(n('tls_a')=='1','books own shift')
send('?p=phong-live-luu',{'op':'host','id':hid['tls_a'],'name':'TLS tls_a','username':'tls_a','wage_hour':'999999'}); send('?p=phong-live-luu',{'op':'delete-run','id':run}); send('?p=phong-live-luu',{'op':'rule','title':'TLS luật','fine':'1'})
ok(php(f'echo (int) LiveRoom::host({hid["tls_a"]})["wage_hour"], "|", LiveRoom::run({run}) ? 1 : 0, "|", (int) Records::scalar("SELECT COUNT(*) FROM ka_live_rules WHERE title=\'TLS luật\'");')=='41111|1|0','cannot change pay, rules or another host\'s run')
send('?p=ql-save',{'e':'live_sessions','title':'TLS phiên','live_date':d,'shift':'Ca 1','platform':'TikTok Shop'}); ok(php('echo (int) Records::scalar("SELECT COUNT(*) FROM ka_live_sessions WHERE title=\'TLS phiên\'");')=='1','writes a live session')
sid=php('echo (int) Records::scalar("SELECT id FROM ka_live_sessions WHERE title=\'TLS phiên\'");'); login('tls_b'); send('?p=ql-save',{'e':'live_sessions','id':sid,'title':'TLS SỬA','live_date':d,'shift':'Ca 1'})
ok(php(f'echo Records::find("live_sessions",{sid})["title"];')=='TLS phiên','cannot edit a session written by someone else')
login('tls_a'); ok('view-only' in page('?p=tiktok') and 'view-only' in page('?p=ql&e=products') and send('?p=ql-save',{'e':'products','name':'TLS SP'})=='403','other menus unchanged')
login('tls_c'); ok('view-only' in page('?p=phong-live'),'other staff still view only')
php(f'LiveRoom::q2("SELECT 1"); Records::pdo()->exec("UPDATE ka_live_hosts SET active=0 WHERE id={hid["tls_b"]}");'); login('tls_b'); ok('view-only' in page('?p=phong-live'),'stops when no longer a host')
login('hoang'); uid=php('echo Users::find("tls_a")["id"];'); h=main(page('?p=tai-khoan&id='+uid)); ok(h.count('nhân viên live tự có')==2,'account form shows the automatic items')
post('?p=tai-khoan-luu',{'id':uid,'name':'TLS tls_a','level':'staff','active':'1','subs_form':'1','subs[]':['tasks'],'department_id':php('echo Users::find("tls_a")["department_id"];')},h)
ok(php('echo Users::find("tls_a")["subs"], "|", Perm::userHas(Users::find("tls_a"),"phong-live") ? 1 : 0;')=='tasks|1','saving the form keeps them automatic')
php(CLEAN); print('FAILS:',len(FAILS)); sys.exit(1 if FAILS else 0)
