<?php
declare(strict_types=1);

/**
 * Tìm nhanh toàn CRM (Ctrl+K hoặc ô tìm trên thanh trên cùng, trang ?p=tim&q=).
 * Tìm trong: các mục menu, mọi loại dữ liệu người dùng được quyền xem (khách hàng, đơn, SKU, việc, dự án...),
 * hội thoại khách (Tin nhắn khách hàng) và đơn TikTok Shop. Chỉ đọc, luôn tôn trọng phân quyền.
 */
final class Search
{
    /** Loại dữ liệu hay tìm nhất được xếp lên đầu. */
    private const FIRST = ['customers', 'orders', 'products', 'tasks', 'projects', 'deals', 'contacts', 'employees', 'cskh_cases', 'tickets', 'kols', 'docs', 'suppliers', 'approvals'];

    /** Bỏ dấu tiếng Việt + chữ thường để so khớp tên mục menu. */
    public static function fold(string $s): string
    {
        $s = mb_strtolower(strtr($s, ['đ' => 'd', 'Đ' => 'd']));
        if (class_exists('Normalizer')) {
            return (string) preg_replace('/\p{Mn}/u', '', (string) Normalizer::normalize($s, Normalizer::FORM_D));
        }
        $map = ['a' => 'àáạảãâầấậẩẫăằắặẳẵ', 'e' => 'èéẹẻẽêềếệểễ', 'i' => 'ìíịỉĩ', 'o' => 'òóọỏõôồốộổỗơờớợởỡ', 'u' => 'ùúụủũưừứựửữ', 'y' => 'ỳýỵỷỹ'];
        foreach ($map as $to => $chars) {
            $s = (string) preg_replace('/[' . $chars . ']/u', $to, $s);
        }
        return $s;
    }

    /** Số điện thoại gõ kiểu +84 / 84 / có dấu cách => 0xxxxxxxxx để tìm khớp. */
    public static function phone(string $q): ?string
    {
        $d = (string) preg_replace('/[\s.\-()]/', '', $q);
        if (!preg_match('/^\+?\d{6,12}$/', $d)) {
            return null;
        }
        $d = ltrim($d, '+');
        return str_starts_with($d, '84') && strlen($d) >= 11 ? '0' . substr($d, 2) : $d;
    }

    /**
     * @return list<array{key:string,title:string,icon:string,items:list<array{label:string,sub:string,url:string}>,more:string}>
     */
    public static function run(string $q, int $per = 5): array
    {
        $q = trim(mb_substr($q, 0, 80));
        if (mb_strlen($q) < 2) {
            return [];
        }
        $groups = [];
        if ($pages = self::pages($q, $per + 3)) {
            $groups[] = ['key' => 'menu', 'title' => 'Mục trong CRM', 'icon' => 'apps', 'items' => $pages, 'more' => ''];
        }
        $phone = self::phone($q);
        $keys = array_keys(Records::defs());
        $keys = array_values(array_unique(array_merge(array_intersect(self::FIRST, $keys), $keys)));
        foreach ($keys as $key) {
            $d = Records::def($key);
            if (!$d || !Perm::grants($d['module'] ?? null)) {
                continue;
            }
            try {
                $items = self::entity($key, $d, $q, $phone, $per);
            } catch (Throwable) {
                continue; // bảng chưa tạo / lỗi riêng một loại: bỏ qua, không làm hỏng cả trang tìm
            }
            if ($items) {
                $groups[] = ['key' => $key, 'title' => (string) $d['title'], 'icon' => (string) ($d['icon'] ?? 'database'),
                    'items' => array_slice($items, 0, $per), 'more' => count($items) > $per ? url('ql', ['e' => $key, 'q' => $q]) : ''];
            }
        }
        if (Perm::grantsPage('tin-nhan-kh') && ($conv = self::chats($q, $per))) {
            $groups[] = ['key' => 'chat', 'title' => 'Hội thoại khách hàng', 'icon' => 'chat', 'items' => $conv, 'more' => url('tin-nhan-kh', ['q' => $q])];
        }
        if (Perm::grantsPage('tmdt') && ($tt = self::tiktokOrders($q, $phone, $per))) {
            $groups[] = ['key' => 'tiktok', 'title' => 'Đơn TikTok Shop', 'icon' => 'cart', 'items' => $tt, 'more' => ''];
        }
        if (Perm::grantsPage('tmdt') && ($sp = self::shopeeOrders($q, $per))) {
            $groups[] = ['key' => 'shopee', 'title' => 'Đơn Shopee', 'icon' => 'cart', 'items' => $sp, 'more' => ''];
        }
        return $groups;
    }

