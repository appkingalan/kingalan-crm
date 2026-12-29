<?php
declare(strict_types=1);

/**
 * Đọc nội dung từ link CEO dán vào ô ý tưởng: trang web, Google Docs / Slides / Sheets / Drive (chia sẻ công khai),
 * TikTok / YouTube / Facebook (tiêu đề + mô tả), tệp .txt/.md/.csv, PDF (nếu máy chủ có pdftotext).
 * An toàn: chỉ http/https, chặn địa chỉ nội bộ (kể cả sau chuyển hướng), giới hạn dung lượng và thời gian.
 */
final class LinkReader
{
    private const MAX_BYTES = 4 * 1024 * 1024;
    private const MAX_TEXT = 8000;

    /** @return list<string> các link trong đoạn chữ (tối đa 3) */
    public static function urls(string $text): array
    {
        preg_match_all('#https?://[^\s<>"\'\]\[)]+#iu', $text, $m);
        return array_slice(array_values(array_unique(array_map(static fn ($u) => rtrim($u, '.,;:!?'), $m[0]))), 0, 3);
    }

    /**
     * Đọc một link. @return array{url:string,ok:bool,title:string,text:string,error:?string}
     */
    public static function read(string $url): array
    {
        $out = ['url' => $url, 'ok' => false, 'title' => '', 'text' => '', 'error' => null];
        $fetch = self::rewrite($url);
        [$body, $type, $err, $final] = self::get($fetch);
        if ($err !== null && $fetch !== $url) {
            [$body, $type, $err, $final] = self::get($url); // link xuất bản không mở được => thử trang gốc
        }
        if ($err !== null) {
            $out['error'] = $err;
            return $out;
        }
        $type = strtolower($type);
        if (str_contains($type, 'pdf') || str_starts_with($body, '%PDF')) {
            $text = self::pdfText($body);
            if ($text === null) {
                $out['error'] = 'Link là tệp PDF, máy chủ chưa đọc được PDF. Anh/chị chép nội dung chính vào ô ý tưởng giúp em.';
                return $out;
            }
            $out['title'] = self::firstLine($text);
            $out['text'] = $text;
        } elseif (str_contains($type, 'html') || preg_match('/^\s*<(!doctype|html)/i', $body)) {
            [$out['title'], $out['text']] = self::html($body);
            if (preg_match('#accounts\.google\.com/|ServiceLogin#', $final . substr($body, 0, 4000)) && mb_strlen($out['text']) < 400) {
                $out['error'] = 'Link Google chưa chia sẻ công khai. Anh/chị bật "Bất kỳ ai có đường liên kết đều xem được" rồi dán lại.';
                return $out;
            }
        } elseif (preg_match('#^text/|json|csv#', $type)) {
            $out['text'] = self::utf8($body);
            $out['title'] = self::firstLine($out['text']);
        } else {
            $out['error'] = 'Không đọc được loại tệp này (' . ($type ?: 'không rõ') . ').';
            return $out;
        }
        $out['text'] = self::clip(trim(preg_replace("/[ \t]+/u", ' ', preg_replace("/\n{3,}/u", "\n\n", str_replace("\r", '', $out['text'])))));
        $out['title'] = mb_substr(trim(preg_replace('/\s+/u', ' ', $out['title'])), 0, 200);
        $out['ok'] = $out['text'] !== '' || $out['title'] !== '';
        if (!$out['ok']) {
            $out['error'] = 'Trang không có nội dung đọc được.';
        }
        return $out;
    }

    /** Link Google => bản xuất chữ (chỉ đọc được khi chia sẻ công khai). */
    public static function rewrite(string $url): string
    {
        if (preg_match('#^https://docs\.google\.com/document/d/([\w-]+)#', $url, $m)) {
            return 'https://docs.google.com/document/d/' . $m[1] . '/export?format=txt';
        }
        if (preg_match('#^https://docs\.google\.com/presentation/d/([\w-]+)#', $url, $m)) {
            return 'https://docs.google.com/presentation/d/' . $m[1] . '/export/txt';
        }
        if (preg_match('#^https://docs\.google\.com/spreadsheets/d/([\w-]+)(?:.*[?&\#]gid=(\d+))?#', $url, $m)) {
            return 'https://docs.google.com/spreadsheets/d/' . $m[1] . '/export?format=csv' . (!empty($m[2]) ? '&gid=' . $m[2] : '');
        }
        if (preg_match('#^https://drive\.google\.com/(?:file/d/|open\?id=)([\w-]+)#', $url, $m)) {
            return 'https://drive.google.com/uc?export=download&id=' . $m[1];
        }
        return $url;
    }

