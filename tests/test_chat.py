# Chat nội bộ kiểu Zalo: quyền xem phòng, trả lời, cảm xúc, thu hồi, xoá phía mình, chuyển tiếp, ghim, tệp, nhóm, nhắc tên, tắt thông báo.
import sys, os, json, subprocess, uuid
sys.path.insert(0, os.path.dirname(os.path.abspath(__file__)))
from http_client import *
ROOT=os.path.dirname(os.path.dirname(os.path.abspath(__file__)))
FAILS=[]
def ok(c,m):
    print(('OK  ' if c else 'FAIL'),m)
    if not c: FAILS.append(m)
def php(code):
    r=subprocess.run(['php','-d','date.timezone=Asia/Ho_Chi_Minh','-r','require "app/bootstrap.php"; Records::ready(); $p=Records::pdo(); '+code],cwd=ROOT,capture_output=True,text=True)
    if r.returncode or 'rror' in r.stderr: print('php:',r.stdout[-300:],r.stderr[-300:])
    return r.stdout.strip()
CLEAN='''foreach (["ka_chat_reads","ka_notifications","ka_chat_reacts","ka_chat_hidden"] as $t) { $p->exec("DELETE FROM $t WHERE username LIKE 'tch\\\\_%'"); }
$p->exec("DELETE FROM ka_chat_messages WHERE room_id IN (SELECT id FROM ka_chat_rooms WHERE created_by LIKE 'tch\\\\_%') OR username LIKE 'tch\\\\_%'"); $p->exec("DELETE FROM ka_chat_rooms WHERE created_by LIKE 'tch\\\\_%'"); $p->exec("DELETE FROM users WHERE username LIKE 'tch\\\\_%'");'''
php(CLEAN+'''$h=password_hash("matkhau123",PASSWORD_DEFAULT); foreach ([["tch_an","An Trưởng Nhóm"],["tch_binh","Bình Thử"],["tch_chi","Chi Thử"],["tch_dung","Dũng Ngoài"]] as [$u,$n]) { $p->prepare("INSERT INTO users (username,name,role,level,modules,password_hash,active) VALUES (?,?,'','staff','chat',?,1)")->execute([$u,$n,$h]); }''')
class Web:
    def __init__(s,u):
        s.o=urllib.request.build_opener(urllib.request.HTTPCookieProcessor(http.cookiejar.CookieJar())); s.u=u
        h=s.raw('?p=login')[0].decode(); s.raw('?p=login',{'username':u,'password':'matkhau123','_csrf':tok(h)})
        s.html=s.raw('?p=chat')[0].decode(); s.csrf=tok(s.html)
    def raw(s,q,d=None,head={}):
        body=None
        if d is not None: body=urllib.parse.urlencode(d,doseq=True).encode()
        try: r=s.o.open(urllib.request.Request(B+q,body,head))
        except urllib.error.HTTPError as e: r=e
        return r.read(), r.status, r.headers
    def post(s,a,**d):
        d.update(a=a,_csrf=s.csrf); b,c,_=s.raw('?p=chat-api&a='+a,d); j=json.loads(b); j['code']=c; return j
    def get(s,a,**d):
        b,c,_=s.raw('?p=chat-api&'+urllib.parse.urlencode({'a':a,**d})); j=json.loads(b); j['code']=c; return j
    def upload(s,room,name,data,**d):
        bd=uuid.uuid4().hex; act=d.get('a','send'); d.update(a=act,room=room,_csrf=s.csrf)
        body=b''.join(('--%s\r\nContent-Disposition: form-data; name="%s"\r\n\r\n%s\r\n'%(bd,k,v)).encode() for k,v in d.items())
        body+=('--%s\r\nContent-Disposition: form-data; name="file"; filename="%s"\r\nContent-Type: application/octet-stream\r\n\r\n'%(bd,name)).encode()+data+('\r\n--%s--\r\n'%bd).encode()
        try: r=s.o.open(urllib.request.Request(B+'?p=chat-api&a='+act,body,{'Content-Type':'multipart/form-data; boundary='+bd}))
        except urllib.error.HTTPError as e: r=e
        return json.loads(r.read())
    def last(s,room): return s.get('messages',room=room)['messages'][-1]
    def room(s,r): return next((x for x in s.get('rooms')['rooms'] if x['id']==r),None)
