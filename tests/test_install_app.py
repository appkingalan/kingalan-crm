# Cài CRM lên điện thoại như app: manifest, icon, service worker, trang hướng dẫn mở được khi chưa đăng nhập.
import sys, os, re, json, struct
sys.path.insert(0, os.path.dirname(os.path.abspath(__file__)))
from http_client import *
FAILS=[]
def ok(c,m):
    print(('OK  ' if c else 'FAIL'),m)
    if not c: FAILS.append(m)
def raw(path): return op.open(B+path.lstrip('/')).read()
cj.clear()
m=json.loads(raw('/manifest.json'))
ok(m['display']=='standalone' and m['id']=='/' and m['scope']=='/','manifest opens full screen, id and scope kept')
ok(any(i.get('purpose')=='maskable' for i in m['icons']),'maskable icon for Android')
for i in m['icons']:
    b=raw(i['src']); ok('%dx%d'%struct.unpack('>II',b[16:24])==i['sizes'],'icon size '+i['sizes'])
h=get('?p=cai-app'); ok('Thêm vào Màn hình chính' in h and 'Cài trên Android' in h and 'name="password"' not in h and not bad(h),'install page is public')
h=get('?p=login'); ok('?p=cai-app' in h and 'manifest.json' in h and 'js/install.js' in h,'login page offers install')
sw=raw('/sw.js').decode(); ok("addEventListener('push'" in sw and '/offline.html' in sw,'service worker has push + offline page')
# Không được lưu trang CRM nào: chỉ trang báo mất mạng và logo
ok(re.findall(r"addAll\(\[(.*?)\]\)",sw)==["'/offline.html', '/assets/img/app/icon-192.png'"] and re.findall(r"\.put\(([^,]*),",sw)==["'/ka-push-dia-chi'"],'no CRM page is ever cached')
ok('Không kết nối được CRM' in raw('/offline.html').decode(),'offline page')
post('?p=login',{'username':'hoang','password':'matkhau123'},h)
h=get('?p=thong-bao'); ok('Cài app lên điện thoại' in h and 'data-app-back' in h and 'js/notify.js' in h and not bad(h),'install entry in account menu')
for s in m['shortcuts']: ok(not bad(get(s['url'][1:])),'shortcut '+s['name'])
if FAILS: print('LỖI:',FAILS); sys.exit(1)
