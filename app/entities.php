<?php
declare(strict_types=1);

/*
 * Định nghĩa các loại dữ liệu (thực thể) của hệ thống. Records.php dựa vào đây để
 * tự tạo bảng MySQL, hiện danh sách / biểu mẫu thêm-sửa-xoá, tìm kiếm và lọc.
 *
 * Kiểu trường: text, textarea, number, money, percent, date, datetime, select (options),
 * ref (thực thể khác), user (tài khoản đăng nhập), email, phone, file, lines (dòng hàng của đơn).
 * 'module' = nhóm quyền (xem Perm.php) và mục menu đang sáng khi mở danh sách.
 */

$f = static fn (string $label, string $type = 'text', array $x = []): array => ['label' => $label, 'type' => $type] + $x;

$brands = ['Q.P Cosmétique', 'ALAN Farm', 'KING ALAN Group'];
$taskStatus = ['Cần làm', 'Đang làm', 'Chờ duyệt', 'Hoàn thành', 'Tạm dừng'];
$priority = ['Thấp', 'Bình thường', 'Cao', 'Khẩn cấp'];
$tones = [
    'Hoàn thành' => 'ok', 'Đã duyệt' => 'ok', 'Đang hoạt động' => 'ok', 'Đã giao' => 'ok', 'Đã thanh toán' => 'ok', 'Đạt' => 'ok', 'Đúng tiến độ' => 'ok', 'Chính thức' => 'ok', 'Đã xử lý' => 'ok', 'Đang chạy' => 'ok', 'Chốt hợp đồng' => 'ok', 'Thu' => 'ok', 'Nhập' => 'ok', 'Đã ghi sổ' => 'ok',
    'Đã đăng' => 'ok', 'Đang bán' => 'ok', 'Đang hợp tác' => 'ok', 'Tốt' => 'ok', 'Cần theo dõi' => 'warn', 'Đã lên lịch' => 'info', 'Ý tưởng' => 'info',
    'Đang làm' => 'info', 'Đang xử lý' => 'info', 'Đang giao' => 'info', 'Mới' => 'info', 'Thử việc' => 'info', 'Gửi báo giá' => 'info', 'Lên kế hoạch' => 'info', 'Đã xác nhận' => 'info', 'Cần làm' => 'info', 'Mở' => 'info',
    'Chờ duyệt' => 'warn', 'Đàm phán' => 'warn', 'Chậm tiến độ' => 'warn', 'Thanh toán một phần' => 'warn', 'Tạm dừng' => 'warn', 'Cao' => 'warn', 'Chưa thanh toán' => 'warn', 'Chờ xử lý' => 'warn', 'Tiếp cận' => 'warn', 'Điều chỉnh' => 'warn',
    'Từ chối' => 'bad', 'Huỷ' => 'bad', 'Thất bại' => 'bad', 'Khẩn cấp' => 'bad', 'Nghỉ việc' => 'bad', 'Không đạt' => 'bad', 'Chi' => 'bad', 'Xuất' => 'bad', 'Ngừng' => 'bad', 'Đã huỷ' => 'bad',
];

