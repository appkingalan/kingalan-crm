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
# Loại, thêm lại, chỉnh ngay trên trang
V7='7600000000000000007'; SH={'shop':'7494000000000001','ky':'30'}
h=get('?p=phan-tich-video'+S+'&loc=dot'); ok('name="item[]" value="'+V7 in h and 'data-act="REMOVE"' in h and 'Loại khỏi quảng cáo' in h,'buttons in the table')
h=get('?p=phan-tich-video'+S+'&v='+V7); ok('id="sua-video"' in h and 'CD video' in h and 'CD phụ' in h and 'Ẩn khỏi đề xuất' in h and not bad(h),'edit panel lists the campaigns')
r,u=post('?p=phan-tich-video-sua',{**SH,'loc':'dot','action':'REMOVE_ALL','n':'5'},h); ok('Danh sách vừa đổi' in r,'whole group refused when the count changed')
r,u=post('?p=phan-tich-video-sua',{**SH,'loc':'tot','action':'REMOVE_ALL','n':'1'},h); ok('không loại cả nhóm được' in r,'good videos cannot be removed as a group')
h=get('?p=phan-tich-video'+S+'&loc=hoan'); ok('Loại</button>' in h and 'Loại khỏi quảng cáo' in h,'high refund group can be removed')
r,u=post('?p=phan-tich-video-sua',{**SH,'loc':'hoan','action':'REMOVE','item[]':'7600000000000000002'},h); ok('Đã loại 1 video' in r and 'CD phụ' in r,'high refund video removed'); ok(r.index('id="bang-video"')<r.index('Đã loại 1 video')<r.index('tta-tbl'),'result shown at the table, where the page scrolls')
r,u=post('?p=phan-tich-video-sua',{**SH,'loc':'loai','action':'ADD','item[]':'7600000000000000002'},r)
r,u=post('?p=phan-tich-video-sua',{**SH,'loc':'dot','action':'REMOVE_ALL','n':'1'},h); ok('Đã loại 1 video' in r and 'Nhóm này đã xử lý hết' in r and not bad(r),'whole group removed')
h=get('?p=phan-tich-video'+S+'&loc=loai'); ok(names(h)==['QC 07'] and 'data-act="ADD"' in h,'removed videos listed')
r,u=post('?p=phan-tich-video-sua',{**SH,'loc':'loai','action':'ADD','item[]':V7},h); ok('Đã thêm lại 1 video' in r and not bad(r),'added back')
r,u=post('?p=phan-tich-video-sua',{**SH,'v':V7,'action':'NOTE','note':'<b>quay lại</b>','item[]':V7},r); ok('Đã lưu ghi chú' in r and '&lt;b&gt;quay lại' in r and '<b>quay lại' not in r,'note saved, escaped')
r,u=post('?p=phan-tich-video-sua',{**SH,'action':'HIDE','item[]':V7},r); h=get('?p=phan-tich-video'+S+'&loc=an'); ok('Đã ẩn 1 video' in r and names(h)==['QC 07'],'hidden')
r,u=post('?p=phan-tich-video-sua',{**SH,'action':'SHOW','item[]':V7},h); ok('hiện lại' in r,'shown again')
r,u=post('?p=phan-tich-video-sua',{**SH,'action':'REMOVE','item[]':'123'},h); ok('Chọn ít nhất 1 video' in r,'unknown video refused')
cj.clear(); h=get('?p=login'); post('?p=login',{'username':'thuy','password':'thuypass123'},h)
h=get('?p=phan-tich-video'+S); ok('id="bang-video"' in h and 'name="item[]"' not in h and 'phan-tich-video-sua' not in h,'staff only looks')
r,u=post('?p=phan-tich-video-sua',{**SH,'action':'REMOVE','item[]':V7},h); ok('Chỉ quản lý' in r or 'chỉ xem' in r.lower(),'staff cannot remove')
print('FAIL' if FAILS else 'ALL OK'); sys.exit(1 if FAILS else 0)
