# Gọi điện / họp nhóm: quyền vào họp của khách, phòng chờ, chuyển tín hiệu, cuộc gọi nhỡ (phần máy chủ, không cần camera).
import sys, os, json
sys.path.insert(0, os.path.dirname(os.path.abspath(__file__)))
from http_client import *
FAILS=[]
def ok(c,m):
    print(('OK  ' if c else 'FAIL'),m)
    if not c: FAILS.append(m)
class Web: # mỗi người một trình duyệt
    def __init__(s): s.o=urllib.request.build_opener(urllib.request.HTTPCookieProcessor(http.cookiejar.CookieJar())); s.csrf=''
    def req(s,q,d=None):
        try: r=s.o.open(B+q, urllib.parse.urlencode(d,doseq=True).encode() if d is not None else None)
        except urllib.error.HTTPError as e: r=e
        return r.read().decode(), r.geturl(), r.status
    def api(s,t,a,p=None,**d):
        d.update(a=a,t=t,_csrf=s.csrf)
        if p: d.update(pid=p['pid'],key=p['key'])
        b,_,c=s.req('?p=hop-api',d); j=json.loads(b); j['code']=c; return j
def cfg(h): return json.loads(re.search(r'id="meet-cfg">(.*?)</script>',h,re.S).group(1))
A=Web(); h=A.req('?p=login')[0]; A.req('?p=login',{'username':'hoang','password':'matkhau123','_csrf':tok(h)})
h=A.req('?p=chat')[0]; ok('Họp với đối tác' in h and 'value="video"' in h and not bad(h),'chat page has call buttons'); A.csrf=tok(h)
# link đối tác
h,u,_=A.req('?p=hop-tao',{'kind':'link','title':'Họp <nhà máy>','_csrf':A.csrf}); ok('Họp &lt;nhà máy&gt;' in h and not bad(h),'partner link listed, escaped')
t=re.search(r'hop&amp;t=([0-9a-f]{32})',h).group(1)
G=Web(); h,_,c=G.req('?p=hop&t='+t); k=cfg(h); G.csrf=k['csrf']
ok(c==200 and not k['staff'] and 'ringlist' not in h and 'sidenav' not in h and not bad(h),'guest page has no staff data')
ok(G.req('?p=chat')[1].endswith('p=login') and G.req('?p=hop-goi')[2]==401,'guest cannot open the CRM')
ok(G.req('?p=hop&t='+'0'*32)[2]==404,'wrong link')
ok(G.api(t,'vao',name=' ')['code']==400,'guest needs a name')
g=G.api(t,'vao',name='Chị Lan'); ok(g['state']=='cho' and not g['ice'],'guest waits')
ok(G.api(t,'nhip',g).get('wait') and 'people' not in G.api(t,'nhip',g),'waiting guest learns nothing')
a=A.api(t,'vao'); ok(a['state']=='vao' and a['ice'],'staff enters directly')
r=A.api(t,'nhip',a); ok([w['name'] for w in r['waiting']]==['Chị Lan'],'staff sees waiting guest')
ok(G.api(t,'duyet',g,id=g['pid'],ok=1)['code']==403,'guest cannot admit themselves')
ok(A.api(t,'nhip',{'pid':a['pid'],'key':'x'})['code']==403,'wrong key refused')
# chưa được duyệt mà rời rồi vào lại => vẫn phải chờ
G.api(t,'roi',g); g=G.api(t,'vao',g,name='Chị Lan'); ok(g['state']=='cho','leaving the queue does not grant entry')
A.api(t,'duyet',a,id=g['pid'],ok=1); r=G.api(t,'nhip',g,need_ice=1); ok(len(r['people'])==2 and r['ice'] and 'waiting' not in r and 'rings' not in r,'admitted')
# tín hiệu: tới đúng người, còn tới khi báo đã nhận
A.api(t,'nhip',a,out=json.dumps([{'to':g['pid'],'data':{'k':'offer','sdp':'x'}},{'to':999999,'data':{'k':'ice'}}]))
s=G.api(t,'nhip',g)['signals']; ok(len(s)==1 and s[0]['from']==a['pid'] and s[0]['data']['sdp']=='x','signal delivered')
ok(len(G.api(t,'nhip',g)['signals'])==1 and G.api(t,'nhip',g,ack=s[0]['id'])['signals']==[],'signal kept until acknowledged')
# tải lại trang sau khi được duyệt => vào thẳng; tự bấm rời => phải xin lại
G.api(t,'roi',g); g=G.api(t,'vao',g,name='Chị Lan'); ok(g['state']=='vao','reload keeps admission')
G.api(t,'roi',g,han=1); g=G.api(t,'vao',g,name='Chị Lan'); ok(g['state']=='cho','leaving on purpose needs a new approval')
A.api(t,'duyet',a,id=g['pid'],ok=1); A.api(t,'moi-ra',a,id=g['pid']); ok(G.api(t,'nhip',g).get('kicked')=='moi-ra' and G.api(t,'vao',g,name='Lan')['code']==403,'removed guest stays out')
# đủ người
ps=[]
for i in range(7):
    x=G.api(t,'vao',name='K%d'%i); A.api(t,'duyet',a,id=x['pid'],ok=1); ps.append(x)
x=G.api(t,'vao',name='K9'); ok(A.api(t,'duyet',a,id=x['pid'],ok=1)['code']==409,'limit of 8')
A.api(t,'khach',a,on=0); ok(G.api(t,'vao',name='Z')['code']==403,'link switched off'); 
ok(A.api(t,'ket-thuc',a).get('ok') and G.api(t,'nhip',ps[0]).get('ended') and G.api(t,'vao',name='Z')['code']==410,'ended for everyone')
# cuộc gọi trong phòng chat
h=A.req('?p=chat&dm=ka001')[0]; room=re.search(r'data-live-chat="(\d+)"',h).group(1); A.csrf=tok(h)
def call(): return re.search(r't=([0-9a-f]{32})',A.req('?p=hop-tao',{'room':room,'mode':'audio','_csrf':A.csrf})[1]).group(1)
t=call(); ok(call()==t,'second click joins the same call')
ok(G.req('?p=hop&t='+t)[0].count('chưa bật link mời')==1,'internal call closed to guests')
m=lambda: json.loads(A.req('?p=chat-api&a=messages&room='+room)[0])
ok(m()['meet']['mode']=='audio','chat shows the running call')
miss=lambda: sum('Cuộc gọi nhỡ' in x['body'] for x in m()['messages'])
n0=miss(); a=A.api(t,'vao'); r=A.api(t,'nhip',a); ok(r['rings'] and r['rings'][0]['state']=='reo','callee is ringing')
A.api(t,'roi',a,han=1); j=m(); ok(j['meet'] is None and 'Cuộc gọi nhỡ' in j['messages'][-1]['body'],'missed call written once'); ok(miss()==n0+1,'no duplicate')
print('FAIL' if FAILS else 'ALL OK'); sys.exit(1 if FAILS else 0)
