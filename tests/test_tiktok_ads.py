# Kiểm thử trang Quảng cáo TikTok (GMV Max) với máy chủ giả tests/mock_tiktok_ads.php.
# Chạy sau test_business.py + test_staff.py và php tests/seed_tiktok.php.
import sys, os, re, urllib.request, urllib.parse
sys.path.insert(0, os.path.dirname(os.path.abspath(__file__)))
from http_client import *
FAILS=[]
def ok(c,m):
    print(('OK  ' if c else 'FAIL'),m)
    if not c: FAILS.append(m)
LOG='/tmp/ka_mock_ads.log'
open(LOG,'w').close()
class NoRedir(urllib.request.HTTPRedirectHandler):
    def redirect_request(self,*a,**k): return None
nr=urllib.request.build_opener(urllib.request.HTTPCookieProcessor(cj),NoRedir)
def login(u,p):
    cj.clear(); h=get('?p=login'); post('?p=login',{'username':u,'password':p},h)
login('hoang','matkhau123')
h=get('?p=tiktok-ads'); ok('Bước 2: kết nối tài khoản quảng cáo' in h and not bad(h),'page asks to connect')
ok('Quảng cáo TikTok (GMV Max)' in h,'nav link')
# Kết nối: chuyển sang trang cấp quyền của TikTok (không theo redirect)
body=urllib.parse.urlencode({'_csrf':tok(h)}).encode()
try: nr.open(B+'?p=tiktok-ads-connect',body); loc=''
except urllib.error.HTTPError as ex: loc=ex.headers.get('Location','')
ok('business-api.tiktok.com/portal/auth' in loc and 'app_id=test-app' in loc and 'tiktok-ads-callback.php' in loc,'redirect to TikTok auth')
state=urllib.parse.parse_qs(urllib.parse.urlparse(loc).query).get('state',[''])[0]
r=get('tiktok-ads-callback.php?auth_code=good-code&state=wrong'); ok('không khớp' in r,'bad state rejected')
# state đã bị huỷ sau lần sai => kết nối lại
h=get('?p=tiktok-ads'); body=urllib.parse.urlencode({'_csrf':tok(h)}).encode()
try: nr.open(B+'?p=tiktok-ads-connect',body); loc=''
except urllib.error.HTTPError as ex: loc=ex.headers.get('Location','')
state=urllib.parse.parse_qs(urllib.parse.urlparse(loc).query).get('state',[''])[0]
r=get('tiktok-ads-callback.php?auth_code=good-code&state='+state)
ok('Đã kết nối tài khoản quảng cáo: QC Q.P Cosmetique' in r,'callback saved account')
ok('nhập tỉ giá' in r,'USD account asks for exchange rate')
r,u=post('?p=tiktok-ads-settings',{'usd_rate':'27.000','vat_pct':'10'}); ok('Đã lưu cài đặt' in r and 'value="27.000"' in r,'settings saved')
r,u=post('?p=tiktok-ads-sync',{'days':'1'},r); ok('Đồng bộ xong' in r and '3 chiến dịch' in r,'sync ok')
ok('Hana_2610' in r and 'Sp lẻ - 2105' in r and 'Hana Auto 1402' in r,'campaigns listed')
ok('6.966.000đ' in r,'C1 cost USD->VND (258 x 27000)')
ok('21.060.000đ' in r,'C1 TikTok revenue')
ok('1.360.000đ' in r and '7 đơn · huỷ 1' in r,'C1 real revenue = money to wallet (settled + TikTok estimate) from CRM orders')
ok('Doanh thu tổng' in r and 'data-l="Doanh thu tổng"' in r,'gross revenue column')
ok('Doanh thu tổng (khách trả)' in r,'gross revenue KPI card')
ok('Doanh thu TikTok báo' in r,'TikTok-reported revenue card')
ok('6 đơn đã quyết toán' in r and '1 đơn TikTok ước tính' in r and '1 đơn tạm tính theo TB 30 ngày (20,0%)' in r,'fee sources per order shown')
ok('Doanh thu thực (tiền về ví)' in r and 'name="fee_pct"' not in r and 'Chưa nhập' not in r,'no fixed platform fee setting')
ok('-6.076.000đ' in r,'C1 profit = real - fee - VAT - COGS - ads')
ok('Đang lỗ' in r and 'Lãi cao — nên tăng' in r and 'Không chạy QC' in r,'verdicts')
ok('1 SKU bán ra chưa có' in r and 'SKU-B' in r,'missing COGS warning')
ok('16.200.000đ' in r,'budget 600 USD -> VND')
ok('Serum Hana Heal 20ml' in r and 'Bông tẩy trang Dermapad' in r,'SPU table with titles')
import datetime as _dt
# Bảng theo giờ chỉ hiện tới giờ hiện tại của hôm nay: trước 8h sáng thì dòng 8h chưa có
ok(('>8h<' in r and '4,00' in r) if _dt.datetime.now().hour >= 8 else ('>8h<' not in r),'hourly table ROI 400/100')
ok('Đang chạy 2' in r and 'Đang lỗ 1' in r and 'Nên tăng 1' in r and 'Không chạy 1' in r,'filter chip counts (idle hidden)')
ok(re.search(r'<tr data-f="idle"[^>]*hidden>',r) is not None,'idle campaign row hidden by default')
ok(not bad(r),'no PHP errors')
# Dashboard CEO: số sàn thật, cùng định nghĩa và khớp trang Quảng cáo
import datetime
td=datetime.date.today().isoformat()
dq=get('?p=tong-quan&from='+td+'&to='+td)
ok('Kết quả sàn TMĐT' in dq and not bad(dq),'CEO dashboard marketplace panel renders')
ok('1.880.000đ' in dq and '8 đơn · huỷ 1' in dq,'dashboard gross revenue whole shop (cancelled + unpaid excluded)')
ok('1.504.000đ' in dq,'dashboard money to wallet whole shop (settled + estimate + 30d avg)')
ok('330.000đ' in dq,'dashboard COGS whole shop')
ok('Chờ kết nối' in dq and 'Shopee' in dq,'Shopee shows waiting, no numbers')
ok('Dữ liệu mẫu' not in dq,'no sample-data blocks on CEO dashboard')
adsCost=re.search(r'Chi phí quảng cáo</small>\s*<strong>([^<]+)</strong>',r)
adsRev=re.search(r'Doanh thu tổng \(khách trả\)</small>\s*<strong>([^<]+)</strong>',r)
adsPay=re.search(r'Doanh thu thực \(tiền về ví\)</small>\s*<strong>([^<]+)</strong>',r)
rec=re.search(r'chi QC ([^·]+) · khách trả ([^·]+) · tiền về ví ([^·]+) ·',dq)
ok(adsCost and adsRev and adsPay and rec and [x.strip() for x in rec.groups()]==[adsCost.group(1),adsRev.group(1),adsPay.group(1)],'dashboard reconciles with TikTok ads page: %s vs %s'%(rec and rec.groups(),[m and m.group(1) for m in (adsCost,adsRev,adsPay)]))
dc=re.search(r'Chi phí quảng cáo</small>\s*<strong>([^<]+)</strong>',dq)
ok(dc and dc.group(1)==adsCost.group(1),'dashboard ad spend = ads page ad spend')
# Báo cáo doanh thu tổng thể (bấm từ ô Doanh thu tháng)
ok("bao-cao&amp;from=" in dq,'revenue tile links to report with month range')
rq=get('?p=bao-cao&from='+td+'&to='+td)
ok('Báo cáo doanh thu chi tiết' in rq and not bad(rq),'revenue report renders')
ok('1.880.000đ' in rq and '1.504.000đ' in rq and '330.000đ' in rq,'report marketplace numbers = dashboard')
ok('SKU-A' in rq and 'SKU bán chạy' in rq,'top SKUs listed')
ok('Kết quả kinh doanh sàn TMĐT' in rq and '= Lãi sàn' in rq,'P&L table')
ok('Dữ liệu mẫu' not in rq and '48,6 tỷ' not in rq,'no sample data on report')
ok(dc and adsCost and ('Chi phí quảng cáo</small>\n                <strong>'+adsCost.group(1)) in rq,'report ad spend = ads page')
mq=get('?p=ql&e=products&thieu_gia_von=1')
ok('Đang bán, thiếu giá vốn' in mq and 'checked' in mq and not bad(mq),'missing-cost filter on products list')
ok('thieu_gia_von=1' in dq,'dashboard warning links to missing-cost filter')
# Bảng bán hàng trực tiếp trên Tổng quan
ok('Xếp hạng cửa hàng' in dq and 'data-kc="bh-trend"' in dq and 'Xếp hạng SKU theo doanh thu' in dq,'live sales board renders')
ok('<strong>1.880.000</strong>' in dq and '<strong>8</strong>' in dq,'live board today revenue + orders (cancelled/unpaid excluded)')
ok('<b>SKU-A</b>' in dq,'SKU ranking lists SKU-A')
bq=get('?p=tong-quan&bh_pf=shopee'); ok('<strong>0</strong>' in bq and not bad(bq),'platform filter (Shopee not connected) shows 0')
h=get('?p=tiktok-ads-check'); ok('"store_list"' in h and '"ok": true' in h and 'tok-123' not in h,'admin API check page, token hidden')
C1='1880085452773394'
r,u=post('?p=tiktok-ads-edit',{'campaign_id':C1,'field':'budget','value':'20.000.000'},r)
ok('Đã đổi ngân sách ngày' in r and '19.999.980đ' in r,'budget edited (stored as 740,74 USD)')
ok('"budget":740.74' in open(LOG).read(),'budget sent to TikTok in USD')
r,u=post('?p=tiktok-ads-edit',{'campaign_id':C1,'field':'roas_bid','value':'4,5'},r)
ok('Đã đổi ROI mục tiêu' in r and '"roas_bid":4.5' in open(LOG).read(),'ROI target edited')
r,u=post('?p=tiktok-ads-edit',{'campaign_id':C1,'field':'status','value':'DISABLE'},r)
ok('Đã tạm dừng' in r and 'DISABLE' in open(LOG).read(),'paused')
r,u=post('?p=tiktok-ads-edit',{'campaign_id':C1,'field':'status','value':'ENABLE'},r)
r,u=post('?p=tiktok-ads-edit',{'campaign_id':C1,'field':'roas_bid','value':'5'},r)
r,u=post('?p=tiktok-ads-edit',{'campaign_id':C1,'field':'roas_bid','value':'5.5'},r)
r,u=post('?p=tiktok-ads-edit',{'campaign_id':C1,'field':'roas_bid','value':'6'},r)
ok('đã sửa 6 lần hôm nay' in r,'7th edit blocked (max 6/day)')
ok(open(LOG).read().count('\n')==6,'only 6 edits reached TikTok')
r,u=post('?p=tiktok-ads-group-add',{'name':'Data Mụn'},r); ok('Đã thêm nhóm' in r,'group added')
gid=re.search(r'<option value="(\d+)"[^>]*>Data Mụn</option>',r).group(1)
for p in ['P1','P2']:
    r,u=post('?p=tiktok-ads-group',{'product_id':p,'group_id':gid},r)