    /** @return list<array{label:string,sub:string,url:string}> */
    private static function pages(string $q, int $max): array
    {
        $nav = require APP_PATH . '/navigation.php';
        $want = self::fold($q);
        $out = [];
        $seen = [];
        $add = static function (array $it, string $parent) use (&$out, &$seen, $want): void {
            $page = (string) ($it['page'] ?? '');
            $qs = (array) ($it['q'] ?? []);
            if ($page === '' || !empty($it['soon']) || !str_contains(self::fold((string) $it['label']), $want) || !Perm::canLink($page, $qs)) {
                return;
            }
            $link = url($page, $qs);
            if (isset($seen[$link])) {
                return;
            }
            $seen[$link] = true;
            $out[] = ['label' => (string) $it['label'], 'sub' => $parent, 'url' => $link];
        };
        foreach ($nav['top'] ?? [] as $it) {
            $add($it, 'Menu trên');
        }
        foreach ($nav['sidebar'] ?? [] as $it) {
            $add($it, (string) ($it['section'] ?? ''));
            foreach ($it['sub'] ?? [] as $s) {
                $add($s, (string) $it['label']);
            }
        }
        return array_slice($out, 0, $max);
    }

    /** @return list<array{label:string,sub:string,url:string}> */
    private static function entity(string $key, array $d, string $q, ?string $phone, int $per): array
    {
        $o = ['q' => $q, 'limit' => $per + 1];
        if ($phone !== null && isset($d['fields']['phone'])) {
            // gõ +84 / có dấu cách vẫn ra khách
            $o = ['limit' => $per + 1, 'where' => "REPLACE(REPLACE(REPLACE(t.`phone`, ' ', ''), '.', ''), '-', '') LIKE ?", 'params' => ['%' . $phone . '%']];
        } elseif ($key === 'orders') {
            // đơn hàng: tìm cả theo tên / số điện thoại khách
            $c = Records::def('customers');
            $o = ['limit' => $per + 1, 'where' => 't.`code` LIKE ? OR t.`note` LIKE ? OR t.customer_id IN (SELECT c.id FROM ' . $c['table'] . " c WHERE c.name LIKE ? OR REPLACE(REPLACE(REPLACE(c.phone, ' ', ''), '.', ''), '-', '') LIKE ?)",
                'params' => array_fill(0, 4, '%' . ($phone ?? $q) . '%')];
        }
        $rows = Records::rows($key, $o);
        $label = (string) ($d['label'] ?? 'name');
        $cols = array_values(array_filter($d['list'] ?? [], static fn ($c) => $c !== $label && isset($d['fields'][$c])));
        $out = [];
        foreach ($rows as $r) {
            $bits = [];
            foreach (array_slice($cols, 0, 3) as $c) {
                $v = Records::plain($d, $c, $r);
                if ($v === '') {
                    continue;
                }
                $type = Records::colType($d, $c);
                if (in_array($type, ['money', 'number', 'percent'], true) && (float) $v == 0.0) {
                    continue; // số 0 không giúp nhận ra bản ghi
                }
                if ($type === 'money') {
                    $v = num((float) $v) . 'đ';
                } elseif ($type === 'percent') {
                    $v = num((float) $v, fmod((float) $v, 1.0) ? 1 : 0) . '%';
                } elseif ($type === 'number') {
                    $v = num((float) $v, fmod((float) $v, 1.0) ? 1 : 0);
                } elseif (($type === 'date' || $type === 'datetime') && ($t = strtotime($v))) {
                    $v = date($type === 'date' || date('H:i', $t) === '00:00' ? 'd/m/Y' : 'd/m/Y H:i', $t);
                }
                $bits[] = $v;
            }
            $name = Records::plain($d, $label, $r);
            $out[] = ['label' => $name !== '' ? $name : ('#' . $r['id']), 'sub' => implode(' · ', $bits), 'url' => url('ql', ['e' => $key, 'id' => $r['id']])];
        }
        return $out;
    }

