# Nhân viên tự điền KPI theo ngày / tuần / tháng, báo cáo kết quả kèm hình và tệp, lead duyệt / yêu cầu làm lại; việc được giao cũng đi qua lead.
import sys, os, re, json, subprocess, urllib.request, urllib.error, datetime
sys.path.insert(0, os.path.dirname(os.path.abspath(__file__)))
from http_client import *
FAILS=[]
def ok(c,m):
    print(('OK  ' if c else 'FAIL'),m)
    if not c: FAILS.append(m)
def php(code):
    r=subprocess.run(['php','-d','date.timezone=Asia/Ho_Chi_Minh','-r',"require 'app/bootstrap.php'; Records::ready(); $p=Users::pdo(); $q=fn($s,$a=[])=>Records::query($s,$a); "+code],capture_output=True,text=True)
    if r.returncode or 'Warning' in r.stdout+r.stderr: print(r.stdout[-600:],r.stderr[-600:])
    return r.stdout.strip()
CLEAN="""foreach (["DELETE FROM ka_work_results WHERE username LIKE 'tkp\\_%'","DELETE FROM ka_work_plans WHERE username LIKE 'tkp\\_%'","DELETE FROM ka_tasks WHERE title LIKE 'TKP %'",
"DELETE FROM ka_departments WHERE name LIKE 'TKP %'","DELETE FROM ka_notifications WHERE username LIKE 'tkp\\_%' OR body LIKE '%TKP %'","DELETE FROM users WHERE username LIKE 'tkp\\_%'"] as $s) $p->exec($s);"""
SETUP="""$p->exec("INSERT INTO ka_departments (name, head) VALUES ('TKP Media', 'tkp_lead')"); $d=(int)$p->lastInsertId();
foreach (['tkp_nv'=>'Nhân Viên KPI','tkp_lead'=>'Trưởng Nhóm KPI','tkp_khac'=>'Người Phòng Khác'] as $u=>$n) $p->prepare("INSERT INTO users (username,name,role,level,modules,password_hash,active,department_id) VALUES (?,?,'','staff','',?,1,?)")->execute([$u,$n,password_hash('matkhau123',PASSWORD_DEFAULT),$u==='tkp_khac'?null:$d]);"""
def login(u):
    cj.clear(); post('?p=login',{'username':u,'password':'matkhau123'},get('?p=login'))
def api(data,files=(),h=None):
    t=tok(h or get('?p=du-an')); b='----kpi'; out=b''
    for k,v in {**data,'_csrf':t}.items(): out+=('--%s\r\nContent-Disposition: form-data; name="%s"\r\n\r\n%s\r\n'%(b,k,v)).encode()
    for n,c in files: out+=('--%s\r\nContent-Disposition: form-data; name="files[]"; filename="%s"\r\nContent-Type: application/octet-stream\r\n\r\n'%(b,n)).encode()+c+b'\r\n'
    out+=('--%s--\r\n'%b).encode()
    try: return json.loads(op.open(urllib.request.Request(B+'?p=kpi-api',out,{'Content-Type':'multipart/form-data; boundary='+b})).read())
    except urllib.error.HTTPError as e: return json.loads(e.read())
def status(q):
    try: r=op.open(B+q); return r.status,r.read(),r.headers
    except urllib.error.HTTPError as e: return e.code,b'',e.headers
