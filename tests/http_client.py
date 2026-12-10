# Trình duyệt giả lập tối giản (giữ cookie, lấy mã CSRF) cho kiểm thử.
import re, sys, urllib.request, urllib.parse, http.cookiejar
import os
B=os.environ.get('BASE_URL','http://127.0.0.1:8080/')
cj=http.cookiejar.CookieJar()
op=urllib.request.build_opener(urllib.request.HTTPCookieProcessor(cj))
def get(q=''):
    r=op.open(B+q); return r.read().decode()
def tok(h):
    m=re.search(r'name="_csrf" value="([^"]+)"',h) or re.search(r'name="csrf-token" content="([^"]+)"',h)
    return m.group(1)
def post(q,data,h=None):
    h=h or get('?p=du-lieu')
    data=dict(data); data['_csrf']=tok(h)
    body=urllib.parse.urlencode(data,doseq=True).encode()
    r=op.open(B+q,body); return r.read().decode(), r.geturl()
def bad(h):
    return re.findall(r'(Fatal error|Warning|Notice|Deprecated|Uncaught)[^<]{0,300}',h)