    /** @return list<array{label:string,sub:string,url:string}> */
    private static function chats(string $q, int $per): array
    {
        try {
            $rows = Records::query('SELECT platform, account, id, buyer_name, last_text, last_time FROM cs_convs WHERE buyer_name LIKE ? OR last_text LIKE ? ORDER BY last_time DESC LIMIT ' . ($per + 0), ['%' . $q . '%', '%' . $q . '%']);
        } catch (Throwable) {
            return [];
        }
        $names = ['tiktok' => 'TikTok Shop', 'shopee' => 'Shopee', 'facebook' => 'Facebook', 'zalo' => 'Zalo OA'];
        return array_map(static fn ($r) => [
            'label' => $r['buyer_name'] !== '' ? (string) $r['buyer_name'] : 'Khách ' . ($names[$r['platform']] ?? $r['platform']),
            'sub' => ($names[$r['platform']] ?? $r['platform']) . ($r['last_time'] ? ' · ' . date('d/m H:i', (int) $r['last_time']) : '') . ($r['last_text'] !== '' ? ' · ' . mb_strimwidth((string) $r['last_text'], 0, 60, '…') : ''),
            'url' => url('tin-nhan-kh', ['tab' => $r['platform'], 'a' => $r['account'], 'c' => $r['id']]),
        ], $rows);
    }

    /** Đơn TikTok: theo mã đơn (từ 6 số) hoặc số điện thoại người mua. @return list<array{label:string,sub:string,url:string}> */
    private static function tiktokOrders(string $q, ?string $phone, int $per): array
    {
        $digits = (string) preg_replace('/\D/', '', $q);
        if (strlen($digits) < 6 || $digits !== preg_replace('/[\s.\-+()]/', '', $q)) {
            return [];
        }
        try {
            $rows = Records::query('SELECT order_id, order_status, total_amount, buyer_name, create_time FROM tiktok_orders WHERE order_id LIKE ? OR buyer_phone LIKE ? ORDER BY create_time DESC LIMIT ' . $per,
                [$digits . '%', '%' . ($phone ?? $digits) . '%']);
        } catch (Throwable) {
            return [];
        }
        return array_map(static fn ($r) => [
            'label' => 'Đơn ' . $r['order_id'],
            'sub' => trim(($r['buyer_name'] !== '' ? $r['buyer_name'] . ' · ' : '') . num((float) $r['total_amount']) . 'đ · ' . self::ttStatus((string) $r['order_status']) . ($r['create_time'] ? ' · ' . date('d/m/Y H:i', (int) $r['create_time']) : '')),
            'url' => '', // chưa có trang chi tiết đơn TikTok trong CRM: chỉ hiện thông tin để tra cứu nhanh
        ], $rows);
    }

    /** Đơn Shopee: theo mã đơn hoặc tên đăng nhập người mua (từ 6 ký tự). @return list<array{label:string,sub:string,url:string}> */
    private static function shopeeOrders(string $q, int $per): array
    {
        $q = trim($q);
        if (!preg_match('/^[A-Za-z0-9._-]{6,60}$/', $q)) {
            return [];
        }
        try {
            $like = str_replace('_', '\\_', $q) . '%';
            $rows = Records::query('SELECT order_sn, order_status, total_amount, buyer_username, create_time FROM shopee_orders WHERE order_sn LIKE ? OR buyer_username LIKE ? ORDER BY create_time DESC LIMIT ' . $per, [$like, $like]);
        } catch (Throwable) {
            return [];
        }
        return array_map(static fn ($r) => [
            'label' => 'Đơn ' . $r['order_sn'],
            'sub' => ($r['buyer_username'] !== '' ? $r['buyer_username'] . ' · ' : '') . num((float) $r['total_amount']) . 'đ · ' . Shopee::statusLabel((string) $r['order_status'])[0] . ($r['create_time'] ? ' · ' . date('d/m/Y H:i', (int) $r['create_time']) : ''),
            'url' => '',
        ], $rows);
    }

    private static function ttStatus(string $s): string
    {
        return ['UNPAID' => 'Chưa thanh toán', 'ON_HOLD' => 'Đang giữ', 'AWAITING_SHIPMENT' => 'Chờ gửi hàng', 'PARTIALLY_SHIPPING' => 'Gửi một phần', 'AWAITING_COLLECTION' => 'Chờ lấy hàng',
            'IN_TRANSIT' => 'Đang giao', 'DELIVERED' => 'Đã giao', 'COMPLETED' => 'Hoàn thành', 'CANCELLED' => 'Đã huỷ'][$s] ?? $s;
    }
}