an,binh,chi,dung=[Web('tch_'+u) for u in ('an','binh','chi','dung')]
ok('data-live-chat="' in an.html and 'chat-boot' in an.html and not bad(an.html),'page renders')
ok(an.post('group',name=' ')['code']==400,'group needs a name')
g=an.post('group',name='Nhóm <Thử>',**{'members[]':['tch_binh','tch_chi']})['room']
ok(binh.room(g)['title']=='Nhóm <Thử>' and binh.room(g)['unread']==0,'members see the group, system line is not unread')
# cửa sổ chat nhỏ ở góc phải (chat-dock.js mở ?p=chat&khung=1)
f=an.raw('?p=chat&khung=1&room=%d'%g)[0].decode(); ok('data-live-chat="%d"'%g in f and 'data-frame="min"' in f and 'class="topbar"' not in f and not bad(f),'small window shows the room without menus')
f=dung.raw('?p=chat&khung=1&room=%d'%g)[0].decode(); ok('data-live-chat' not in f and 'Nhóm &lt;Thử' not in f,'small window refuses an outsider')
f=an.raw('?p=chat&khung=1&go=1&dm=tch_binh')[0].decode(); ok('data-frame="min"' in f and '"go":true' in f,'small window opens a private chat by username')
f=an.raw('?p=danh-ba')[0].decode(); ok('data-talk="tch_binh"' in f and 'data-talk="tch_an"' not in f and 'js/chat-dock.js' in f,'avatars of others open a chat, own avatar does not')
# người ngoài không chạm được vào phòng, tin, tệp
m1=an.post('send',room=g,body='Chào nhóm QZX',cid='abc1')['id']
ok(an.post('send',room=g,body='Chào nhóm QZX',cid='abc1')['id']==m1 and len([m for m in an.get('messages',room=g)['messages'] if m['kind']=='text'])==1,'resending after a network error makes no duplicate')
ok(dung.room(g) is None and all(dung.get(a,room=g)['code']==404 for a in ('messages','info','older')) and dung.post('send',room=g,body='x')['code']==404,'outsider cannot read or write')
ok(all(dung.post(a,m=m1,e='👍')['code']==404 for a in ('react','recall','hide','pin','forward')),'outsider cannot act on a message')
ok(dung.get('find',q='Chào nhóm QZX')['messages']==[] and len(binh.get('find',q='chào nhóm qzx')['messages'])==1,'search only covers own rooms')
r=binh.room(g); ok(r['unread']==1 and 'Chào nhóm QZX' in r['last'],'unread counted')
j=binh.get('messages',room=g); v=j['v']; ok(j['messages'][-1]['body']=='Chào nhóm QZX' and binh.room(g)['unread']==0,'read')
st=lambda i: {u:('xem' if s>=i else 'nhận' if n>=i else 'chưa') for u,s,n in an.get('messages',room=g,after=1)['readers']}
ok(st(m1)=={'tch_binh':'xem','tch_chi':'chưa'},'sender sees who has read it and who has not received it')
chi.raw('?p=hop-goi&nhan=1'); ok(st(m1)['tch_chi']=='nhận','received (any open page, or the phone got the push), not read yet')
chi.get('messages',room=g); ok(st(m1)['tch_chi']=='xem','then read'); chi.post('leave',room=g)
# ai đang online
j=an.get('rooms'); ok({'tch_binh','tch_chi'}<=set(j['online']) and j['seen']['tch_binh']>0 and an.get('messages',room=g)['on']==3,'who is online')
php('$p->exec("UPDATE users SET last_seen = NOW() - INTERVAL 10 MINUTE WHERE username=\'tch_chi\'");'); j=an.get('rooms'); ok('tch_chi' not in j['online'] and 'tch_chi' in j['seen'],'gone offline')
chi.raw('?p=hop-goi'); ok('tch_chi' in an.get('rooms')['online'],'any open CRM page counts as online')
# trả lời, cảm xúc
m2=binh.post('send',room=g,body='Dạ em nhận',reply=m1)['id']; q=an.last(g)['reply']; ok(q['id']==m1 and q['body']=='Chào nhóm QZX','reply quotes the message')
other=an.post('dm',user='tch_dung')['room']; ok(an.post('send',room=other,body='y',reply=m1) and an.last(other)['reply'] is None,'cannot quote a message from another room')
v=an.get('messages',room=g)['v']; ok(binh.post('react',m=m1,e='❤️').get('ok') and binh.post('react',m=m1,e='<b>')['code']==400,'react, only allowed emojis')
c=[m for m in an.get('messages',room=g,after=m2,v=v)['messages'] if m['id']==m1]; ok(c and c[0]['reacts']==[{'e':'❤️','u':'tch_binh','n':'Bình Thử'}],'others receive the change to an old message')
binh.post('react',m=m1,e=''); ok(all(not m['reacts'] for m in an.get('messages',room=g)['messages']),'reaction removed')
# đang soạn tin
binh.post('typing',room=g); ok(an.get('messages',room=g,after=m2)['typing']==['tch_binh'],'typing shown'); binh.post('typing',room=g,on=0); ok(an.get('messages',room=g,after=m2)['typing']==[],'typing cleared')
# tệp: xem trực tiếp, tua từng đoạn, thu hồi là hết xem
png=bytes.fromhex('89504e470d0a1a0a0000000d49484452000000010000000108060000001f15c4890000000d49444154789c6360f8cfc0f01f0005050102cfa0bb5d0000000049454e44ae426082')
f=an.upload(g,'ảnh mẫu.png',png); i=f['id']; m=an.last(g); ok(m['file']['type']=='image' and m['file']['w']==1 and m['body']=='' and binh.room(g)['last'].endswith('[Hình ảnh]'),'image sent')
b,s,h=binh.raw('?p=chat-file&m=%d'%i); ok(b==png and h['Content-Type']=='image/png' and 'inline' in h['Content-Disposition'] and h['X-Content-Type-Options']=='nosniff','image shown inline')
b,s,h=binh.raw('?p=chat-file&m=%d'%i,head={'Range':'bytes=0-7'}); ok(s==206 and b==png[:8] and h['Content-Range']=='bytes 0-7/%d'%len(png),'partial content for video / audio players')
ok(binh.raw('?p=chat-file&m=%d'%i,head={'Range':'bytes=9999-'})[1]==416,'range past the end')
ok(dung.raw('?p=chat-file&m=%d'%i)[1]==403,'outsider cannot open the file')
s=an.upload(g,'x.svg',b'<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>')['id']; h=binh.raw('?p=chat-file&m=%d'%s)[2]; ok('attachment' in h['Content-Disposition'] and h['Content-Type']=='application/octet-stream','svg / html never opens on the CRM domain')
ok('error' in an.upload(g,'x.php',b'<?php'),'script refused')
a=an.upload(g,'ghi-am.webm',b'1234',voice=1,dur=5); ok(an.last(g)['file']['type']=='voice' and an.last(g)['file']['dur']==5,'voice message')
d=an.get('info',room=g); ok(len(d['media'])==1 and len(d['files'])==1 and d['owner']=='tch_an' and d['manage'] and not binh.get('info',room=g)['manage'],'info panel: media, files, owner')
# ghim, thu hồi, xoá phía mình
binh.post('pin',m=i); ok(an.get('messages',room=g)['pin']['id']==i,'pinned')
ok(binh.post('recall',m=i)['code']==403,'cannot recall somebody else\'s message')
n=lambda u: php('echo (int) $p->query("SELECT COUNT(*) FROM ka_notifications WHERE username=\''+u+'\' AND read_at IS NULL AND body LIKE \'%%bí mật%%\'")->fetchColumn();')
sec=an.post('send',room=g,body='bí mật 123')['id']; ok(n('tch_chi')=='1','member notified')
an.post('recall',m=sec); an.post('recall',m=i); j=binh.get('messages',room=g); x=json.dumps(j,ensure_ascii=False)
ok('bí mật' not in x and all(m['gone'] and not m['file'] for m in j['messages'] if m['id'] in (sec,i)) and j['pin'] is None and binh.raw('?p=chat-file&m=%d'%i)[1]==403,'recalled: text, file and pin gone for everyone')
ok(n('tch_chi')=='0' and binh.get('find',q='bí mật')['messages']==[],'recalled text gone from notifications and search')
php('$p->exec("UPDATE ka_chat_messages SET created_at = NOW() - INTERVAL 2 DAY WHERE id = %d");'%m2); ok(binh.post('recall',m=m2)['code']==400,'too old to recall')
binh.post('hide',m=m1); ok(all(m['id']!=m1 for m in binh.get('messages',room=g)['messages']) and any(m['id']==m1 for m in an.get('messages',room=g)['messages']),'deleted on my side only')
# chuyển tiếp: chỉ tới phòng mình được vào
fw=an.post('forward',m=m1,**{'rooms[]':[other,999999],'users[]':['tch_chi']}); ok(fw['n']==2 and dung.last(other)['body']=='Chào nhóm QZX' and binh.post('forward',m=m2,**{'rooms[]':[other]})['code']==400,'forward')
# tắt thông báo, nhắc tên
cnt=lambda: php('echo (int) $p->query("SELECT COALESCE(MAX(id),0) FROM ka_notifications WHERE username=\'tch_chi\'")->fetchColumn();')
chi.post('leave',room=g); chi.post('mute',room=g,on=1); k=cnt(); an.post('send',room=g,body='tin thường'); ok(cnt()==k and chi.room(g)['muted'],'muted room stays quiet')
an.post('send',room=g,body='@tch_chi xem giúp nhé'); k2=cnt(); ok(k2!=k and php('echo $p->query("SELECT body FROM ka_notifications WHERE id=%s")->fetchColumn();'%k2)=='An Trưởng Nhóm (Nhóm <Thử>): @Chi Thử xem giúp nhé','mention still rings, shows the name')
an.post('send',room=g,body='@all họp nhé'); ok(cnt()!=k2,'@all rings')
binh.post('pin-room',room=g,on=1); ok(binh.get('rooms')['rooms'][0]['id']==g,'pinned room first')
# nhóm
ok(binh.post('remove',room=g,user='tch_chi')['code']==403 and dung.post('add',room=g,**{'members[]':['tch_dung']})['code']==404,'only the owner removes, outsiders cannot join themselves')
binh.post('add',room=g,**{'members[]':['tch_dung']}); ok(dung.room(g)['unread']==0,'added member sees the group'); an.post('remove',room=g,user='tch_dung'); ok(dung.room(g) is None,'removed member loses access')
an.post('rename',room=g,name='Tên mới'); ok(binh.room(g)['title']=='Tên mới','renamed')
# ảnh nhóm
import zlib,struct
def png(w,h):
    c=lambda t,d: struct.pack('>I',len(d))+t+d+struct.pack('>I',zlib.crc32(t+d))
    return b'\x89PNG\r\n\x1a\n'+c(b'IHDR',struct.pack('>IIBBBBB',w,h,8,2,0,0,0))+c(b'IDAT',zlib.compress((b'\0'+b'\x40\x90\xf0'*w)*h))+c(b'IEND',b'')
