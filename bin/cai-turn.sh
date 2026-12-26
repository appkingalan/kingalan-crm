#!/usr/bin/env bash
# Cài máy chủ chuyển tiếp cuộc gọi (TURN, phần mềm coturn miễn phí) ngay trên VPS này.
# Cần khi hai bên ở mạng chặn kết nối thẳng (một số mạng 4G, wifi công ty / khách sạn).
# Chạy MỘT LẦN bằng quyền root (aaPanel > Terminal):
#   bash /www/wwwroot/app.kingalan.com.vn/bin/cai-turn.sh
# IP công khai tự lấy từ tên miền web; nếu tên miền đi qua Cloudflare thì ghi IP của VPS ở cuối lệnh.
set -euo pipefail
[ "$(id -u)" = 0 ] || { echo "Cần chạy bằng root: sudo bash $0"; exit 1; }
ROOT=$(cd "$(dirname "$0")/.." && pwd)
ENV_FILE="$ROOT/.env"
[ -f "$ENV_FILE" ] || { echo "Không thấy $ENV_FILE"; exit 1; }
DOMAIN=$(sed -n 's#^APP_URL=["'"'"']\{0,1\}https\{0,1\}://\([^/:"'"'"']*\).*#\1#p' "$ENV_FILE" | head -n1)
DOMAIN=${DOMAIN:-app.kingalan.com.vn}
PUB=${1:-$(getent ahostsv4 "$DOMAIN" | awk 'NR==1{print $1}')}
[[ "$PUB" =~ ^[0-9]+\.[0-9]+\.[0-9]+\.[0-9]+$ ]] || { echo "Không tìm được IP công khai. Chạy lại kèm IP: bash $0 1.2.3.4"; exit 1; }
LOCAL=$(ip -4 route get 1.1.1.1 | sed -n 's/.* src \([0-9.]*\).*/\1/p')
echo "IP công khai: $PUB   IP trên máy: $LOCAL"

command -v turnserver >/dev/null || { apt-get update -qq; DEBIAN_FRONTEND=noninteractive apt-get install -y -qq coturn; }

SECRET=$(sed -n 's/^TURN_SECRET=//p' "$ENV_FILE" | tail -n1)
[ -n "$SECRET" ] || SECRET=$(openssl rand -hex 32)

CONF=/etc/turnserver.conf
[ -f "$CONF" ] && cp -p "$CONF" "$CONF.bak-$(date +%Y%m%d%H%M%S)"
{
  echo "listening-port=3478"
  echo "listening-ip=$LOCAL"
  echo "relay-ip=$LOCAL"
  [ "$PUB" = "$LOCAL" ] || { echo "external-ip=$PUB/$LOCAL"; echo "allowed-peer-ip=$LOCAL"; }
  echo "min-port=49160"
  echo "max-port=49400"
  echo "realm=$DOMAIN"
  echo "use-auth-secret"
  echo "static-auth-secret=$SECRET"
  echo "fingerprint"
  echo "no-cli"
  echo "no-tls"
  echo "no-dtls"
  echo "no-multicast-peers"
  echo "stale-nonce=600"
  echo "user-quota=20"
  echo "total-quota=200"
  # Không cho dùng máy chủ này để chọc vào mạng nội bộ / chính VPS
  for r in 0.0.0.0-0.255.255.255 10.0.0.0-10.255.255.255 100.64.0.0-100.127.255.255 127.0.0.0-127.255.255.255 169.254.0.0-169.254.255.255 172.16.0.0-172.31.255.255 192.168.0.0-192.168.255.255; do
    echo "denied-peer-ip=$r"
  done
} > "$CONF"
chown root:turnserver "$CONF" && chmod 640 "$CONF"
[ -f /etc/default/coturn ] && { grep -q '^TURNSERVER_ENABLED=1' /etc/default/coturn || echo 'TURNSERVER_ENABLED=1' >> /etc/default/coturn; }

if command -v ufw >/dev/null && ufw status | grep -q '^Status: active'; then
  ufw allow 3478/tcp >/dev/null; ufw allow 3478/udp >/dev/null; ufw allow 49160:49400/udp >/dev/null
elif command -v firewall-cmd >/dev/null && firewall-cmd --state >/dev/null 2>&1; then
  firewall-cmd -q --permanent --add-port=3478/tcp --add-port=3478/udp --add-port=49160-49400/udp; firewall-cmd -q --reload
fi
systemctl enable coturn >/dev/null 2>&1 || true
systemctl restart coturn
sleep 2
systemctl is-active --quiet coturn || { echo "coturn chưa chạy, xem: journalctl -u coturn -n 30"; exit 1; }

# Chỉ ghi vào .env khi máy chủ đã chạy (giữ nguyên chủ sở hữu và quyền của file).
cp -p "$ENV_FILE" "$ENV_FILE.bak-turn"
TMP=$(mktemp); grep -vE '^TURN_(URLS|SECRET)=' "$ENV_FILE" > "$TMP" || true
printf '\nTURN_URLS=turn:%s:3478?transport=udp,turn:%s:3478?transport=tcp\nTURN_SECRET=%s\n' "$PUB" "$PUB" "$SECRET" >> "$TMP"
cat "$TMP" > "$ENV_FILE"; rm -f "$TMP"
echo "XONG. Cuộc gọi từ giờ tự đi vòng qua VPS khi hai mạng chặn nhau."
echo "Nếu nhà cung cấp VPS có tường lửa riêng, mở thêm: 3478 TCP+UDP và 49160-49400 UDP."