def one(sql): return php("echo $q(\"%s\")[0]['x'] ?? '';"%sql)
PNG=bytes.fromhex('89504e470d0a1a0a0000000d49484452000000010000000108060000001f15c4890000000d49444154789c6360f8cfc000000301010018dd8db00000000049454e44ae426082')
day=datetime.datetime.now(datetime.timezone(datetime.timedelta(hours=7))).strftime('%Y-%m-%d')
try:
    php(CLEAN+SETUP)
    login('tkp_nv')
    h=get('?p=du-an'); ok('data-kp-add' in h and 'Trưởng Nhóm KPI' in h and 'Cả đội' not in h and not bad(h),'staff sees own KPI form and who approves')
    for ky in ['ngay','tuan','thang']: ok(api({'op':'them','ky':ky,'ngay':day,'title':'TKP video '+ky,'target':'20','unit':'video'}).get('ok'),'add line for '+ky)
    ok('error' in api({'op':'them','ky':'ngay','ngay':day,'title':' '}) and 'error' in api({'op':'them','ky':'ngay','ngay':day,'title':'TKP x','target':'nhiều'}),'empty title and bad number refused')
    h=get('?p=du-an&ky=thang'); ok('TKP video thang' in h and 'TKP video ngay' not in h,'each period has its own lines')
    pid=one("SELECT id x FROM ka_work_plans WHERE title='TKP video ngay'")
    ok(api({'op':'so','id':pid,'actual':'7,5'}).get('ok') and float(one('SELECT actual x FROM ka_work_plans WHERE id=%s'%pid))==7.5,'update what is done so far')
    ok('Không cho phép' in api({'op':'gui','id':pid,'actual':'18','body':'x'},[('a.php',b'<?php')]).get('error','') and one('SELECT status x FROM ka_work_plans WHERE id=%s'%pid)=='dang','unsafe file refused, line unchanged')
    ok(api({'op':'gui','id':pid,'actual':'18','body':'TKP đã quay 18 video'},[('ảnh kết quả.png',PNG),('bao cao.docx',b'PK-docx')]).get('ok'),'report with text, image and file')
    ok('error' in api({'op':'gui','id':pid,'body':'lần 2'}) and 'error' in api({'op':'sua','id':pid,'title':'TKP đổi'}) and 'error' in api({'op':'duyet','id':pid}),'locked while waiting, no self approval')
    rid=one('SELECT id x FROM ka_work_results WHERE ref_id=%s'%pid)
    c,b,hd=status('?p=kpi-tep&r='+rid+'&i=0'); ok(c==200 and b==PNG and hd['Content-Type']=='image/png','sender opens the image')
    c,b,hd=status('?p=kpi-tep&r='+rid+'&i=1'); ok(b==b'PK-docx' and hd['Content-Disposition'].startswith('attachment'),'document downloads')
    login('tkp_khac'); ok(status('?p=kpi-tep&r='+rid+'&i=0')[0]==403 and 'error' in api({'op':'duyet','id':pid}) and 'TKP đã quay' not in get('?p=du-an&kt=duyet'),'other department sees and approves nothing')
    ok(one("SELECT COUNT(*) x FROM ka_notifications WHERE username='hoang' AND body LIKE '%TKP video ngay%18 / 20 video%'")=='1','owner is told too')
    login('tkp_lead')
    ok(one("SELECT COUNT(*) x FROM ka_notifications WHERE username='tkp_lead' AND body LIKE '%TKP video ngay%18 / 20 video%'")=='1','lead is notified')
    h=get('?p=du-an'); ok('Chờ tôi xem (1)' in h and 'TKP đã quay 18 video' in h and 'data-kp-op="duyet"' in h and '18 / 20 video' in h and not bad(h),'lead lands on what is waiting')
    ok(status('?p=kpi-tep&r='+rid+'&i=0')[1]==PNG,'lead opens the image')
    h=get('?p=du-an&kt=doi'); ok('Nhân Viên KPI' in h and 'Người Phòng Khác' not in h.split('id="giao-viec"')[0] and '90%' in h,'team view: own team only')
    ok(api({'op':'lai','id':pid,'note':'TKP thêm 2 video'}).get('ok'),'redo with a note')
    login('tkp_nv'); h=get('?p=du-an&kt=toi'); ok('TKP thêm 2 video' in h and 'Cần làm lại' in h,'staff sees the reason')
    ok('error' in api({'op':'xoa','id':pid}),'reported line is kept')
    ok(api({'op':'gui','id':pid,'actual':'20','body':'TKP đủ 20'}).get('ok') and api({'op':'rut','kind':'kpi','id':pid}).get('ok') and api({'op':'gui','id':pid,'actual':'20','body':'TKP đủ 20 rồi'}).get('ok'),'send, take back, send again')
    login('tkp_lead'); ok(api({'op':'duyet','id':pid}).get('ok') and 'error' in api({'op':'duyet','id':pid}),'approve once')
    ok(one("SELECT COUNT(*) x FROM ka_notifications WHERE username='tkp_nv' AND body LIKE '%đã OK%TKP video ngay%'")=='1','staff told it is approved')
    login('tkp_nv'); ok('error' in api({'op':'sua','id':pid,'title':'TKP đổi'}) and 'error' in api({'op':'so','id':pid,'actual':'99'}),'approved line is locked')
    nxt=(datetime.date.fromisoformat(day)+datetime.timedelta(days=1)).isoformat()
    ok(api({'op':'chep','ky':'ngay','ngay':nxt}).get('ok') and one("SELECT CONCAT(title,'|',ROUND(actual),'|',status) x FROM ka_work_plans WHERE start='%s' AND username='tkp_nv'"%nxt)=='TKP video ngay|0|dang' and 'error' in api({'op':'chep','ky':'ngay','ngay':nxt}),'copy to the next day, no duplicates')
    # Việc được giao: người làm không tự đóng, phải báo cáo
    tid=php("$p->exec(\"INSERT INTO ka_tasks (title,status,assignee,created_by,`repeat`,deadline) VALUES ('TKP việc giao','Đang làm','tkp_nv','tkp_lead','Hằng ngày',NOW())\"); echo $p->lastInsertId();")
    h=get('?p=ql&e=tasks&id='+tid); ok('data-kp-send="task"' in h and not bad(h),'task page has the report button')
    ok(api({'op':'gui','kind':'task','id':tid,'body':'TKP xong việc'},[('a.png',PNG)]).get('ok') and one('SELECT status x FROM ka_tasks WHERE id='+tid)=='Hoàn thành','assignee completes an assigned task at once')
    N="SELECT COUNT(*) x FROM ka_tasks WHERE title='TKP việc giao'"
    ok(one(N)=='2','repeating task creates the next one')
    ok(one("SELECT COUNT(*) x FROM ka_notifications WHERE username='tkp_lead' AND body LIKE '%TKP việc giao%'")=='1','one notice to the lead, not two')
    ok(one("SELECT COUNT(*) x FROM ka_notifications WHERE username='hoang' AND read_at IS NULL AND body LIKE '%TKP %'")=='1' and one("SELECT body x FROM ka_notifications WHERE username='hoang' AND body LIKE '%TKP việc giao%'")!='','owner gets one merged notice')
    login('hoang'); h=get('?p=du-an&kt=duyet'); ok('TKP xong việc' in h and 'Cần làm lại' in h,'owner sees it although the person has a lead')
    ok(api({'op':'lai','kind':'task','id':tid}).get('ok') and one('SELECT status x FROM ka_tasks WHERE id='+tid)=='Đang làm','owner sends it back, no note needed')
    login('tkp_nv'); h=get('?p=ql&e=tasks&id='+tid); ok('Cần làm lại' in h,'staff sees it must be redone')
    r,_=post('?p=du-an-viec',{'id':tid,'status':'Hoàn thành'},h); ok(one("SELECT CONCAT(t.status,'|',r.status) x FROM ka_tasks t JOIN ka_work_results r ON r.ref_id=t.id AND r.kind='task' WHERE t.id=%s ORDER BY r.id DESC LIMIT 1"%tid)=='Hoàn thành|cho' and one(N)=='2','completing anywhere else also sends it, no second repeat')
    login('tkp_lead'); h=get('?p=ql&e=tasks&id='+tid); ok('TKP xong việc' in h and 'data-kp-op="duyet"' in h and not bad(h),'lead reviews on the task page')
    ok(api({'op':'duyet','kind':'task','id':tid}).get('ok') and one("SELECT CONCAT(status,'|',ROUND(progress)) x FROM ka_tasks WHERE id="+tid)=='Hoàn thành|100' and one("SELECT status x FROM ka_work_results WHERE kind='task' AND ref_id="+tid+" ORDER BY id DESC LIMIT 1")=='duyet' and 'error' in api({'op':'duyet','kind':'task','id':tid}),'lead presses OK once')
    login('hoang'); h=get('?p=du-an&kt=doi&ky=ngay'); ok('Nhân Viên KPI' in h and 'Người Phòng Khác' in h and not bad(h),'CEO sees everyone')
finally:
    php("foreach ($q(\"SELECT files FROM ka_work_results WHERE username LIKE 'tkp\\_%'\") as $r) foreach (json_decode($r['files'],true) ?: [] as $f) @unlink(Records::uploadDir().'/'.$f['f']); "+CLEAN)
print('ĐẠT' if not FAILS else 'LỖI: '+', '.join(FAILS)); sys.exit(1 if FAILS else 0)
