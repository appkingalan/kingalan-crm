# kingalan-crm

CRM King Alan (PHP 8.3) chạy tại https://app.kingalan.com.vn trên VPS aaPanel.

## Cấu trúc

- `public/` – thư mục web công khai (aaPanel: Running directory = `/public`). Mọi thứ ngoài thư mục này (kể cả `.git`, `.env`) không truy cập được từ trình duyệt.
- `.github/workflows/deploy.yml` – mỗi lần push lên `main`, GitHub Actions SSH vào VPS và chạy `git fetch` + `git reset --hard origin/main` trong `/www/wwwroot/app.kingalan.com.vn`.
- `.env.example` – mẫu cấu hình. File `.env` thật chỉ nằm trên server, không đưa lên GitHub.

## Secrets cần khai báo (Settings → Secrets and variables → Actions)

| Tên | Giá trị |
|---|---|
| `VPS_HOST` | `103.82.32.70` |
| `VPS_USER` | `ubuntu` (kết quả lệnh `whoami` trên VPS) |
| `VPS_PORT` | cổng SSH (bỏ trống nếu là 22) |
| `VPS_SSH_KEY` | private key `~/.ssh/github_actions` tạo trên VPS |

Chạy lại deploy bằng tay: tab **Actions → Deploy to VPS → Run workflow**.
