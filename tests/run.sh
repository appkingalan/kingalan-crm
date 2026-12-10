#!/usr/bin/env bash
# Chạy toàn bộ kiểm thử tự động trên một CSDL MySQL TRỐNG.
# Cần: php (pdo_mysql), python3, MySQL. Biến: DB_HOST DB_DATABASE DB_USERNAME DB_PASSWORD (mặc định 127.0.0.1/ka_test/root/'').
set -euo pipefail
cd "$(dirname "$0")/.."
[ -f .env ] && { echo "Có file .env thật ở đây; để an toàn hãy chạy test trong bản sao khác."; exit 1; }
cat > .env <<ENV
APP_ENV=local
DB_HOST=${DB_HOST:-127.0.0.1}
DB_PORT=${DB_PORT:-3306}
DB_DATABASE=${DB_DATABASE:-ka_test}
DB_USERNAME=${DB_USERNAME:-root}
DB_PASSWORD=${DB_PASSWORD:-}
ENV
trap 'rm -f .env; kill $SRV 2>/dev/null || true' EXIT
php -S 127.0.0.1:8080 -t public >/tmp/ka_php.log 2>&1 & SRV=$!
sleep 1
for f in app/*.php app/views/*.php app/views/*/*.php public/*.php; do php -l "$f" >/dev/null; done
DB_PASSWORD="${DB_PASSWORD:-}" python3 tests/test_business.py
DB_PASSWORD="${DB_PASSWORD:-}" python3 tests/test_staff.py
if grep -E "PHP (Fatal|Warning|Notice|Deprecated)" /tmp/ka_php.log; then echo "Có lỗi PHP trong log"; exit 1; fi
echo "TẤT CẢ KIỂM THỬ ĐẠT"
