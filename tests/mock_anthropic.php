<?php
// Máy chủ Claude giả cho kiểm thử KA AI (php -S 127.0.0.1:8095 tests/mock_anthropic.php).
// Câu hỏi dạng "TOOL:ten_cong_cu:{json}" => trả về yêu cầu gọi công cụ đó; khi nhận kết quả công cụ => trả lời văn bản chứa nguyên kết quả.
// Câu hỏi khác => trả lời văn bản kèm phần đầu của system prompt để kiểm tra kiến thức công ty đã được gửi.
header('Content-Type: application/json');
$body = json_decode((string) file_get_contents('php://input'), true) ?: [];
file_put_contents(sys_get_temp_dir() . '/ka_mock_anthropic_last.json', json_encode($body, JSON_UNESCAPED_UNICODE));
$msgs = $body['messages'] ?? [];
$last = end($msgs) ?: [];
$reply = static function (array $content, string $stop): void {
    echo json_encode(['id' => 'msg_' . bin2hex(random_bytes(6)), 'type' => 'message', 'role' => 'assistant', 'model' => 'claude-opus-5-5',
        'content' => $content, 'stop_reason' => $stop, 'stop_sequence' => null,
        'usage' => ['input_tokens' => 100, 'output_tokens' => 20, 'cache_read_input_tokens' => 0, 'cache_creation_input_tokens' => 0]], JSON_UNESCAPED_UNICODE);
};
$key = $_SERVER['HTTP_X_API_KEY'] ?? preg_replace('/^Bearer\s+/', '', (string) ($_SERVER['HTTP_AUTHORIZATION'] ?? ''));
if ($key !== 'test-key') {
    http_response_code(401);
    echo json_encode(['type' => 'error', 'error' => ['type' => 'authentication_error', 'message' => 'invalid x-api-key']]);
    exit;
}
// Giả lập tài khoản chưa bật web search: câu hỏi chứa NOWEB mà vẫn gửi công cụ web_search => lỗi 400
$hasWeb = in_array('web_search', array_column($body['tools'] ?? [], 'name'), true);
if ($hasWeb && str_contains(json_encode($msgs, JSON_UNESCAPED_UNICODE), 'NOWEB')) {
    http_response_code(400);
    echo json_encode(['type' => 'error', 'error' => ['type' => 'invalid_request_error', 'message' => 'web_search is not enabled for this organization']]);
    exit;
}
// Giả lập tài khoản chưa bật web fetch: NOFETCH + công cụ web_fetch => lỗi 400
if (in_array('web_fetch', array_column($body['tools'] ?? [], 'name'), true) && str_contains(json_encode($msgs, JSON_UNESCAPED_UNICODE), 'NOFETCH')) {
    http_response_code(400);
    echo json_encode(['type' => 'error', 'error' => ['type' => 'invalid_request_error', 'message' => 'web_fetch is not enabled for this organization']]);
    exit;
}
// Kết quả công cụ trả về => trả lời bằng chính kết quả đó
if (is_array($last['content'] ?? null)) {
    $parts = [];
    foreach ($last['content'] as $b) {
        if (($b['type'] ?? '') === 'tool_result') {
            $c = $b['content'];
            $parts[] = (!empty($b['is_error']) ? 'LOI: ' : 'KQ: ') . (is_array($c) ? json_encode($c, JSON_UNESCAPED_UNICODE) : $c);
        }
    }
    $reply([['type' => 'text', 'text' => implode("\n", $parts)]], 'end_turn');
    exit;
}
$q = (string) ($last['content'] ?? '');
if (preg_match('/TOOL:([a-z_]+):(\{.*\})/su', $q, $m)) {
    $reply([['type' => 'text', 'text' => 'Em tra cứu nhé.'], ['type' => 'tool_use', 'id' => 'toolu_' . bin2hex(random_bytes(5)), 'name' => $m[1], 'input' => json_decode($m[2], true) ?: new stdClass()]], 'tool_use');
    exit;
}
$sys = $body['system'] ?? [];
$tools = array_column($body['tools'] ?? [], 'name');
$reply([['type' => 'text', 'text' => 'SYS:' . (is_array($sys) ? ($sys[0]['text'] ?? '') : $sys) . "\nTOOLS:" . implode(',', $tools) . "\nCACHE:" . json_encode($sys[0]['cache_control'] ?? null)]], 'end_turn');