return [
    'tones' => $tones,
    'entities' => [

    // ---------------- Tổ chức ----------------
    'departments' => [
        'title' => 'Phòng ban', 'one' => 'phòng ban', 'icon' => 'users', 'module' => 'nhan-su', 'label' => 'name',
        'fields' => [
            'name' => $f('Tên phòng ban', 'text', ['required' => true, 'unique' => true]),
            'parent_id' => $f('Trực thuộc', 'ref', ['ref' => 'departments']),
            'head_employee_id' => $f('Trưởng phòng / quản lý', 'ref', ['ref' => 'employees', 'hint' => 'Để trống = chưa bổ nhiệm']),
            'head' => $f('Tài khoản trưởng phòng', 'user'),
            'note' => $f('Chức năng, nhiệm vụ', 'textarea'),
        ],
        'list' => ['name', 'parent_id', 'head_employee_id', 'staff'], 'order' => 'id ASC',
        'virtual' => ['staff' => ['label' => 'Nhân sự', 'type' => 'number', 'sql' => "(SELECT COUNT(*) FROM ka_employees x WHERE x.department_id = t.id AND (x.status IS NULL OR x.status <> 'Nghỉ việc'))"]],
    ],

    // ---------------- Công việc ----------------
    'projects' => [
        'title' => 'Dự án', 'one' => 'dự án', 'icon' => 'layers', 'module' => 'cong-viec', 'page' => 'du-an', 'label' => 'name',
        'fields' => [
            'name' => $f('Tên dự án', 'text', ['required' => true]),
            'brand' => $f('Thương hiệu', 'select', ['options' => $brands]),
            'department_id' => $f('Phòng phụ trách', 'ref', ['ref' => 'departments']),
            'owner' => $f('Người phụ trách', 'user', ['default' => '@me']),
            'start_date' => $f('Bắt đầu', 'date', ['default' => 'today']),
            'deadline' => $f('Hạn hoàn thành', 'date'),
            'progress' => $f('Tiến độ', 'percent', ['default' => 0]),
            'status' => $f('Trạng thái', 'select', ['options' => ['Lên kế hoạch', 'Đúng tiến độ', 'Chậm tiến độ', 'Tạm dừng', 'Hoàn thành'], 'default' => 'Lên kế hoạch']),
            'budget' => $f('Ngân sách', 'money'),
            'description' => $f('Mô tả, mục tiêu', 'textarea'),
        ],
        'list' => ['name', 'owner', 'deadline', 'progress', 'status'], 'order' => "FIELD(status,'Chậm tiến độ','Đúng tiến độ','Lên kế hoạch','Tạm dừng','Hoàn thành'), deadline ASC",
        'filters' => ['status', 'brand'], 'search' => ['name', 'description'],
    ],
    'tasks' => [
        'title' => 'Công việc', 'one' => 'công việc', 'icon' => 'tasks', 'module' => 'cong-viec', 'page' => 'cong-viec', 'label' => 'title',
        'fields' => [
            'title' => $f('Tên công việc', 'text', ['required' => true]),
            'assignee' => $f('Giao cho', 'user', ['default' => '@me']),
            'department_id' => $f('Phòng ban', 'ref', ['ref' => 'departments']),
            'project_id' => $f('Thuộc dự án', 'ref', ['ref' => 'projects']),
            'deadline' => $f('Hạn hoàn thành', 'datetime'),
            'priority' => $f('Mức ưu tiên', 'select', ['options' => $priority, 'default' => 'Bình thường']),
            'status' => $f('Trạng thái', 'select', ['options' => $taskStatus, 'default' => 'Cần làm']),
            'progress' => $f('Tiến độ', 'percent', ['default' => 0]),
            'description' => $f('Mô tả, kết quả cần đạt', 'textarea'),
        ],
        'list' => ['title', 'assignee', 'department_id', 'deadline', 'priority', 'status'],
        'order' => "status = 'Hoàn thành', deadline IS NULL, deadline ASC", 'filters' => ['status', 'priority', 'assignee', 'project_id'], 'search' => ['title', 'description'],
        'own' => ['assignee'],
    ],
    'events' => [
        'title' => 'Lịch làm việc', 'one' => 'lịch', 'icon' => 'calendar', 'module' => 'cong-viec', 'page' => 'lich-lam-viec', 'label' => 'title',
        'fields' => [
            'title' => $f('Nội dung', 'text', ['required' => true]),
            'start_at' => $f('Bắt đầu', 'datetime', ['required' => true, 'default' => 'now']),
            'end_at' => $f('Kết thúc', 'datetime'),
            'location' => $f('Địa điểm', 'text'),
            'kind' => $f('Loại', 'select', ['options' => ['Họp', 'Gặp đối tác', 'Sự kiện', 'Livestream', 'Đào tạo', 'Cá nhân', 'Khác'], 'default' => 'Họp']),
            'attendees' => $f('Người tham dự', 'text', ['hint' => 'Ghi tên hoặc phòng ban']),
            'note' => $f('Ghi chú', 'textarea'),
        ],
        'list' => ['start_at', 'title', 'location', 'kind'], 'order' => 'start_at DESC', 'filters' => ['kind'], 'search' => ['title', 'location', 'attendees'],
    ],
    'approvals' => [
        'title' => 'Phê duyệt', 'one' => 'đề xuất', 'icon' => 'shield', 'module' => 'cong-viec', 'page' => 'phe-duyet', 'label' => 'title',
        'fields' => [
            'title' => $f('Nội dung đề xuất', 'text', ['required' => true]),
            'kind' => $f('Loại đề xuất', 'select', ['options' => ['Ngân sách', 'Thanh toán', 'Mua hàng', 'Nhân sự', 'Nghỉ phép', 'Hợp đồng', 'Khác'], 'default' => 'Ngân sách']),
            'amount' => $f('Số tiền', 'money'),
            'approver' => $f('Người duyệt', 'user'),
            'level' => $f('Mức độ', 'select', ['options' => ['Bình thường', 'Cao', 'Khẩn cấp'], 'default' => 'Bình thường']),
            'status' => $f('Trạng thái', 'select', ['options' => ['Chờ duyệt', 'Đã duyệt', 'Từ chối'], 'default' => 'Chờ duyệt', 'readonly' => true]),
            'description' => $f('Lý do, chi tiết', 'textarea'),
            'decision_note' => $f('Ý kiến người duyệt', 'textarea', ['readonly' => true]),
        ],
        'list' => ['title', 'created_by', 'amount', 'created_at', 'level', 'status'],
        'order' => "status <> 'Chờ duyệt', created_at DESC", 'filters' => ['status', 'kind'], 'search' => ['title', 'description'],
        'own' => ['approver'],
    ],
    'tickets' => [
        'title' => 'Yêu cầu hỗ trợ', 'one' => 'yêu cầu', 'icon' => 'headset', 'module' => 'cong-viec', 'page' => 'ho-tro', 'label' => 'title',
        'fields' => [
            'title' => $f('Vấn đề cần hỗ trợ', 'text', ['required' => true]),
            'category' => $f('Nhóm', 'select', ['options' => ['Phần mềm / tài khoản', 'Thiết bị', 'Hành chính', 'Kế toán', 'Khác']]),
            'priority' => $f('Mức ưu tiên', 'select', ['options' => $priority, 'default' => 'Bình thường']),
            'assignee' => $f('Người xử lý', 'user'),
            'status' => $f('Trạng thái', 'select', ['options' => ['Mới', 'Đang xử lý', 'Đã xử lý'], 'default' => 'Mới']),
            'description' => $f('Mô tả chi tiết', 'textarea'),
        ],
        'list' => ['title', 'created_by', 'category', 'priority', 'status'], 'order' => "status = 'Đã xử lý', created_at DESC", 'filters' => ['status'],
        'own' => ['assignee'],
    ],

    // ---------------- Kinh doanh ----------------
    'customers' => [
        'title' => 'Khách hàng & Đại lý', 'one' => 'khách hàng', 'icon' => 'users', 'module' => 'kinh-doanh', 'page' => 'kinh-doanh', 'label' => 'name',
        'fields' => [
            'name' => $f('Tên khách hàng / đại lý', 'text', ['required' => true]),
            'kind' => $f('Loại', 'select', ['options' => ['Khách lẻ', 'Đại lý', 'Nhà phân phối', 'Spa / Clinic', 'Siêu thị / Chuỗi', 'Doanh nghiệp', 'CTV'], 'default' => 'Đại lý']),
            'phone' => $f('Điện thoại', 'phone'),
            'email' => $f('Email', 'email'),
            'province' => $f('Tỉnh / Thành', 'text'),
            'address' => $f('Địa chỉ', 'text'),
            'brand' => $f('Thương hiệu chính', 'select', ['options' => $brands]),
            'owner' => $f('Nhân viên phụ trách', 'user', ['default' => '@me']),
            'status' => $f('Trạng thái', 'select', ['options' => ['Tiếp cận', 'Đang hoạt động', 'Tạm dừng', 'Ngừng'], 'default' => 'Đang hoạt động']),
            'note' => $f('Ghi chú', 'textarea'),
        ],
        'list' => ['name', 'kind', 'phone', 'province', 'owner', 'status'], 'order' => 'name ASC',
        'filters' => ['kind', 'status', 'brand', 'owner'], 'search' => ['name', 'phone', 'email', 'province', 'address'],
        'virtual' => ['revenue' => ['label' => 'Doanh số', 'type' => 'money', 'sql' => "(SELECT COALESCE(SUM(o.total),0) FROM ka_orders o WHERE o.customer_id = t.id AND o.status <> 'Đã huỷ')"],
                      'debt' => ['label' => 'Công nợ', 'type' => 'money', 'sql' => "(SELECT COALESCE(SUM(o.total - o.paid),0) FROM ka_orders o WHERE o.customer_id = t.id AND o.status <> 'Đã huỷ')"]],
        'own' => ['owner'],
    ],
    'deals' => [
        'title' => 'Cơ hội bán hàng', 'one' => 'cơ hội', 'icon' => 'target', 'module' => 'kinh-doanh', 'page' => 'kinh-doanh', 'label' => 'name',
        'fields' => [
            'name' => $f('Tên cơ hội', 'text', ['required' => true]),
            'customer_id' => $f('Khách hàng', 'ref', ['ref' => 'customers']),
            'brand' => $f('Thương hiệu', 'select', ['options' => $brands]),
            'value' => $f('Giá trị dự kiến', 'money'),
            'stage' => $f('Giai đoạn', 'select', ['options' => ['Tiếp cận', 'Gửi báo giá', 'Đàm phán', 'Chốt hợp đồng', 'Thất bại'], 'default' => 'Tiếp cận']),
            'expected_date' => $f('Dự kiến chốt', 'date'),
            'owner' => $f('Phụ trách', 'user', ['default' => '@me']),
            'note' => $f('Ghi chú', 'textarea'),
        ],
        'list' => ['name', 'customer_id', 'value', 'stage', 'owner'], 'order' => "FIELD(stage,'Đàm phán','Gửi báo giá','Tiếp cận','Chốt hợp đồng','Thất bại'), value DESC",
        'filters' => ['stage', 'brand', 'owner'], 'search' => ['name', 'note'], 'own' => ['owner'],
    ],
    'orders' => [
        'title' => 'Đơn hàng', 'one' => 'đơn hàng', 'icon' => 'cart', 'module' => 'kinh-doanh', 'page' => 'kinh-doanh', 'label' => 'code',
        'fields' => [
            'code' => $f('Mã đơn', 'text', ['auto' => 'DH', 'readonly' => true]),
            'customer_id' => $f('Khách hàng', 'ref', ['ref' => 'customers', 'required' => true]),
            'order_date' => $f('Ngày đặt', 'date', ['default' => 'today', 'required' => true]),
            'channel' => $f('Kênh bán', 'select', ['options' => ['Đại lý / NPP', 'Bán lẻ', 'Website', 'Facebook / Zalo', 'Sự kiện', 'Khác'], 'default' => 'Đại lý / NPP']),
            'items' => $f('Sản phẩm', 'lines'),
            'discount' => $f('Chiết khấu', 'money'),
            'shipping' => $f('Phí vận chuyển', 'money'),
            'total' => $f('Tổng tiền', 'money', ['readonly' => true]),
            'paid' => $f('Đã thanh toán', 'money'),
            'status' => $f('Trạng thái', 'select', ['options' => ['Mới', 'Đã xác nhận', 'Đang giao', 'Đã giao', 'Đã huỷ'], 'default' => 'Mới']),
            'warehouse_id' => $f('Xuất từ kho', 'ref', ['ref' => 'warehouses', 'hint' => 'Khi đơn chuyển "Đã giao", hệ thống tự tạo phiếu xuất kho']),
            'owner' => $f('Nhân viên bán', 'user', ['default' => '@me']),
            'note' => $f('Ghi chú', 'textarea'),
        ],
        'list' => ['code', 'customer_id', 'order_date', 'total', 'paid', 'status'], 'order' => 'order_date DESC, id DESC',
        'filters' => ['status', 'channel', 'owner'], 'search' => ['code', 'note'], 'own' => ['owner'],
        'hidden' => ['stock_done' => 'TINYINT(1) NOT NULL DEFAULT 0'],
    ],

    // ---------------- Sản phẩm & Kho ----------------
    'products' => [
        'title' => 'Sản phẩm / SKU', 'one' => 'sản phẩm', 'icon' => 'package', 'module' => 'kho', 'page' => 'thuong-hieu', 'label' => 'name',
        'fields' => [
            'sku' => $f('Mã SKU', 'text', ['required' => true, 'unique' => true]),
            'name' => $f('Tên sản phẩm', 'text', ['required' => true]),
            'brand' => $f('Thương hiệu', 'select', ['options' => $brands]),
            'category' => $f('Danh mục', 'text'),
            'unit' => $f('Đơn vị tính', 'text', ['default' => 'Hộp']),
            'price' => $f('Giá bán lẻ', 'money'),
            'wholesale_price' => $f('Giá sỉ / đại lý', 'money'),
            'cost' => $f('Giá vốn', 'money'),
            'min_stock' => $f('Tồn tối thiểu (cảnh báo)', 'number', ['default' => 10]),
            'tiktok_sku' => $f('Mã SKU trên TikTok Shop', 'text'),
            'shopee_sku' => $f('Mã SKU trên Shopee', 'text'),
            'barcode' => $f('Mã vạch', 'text'),
            'status' => $f('Trạng thái', 'select', ['options' => ['Đang bán', 'Ngừng'], 'default' => 'Đang bán']),
            'description' => $f('Mô tả', 'textarea'),
        ],
        'list' => ['sku', 'name', 'brand', 'price', 'stock', 'status'], 'order' => 'brand, name',
        'filters' => ['brand', 'status'], 'search' => ['sku', 'name', 'category', 'barcode', 'tiktok_sku', 'shopee_sku'],
        'virtual' => ['stock' => ['label' => 'Tồn kho', 'type' => 'number', 'sql' => '(SELECT COALESCE(SUM(m.qty),0) FROM ka_stock_moves m WHERE m.product_id = t.id)']],
    ],
    'warehouses' => [
        'title' => 'Kho hàng', 'one' => 'kho', 'icon' => 'store', 'module' => 'kho', 'page' => 'kho', 'label' => 'name',
        'fields' => [
            'name' => $f('Tên kho', 'text', ['required' => true]),
            'address' => $f('Địa chỉ', 'text'),
            'manager' => $f('Thủ kho', 'user'),
            'note' => $f('Ghi chú', 'textarea'),
        ],
        'list' => ['name', 'address', 'manager', 'value'], 'order' => 'name',
        'virtual' => ['value' => ['label' => 'Giá trị tồn', 'type' => 'money', 'sql' => '(SELECT COALESCE(SUM(m.qty * p.cost),0) FROM ka_stock_moves m JOIN ka_products p ON p.id = m.product_id WHERE m.warehouse_id = t.id)']],
    ],
    'stock_moves' => [
        'title' => 'Phiếu nhập / xuất kho', 'one' => 'phiếu kho', 'icon' => 'download', 'module' => 'kho', 'page' => 'kho', 'label' => 'code',
        'fields' => [
            'code' => $f('Số phiếu', 'text', ['auto' => 'PK', 'readonly' => true]),
            'move_date' => $f('Ngày', 'date', ['default' => 'today', 'required' => true]),
            'kind' => $f('Loại phiếu', 'select', ['options' => ['Nhập', 'Xuất', 'Điều chỉnh'], 'default' => 'Nhập']),
            'product_id' => $f('Sản phẩm', 'ref', ['ref' => 'products', 'required' => true]),
            'warehouse_id' => $f('Kho', 'ref', ['ref' => 'warehouses']),
            'qty' => $f('Số lượng', 'number', ['required' => true, 'hint' => 'Phiếu xuất tự ghi số âm; phiếu điều chỉnh ghi số âm để giảm tồn']),
            'unit_cost' => $f('Đơn giá', 'money'),
            'supplier_id' => $f('Nhà cung cấp', 'ref', ['ref' => 'suppliers']),
            'ref_doc' => $f('Chứng từ liên quan', 'text'),
            'note' => $f('Ghi chú', 'textarea'),
        ],
        'list' => ['code', 'move_date', 'kind', 'product_id', 'warehouse_id', 'qty'], 'order' => 'move_date DESC, id DESC',
        'filters' => ['kind', 'warehouse_id', 'product_id'], 'search' => ['code', 'ref_doc', 'note'],
    ],
    'suppliers' => [
        'title' => 'Nhà cung cấp', 'one' => 'nhà cung cấp', 'icon' => 'store', 'module' => 'kho', 'page' => 'kho', 'label' => 'name',
        'fields' => [
            'name' => $f('Tên nhà cung cấp', 'text', ['required' => true]),
            'supplies' => $f('Cung cấp mặt hàng', 'text'),
            'contact' => $f('Người liên hệ', 'text'),
            'phone' => $f('Điện thoại', 'phone'),
            'email' => $f('Email', 'email'),
            'address' => $f('Địa chỉ', 'text'),
            'rating' => $f('Đánh giá', 'select', ['options' => ['Tốt', 'Đạt', 'Cần theo dõi', 'Không đạt'], 'default' => 'Đạt']),
            'note' => $f('Ghi chú', 'textarea'),
        ],
        'list' => ['name', 'supplies', 'contact', 'phone', 'rating'], 'order' => 'name', 'search' => ['name', 'supplies', 'contact', 'phone'],
    ],

    // ---------------- Tài chính ----------------
    'transactions' => [
        'title' => 'Thu – Chi', 'one' => 'phiếu thu/chi', 'icon' => 'wallet', 'module' => 'tai-chinh', 'page' => 'tai-chinh', 'label' => 'code',
        'fields' => [
            'code' => $f('Số phiếu', 'text', ['auto' => 'PT', 'readonly' => true]),
            'tx_date' => $f('Ngày', 'date', ['default' => 'today', 'required' => true]),
            'kind' => $f('Loại', 'select', ['options' => ['Thu', 'Chi'], 'default' => 'Chi']),
            'category' => $f('Khoản mục', 'select', ['options' => ['Bán hàng', 'Công nợ đại lý', 'Sàn TMĐT', 'Nhập hàng / nguyên liệu', 'Quảng cáo', 'KOL / KOC', 'Lương & thưởng', 'Vận chuyển', 'Mặt bằng', 'Thuế & phí', 'Vận hành khác', 'Khác']]),
            'amount' => $f('Số tiền', 'money', ['required' => true]),
            'account' => $f('Tài khoản', 'select', ['options' => ['Tiền mặt', 'Ngân hàng', 'Ví sàn TMĐT'], 'default' => 'Ngân hàng']),
            'partner' => $f('Đối tượng (người nộp / nhận)', 'text'),
            'customer_id' => $f('Khách hàng (nếu thu công nợ)', 'ref', ['ref' => 'customers']),
            'status' => $f('Trạng thái', 'select', ['options' => ['Chờ duyệt', 'Đã ghi sổ', 'Đã huỷ'], 'default' => 'Đã ghi sổ']),
            'note' => $f('Diễn giải', 'textarea'),
        ],
        'list' => ['code', 'tx_date', 'kind', 'category', 'amount', 'partner', 'status'], 'order' => 'tx_date DESC, id DESC',
        'filters' => ['kind', 'category', 'account', 'status'], 'search' => ['code', 'partner', 'note'],
    ],

    // ---------------- Nhân sự ----------------
    'employees' => [
        'title' => 'Hồ sơ nhân sự', 'one' => 'nhân sự', 'icon' => 'idcard', 'module' => 'nhan-su', 'page' => 'nhan-su', 'label' => 'name',
        'fields' => [
            'code' => $f('Mã nhân viên', 'text', ['unique' => true, 'hint' => 'VD: KA015']),
            'name' => $f('Họ tên', 'text', ['required' => true]),
            'position' => $f('Chức vụ', 'text'),
            'department_id' => $f('Phòng ban', 'ref', ['ref' => 'departments']),
            'manager_id' => $f('Quản lý trực tiếp', 'ref', ['ref' => 'employees']),
            'username' => $f('Tài khoản đăng nhập', 'user'),
            'phone' => $f('Điện thoại', 'phone'),
            'email' => $f('Email', 'email'),
            'birthday' => $f('Ngày sinh', 'date'),
            'start_date' => $f('Ngày vào làm', 'date'),
            'salary' => $f('Lương cơ bản', 'money', ['private' => true]),
            'status' => $f('Tình trạng', 'select', ['options' => ['Thử việc', 'Chính thức', 'Nghỉ việc'], 'default' => 'Chính thức']),
            'note' => $f('Ghi chú', 'textarea'),
        ],
        'list' => ['code', 'name', 'position', 'department_id', 'username', 'status'], 'order' => "status = 'Nghỉ việc', code, name",
        'filters' => ['department_id', 'status'], 'search' => ['code', 'name', 'position', 'phone', 'email'],
    ],
    'kpis' => [
        'title' => 'KPI', 'one' => 'chỉ tiêu KPI', 'icon' => 'target', 'module' => 'nhan-su', 'page' => 'nhan-su', 'label' => 'metric',
        'fields' => [
            'employee_id' => $f('Nhân sự', 'ref', ['ref' => 'employees']),
            'department_id' => $f('Hoặc cả phòng ban', 'ref', ['ref' => 'departments']),
            'period' => $f('Kỳ (tháng)', 'text', ['default' => 'month', 'hint' => 'Dạng 2026-12']),
            'metric' => $f('Chỉ tiêu', 'text', ['required' => true]),
            'target' => $f('Mục tiêu', 'number', ['required' => true]),
            'actual' => $f('Thực đạt', 'number'),
            'unit' => $f('Đơn vị', 'text', ['hint' => 'VD: triệu đồng, đơn, video']),
            'note' => $f('Ghi chú', 'textarea'),
        ],
        'list' => ['period', 'employee_id', 'department_id', 'metric', 'target', 'actual', 'rate'], 'order' => 'period DESC, id DESC',
        'filters' => ['period', 'department_id'], 'search' => ['metric'],
        'virtual' => ['rate' => ['label' => 'Hoàn thành', 'type' => 'percent', 'sql' => 'ROUND(100 * t.actual / NULLIF(t.target,0))']],
    ],

    // ---------------- Marketing ----------------
    'campaigns' => [
        'title' => 'Chiến dịch Marketing', 'one' => 'chiến dịch', 'icon' => 'megaphone', 'module' => 'marketing', 'page' => 'marketing', 'label' => 'name',
        'fields' => [
            'name' => $f('Tên chiến dịch', 'text', ['required' => true]),
            'brand' => $f('Thương hiệu', 'select', ['options' => $brands]),
            'channel' => $f('Kênh', 'select', ['options' => ['TikTok Ads', 'Facebook Ads', 'Shopee Ads', 'Google Ads', 'Zalo', 'KOL/KOC', 'Offline / Sự kiện', 'Khác']]),
            'start_date' => $f('Bắt đầu', 'date', ['default' => 'today']),
            'end_date' => $f('Kết thúc', 'date'),
            'budget' => $f('Ngân sách', 'money'),
            'spend' => $f('Đã chi', 'money'),
            'revenue' => $f('Doanh thu mang về', 'money'),
            'status' => $f('Trạng thái', 'select', ['options' => ['Lên kế hoạch', 'Đang chạy', 'Tạm dừng', 'Hoàn thành'], 'default' => 'Lên kế hoạch']),
            'owner' => $f('Phụ trách', 'user', ['default' => '@me']),
            'note' => $f('Nội dung, ghi chú', 'textarea'),
        ],
        'list' => ['name', 'channel', 'budget', 'spend', 'roas', 'status'], 'order' => "FIELD(status,'Đang chạy','Lên kế hoạch','Tạm dừng','Hoàn thành'), start_date DESC",
        'filters' => ['status', 'channel', 'brand'], 'search' => ['name', 'note'],
        'virtual' => ['roas' => ['label' => 'ROAS', 'type' => 'number1', 'sql' => 'ROUND(t.revenue / NULLIF(t.spend,0), 1)']],
    ],
    'kols' => [
        'title' => 'KOL / KOC', 'one' => 'KOL/KOC', 'icon' => 'users', 'module' => 'marketing', 'page' => 'kol-koc', 'label' => 'name',
        'fields' => [
            'name' => $f('Tên / kênh', 'text', ['required' => true]),
            'platform' => $f('Nền tảng', 'select', ['options' => ['TikTok', 'Facebook', 'YouTube', 'Instagram', 'Shopee Live', 'Khác'], 'default' => 'TikTok']),
            'handle' => $f('ID / link kênh', 'text'),
            'followers' => $f('Người theo dõi', 'number'),
            'niche' => $f('Lĩnh vực', 'text', ['hint' => 'VD: làm đẹp, ăn vặt, mẹ & bé']),
            'fee' => $f('Phí booking', 'money'),
            'commission' => $f('Hoa hồng affiliate (%)', 'percent'),
            'phone' => $f('Liên hệ', 'phone'),
            'status' => $f('Trạng thái', 'select', ['options' => ['Tiếp cận', 'Đang hợp tác', 'Tạm dừng', 'Ngừng'], 'default' => 'Tiếp cận']),
            'note' => $f('Ghi chú', 'textarea'),
        ],
        'list' => ['name', 'platform', 'followers', 'orders', 'revenue', 'status'], 'order' => 'name',
        'filters' => ['platform', 'status'], 'search' => ['name', 'handle', 'niche'],
        'virtual' => ['orders' => ['label' => 'Đơn', 'type' => 'number', 'sql' => '(SELECT COALESCE(SUM(b.orders),0) FROM ka_kol_bookings b WHERE b.kol_id = t.id)'],
                      'revenue' => ['label' => 'Doanh thu', 'type' => 'money', 'sql' => '(SELECT COALESCE(SUM(b.revenue),0) FROM ka_kol_bookings b WHERE b.kol_id = t.id)']],
    ],
    'kol_bookings' => [
        'title' => 'Lịch livestream / booking', 'one' => 'booking', 'icon' => 'video', 'module' => 'marketing', 'page' => 'kol-koc', 'label' => 'title',
        'fields' => [
            'kol_id' => $f('KOL / KOC', 'ref', ['ref' => 'kols', 'required' => true]),
            'title' => $f('Nội dung', 'text', ['required' => true, 'hint' => 'VD: Live serum Q.P 12.12']),
            'air_at' => $f('Thời gian lên sóng', 'datetime', ['default' => 'now']),
            'product_id' => $f('Sản phẩm chính', 'ref', ['ref' => 'products']),
            'fee' => $f('Chi phí', 'money'),
            'orders' => $f('Số đơn', 'number'),
            'revenue' => $f('Doanh thu', 'money'),
            'status' => $f('Trạng thái', 'select', ['options' => ['Lên kế hoạch', 'Đã xác nhận', 'Hoàn thành', 'Đã huỷ'], 'default' => 'Lên kế hoạch']),
            'note' => $f('Ghi chú', 'textarea'),
        ],
        'list' => ['air_at', 'kol_id', 'title', 'orders', 'revenue', 'status'], 'order' => 'air_at DESC', 'filters' => ['status', 'kol_id'],
    ],

    // ---------------- Nội dung & Truyền thông ----------------
    'contents' => [
        'title' => 'Nội dung & lịch đăng', 'one' => 'nội dung', 'icon' => 'video', 'module' => 'marketing', 'page' => 'noi-dung', 'label' => 'title',
        'fields' => [
            'title' => $f('Tên nội dung / video', 'text', ['required' => true]),
            'brand' => $f('Thương hiệu', 'select', ['options' => $brands]),
            'format' => $f('Định dạng', 'select', ['options' => ['Video ngắn', 'Livestream', 'Bài viết', 'Ảnh / Banner', 'Quảng cáo', 'Khác'], 'default' => 'Video ngắn']),
            'channel' => $f('Kênh đăng', 'select', ['options' => ['TikTok', 'Facebook', 'YouTube', 'Instagram', 'Shopee', 'Zalo', 'Website', 'Khác'], 'default' => 'TikTok']),
            'owner' => $f('Người phụ trách', 'user', ['default' => '@me']),
            'campaign_id' => $f('Thuộc chiến dịch', 'ref', ['ref' => 'campaigns']),
            'stage' => $f('Giai đoạn', 'select', ['options' => ['Ý tưởng', 'Viết kịch bản', 'Quay / thiết kế', 'Dựng / hoàn thiện', 'Chờ duyệt', 'Đã lên lịch', 'Đã đăng'], 'default' => 'Ý tưởng']),
            'publish_at' => $f('Lịch đăng', 'datetime'),
            'link' => $f('Link bài đăng', 'text'),
            'views' => $f('Lượt xem', 'number'),
            'orders' => $f('Đơn hàng mang về', 'number'),
            'script' => $f('Kịch bản / nội dung', 'textarea', ['rows' => 8]),
            'file' => $f('Tệp (kịch bản, thiết kế)', 'file'),
        ],
        'list' => ['title', 'channel', 'owner', 'publish_at', 'views', 'stage'], 'order' => "stage = 'Đã đăng', publish_at IS NULL, publish_at",
        'filters' => ['stage', 'channel', 'brand', 'owner'], 'search' => ['title', 'script'], 'own' => ['owner'],
    ],

    // ---------------- Tri thức, chiến lược, danh bạ ----------------
    'docs' => [
        'title' => 'Tài liệu', 'one' => 'tài liệu', 'icon' => 'book', 'module' => 'tri-thuc', 'page' => 'tri-thuc', 'label' => 'title',
        'fields' => [
            'title' => $f('Tên tài liệu', 'text', ['required' => true]),
            'category' => $f('Danh mục', 'select', ['options' => ['Quy trình (SOP)', 'Chính sách', 'Sản phẩm', 'Đào tạo', 'Mẫu biểu', 'Kịch bản bán hàng', 'Thương hiệu', 'Khác'], 'default' => 'Quy trình (SOP)']),
            'file' => $f('Tệp đính kèm', 'file'),
            'link' => $f('Hoặc đường link', 'text'),
            'content' => $f('Nội dung', 'textarea', ['rows' => 12]),
        ],
        'list' => ['title', 'category', 'created_by', 'updated_at'], 'order' => 'updated_at DESC',
        'filters' => ['category'], 'search' => ['title', 'content'],
    ],
    'goals' => [
        'title' => 'Mục tiêu chiến lược', 'one' => 'mục tiêu', 'icon' => 'target', 'module' => 'chien-luoc', 'page' => 'quan-tri-chien-luoc', 'label' => 'name',
        'fields' => [
            'name' => $f('Mục tiêu', 'text', ['required' => true]),
            'period' => $f('Giai đoạn', 'text', ['default' => 'year', 'hint' => 'VD: 2027, Q1/2027']),
            'pillar' => $f('Trụ cột', 'select', ['options' => ['Tài chính', 'Khách hàng', 'Quy trình nội bộ', 'Học hỏi & phát triển']]),
            'owner' => $f('Phụ trách', 'user'),
            'metric' => $f('Thước đo', 'text'),
            'target' => $f('Chỉ tiêu', 'number'),
            'current' => $f('Hiện đạt', 'number'),
            'deadline' => $f('Hạn', 'date'),
            'status' => $f('Trạng thái', 'select', ['options' => ['Đúng tiến độ', 'Chậm tiến độ', 'Hoàn thành', 'Tạm dừng'], 'default' => 'Đúng tiến độ']),
            'note' => $f('Kế hoạch hành động', 'textarea'),
        ],
        'list' => ['name', 'owner', 'progress', 'deadline', 'status'], 'order' => 'deadline IS NULL, deadline',
        'filters' => ['period', 'pillar', 'status'], 'search' => ['name', 'metric'],
        'virtual' => ['progress' => ['label' => 'Tiến độ', 'type' => 'percent', 'sql' => 'LEAST(100, ROUND(100 * t.current / NULLIF(t.target,0)))']],
    ],
    'contacts' => [
        'title' => 'Danh bạ đối tác', 'one' => 'liên hệ', 'icon' => 'contacts', 'module' => 'cong-viec', 'page' => 'danh-ba', 'label' => 'name',
        'fields' => [
            'name' => $f('Họ tên', 'text', ['required' => true]),
            'company' => $f('Công ty / đơn vị', 'text'),
            'position' => $f('Chức vụ', 'text'),
            'phone' => $f('Điện thoại', 'phone'),
            'email' => $f('Email', 'email'),
            'grp' => $f('Nhóm', 'select', ['options' => ['Đối tác', 'Nhà cung cấp', 'Khách hàng', 'Truyền thông', 'Cơ quan', 'Khác'], 'default' => 'Đối tác']),
            'note' => $f('Ghi chú', 'textarea'),
        ],
        'list' => ['name', 'company', 'position', 'phone', 'grp'], 'order' => 'name', 'filters' => ['grp'], 'search' => ['name', 'company', 'phone', 'email'],
    ],
    ],
];