    /** Có cho phép địa chỉ nội bộ không (chỉ khi chạy kiểm thử trên máy). */
    private static function allowPrivate(): bool
    {
        return env('APP_ENV', 'production') === 'local' && env('LINK_ALLOW_PRIVATE', '') === '1';
    }

    /** @return array{0:string,1:string,2:?string,3:string} [nội dung, content-type, lỗi, url cuối] */
    private static function get(string $url): array
    {
        for ($hop = 0; $hop < 5; $hop++) {
            $p = parse_url($url);
            $scheme = strtolower((string) ($p['scheme'] ?? ''));
            $host = (string) ($p['host'] ?? '');
            if (!in_array($scheme, ['http', 'https'], true) || $host === '' || isset($p['user'])) {
                return ['', '', 'Link không hợp lệ (chỉ nhận http/https).', $url];
            }
            $port = (int) ($p['port'] ?? ($scheme === 'https' ? 443 : 80));
            $ip = filter_var($host, FILTER_VALIDATE_IP) ? $host : (gethostbynamel($host)[0] ?? null);
            if (!$ip) {
                return ['', '', 'Không tìm thấy trang ' . $host . '.', $url];
            }
            if (!self::allowPrivate() && !filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) {
                return ['', '', 'Không đọc link nội bộ.', $url];
            }
            $ch = curl_init($url);
            $size = 0;
            curl_setopt_array($ch, [
                CURLOPT_RETURNTRANSFER => true, CURLOPT_FOLLOWLOCATION => false, CURLOPT_TIMEOUT => 15, CURLOPT_CONNECTTIMEOUT => 6,
                CURLOPT_RESOLVE => [$host . ':' . $port . ':' . $ip], CURLOPT_HEADER => false, CURLOPT_ENCODING => '',
                CURLOPT_USERAGENT => 'Mozilla/5.0 (compatible; KingAlanCRM/1.0; +https://app.kingalan.com.vn)',
                CURLOPT_HTTPHEADER => ['Accept-Language: vi,en;q=0.8'],
                CURLOPT_PROTOCOLS => CURLPROTO_HTTP | CURLPROTO_HTTPS,
                CURLOPT_NOPROGRESS => false,
                CURLOPT_PROGRESSFUNCTION => static function ($c, $dlTotal, $dl) use (&$size): int {
                    $size = (int) $dl;
                    return $dl > self::MAX_BYTES ? 1 : 0;
                },
            ]);
            $body = off_session(static fn () => curl_exec($ch));
            $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
            $type = (string) curl_getinfo($ch, CURLINFO_CONTENT_TYPE);
            $loc = (string) curl_getinfo($ch, CURLINFO_REDIRECT_URL);
            $cerr = curl_error($ch);
            curl_close($ch);
            if ($size > self::MAX_BYTES) {
                return ['', '', 'Tệp quá lớn (tối đa 4 MB).', $url];
            }
            if ($body === false) {
                return ['', '', 'Không mở được link (' . ($cerr ?: 'lỗi mạng') . ').', $url];
            }
            if ($code >= 300 && $code < 400 && $loc !== '') {
                $url = $loc;
                continue;
            }
            if ($code === 401 || $code === 403) {
                return ['', '', 'Trang yêu cầu đăng nhập hoặc chưa chia sẻ công khai (mã ' . $code . ').', $url];
            }
            if ($code !== 200) {
                return ['', '', 'Trang trả về lỗi ' . $code . '.', $url];
            }
            return [(string) $body, $type, null, $url];
        }
        return ['', '', 'Link chuyển hướng quá nhiều lần.', $url];
    }

