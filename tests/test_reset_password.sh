#!/usr/bin/env bash
# Đặt lại mật khẩu quản trị trên máy chủ (bin/dat-lai-mat-khau.sh): đúng thì đổi, sai thì giữ nguyên, không in mật khẩu.
set -uo pipefail
cd "$(dirname "$0")/.."
export PHPCLI=$(command -v php)
q() { php -r 'require "app/bootstrap.php"; Records::ready(); '"$1"; }
F=0; ok() { if eval "$1"; then echo "OK   $2"; else echo "FAIL $2"; F=1; fi; }
clean() { q 'foreach (["rs_ad","rs_nv"] as $x) { foreach (["users","ka_devices","ka_security_events"] as $t) { Security::q("DELETE FROM $t WHERE username = ?", [$x]); } }'; }
is() { q 'echo password_verify('"'$2'"', Users::find('"'$1'"')["password_hash"]) ? "co" : "khong";'; }
export HOME=$(mktemp -d); mkdir "$HOME/ka-backup"
clean
q 'Users::create("rs_ad", "Thử Quản Trị", "matkhaucu1"); Users::create("rs_nv", "Thử NV", "matkhaucu1", "NV", "staff"); Security::q("INSERT INTO ka_devices (username, token_hash, status, label, ua, ip) VALUES (\"rs_ad\", ?, \"trusted\", \"Máy cũ\", \"\", \"1.2.3.4\")", [str_repeat("a", 64)]);'
run() { printf '%s\n' "$@" | bash bin/dat-lai-mat-khau.sh 2>&1; }
H=$(q 'echo Users::find("rs_ad")["password_hash"];')
echo "x '$H' y" | gzip > "$HOME/ka-backup/ka-20260102-020000.sql.gz"; echo "x" | gzip > "$HOME/ka-backup/ka-20260101-020000.sql.gz"
O=$(run khong_co); ok 'grep -q "ĐÃ ĐỔI sau bản sao lưu ka-20260101-020000.sql.gz, trước bản ka-20260102" <<<"$O"' "chỉ ra mật khẩu bị đổi vào khoảng nào"
ok '! grep -qF "$H" <<<"$O"' "không in chuỗi băm"
O=$(run rs_ad ngan ngan); ok '[ "$(is rs_ad matkhaucu1)" = co ]' "mật khẩu ngắn: giữ mật khẩu cũ"
O=$(run rs_ad matkhaumoi1 matkhaumoi2); ok '[ "$(is rs_ad matkhaucu1)" = co ]' "gõ lại không khớp: giữ mật khẩu cũ"
O=$(run rs_nv matkhaumoi1 matkhaumoi1); ok '[ "$(is rs_nv matkhaucu1)" = co ]' "không đụng tài khoản nhân viên"
O=$(run rs_ad ' mk "mới" $1\x ' ' mk "mới" $1\x '); ok '[ "$(is rs_ad " mk \"mới\" \$1\\x ")" = co ]' "đổi được, giữ đúng dấu cách và ký tự đặc biệt"
ok '! grep -q "mới\" " <<<"$O"' "không in mật khẩu ra màn hình"
ok '[ "$(q "echo count(Security::devices(\"rs_ad\"));")" = 0 ]' "mọi máy cũ bị đăng xuất"
clean
exit $F
