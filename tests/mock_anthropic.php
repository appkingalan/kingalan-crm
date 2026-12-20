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
// Giả lập máy chủ AI quá tải: câu hỏi chứa OVERLOAD => lỗi 529
if (is_string($last['content'] ?? null) && str_ends_with(trim($last['content']), 'OVERLOAD')) {
    http_response_code(529);
    echo json_encode(['type' => 'error', 'error' => ['type' => 'overloaded_error', 'message' => 'Overloaded']]);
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
// Bộ não nội dung: yêu cầu kết quả theo khuôn JSON => trả kế hoạch mẫu
if (($body['output_config']['format']['type'] ?? '') === 'json_schema' && str_contains((string) ($last['content'] ?? ''), 'BỘ NÃO NỘI DUNG')) {
    $scene = ['time' => '0-3s', 'visual' => 'Cận cảnh bông', 'ai_prompt' => 'Close-up of soft cotton pads, 9:16', 'voiceover' => 'Da nhạy cảm thì sao?', 'on_screen_text' => 'Bông mịn'];
    $v = static fn ($t) => ['title' => $t, 'hook' => 'Hook mạnh', 'duration_s' => 20, 'format' => 'Trước/sau', 'scenes' => [$scene, $scene], 'caption' => 'Cap', 'hashtags' => '#qp', 'cta' => 'Mua ngay', 'music' => 'Nhẹ'];
    $plan = ['project_name' => 'Chiến dịch Bông Mịn test', 'summary' => 'Tóm tắt', 'audience' => 'Nữ 20-35', 'key_message' => 'Mịn, không xơ',
        'videos' => [$v('Video A test'), $v('Video B test')],
        'posts' => [['day' => 1, 'time' => '19:00', 'video_index' => 0, 'title' => 'Bài video A', 'message' => 'Nội dung bài video A', 'image_prompt' => ''],
            ['day' => 2, 'time' => '11:30', 'video_index' => -1, 'title' => 'Bài chữ', 'message' => 'Mẹo tẩy trang', 'image_prompt' => 'Photo of a woman holding cotton pad, natural light'],
            ['day' => 3, 'time' => '25:99', 'video_index' => 1, 'title' => 'Bài video B', 'message' => 'Nội dung bài video B', 'image_prompt' => '']],
        'group_posts' => [['angle' => 'Chia sẻ', 'message' => 'Mình chia sẻ cách tẩy trang']],
        'comment_guide' => 'Thân thiện',
        'claude_project' => ['name' => 'Q.P Bông Mịn', 'instructions' => 'Bạn là content của Q.P'],
        'page_kit' => ['needed' => true, 'name' => 'Q.P Skincare Club', 'username' => 'qpclub', 'bio' => 'Bio', 'about' => 'About', 'cta_button' => 'Nhắn tin', 'avatar_brief' => 'Logo prompt', 'cover_brief' => 'Cover prompt', 'first_posts' => '1. Chào']];
    $reply([['type' => 'text', 'text' => json_encode($plan, JSON_UNESCAPED_UNICODE)]], 'end_turn');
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
