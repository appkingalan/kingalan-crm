#!/usr/bin/env bash
# Quản trị quên mật khẩu CRM: đặt mật khẩu mới ngay trên máy chủ. Chỉ người vào được máy chủ mới chạy được.
# aaPanel > Terminal:
#   bash /www/wwwroot/app.kingalan.com.vn/bin/dat-lai-mat-khau.sh
# Mật khẩu gõ vào không hiện ra màn hình, không nằm trong lịch sử lệnh hay nhật ký.
set -uo pipefail
cd "$(dirname "$0")/.." || exit 1
PHPCLI=${PHPCLI:-$(ls -1 /www/server/php/8*/bin/php 2>/dev/null | tail -n 1)}
PHPCLI=${PHPCLI:-$(command -v php || true)}
[ -n "$PHPCLI" ] || { echo "Không tìm thấy PHP trên máy chủ."; exit 1; }
# Bản sao lưu nằm trong thư mục nhà của user cài cron (chủ thư mục web); chạy bằng root vẫn tìm đúng chỗ
if [ ! -d "${HOME:-}/ka-backup" ]; then H=$(getent passwd "$(stat -c %U .)" | cut -d: -f6); [ -n "$H" ] && export HOME="$H"; fi
"$PHPCLI" bin/dat-lai-mat-khau.php --xem || exit 1
echo
read -r -p "Gõ tên đăng nhập cần đặt lại (cột đầu), rồi Enter: " U || exit 1
[ -n "$U" ] || { echo "Chưa đổi gì."; exit 1; }
"$PHPCLI" bin/dat-lai-mat-khau.php --kiem-tra "$U" || exit 1
IFS= read -rs -p "Mật khẩu mới (ít nhất 8 ký tự, gõ sẽ không hiện): " P1 || exit 1; echo
IFS= read -rs -p "Gõ lại mật khẩu mới: " P2 || exit 1; echo
printf '%s\n%s\n' "$P1" "$P2" | "$PHPCLI" bin/dat-lai-mat-khau.php --dat "$U"
