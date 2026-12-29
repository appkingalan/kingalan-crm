# Giao diện gọn trên điện thoại cho nhân viên: 5 ô ở trang chủ, thanh dưới 5 mục; máy tính và quản trị giữ nguyên.
import sys, os, re, subprocess
sys.path.insert(0, os.path.dirname(os.path.abspath(__file__)))
from http_client import *
FAILS=[]
def ok(c,m):
    print(('OK  ' if c else 'FAIL'),m)
    if not c: FAILS.append(m)
def php(code): return subprocess.run(['php','-d','date.timezone=Asia/Ho_Chi_Minh','-r',"define('BASE_PATH',getcwd()); require 'app/bootstrap.php'; $p=Users::pdo(); "+code],capture_output=True,text=True).stdout
CLEAN="$p->exec(\"DELETE FROM users WHERE username='tph_nv'\"); $p->exec(\"DELETE FROM ka_attendance WHERE username='tph_nv'\");"
IP='Mozilla/5.0 (iPhone; CPU iPhone OS 18_0 like Mac OS X) AppleWebKit/605.1.15 Version/18.0 Mobile/15E148 Safari/604.1'
def ua(s): op.addheaders=[('User-Agent',s)]
old=list(op.addheaders)
def login(u):
    cj.clear(); post('?p=login',{'username':u,'password':'matkhau123'},get('?p=login'))
LINKS=['?p=cham-cong','?p=lich-lam-viec','?p=ka-ai','?p=chat','?p=thong-bao']
def bar(h):
    m=re.search(r'<nav class="mnav".*?</nav>',h,re.S); return re.findall(r'href="/?([^"]*)"',m.group(0)) if m else []
try:
    print(php(CLEAN+"Attendance::db(); $p->prepare(\"INSERT INTO users (username,name,role,level,modules,password_hash,active) VALUES ('tph_nv','Nhân Viên Thử','','staff','cong-viec,chat',?,1)\")->execute([password_hash('matkhau123',PASSWORD_DEFAULT)]);"),end='')
    ua(IP); login('tph_nv')
    h=get(''); ok('data-page="trang-chu"' in h and not bad(h),'staff phone home is the short one')
    ok(all(l in h.split('class="ph"')[1].split('ph-foot')[0] for l in LINKS),'five items on phone home')
    ok('Xem thêm' in h and '?ban=3d' in h,'the rest stays reachable')
    ok('data-page="office"' in get('?ban=3d'),'3D office still opens on phone')
    for pg in ['cham-cong','lich-lam-viec','thong-bao','chat']: ok(bar(get('?p='+pg))==LINKS,'bottom bar on '+pg)
    ok('Chấm công' in post('?p=cham-cong-bam',{},h)[0],'punch from phone home')
    ok('Vào ca' in get(''),'home shows punch time')
    ua('Mozilla/5.0 (Windows NT 10.0) Chrome/140'); ok('data-page="office"' in get(''),'staff computer keeps 3D office')
    ua(IP); login('hoang')
    ok('data-page="office"' in get('') and '?p=cong-viec' in bar(get('?p=cham-cong')),'admin phone unchanged')
finally:
    php(CLEAN); op.addheaders=old
print('ĐẠT' if not FAILS else 'LỖI: '+', '.join(FAILS)); sys.exit(1 if FAILS else 0)
