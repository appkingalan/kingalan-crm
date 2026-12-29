# Trang Phân tích video + khung trên Dashboard CEO (chạy sau tests/test_video_report.php).
import sys, os, re
sys.path.insert(0, os.path.dirname(os.path.abspath(__file__)))
from http_client import *
FAILS=[]
def ok(c,m):
    print(('OK  ' if c else 'FAIL'),m)
    if not c: FAILS.append(m)
S='&shop=7494000000000001'
cj.clear(); h=get('?p=login'); post('?p=login',{'username':'hoang','password':'matkhau123'},h)
h=get('?p=tong-quan'); ok('id="phan-tich-video"' in h and 'Đề xuất hành động' in h and 'loc=tot' in h and not bad(h),'report on the CEO dashboard')
h=get('?p=phan-tich-video'+S); ok('Video bán tốt nhất' in h and '6.000.000đ' in h and 'ROAS chung' in h and '&lt;b&gt;chưa bán' in h and not bad(h),'full page, titles escaped')
def names(h): return [n for n in ['Video bán tốt nhất','Video hoàn nhiều','=ROAS thấp','Video đang tụt','Nhiều xem &lt;b','QC 07','QC 08'] if n in h[h.index('id="bang-video"'):]]
for k,want in {'hoan':['Video hoàn nhiều'],'dot':['QC 07'],'roas':['=ROAS thấp'],'xem':['Nhiều xem &lt;b'],'giam':['Video đang tụt'],'tot':['Video bán tốt nhất']}.items():
    h=get('?p=phan-tich-video'+S+'&loc='+k); ok(names(h)==want and not bad(h),'filter '+k+' '+str(names(h)))
h=get('?p=phan-tich-video'+S+'&q=@an.koc'); ok(names(h)==['Video hoàn nhiều','Video đang tụt'],'search by channel')
h=get('?p=phan-tich-video'+S+'&q=khongco'); ok('Không có video nào khớp' in h,'empty search')
h=get('?p=phan-tich-video'+S+'&xep=roas&chieu=tang'); b=h[h.index('id="bang-video"'):]; ok(b.index('QC 07')<b.index('=ROAS thấp')<b.index('Video bán tốt nhất')<b.index('Video hoàn nhiều'),'sort, unknown last')
h=get('?p=phan-tich-video'+S+'&ky=7&tr=99&loc[]=x&xep=zzz'); ok('Từng video' in h and not bad(h),'7 days, bad parameters ignored')
h=get('?p=phan-tich-video&shop=VN0'); ok('Đang lấy số từng video' in h and 'data.shop_analytics.public.read' in h and not bad(h),'missing permission explained')
c=get('?p=phan-tich-video-csv'+S); ok("'=ROAS thấp" in c and '6000000' in c and 'Hoàn huỷ cao' in c,'CSV export, no formula injection')
print('FAIL' if FAILS else 'ALL OK'); sys.exit(1 if FAILS else 0)