ok('Đã ghép nhóm' in r and '<span class="tta-g">Data Mụn</span>' in r,'campaign shows mapped group')
h=get('?p=nhat-ky'); ok('Sửa quảng cáo TikTok' in h,'edits in activity log')
h=get('?p=tiktok-ads&from=2020-01-01&to=2020-01-02'); ok('Số liệu từ' in h and '0đ' in h and not bad(h),'other date range works')
h=get('?p=tiktok-ads&from=bad&to=<x>'); ok('Số liệu ngày' in h,'invalid dates fall back to today')
# App chưa có quyền /gmv_max/campaign/get/: vẫn đồng bộ được nhờ báo cáo + info
open('/tmp/ka_mock_nolist','w').close()
h=get('?p=tiktok-ads'); r,u=post('?p=tiktok-ads-sync',{'days':'1'},h)
os.remove('/tmp/ka_mock_nolist')
ok('Đồng bộ xong' in r and 'Hana_2610' in r and 'Sp lẻ - 2105' in r,'sync falls back when campaign list API is not permitted')
# Chọn ngày chưa có số liệu => tự tải từ TikTok rồi lưu (lần sau không tải lại); cron tự đồng bộ chạy được
import subprocess, datetime
d10=(datetime.date.today()-datetime.timedelta(days=10)).isoformat()
php=lambda code: subprocess.run(['php','-r',"require 'app/bootstrap.php'; "+code],capture_output=True,text=True).stdout.strip()
h=get('?p=tiktok-ads&from='+d10); ok(not bad(h) and '' < php("echo Settings::get('tt_ads_cover');") <= d10,'picked range fetched and cover saved')
out=subprocess.run(['php','bin/tiktok-sync.php'],capture_output=True,text=True).stdout
ok('QC QC Q.P Cosmetique' in out and php("echo time()-(int)Settings::get('tt_auto_at');") in ('0','1','2','3'),'cron script runs auto sync: '+out[:200])
# Nhân viên (staff, có phân hệ TMĐT): xem được, không sửa được
login('thuy','thuypass123')
h=get('?p=tiktok-ads'); ok('Hana_2610' in h and 'tiktok-ads-edit' not in h,'staff can view, no edit forms')
r,u=post('?p=tiktok-ads-edit',{'campaign_id':C1,'field':'budget','value':'1000000'},h)
ok('Chỉ quản lý' in r and open(LOG).read().count('\n')==6,'staff edit refused server-side')
print('FAILS:',len(FAILS))
sys.exit(1 if FAILS else 0)
