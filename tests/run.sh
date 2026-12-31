#!/usr/bin/env bash
# Chạy toàn bộ kiểm thử tự động trên một CSDL MySQL TRỐNG.
# Cần: php (pdo_mysql), python3, MySQL. Biến: DB_HOST DB_DATABASE DB_USERNAME DB_PASSWORD (mặc định 127.0.0.1/ka_test/root/'').
set -euo pipefail
cd "$(dirname "$0")/.."
[ -f .env ] && { echo "Có file .env thật ở đây; để an toàn hãy chạy test trong bản sao khác."; exit 1; }
# Mọi tiến trình test (máy chủ giả, python, PHP CLI) dùng cùng múi giờ với ứng dụng, kẻo sau 0h VN (17h UTC) "hôm nay" lệch nhau.
export TZ=Asia/Ho_Chi_Minh
PHPTZ=(-d date.timezone=Asia/Ho_Chi_Minh)
cat > .env <<ENV
APP_ENV=local
DB_HOST=${DB_HOST:-127.0.0.1}
DB_PORT=${DB_PORT:-3306}
DB_DATABASE=${DB_DATABASE:-ka_test}
DB_USERNAME=${DB_USERNAME:-root}
DB_PASSWORD=${DB_PASSWORD:-}
TIKTOK_ADS_APP_ID=test-app
TIKTOK_ADS_SECRET=test-secret
TIKTOK_ADS_API_HOST=http://127.0.0.1:8091
TIKTOK_APP_KEY=k
TIKTOK_APP_SECRET=s
TIKTOK_API_HOST=http://127.0.0.1:8092
SHOPEE_PARTNER_ID=12345
SHOPEE_PARTNER_KEY=testkey
SHOPEE_HOST=http://127.0.0.1:8093
LINK_ALLOW_PRIVATE=1
TIKTOK_DEV_API_HOST=http://127.0.0.1:8120
ENV
trap 'rm -f .env; kill $SRV $MOCK $MOCK2 $MOCK3 $MOCK4 $MOCK5 $MOCK6 $MOCK7 $LINKS 2>/dev/null || true' EXIT
# Trên GitHub Actions: in lỗi thành chú thích để đọc được từ trang PR.
report() { [ -n "${GITHUB_ACTIONS:-}" ] || return 0; grep -E "PHP |Uncaught|FAIL|ERR|Error" /tmp/ka_php.log /tmp/ka_test.out 2>/dev/null | tail -n 8 | while read -r l; do echo "::error::${l:0:400}"; done; }
trap 'echo "::error::Lỗi ở dòng $LINENO: $BASH_COMMAND"; report' ERR
php "${PHPTZ[@]}" -d memory_limit=128M -S 127.0.0.1:8080 -t public >/tmp/ka_php.log 2>&1 & SRV=$!
php "${PHPTZ[@]}" -S 127.0.0.1:8091 tests/mock_tiktok_ads.php >/tmp/ka_mock.log 2>&1 & MOCK=$!
php "${PHPTZ[@]}" -S 127.0.0.1:8092 tests/mock_tiktok_shop.php >/tmp/ka_mock2.log 2>&1 & MOCK2=$!
php "${PHPTZ[@]}" -S 127.0.0.1:8093 tests/mock_shopee.php >/tmp/ka_mock3.log 2>&1 & MOCK3=$!
php "${PHPTZ[@]}" -S 127.0.0.1:8094 tests/mock_facebook.php >/tmp/ka_mock4.log 2>&1 & MOCK4=$!
php "${PHPTZ[@]}" -S 127.0.0.1:8095 tests/mock_anthropic.php >/tmp/ka_mock5.log 2>&1 & MOCK5=$!
php "${PHPTZ[@]}" -S 127.0.0.1:8096 -t tests/fixtures/links >/tmp/ka_links.log 2>&1 & LINKS=$!
php "${PHPTZ[@]}" -S 127.0.0.1:8097 tests/mock_zalo.php >/tmp/ka_mock6.log 2>&1 & MOCK6=$!
php "${PHPTZ[@]}" -S 127.0.0.1:8120 tests/mock_tiktok_dev.php >/tmp/ka_mock7.log 2>&1 & MOCK7=$!
sleep 1
for f in app/*.php app/views/*.php app/views/*/*.php public/*.php; do php -l "$f" >/dev/null; done
DB_PASSWORD="${DB_PASSWORD:-}" python3 tests/test_business.py 2>&1 | tee /tmp/ka_test.out; [ "${PIPESTATUS[0]}" = 0 ] || { report; exit 1; }
DB_PASSWORD="${DB_PASSWORD:-}" python3 tests/test_staff.py 2>&1 | tee /tmp/ka_test.out; [ "${PIPESTATUS[0]}" = 0 ] || { report; exit 1; }
DB_PASSWORD="${DB_PASSWORD:-}" python3 tests/test_integrity.py 2>&1 | tee /tmp/ka_test.out; [ "${PIPESTATUS[0]}" = 0 ] || { report; exit 1; }
php "${PHPTZ[@]}" tests/test_number.php 2>&1 | tee /tmp/ka_test.out; [ "${PIPESTATUS[0]}" = 0 ] || { report; exit 1; }
php "${PHPTZ[@]}" tests/test_cost_rules.php 2>&1 | tee /tmp/ka_test.out; [ "${PIPESTATUS[0]}" = 0 ] || { report; exit 1; }
php "${PHPTZ[@]}" tests/test_finance.php 2>&1 | tee /tmp/ka_test.out; [ "${PIPESTATUS[0]}" = 0 ] || { report; exit 1; }
php "${PHPTZ[@]}" tests/test_affiliate.php 2>&1 | tee /tmp/ka_test.out; [ "${PIPESTATUS[0]}" = 0 ] || { report; exit 1; }
php "${PHPTZ[@]}" tests/seed_tiktok.php
DB_PASSWORD="${DB_PASSWORD:-}" python3 tests/test_tiktok_ads.py 2>&1 | tee /tmp/ka_test.out; [ "${PIPESTATUS[0]}" = 0 ] || { report; exit 1; }
DB_PASSWORD="${DB_PASSWORD:-}" python3 tests/test_sp_tiktok.py 2>&1 | tee /tmp/ka_test.out; [ "${PIPESTATUS[0]}" = 0 ] || { report; exit 1; }
php "${PHPTZ[@]}" tests/test_shopee.php 2>&1 | tee /tmp/ka_test.out; [ "${PIPESTATUS[0]}" = 0 ] || { report; exit 1; }
DB_PASSWORD="${DB_PASSWORD:-}" python3 tests/test_shopee_pages.py 2>&1 | tee /tmp/ka_test.out; [ "${PIPESTATUS[0]}" = 0 ] || { report; exit 1; }
php "${PHPTZ[@]}" tests/test_cs_inbox.php 2>&1 | tee /tmp/ka_test.out; [ "${PIPESTATUS[0]}" = 0 ] || { report; exit 1; }
php "${PHPTZ[@]}" tests/test_zalo.php 2>&1 | tee /tmp/ka_test.out; [ "${PIPESTATUS[0]}" = 0 ] || { report; exit 1; }
php "${PHPTZ[@]}" tests/test_playbooks.php 2>&1 | tee /tmp/ka_test.out; [ "${PIPESTATUS[0]}" = 0 ] || { report; exit 1; }
php "${PHPTZ[@]}" tests/test_ai.php 2>&1 | tee /tmp/ka_test.out; [ "${PIPESTATUS[0]}" = 0 ] || { report; exit 1; }
php "${PHPTZ[@]}" tests/test_images.php 2>&1 | tee /tmp/ka_test.out; [ "${PIPESTATUS[0]}" = 0 ] || { report; exit 1; }
php "${PHPTZ[@]}" tests/test_migrate.php 2>&1 | tee /tmp/ka_test.out; [ "${PIPESTATUS[0]}" = 0 ] || { report; exit 1; }
php "${PHPTZ[@]}" tests/test_live_room.php 2>&1 | tee /tmp/ka_test.out; [ "${PIPESTATUS[0]}" = 0 ] || { report; exit 1; }
php "${PHPTZ[@]}" tests/test_live_results.php 2>&1 | tee /tmp/ka_test.out; [ "${PIPESTATUS[0]}" = 0 ] || { report; exit 1; }
php "${PHPTZ[@]}" tests/test_scorecard.php 2>&1 | tee /tmp/ka_test.out; [ "${PIPESTATUS[0]}" = 0 ] || { report; exit 1; }
php "${PHPTZ[@]}" tests/test_birthdays.php 2>&1 | tee /tmp/ka_test.out; [ "${PIPESTATUS[0]}" = 0 ] || { report; exit 1; }
php "${PHPTZ[@]}" tests/test_search.php 2>&1 | tee /tmp/ka_test.out; [ "${PIPESTATUS[0]}" = 0 ] || { report; exit 1; }
php "${PHPTZ[@]}" tests/test_private_docs.php 2>&1 | tee /tmp/ka_test.out; [ "${PIPESTATUS[0]}" = 0 ] || { report; exit 1; }
php "${PHPTZ[@]}" tests/test_customer360.php 2>&1 | tee /tmp/ka_test.out; [ "${PIPESTATUS[0]}" = 0 ] || { report; exit 1; }
php "${PHPTZ[@]}" tests/test_repeat.php 2>&1 | tee /tmp/ka_test.out; [ "${PIPESTATUS[0]}" = 0 ] || { report; exit 1; }
php "${PHPTZ[@]}" tests/test_csalert.php 2>&1 | tee /tmp/ka_test.out; [ "${PIPESTATUS[0]}" = 0 ] || { report; exit 1; }
php "${PHPTZ[@]}" tests/test_perm_subs.php 2>&1 | tee /tmp/ka_test.out; [ "${PIPESTATUS[0]}" = 0 ] || { report; exit 1; }
php "${PHPTZ[@]}" tests/test_msg_notify.php 2>&1 | tee /tmp/ka_test.out; [ "${PIPESTATUS[0]}" = 0 ] || { report; exit 1; }
php "${PHPTZ[@]}" tests/test_upcoming.php 2>&1 | tee /tmp/ka_test.out; [ "${PIPESTATUS[0]}" = 0 ] || { report; exit 1; }
php "${PHPTZ[@]}" tests/test_cust_birthday.php 2>&1 | tee /tmp/ka_test.out; [ "${PIPESTATUS[0]}" = 0 ] || { report; exit 1; }
php "${PHPTZ[@]}" tests/test_tiers.php 2>&1 | tee /tmp/ka_test.out; [ "${PIPESTATUS[0]}" = 0 ] || { report; exit 1; }
php "${PHPTZ[@]}" tests/test_kpi_auto.php 2>&1 | tee /tmp/ka_test.out; [ "${PIPESTATUS[0]}" = 0 ] || { report; exit 1; }
php "${PHPTZ[@]}" tests/test_order_pay.php 2>&1 | tee /tmp/ka_test.out; [ "${PIPESTATUS[0]}" = 0 ] || { report; exit 1; }
php "${PHPTZ[@]}" tests/test_stock_count.php 2>&1 | tee /tmp/ka_test.out; [ "${PIPESTATUS[0]}" = 0 ] || { report; exit 1; }
php "${PHPTZ[@]}" tests/test_stock_transfer.php 2>&1 | tee /tmp/ka_test.out; [ "${PIPESTATUS[0]}" = 0 ] || { report; exit 1; }
php "${PHPTZ[@]}" tests/test_recurring_tx.php 2>&1 | tee /tmp/ka_test.out; [ "${PIPESTATUS[0]}" = 0 ] || { report; exit 1; }
php "${PHPTZ[@]}" tests/test_checklist.php 2>&1 | tee /tmp/ka_test.out; [ "${PIPESTATUS[0]}" = 0 ] || { report; exit 1; }
php "${PHPTZ[@]}" tests/test_invoices.php 2>&1 | tee /tmp/ka_test.out; [ "${PIPESTATUS[0]}" = 0 ] || { report; exit 1; }
php "${PHPTZ[@]}" tests/test_cross_sell.php 2>&1 | tee /tmp/ka_test.out; [ "${PIPESTATUS[0]}" = 0 ] || { report; exit 1; }
php "${PHPTZ[@]}" tests/test_supplier_prices.php 2>&1 | tee /tmp/ka_test.out; [ "${PIPESTATUS[0]}" = 0 ] || { report; exit 1; }
php "${PHPTZ[@]}" tests/test_wh_check.php 2>&1 | tee /tmp/ka_test.out; [ "${PIPESTATUS[0]}" = 0 ] || { report; exit 1; }
php "${PHPTZ[@]}" tests/test_deliveries.php 2>&1 | tee /tmp/ka_test.out; [ "${PIPESTATUS[0]}" = 0 ] || { report; exit 1; }
php "${PHPTZ[@]}" tests/test_regions.php 2>&1 | tee /tmp/ka_test.out; [ "${PIPESTATUS[0]}" = 0 ] || { report; exit 1; }
php "${PHPTZ[@]}" tests/test_suggest.php 2>&1 | tee /tmp/ka_test.out; [ "${PIPESTATUS[0]}" = 0 ] || { report; exit 1; }
php "${PHPTZ[@]}" tests/test_supplier_score.php 2>&1 | tee /tmp/ka_test.out; [ "${PIPESTATUS[0]}" = 0 ] || { report; exit 1; }
php "${PHPTZ[@]}" tests/test_sources.php 2>&1 | tee /tmp/ka_test.out; [ "${PIPESTATUS[0]}" = 0 ] || { report; exit 1; }
php "${PHPTZ[@]}" tests/test_deal_outcome.php 2>&1 | tee /tmp/ka_test.out; [ "${PIPESTATUS[0]}" = 0 ] || { report; exit 1; }
php "${PHPTZ[@]}" tests/test_order_dup.php 2>&1 | tee /tmp/ka_test.out; [ "${PIPESTATUS[0]}" = 0 ] || { report; exit 1; }
php "${PHPTZ[@]}" tests/test_onboarding.php 2>&1 | tee /tmp/ka_test.out; [ "${PIPESTATUS[0]}" = 0 ] || { report; exit 1; }
php "${PHPTZ[@]}" tests/test_data_quality.php 2>&1 | tee /tmp/ka_test.out; [ "${PIPESTATUS[0]}" = 0 ] || { report; exit 1; }
php "${PHPTZ[@]}" tests/test_price_low.php 2>&1 | tee /tmp/ka_test.out; [ "${PIPESTATUS[0]}" = 0 ] || { report; exit 1; }
php "${PHPTZ[@]}" tests/test_phone_check.php 2>&1 | tee /tmp/ka_test.out; [ "${PIPESTATUS[0]}" = 0 ] || { report; exit 1; }
php "${PHPTZ[@]}" tests/test_skip_log.php 2>&1 | tee /tmp/ka_test.out; [ "${PIPESTATUS[0]}" = 0 ] || { report; exit 1; }
php "${PHPTZ[@]}" tests/test_dupes.php 2>&1 | tee /tmp/ka_test.out; [ "${PIPESTATUS[0]}" = 0 ] || { report; exit 1; }
php "${PHPTZ[@]}" tests/test_dup_supplier.php 2>&1 | tee /tmp/ka_test.out; [ "${PIPESTATUS[0]}" = 0 ] || { report; exit 1; }
php "${PHPTZ[@]}" tests/test_barcode.php 2>&1 | tee /tmp/ka_test.out; [ "${PIPESTATUS[0]}" = 0 ] || { report; exit 1; }
php "${PHPTZ[@]}" tests/test_emp_dates.php 2>&1 | tee /tmp/ka_test.out; [ "${PIPESTATUS[0]}" = 0 ] || { report; exit 1; }
php "${PHPTZ[@]}" tests/test_product_dedupe.php 2>&1 | tee /tmp/ka_test.out; [ "${PIPESTATUS[0]}" = 0 ] || { report; exit 1; }
php "${PHPTZ[@]}" tests/test_supplier_dedupe.php 2>&1 | tee /tmp/ka_test.out; [ "${PIPESTATUS[0]}" = 0 ] || { report; exit 1; }
php "${PHPTZ[@]}" tests/test_locked_owner.php 2>&1 | tee /tmp/ka_test.out; [ "${PIPESTATUS[0]}" = 0 ] || { report; exit 1; }
php "${PHPTZ[@]}" tests/test_ai_handover.php 2>&1 | tee /tmp/ka_test.out; [ "${PIPESTATUS[0]}" = 0 ] || { report; exit 1; }
php "${PHPTZ[@]}" tests/test_today_interview.php 2>&1 | tee /tmp/ka_test.out; [ "${PIPESTATUS[0]}" = 0 ] || { report; exit 1; }
php "${PHPTZ[@]}" tests/test_today_reports.php 2>&1 | tee /tmp/ka_test.out; [ "${PIPESTATUS[0]}" = 0 ] || { report; exit 1; }
php "${PHPTZ[@]}" tests/test_task_review.php 2>&1 | tee /tmp/ka_test.out; [ "${PIPESTATUS[0]}" = 0 ] || { report; exit 1; }
php "${PHPTZ[@]}" tests/test_notify_dedupe.php 2>&1 | tee /tmp/ka_test.out; [ "${PIPESTATUS[0]}" = 0 ] || { report; exit 1; }
php "${PHPTZ[@]}" tests/test_holiday_notice.php 2>&1 | tee /tmp/ka_test.out; [ "${PIPESTATUS[0]}" = 0 ] || { report; exit 1; }
php "${PHPTZ[@]}" tests/test_kol_booking.php 2>&1 | tee /tmp/ka_test.out; [ "${PIPESTATUS[0]}" = 0 ] || { report; exit 1; }
php "${PHPTZ[@]}" tests/test_import.php 2>&1 | tee /tmp/ka_test.out; [ "${PIPESTATUS[0]}" = 0 ] || { report; exit 1; }
php "${PHPTZ[@]}" tests/test_mentions.php 2>&1 | tee /tmp/ka_test.out; [ "${PIPESTATUS[0]}" = 0 ] || { report; exit 1; }
php "${PHPTZ[@]}" tests/test_board.php 2>&1 | tee /tmp/ka_test.out; [ "${PIPESTATUS[0]}" = 0 ] || { report; exit 1; }
php "${PHPTZ[@]}" tests/test_dedupe.php 2>&1 | tee /tmp/ka_test.out; [ "${PIPESTATUS[0]}" = 0 ] || { report; exit 1; }
php "${PHPTZ[@]}" tests/test_credit.php 2>&1 | tee /tmp/ka_test.out; [ "${PIPESTATUS[0]}" = 0 ] || { report; exit 1; }
php "${PHPTZ[@]}" tests/test_purchase.php 2>&1 | tee /tmp/ka_test.out; [ "${PIPESTATUS[0]}" = 0 ] || { report; exit 1; }
php "${PHPTZ[@]}" tests/test_profit.php 2>&1 | tee /tmp/ka_test.out; [ "${PIPESTATUS[0]}" = 0 ] || { report; exit 1; }
php "${PHPTZ[@]}" tests/test_salesboard.php 2>&1 | tee /tmp/ka_test.out; [ "${PIPESTATUS[0]}" = 0 ] || { report; exit 1; }
php "${PHPTZ[@]}" tests/test_price_list.php 2>&1 | tee /tmp/ka_test.out; [ "${PIPESTATUS[0]}" = 0 ] || { report; exit 1; }
php "${PHPTZ[@]}" tests/test_statement.php 2>&1 | tee /tmp/ka_test.out; [ "${PIPESTATUS[0]}" = 0 ] || { report; exit 1; }
php "${PHPTZ[@]}" tests/test_weekly_sales.php 2>&1 | tee /tmp/ka_test.out; [ "${PIPESTATUS[0]}" = 0 ] || { report; exit 1; }
php "${PHPTZ[@]}" tests/test_last_price.php 2>&1 | tee /tmp/ka_test.out; [ "${PIPESTATUS[0]}" = 0 ] || { report; exit 1; }
php "${PHPTZ[@]}" tests/test_cashbook.php 2>&1 | tee /tmp/ka_test.out; [ "${PIPESTATUS[0]}" = 0 ] || { report; exit 1; }
php "${PHPTZ[@]}" tests/test_payables.php 2>&1 | tee /tmp/ka_test.out; [ "${PIPESTATUS[0]}" = 0 ] || { report; exit 1; }
php "${PHPTZ[@]}" tests/test_budget.php 2>&1 | tee /tmp/ka_test.out; [ "${PIPESTATUS[0]}" = 0 ] || { report; exit 1; }
php "${PHPTZ[@]}" tests/test_leave.php 2>&1 | tee /tmp/ka_test.out; [ "${PIPESTATUS[0]}" = 0 ] || { report; exit 1; }
php "${PHPTZ[@]}" tests/test_staff_dates.php 2>&1 | tee /tmp/ka_test.out; [ "${PIPESTATUS[0]}" = 0 ] || { report; exit 1; }
php "${PHPTZ[@]}" tests/test_assign_push.php 2>&1 | tee /tmp/ka_test.out; [ "${PIPESTATUS[0]}" = 0 ] || { report; exit 1; }
php "${PHPTZ[@]}" tests/test_workload.php 2>&1 | tee /tmp/ka_test.out; [ "${PIPESTATUS[0]}" = 0 ] || { report; exit 1; }
php "${PHPTZ[@]}" tests/test_expiry.php 2>&1 | tee /tmp/ka_test.out; [ "${PIPESTATUS[0]}" = 0 ] || { report; exit 1; }
php "${PHPTZ[@]}" tests/test_ticket_sla.php 2>&1 | tee /tmp/ka_test.out; [ "${PIPESTATUS[0]}" = 0 ] || { report; exit 1; }
php "${PHPTZ[@]}" tests/test_candidates.php 2>&1 | tee /tmp/ka_test.out; [ "${PIPESTATUS[0]}" = 0 ] || { report; exit 1; }
php "${PHPTZ[@]}" tests/test_order_flow.php 2>&1 | tee /tmp/ka_test.out; [ "${PIPESTATUS[0]}" = 0 ] || { report; exit 1; }
php "${PHPTZ[@]}" tests/test_order_return.php 2>&1 | tee /tmp/ka_test.out; [ "${PIPESTATUS[0]}" = 0 ] || { report; exit 1; }
php "${PHPTZ[@]}" tests/test_commission.php 2>&1 | tee /tmp/ka_test.out; [ "${PIPESTATUS[0]}" = 0 ] || { report; exit 1; }
php "${PHPTZ[@]}" tests/test_order_tracking.php 2>&1 | tee /tmp/ka_test.out; [ "${PIPESTATUS[0]}" = 0 ] || { report; exit 1; }
php "${PHPTZ[@]}" tests/test_assets.php 2>&1 | tee /tmp/ka_test.out; [ "${PIPESTATUS[0]}" = 0 ] || { report; exit 1; }
php "${PHPTZ[@]}" tests/test_attendance.php 2>&1 | tee /tmp/ka_test.out; [ "${PIPESTATUS[0]}" = 0 ] || { report; exit 1; }
php "${PHPTZ[@]}" tests/test_payroll.php 2>&1 | tee /tmp/ka_test.out; [ "${PIPESTATUS[0]}" = 0 ] || { report; exit 1; }
php "${PHPTZ[@]}" tests/test_handover.php 2>&1 | tee /tmp/ka_test.out; [ "${PIPESTATUS[0]}" = 0 ] || { report; exit 1; }
php "${PHPTZ[@]}" tests/test_price_tier.php 2>&1 | tee /tmp/ka_test.out; [ "${PIPESTATUS[0]}" = 0 ] || { report; exit 1; }
php "${PHPTZ[@]}" tests/test_promotions.php 2>&1 | tee /tmp/ka_test.out; [ "${PIPESTATUS[0]}" = 0 ] || { report; exit 1; }
php "${PHPTZ[@]}" tests/test_aftersale.php 2>&1 | tee /tmp/ka_test.out; [ "${PIPESTATUS[0]}" = 0 ] || { report; exit 1; }
php "${PHPTZ[@]}" tests/test_list_sums.php 2>&1 | tee /tmp/ka_test.out; [ "${PIPESTATUS[0]}" = 0 ] || { report; exit 1; }
php "${PHPTZ[@]}" tests/test_ops_text.php 2>&1 | tee /tmp/ka_test.out; [ "${PIPESTATUS[0]}" = 0 ] || { report; exit 1; }
php "${PHPTZ[@]}" tests/test_deals.php 2>&1 | tee /tmp/ka_test.out; [ "${PIPESTATUS[0]}" = 0 ] || { report; exit 1; }
php "${PHPTZ[@]}" tests/test_reminders.php 2>&1 | tee /tmp/ka_test.out; [ "${PIPESTATUS[0]}" = 0 ] || { report; exit 1; }
php "${PHPTZ[@]}" tests/test_content_engine.php 2>&1 | tee /tmp/ka_test.out; [ "${PIPESTATUS[0]}" = 0 ] || { report; exit 1; }
DB_PASSWORD="${DB_PASSWORD:-}" python3 tests/test_live_pages.py 2>&1 | tee /tmp/ka_test.out; [ "${PIPESTATUS[0]}" = 0 ] || { report; exit 1; }
DB_PASSWORD="${DB_PASSWORD:-}" python3 tests/test_install_app.py 2>&1 | tee /tmp/ka_test.out; [ "${PIPESTATUS[0]}" = 0 ] || { report; exit 1; }
DB_PASSWORD="${DB_PASSWORD:-}" python3 tests/test_phone_home.py 2>&1 | tee /tmp/ka_test.out; [ "${PIPESTATUS[0]}" = 0 ] || { report; exit 1; }
DB_PASSWORD="${DB_PASSWORD:-}" python3 tests/test_polish.py 2>&1 | tee /tmp/ka_test.out; [ "${PIPESTATUS[0]}" = 0 ] || { report; exit 1; }
bash tests/test_reset_password.sh 2>&1 | tee /tmp/ka_test.out; [ "${PIPESTATUS[0]}" = 0 ] || { report; exit 1; }
php "${PHPTZ[@]}" tests/test_passkey.php 2>&1 | tee /tmp/ka_test.out; [ "${PIPESTATUS[0]}" = 0 ] || { report; exit 1; }
php "${PHPTZ[@]}" tests/test_security.php 2>&1 | tee /tmp/ka_test.out; [ "${PIPESTATUS[0]}" = 0 ] || { report; exit 1; }
DB_PASSWORD="${DB_PASSWORD:-}" python3 tests/test_security.py 2>&1 | tee /tmp/ka_test.out; [ "${PIPESTATUS[0]}" = 0 ] || { report; exit 1; }
DB_PASSWORD="${DB_PASSWORD:-}" python3 tests/test_revlock.py 2>&1 | tee /tmp/ka_test.out; [ "${PIPESTATUS[0]}" = 0 ] || { report; exit 1; }
DB_PASSWORD="${DB_PASSWORD:-}" python3 tests/test_view_all.py 2>&1 | tee /tmp/ka_test.out; [ "${PIPESTATUS[0]}" = 0 ] || { report; exit 1; }
DB_PASSWORD="${DB_PASSWORD:-}" python3 tests/test_live_staff.py 2>&1 | tee /tmp/ka_test.out; [ "${PIPESTATUS[0]}" = 0 ] || { report; exit 1; }
DB_PASSWORD="${DB_PASSWORD:-}" python3 tests/test_staff_accounts.py 2>&1 | tee /tmp/ka_test.out; [ "${PIPESTATUS[0]}" = 0 ] || { report; exit 1; }
php "${PHPTZ[@]}" tests/test_live_dept.php 2>&1 | tee /tmp/ka_test.out; [ "${PIPESTATUS[0]}" = 0 ] || { report; exit 1; }
php "${PHPTZ[@]}" tests/test_backup.php 2>&1 | tee /tmp/ka_test.out; [ "${PIPESTATUS[0]}" = 0 ] || { report; exit 1; }
php "${PHPTZ[@]}" tests/test_error_log.php 2>&1 | tee /tmp/ka_test.out; [ "${PIPESTATUS[0]}" = 0 ] || { report; exit 1; }
php "${PHPTZ[@]}" tests/test_order_value.php 2>&1 | tee /tmp/ka_test.out; [ "${PIPESTATUS[0]}" = 0 ] || { report; exit 1; }
php "${PHPTZ[@]}" tests/test_off_session.php 2>&1 | tee /tmp/ka_test.out; [ "${PIPESTATUS[0]}" = 0 ] || { report; exit 1; }
php "${PHPTZ[@]}" tests/test_data_cache.php 2>&1 | tee /tmp/ka_test.out; [ "${PIPESTATUS[0]}" = 0 ] || { report; exit 1; }
DB_PASSWORD="${DB_PASSWORD:-}" python3 tests/test_meet.py 2>&1 | tee /tmp/ka_test.out; [ "${PIPESTATUS[0]}" = 0 ] || { report; exit 1; }
# Flash sale thêm shop giả riêng nên chạy sau cùng, kẻo các test đếm tin nhắn / đơn theo shop bị lệch.
php "${PHPTZ[@]}" tests/test_flash_sale.php 2>&1 | tee /tmp/ka_test.out; [ "${PIPESTATUS[0]}" = 0 ] || { report; exit 1; }
DB_PASSWORD="${DB_PASSWORD:-}" python3 tests/test_flash_sale.py 2>&1 | tee /tmp/ka_test.out; [ "${PIPESTATUS[0]}" = 0 ] || { report; exit 1; }
php "${PHPTZ[@]}" tests/test_tiktok_switch.php 2>&1 | tee /tmp/ka_test.out; [ "${PIPESTATUS[0]}" = 0 ] || { report; exit 1; }
php "${PHPTZ[@]}" tests/test_market_products.php 2>&1 | tee /tmp/ka_test.out; [ "${PIPESTATUS[0]}" = 0 ] || { report; exit 1; }
DB_PASSWORD="${DB_PASSWORD:-}" python3 tests/test_market_products.py 2>&1 | tee /tmp/ka_test.out; [ "${PIPESTATUS[0]}" = 0 ] || { report; exit 1; }
php "${PHPTZ[@]}" tests/test_culture.php 2>&1 | tee /tmp/ka_test.out; [ "${PIPESTATUS[0]}" = 0 ] || { report; exit 1; }
DB_PASSWORD="${DB_PASSWORD:-}" python3 tests/test_culture.py 2>&1 | tee /tmp/ka_test.out; [ "${PIPESTATUS[0]}" = 0 ] || { report; exit 1; }
php "${PHPTZ[@]}" tests/test_market_analytics.php 2>&1 | tee /tmp/ka_test.out; [ "${PIPESTATUS[0]}" = 0 ] || { report; exit 1; }
php "${PHPTZ[@]}" tests/test_profit_radar.php 2>&1 | tee /tmp/ka_test.out; [ "${PIPESTATUS[0]}" = 0 ] || { report; exit 1; }
php "${PHPTZ[@]}" tests/test_gmv_plan.php 2>&1 | tee /tmp/ka_test.out; [ "${PIPESTATUS[0]}" = 0 ] || { report; exit 1; }
php "${PHPTZ[@]}" tests/test_market_wallet.php 2>&1 | tee /tmp/ka_test.out; [ "${PIPESTATUS[0]}" = 0 ] || { report; exit 1; }
DB_PASSWORD="${DB_PASSWORD:-}" python3 tests/test_market_analytics.py 2>&1 | tee /tmp/ka_test.out; [ "${PIPESTATUS[0]}" = 0 ] || { report; exit 1; }
php "${PHPTZ[@]}" tests/test_ship_print.php 2>&1 | tee /tmp/ka_test.out; [ "${PIPESTATUS[0]}" = 0 ] || { report; exit 1; }
DB_PASSWORD="${DB_PASSWORD:-}" python3 tests/test_ship_print.py 2>&1 | tee /tmp/ka_test.out; [ "${PIPESTATUS[0]}" = 0 ] || { report; exit 1; }
php "${PHPTZ[@]}" tests/test_shop_health.php 2>&1 | tee /tmp/ka_test.out; [ "${PIPESTATUS[0]}" = 0 ] || { report; exit 1; }
DB_PASSWORD="${DB_PASSWORD:-}" python3 tests/test_shop_health.py 2>&1 | tee /tmp/ka_test.out; [ "${PIPESTATUS[0]}" = 0 ] || { report; exit 1; }
php "${PHPTZ[@]}" tests/test_aff_channels.php 2>&1 | tee /tmp/ka_test.out; [ "${PIPESTATUS[0]}" = 0 ] || { report; exit 1; }
DB_PASSWORD="${DB_PASSWORD:-}" python3 tests/test_aff_channels.py 2>&1 | tee /tmp/ka_test.out; [ "${PIPESTATUS[0]}" = 0 ] || { report; exit 1; }
DB_PASSWORD="${DB_PASSWORD:-}" python3 tests/test_chat.py 2>&1 | tee /tmp/ka_test.out; [ "${PIPESTATUS[0]}" = 0 ] || { report; exit 1; }
php "${PHPTZ[@]}" tests/test_video_report.php 2>&1 | tee /tmp/ka_test.out; [ "${PIPESTATUS[0]}" = 0 ] || { report; exit 1; }
DB_PASSWORD="${DB_PASSWORD:-}" python3 tests/test_video_report.py 2>&1 | tee /tmp/ka_test.out; [ "${PIPESTATUS[0]}" = 0 ] || { report; exit 1; }
DB_PASSWORD="${DB_PASSWORD:-}" python3 tests/test_work_kpi.py 2>&1 | tee /tmp/ka_test.out; [ "${PIPESTATUS[0]}" = 0 ] || { report; exit 1; }
php "${PHPTZ[@]}" bin/page-check.php 2>&1 | tee /tmp/ka_test.out; [ "${PIPESTATUS[0]}" = 0 ] || { grep -a "^LỖI" /tmp/ka_test.out | while read -r l; do echo "::error::$l"; done; exit 1; }
# Lịch trang trí theo mùa (Noel, năm mới, Tết, ngày đôi) bật và tắt đúng ngày
node tests/test_season.js
# Hướng dẫn sử dụng trong docs/ phải khớp app/guide.php
php "${PHPTZ[@]}" bin/guide-md.php | diff -q - docs/HUONG-DAN-SU-DUNG.md >/dev/null || { echo "FAIL docs/HUONG-DAN-SU-DUNG.md chưa cập nhật: chạy php bin/guide-md.php > docs/HUONG-DAN-SU-DUNG.md"; exit 1; }
if grep -E "PHP (Fatal|Warning|Notice|Deprecated)" /tmp/ka_php.log | grep -v "on line 0"; then echo "Có lỗi PHP trong log"; exit 1; fi
echo "TẤT CẢ KIỂM THỬ ĐẠT"
