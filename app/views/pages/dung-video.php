<?php
/** @var array $user @var array $info */
// KA Video Editor: dựng video ngay trên trình duyệt (public/assets/js/video-editor.js).
// Tệp video / ảnh / nhạc nằm trên máy người dùng (IndexedDB của trình duyệt), không tải lên máy chủ.
$scripts = [];
if (Records::ready()) {
    try {
        foreach (Records::query("SELECT id, title, channel, stage, script FROM ka_contents WHERE script IS NOT NULL AND script <> '' ORDER BY (stage IN ('Chờ duyệt','Viết kịch bản','Quay / thiết kế','Dựng / hoàn thiện')) DESC, id DESC LIMIT 40") as $r) {
            $scripts[] = ['id' => (int) $r['id'], 'title' => (string) $r['title'], 'channel' => (string) $r['channel'], 'stage' => (string) $r['stage'], 'script' => mb_substr((string) $r['script'], 0, 6000), 'url' => url('ql', ['e' => 'contents', 'id' => (int) $r['id']])];
        }
    } catch (Throwable) {
    }
}
$brand = [];
foreach (['brand/kingalan-group.png' => 'Logo KING ALAN', 'brand/kingalan-group-dark.png' => 'KING ALAN (nền sáng)', 'brand/qp-cosmetique.png' => 'Q.P Cosmetique', 'brand/alan-farm.png' => 'ALAN Farm', 'brand/ka-mark-dark.png' => 'Biểu tượng KA'] as $p => $n) {
    if (is_file(BASE_PATH . '/public/assets/img/' . $p)) {
        $brand[] = ['src' => asset('img/' . $p), 'name' => $n, 'logo' => true];
    }
}
foreach (glob(BASE_PATH . '/public/assets/img/sp/*/*.jpg') ?: [] as $f) {
    $rel = substr($f, strlen(BASE_PATH . '/public/assets/img/'));
    $brand[] = ['src' => asset('img/' . $rel), 'name' => basename(dirname($f)) . ' · ' . preg_replace('/^\d+-/', '', basename($f, '.jpg')), 'logo' => false];
}
$open = isset($_GET['content']) ? (int) $_GET['content'] : 0;
?>
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Montserrat:wght@500;800;900&family=Oswald:wght@500;700&family=Lobster&family=Pacifico&family=Roboto+Slab:wght@500;800&family=Dancing+Script:wght@700&display=swap" rel="stylesheet">
<link rel="stylesheet" href="<?= e(asset('css/video-editor.css')) ?>">
<div class="vx" id="vx" data-user="<?= e((string) ($user['username'] ?? '')) ?>">
    <header class="vx-top">
        <div class="vx-brand"><span class="vx-logo"><?= icon('video') ?></span><div><b>KA Video Editor</b><small>Dựng video ngay trên CRM</small></div></div>
        <div class="vx-proj">
            <button class="vx-btn" data-act="projects" title="Dự án video đã lưu"><?= icon('layers', 'ico sm') ?><span>Dự án</span></button>
            <input class="vx-name" id="vx-name" value="Video mới" maxlength="80" aria-label="Tên dự án">
            <span class="vx-saved" id="vx-saved">Đã lưu</span>
        </div>
        <div class="vx-top-r">
            <button class="vx-btn ghost" data-act="undo" title="Hoàn tác (Ctrl+Z)">↶</button>
            <button class="vx-btn ghost" data-act="redo" title="Làm lại (Ctrl+Shift+Z)">↷</button>
            <button class="vx-btn ghost" data-act="help" title="Phím tắt và cách dùng">?</button>
            <button class="vx-btn gold" data-act="export"><?= icon('download', 'ico sm') ?><span>Xuất video</span></button>
        </div>
    </header>

    <div class="vx-body">
        <aside class="vx-lib">
            <nav class="vx-tabs" id="vx-tabs">
                <button data-tab="media" class="on"><i>🎞️</i>Tệp</button>
                <button data-tab="text"><i>🔤</i>Chữ</button>
                <button data-tab="sticker"><i>✨</i>Sticker</button>
                <button data-tab="filter"><i>🎨</i>Bộ lọc</button>
                <button data-tab="audio"><i>🎵</i>Âm thanh</button>
                <button data-tab="brand"><i>👑</i>Thương hiệu</button>
                <button data-tab="script"><i>📝</i>Kịch bản</button>
            </nav>
            <div class="vx-pane" id="vx-pane"></div>
        </aside>

        <section class="vx-stage">
            <div class="vx-canvas-wrap" id="vx-wrap">
                <canvas id="vx-canvas" width="540" height="960"></canvas>
                <div class="vx-sel" id="vx-sel" hidden><i class="h-scale" data-h="scale"></i><i class="h-rot" data-h="rot"></i></div>
                <div class="vx-drop" id="vx-drop" hidden>Thả video, ảnh hoặc nhạc vào đây</div>
            </div>
            <div class="vx-ctl">
                <span class="vx-time"><b id="vx-cur">00:00.0</b> / <span id="vx-dur">00:00.0</span></span>
                <div class="vx-play">
                    <button class="vx-ic" data-act="start" title="Về đầu (Home)">⏮</button>
                    <button class="vx-ic big" data-act="play" id="vx-playbtn" title="Phát / dừng (Space)">▶</button>
                    <button class="vx-ic" data-act="end" title="Về cuối (End)">⏭</button>
                </div>
                <div class="vx-ratio">
                    <select id="vx-ratio" aria-label="Tỉ lệ khung hình">
                        <option value="9:16">9:16 TikTok / Reels</option>
                        <option value="16:9">16:9 YouTube</option>
                        <option value="1:1">1:1 Vuông</option>
                        <option value="4:5">4:5 Facebook</option>
                        <option value="3:4">3:4 Shopee</option>
                    </select>
                    <button class="vx-ic" data-act="snapshot" title="Lưu khung hình hiện tại thành ảnh (ảnh bìa)">📷</button>
                </div>
            </div>
        </section>

        <aside class="vx-props" id="vx-props"></aside>
    </div>

    <section class="vx-tl">
        <div class="vx-tools">
            <button class="vx-tool" data-act="split" title="Cắt tại vạch phát (S)">✂️<span>Cắt</span></button>
            <button class="vx-tool" data-act="delete" title="Xoá (Delete)">🗑️<span>Xoá</span></button>
            <button class="vx-tool" data-act="duplicate" title="Nhân đôi (Ctrl+D)">⧉<span>Nhân đôi</span></button>
            <button class="vx-tool" data-act="detach" title="Tách âm thanh khỏi video">🔊<span>Tách âm</span></button>
            <button class="vx-tool" data-act="freeze" title="Dừng hình 2 giây tại vạch phát">⏸<span>Dừng hình</span></button>
            <span class="vx-sp"></span>
            <label class="vx-snap"><input type="checkbox" id="vx-snap" checked> Hút dính</label>
            <button class="vx-ic" data-act="zoomout" title="Thu nhỏ timeline">−</button>
            <input type="range" id="vx-zoom" min="8" max="300" value="60" aria-label="Phóng to timeline">
            <button class="vx-ic" data-act="zoomin" title="Phóng to timeline">+</button>
            <button class="vx-ic" data-act="fit" title="Vừa khung">⤢</button>
        </div>
        <div class="vx-tl-scroll" id="vx-tlscroll">
            <div class="vx-tl-inner" id="vx-tlinner">
                <div class="vx-ruler" id="vx-ruler"></div>
                <div class="vx-tracks" id="vx-tracks"></div>
                <div class="vx-head" id="vx-head"><i></i></div>
            </div>
        </div>
    </section>

    <input type="file" id="vx-file" accept="video/*,image/*,audio/*" multiple hidden>
    <div class="vx-modal" id="vx-modal" hidden><div class="vx-modal-box" id="vx-modal-box"></div></div>
    <div class="vx-toast" id="vx-toast" hidden></div>
</div>
<script type="application/json" id="vx-data"><?= json_encode(['scripts' => $scripts, 'brand' => $brand, 'open' => $open, 'contentsUrl' => url('ql', ['e' => 'contents']), 'sync' => ['server' => Records::ready(), 'api' => url('vx-api'), 'up' => url('vx-up'), 'file' => url('vx-file'), 'csrf' => csrf_token()], 'stt' => asset('js/vx-stt-worker.js')], JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP) ?></script>
<script src="<?= e(asset('js/video-editor.js')) ?>" defer></script>