    /** @return array{0:string,1:string} [tiêu đề, nội dung chữ] */
    public static function html(string $html): array
    {
        $html = self::utf8($html);
        $meta = static function (string $name) use ($html): string {
            foreach (['/<meta[^>]+(?:property|name)=["\']' . preg_quote($name, '/') . '["\'][^>]*content=["\']([^"\']*)["\']/i',
                '/<meta[^>]+content=["\']([^"\']*)["\'][^>]*(?:property|name)=["\']' . preg_quote($name, '/') . '["\']/i'] as $rx) {
                if (preg_match($rx, $html, $m)) {
                    return html_entity_decode($m[1], ENT_QUOTES | ENT_HTML5, 'UTF-8');
                }
            }
            return '';
        };
        $title = $meta('og:title') ?: (preg_match('/<title[^>]*>(.*?)<\/title>/is', $html, $m) ? html_entity_decode(trim($m[1]), ENT_QUOTES | ENT_HTML5, 'UTF-8') : '');
        $desc = $meta('og:description') ?: $meta('description');
        $body = preg_replace('#<(script|style|noscript|svg|nav|footer|header|form|iframe|template)\b[^>]*>.*?</\1>#is', ' ', $html);
        if (preg_match('#<(article|main)\b[^>]*>(.*?)</\1>#is', (string) $body, $m) && mb_strlen(strip_tags($m[2])) > 300) {
            $body = $m[2];
        } elseif (preg_match('#<body\b[^>]*>(.*)</body>#is', (string) $body, $m)) {
            $body = $m[1];
        }
        $body = preg_replace('#<(br|/p|/div|/li|/h[1-6]|/tr|/section)\b[^>]*>#i', "\n", (string) $body);
        $body = preg_replace('#<li\b[^>]*>#i', "\n- ", (string) $body);
        $text = html_entity_decode(strip_tags((string) $body), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $lines = array_values(array_filter(array_map(static fn ($l) => trim(preg_replace('/\s+/u', ' ', $l)), explode("\n", $text)), static fn ($l) => mb_strlen($l) > 1));
        $text = implode("\n", $lines);
        if ($desc !== '' && !str_contains($text, mb_substr($desc, 0, 40))) {
            $text = $desc . "\n" . $text;
        }
        return [$title, $text];
    }

    private static function pdfText(string $pdf): ?string
    {
        $bin = trim((string) @shell_exec('command -v pdftotext 2>/dev/null'));
        if ($bin === '' || !function_exists('proc_open')) {
            return null;
        }
        $in = tempnam(sys_get_temp_dir(), 'kapdf');
        file_put_contents($in, $pdf);
        $p = proc_open([$bin, '-layout', '-l', '30', $in, '-'], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
        $text = is_resource($p) ? (string) stream_get_contents($pipes[1]) : '';
        if (is_resource($p)) {
            fclose($pipes[1]);
            fclose($pipes[2]);
            proc_close($p);
        }
        @unlink($in);
        $text = trim(self::utf8($text));
        return $text !== '' ? $text : null;
    }

    private static function firstLine(string $t): string
    {
        foreach (preg_split('/\R/u', $t) as $l) {
            $l = trim($l, " \t#*-•");
            if (mb_strlen($l) >= 3) {
                return mb_substr($l, 0, 150);
            }
        }
        return '';
    }

    private static function clip(string $t): string
    {
        return mb_strlen($t) > self::MAX_TEXT ? rtrim(mb_substr($t, 0, self::MAX_TEXT)) . "\n…(đã rút gọn)" : $t;
    }

    private static function utf8(string $s): string
    {
        $s = (string) preg_replace('/^\xEF\xBB\xBF/', '', $s);
        if (mb_check_encoding($s, 'UTF-8')) {
            return $s;
        }
        if (preg_match('/charset=["\']?([\w-]+)/i', substr($s, 0, 2000), $m) && in_array(strtolower($m[1]), array_map('strtolower', mb_list_encodings()), true)) {
            return (string) mb_convert_encoding($s, 'UTF-8', $m[1]);
        }
        return (string) mb_convert_encoding($s, 'UTF-8', 'Windows-1252');
    }
}