ok(an.room(g)['img'] is None and 'error' in binh.upload(g,'x.png',b'<?php echo 1; ?>',a='photo'),'group photo must be a real image')
ok(binh.upload(g,'x.png',png(60,40),a='photo').get('ok') and an.room(g)['img'],'any member changes the group photo')
im=an.room(g)['img'].split('?')[1]; b,c,h=an.raw('?'+im); ok(c==200 and h['Content-Type'].startswith('image/') and dung.raw('?'+im)[1]==403,'group photo only for members')
ok('error' in dung.upload(g,'x.png',png(9,9),a='photo') and 'error' in an.upload(other,'x.png',png(9,9),a='photo'),'outsider and private chat cannot set a photo')
al=next(x['id'] for x in an.get('rooms')['rooms'] if x['kind']=='all'); ok('error' in an.upload(al,'x.png',png(9,9),a='photo') and not an.get('info',room=al)['photo'],'staff cannot change the company room photo')
ok(binh.post('photo',room=g,off=1).get('ok') and an.room(g)['img'] is None,'photo removed')
an.post('out',room=g); ok(an.room(g) is None and binh.get('info',room=g)['owner']=='tch_binh','owner leaves, next member takes over')
ok(an.post('rename',room=other,name='x')['code']==400,'private chat has no group actions')
# tải tin cũ
php('$r=%d; for ($i=0;$i<130;$i++) { $p->prepare("INSERT INTO ka_chat_messages (room_id, username, body) VALUES (?,?,?)")->execute([$r,"tch_binh","cũ $i"]); }'%g)
j=chi.get('messages',room=g); o=chi.get('older',room=g,before=j['messages'][0]['id']); ok(len(j['messages'])==50 and j['more'] and len(o['messages'])==50 and o['messages'][-1]['id']<j['messages'][0]['id'],'older messages by page')
t=chi.get('older',room=g,before=j['messages'][0]['id'],to=m1); ok(any(m['id']==m1 for m in t['messages']),'jump back to an old message')
php(CLEAN)
print('CHAT FAIL' if FAILS else 'CHAT OK'); sys.exit(1 if FAILS else 0)
