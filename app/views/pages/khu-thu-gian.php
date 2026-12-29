<?php
/** @var array $user @var array $info */
$me = $user['username'];
$db = Game::pdo() !== null;
$tab = ($_GET['bxh'] ?? '') === 'phong-ban' ? 'phong-ban' : 'ca-nhan';
$board = $db ? Game::leaderboard($tab === 'ca-nhan' ? 'user' : 'dept') : null;
$balance = $db ? Game::balance($me) : null;
$claimed = $db && Game::claimedToday($me);
$stats = $db ? Game::myStats($me) : [];
$rewards = $db ? Game::rewards() : [];
$myRed = $db ? Game::myRedemptions($me) : [];
$tours = $db ? Game::tournaments($me) : [];
$isMgr = Perm::isManager();
$canShop = Perm::can('game_rewards');
$zone0 = isset(Lounge::ZONES[$_GET['khu'] ?? '']) ? $_GET['khu'] : '';
$lstate = $db ? Lounge::state($me) : [];
$colleagues = array_filter(Users::names(), static fn ($u) => $u !== $me, ARRAY_FILTER_USE_KEY);
$zoneIcons = ['ca-phe' => 'coffee', 'an-vat' => 'gift', 'game' => 'gamepad', 'be-ca' => 'activity', 'doc-sach' => 'book', 'tra-dao' => 'leaf', 'trong-cay' => 'leaf'];
$gameList = [
    ['caro', 'apps', 'Đấu với máy · 5 quân liên tiếp thắng'], ['co-vua', 'crown', 'Cầm quân trắng đấu với máy · chiếu hết để thắng'],
    ['co-tuong', 'crown', 'Cầm quân đỏ đấu với máy · đủ luật mã cản, pháo ngăn, lộ mặt tướng'], ['bong-ban', 'activity', 'Rê chuột / chạm để đỡ bóng · 5 điểm thắng'],
    ['bida', 'gamepad', 'Đánh hết 6 bi trong 12 cơ'], ['dua-xe', 'zap', 'Né cọc, về nhất trong 4 xe'], ['lat-the', 'gamepad', 'Lật hết 8 cặp thẻ'],
];
$tiles = [
    ['Trò chơi cá nhân', 'gamepad', 'href', '#choi-ngay'], ['Trò chơi đối kháng', 'zap', 'href', '#choi-ngay'], ['Trò chơi đồng đội', 'users', 'href', url('khu-thu-gian', ['bxh' => 'phong-ban']) . '#bxh'],
    ['Giải đấu KINGALAN', 'trophy', 'href', '#giai-dau'], ['Cửa hàng vật phẩm', 'cart', 'href', '#cua-hang'], ['Bàn trà đạo', 'leaf', 'href', url('khu-thu-gian', ['khu' => 'tra-dao']) . '#lounge'],
    ['Sự kiện nội bộ', 'calendar', 'href', url('ql', ['e' => 'events', 'kind' => 'Sự kiện'])],
];
$rec = static fn (string $g) => isset($stats[$g]) ? "Thắng {$stats[$g]['w']} · Hoà {$stats[$g]['d']} · Thua {$stats[$g]['l']}" : 'Chưa chơi ván nào';
?>
<div class="dash">
    <section class="lounge" id="lounge" aria-label="Khu thư giãn chibi">
        <header class="lounge-bar">
            <div class="lounge-title"><?= icon('gamepad') ?><div><h1>Khu thư giãn</h1><small>KA GAME CENTER · bấm vào bản đồ để nhân vật đi tới</small></div></div>
            <div class="lounge-emotes" role="group" aria-label="Cử chỉ">
                <?php foreach (['wave' => '👋', 'cheer' => '🙌', 'clap' => '👏', 'dance' => '💃', 'heart' => '❤️', 'sleep' => '😴'] as $k => $em): ?>
                    <button type="button" data-emote="<?= e($k) ?>" title="<?= e(Lounge::EMOTES[$k]) ?>" aria-label="<?= e(Lounge::EMOTES[$k]) ?>" <?= $db ? '' : 'disabled' ?>><?= $em ?></button>
                <?php endforeach; ?>
            </div>
        </header>
        <div class="lounge-stage"><svg id="lounge-svg" viewBox="0 0 1200 720" role="img" aria-label="Bản đồ khu thư giãn: 7 khu và đồng nghiệp đang ở đó"></svg>
            <div class="lounge-cam" role="group" aria-label="Điều khiển màn hình">
                <button type="button" data-cam="in" title="Phóng to" aria-label="Phóng to">+</button>
                <span data-cam-level>100%</span>
                <button type="button" data-cam="out" title="Thu nhỏ" aria-label="Thu nhỏ">−</button>
                <button type="button" data-cam="me" title="Về nhân vật của tôi" aria-label="Về nhân vật của tôi">◎</button>
                <button type="button" data-cam="all" title="Xem toàn bộ đảo" aria-label="Xem toàn bộ đảo">⤢</button>
            </div>
            <div class="lounge-cam-hint" data-cam-hint hidden>Giữ Ctrl + cuộn chuột (hoặc nút +) để phóng to</div>
        </div>
        <nav class="lounge-zones" aria-label="Các khu">
            <?php foreach (Lounge::ZONES as $k => $z): ?>
                <button type="button" data-zone="<?= e($k) ?>"><?= icon($zoneIcons[$k], 'ico sm') ?><?= e($z) ?><em data-count="<?= e($k) ?>"></em></button>
            <?php endforeach; ?>
        </nav>
        <?php if (!$db): ?><p class="muted" style="padding:0 14px 14px">Chưa kết nối cơ sở dữ liệu nên chưa lưu được hoạt động.</p><?php endif; ?>
        <p class="lounge-tip"><?= icon('mouse', 'ico sm') ?> Bấm vào bản đồ để đi tới đó, kéo để di chuyển màn hình, Ctrl + cuộn / chụm 2 ngón hoặc nút + − để phóng to (giữ yên chuột để nhân vật đi theo, hoặc dùng phím mũi tên / W A S D). Bước vào phòng nào là mở ứng dụng của phòng đó.</p>
    </section>
    <dialog class="zone-app" id="zone-app" aria-labelledby="za-title">
        <header class="za-head">
            <button type="button" class="za-back" data-app-close><?= icon('arrow-left', 'ico sm') ?><span>Bản đồ</span></button>
            <div class="za-title"><span class="za-emoji" data-za-emoji></span><div><h2 id="za-title" data-za-name></h2><small data-za-tag></small></div></div>
            <div class="za-coin"><span class="coin-ico">KA</span><b data-coin-balance><?= $balance === null ? '—' : num($balance) ?></b></div>
        </header>
        <div class="za-people" data-za-people></div>
        <div class="lounge-panels">
            <div class="lz" data-zone-panel="ca-phe" hidden>
                <h3><?= icon('coffee', 'ico sm') ?> Góc cà phê <small>chọn đồ uống, nhân vật của bạn sẽ ngồi quầy thưởng thức</small></h3>
                <div class="lz-menu"><?php foreach (Lounge::DRINKS as $k => $n): ?><button type="button" data-la="coffee" data-item="<?= e($k) ?>"><i class="lz-ico d-<?= e($k) ?>"></i><?= e($n) ?></button><?php endforeach; ?></div>
                <p class="lz-here" data-here="ca-phe"></p>
            </div>
            <div class="lz" data-zone-panel="an-vat" hidden>
                <h3><?= icon('gift', 'ico sm') ?> Khu ăn vặt <small>lấy một món, ăn cùng đồng nghiệp</small></h3>
                <div class="lz-menu"><?php foreach (Lounge::SNACKS as $k => $n): ?><button type="button" data-la="snack" data-item="<?= e($k) ?>"><i class="lz-ico s-<?= e($k) ?>"></i><?= e($n) ?></button><?php endforeach; ?></div>
                <p class="lz-here" data-here="an-vat"></p>
            </div>
            <div class="lz" data-zone-panel="game" hidden>
                <h3><?= icon('gamepad', 'ico sm') ?> Khu chơi game <small>thắng được cộng KA COIN, tối đa <?= Game::REWARDED_PER_DAY ?> ván có thưởng/trò/ngày</small></h3>
                <div class="lz-menu games"><?php foreach ($gameList as [$k, $ic]): ?><button type="button" data-game="<?= e($k) ?>"><?= icon($ic, 'ico sm') ?><?= e(Game::GAMES[$k]['name']) ?></button><?php endforeach; ?></div>
                <p class="lz-links"><a href="#giai-dau" data-app-close><?= icon('trophy', 'ico sm') ?> Giải đấu (<?= num(count(array_filter($tours, static fn ($t) => $t['phase'] !== 'Đã kết thúc'))) ?> đang mở)</a> <a href="#cua-hang" data-app-close><?= icon('store', 'ico sm') ?> Cửa hàng vật phẩm</a> <a href="#bxh" data-app-close><?= icon('trophy', 'ico sm') ?> Bảng xếp hạng</a></p>
                <p class="lz-here" data-here="game"></p>
            </div>
            <div class="lz" data-zone-panel="be-ca" hidden>
                <h3><?= icon('activity', 'ico sm') ?> Hồ cá koi <small>mỗi người nuôi một chú cá; cho cả đàn ăn mỗi ngày +<?= Lounge::COIN['feed'] ?> KA COIN</small></h3>
                <div data-fish></div>
                <form class="lz-form" data-adopt hidden>
                    <select name="item" aria-label="Loại cá"><?php foreach (Lounge::FISH as $k => $n): ?><option value="<?= e($k) ?>"><?= e($n) ?></option><?php endforeach; ?></select>
                    <input name="name" maxlength="40" placeholder="Đặt tên cá, vd: Lộc Vàng" required>
                    <button type="submit" class="btn-gold sm"><?= icon('plus', 'ico sm') ?> Thả cá vào bể</button>
                </form>
            </div>
            <div class="lz" data-zone-panel="doc-sach" hidden>
                <h3><?= icon('book', 'ico sm') ?> Góc đọc sách <small>giá sách chung; đọc xong một cuốn +<?= Lounge::COIN['finish'] ?> KA COIN</small></h3>
                <form class="lz-form" data-book-add>
                    <input name="title" maxlength="150" placeholder="Tên sách bạn đang đọc" required>
                    <input name="author" maxlength="100" placeholder="Tác giả (không bắt buộc)">
                    <button type="submit" class="btn-gold sm"><?= icon('plus', 'ico sm') ?> Đặt lên giá</button>
                </form>
                <div data-books></div>
                <p class="lz-links"><a href="<?= e(url('tri-thuc')) ?>"><?= icon('book', 'ico sm') ?> Kho tri thức công ty</a></p>
            </div>
            <div class="lz" data-zone-panel="tra-dao" hidden>
                <h3><?= icon('leaf', 'ico sm') ?> Bàn trà đạo <small>pha trà đủ 5 bước, mỗi ngày +<?= Lounge::COIN['tea'] ?> KA COIN</small></h3>
                <div class="lz-form">
                    <select data-tea aria-label="Loại trà"><?php foreach (Lounge::TEAS as $k => $n): ?><option value="<?= e($k) ?>"><?= e($n) ?></option><?php endforeach; ?></select>
                    <button type="button" class="btn-gold sm" data-tea-start><?= icon('leaf', 'ico sm') ?> Bắt đầu pha trà</button>
                </div>
                <ol class="tea-steps" data-tea-steps hidden></ol>
                <div class="lz-form">
                    <select data-invite aria-label="Mời đồng nghiệp"><option value="">Mời đồng nghiệp uống trà…</option><?php foreach ($colleagues as $u => $n): ?><option value="<?= e($u) ?>"><?= e($n) ?></option><?php endforeach; ?></select>
                    <button type="button" class="btn-ghost sm" data-invite-send><?= icon('send', 'ico sm') ?> Gửi lời mời</button>
                </div>
                <p class="lz-here" data-here="tra-dao"></p>
            </div>
            <div class="lz" data-zone-panel="trong-cay" hidden>
                <h3><?= icon('leaf', 'ico sm') ?> Vườn cây mini <small>tưới mỗi ngày (+<?= Lounge::COIN['water'] ?> KA COIN); nở hoa thì thu hoạch +<?= Lounge::COIN['harvest'] ?> KA COIN</small></h3>
                <div data-plant></div>
                <form class="lz-form" data-sow hidden>
                    <select name="item" aria-label="Loại cây"><?php foreach (Lounge::PLANTS as $k => $n): ?><option value="<?= e($k) ?>"><?= e($n) ?></option><?php endforeach; ?></select>
                    <input name="name" maxlength="60" placeholder="Tên chậu cây (không bắt buộc)">
                    <button type="submit" class="btn-gold sm"><?= icon('plus', 'ico sm') ?> Gieo hạt</button>
                </form>
                <div data-garden></div>
            </div>
        </div>
        <section class="za-log"><h4><?= icon('activity', 'ico sm') ?> Hôm nay ở khu này</h4><ul class="list" data-za-log></ul></section>
    </dialog>
    <div class="dash-grid wide-side">
        <div class="dash-col">
            <div class="game-bottom">
                <?php foreach ($tiles as [$t, $ic, $kind, $href]): ?>
                    <a class="tile" href="<?= e($href) ?>"><?= icon($ic) ?><span><?= e(mb_strtoupper($t)) ?></span></a>
                <?php endforeach; ?>
                <div class="game-cta">
                    <a class="btn-ghost blue" href="<?= e(url('chat')) ?>"><?= icon('user-plus', 'ico sm') ?>MỜI ĐỒNG NGHIỆP</a>
                    <a class="btn-gold" href="<?= e(url('ql', ['e' => 'tournaments', 'new' => 1, 'back' => url('khu-thu-gian') . '#giai-dau'])) ?>"><?= icon('trophy', 'ico sm') ?>TẠO GIẢI ĐẤU</a>
                </div>
            </div>
            <section class="panel" id="giai-dau">
                <?= ph('trophy', 'Giải đấu KINGALAN', '<a class="more" href="' . e(url('ql', ['e' => 'tournaments'])) . '">Tất cả giải</a>', 'thắng 3 điểm · hoà 1 điểm') ?>
                <?php if (!$tours): ?>
                    <p class="muted"><?= $db ? 'Chưa có giải đấu nào. Bấm "Tạo giải đấu" để mở giải: chọn trò chơi, thời gian và giải thưởng KA COIN.' : 'Chưa kết nối cơ sở dữ liệu.' ?></p>
                <?php endif; ?>
                <div class="tour-list">
                <?php foreach ($tours as $t): $top = array_slice($t['standings'], 0, 5); ?>
                    <article class="tour">
                        <header><b><?= e($t['name']) ?></b><span class="pill <?= $t['phase'] === 'Đang diễn ra' ? 'green' : ($t['phase'] === 'Sắp diễn ra' ? 'blue' : 'gold') ?>"><?= e($t['phase']) ?></span></header>
                        <small class="muted"><?= e($t['game']) ?> · <?= e(date('d/m', strtotime($t['start_date']))) ?> – <?= e(date('d/m/Y', strtotime($t['end_date']))) ?> · giải nhất <?= num((int) $t['prize']) ?> KA COIN · <?= num(count($t['players'])) ?> người</small>
                        <?php if (!$t['playable']): ?><small class="muted">Trò "<?= e($t['game']) ?>" chưa có trong Chơi ngay nên chưa ghi điểm được.</small><?php endif; ?>
                        <?php if ($top): ?>
                            <ol class="tour-board"><?php foreach ($top as $r): ?><li><span><?= e($r['name']) ?></span><b><?= num($r['pts']) ?> điểm</b><small><?= (int) $r['w'] ?>T <?= (int) $r['d'] ?>H <?= (int) $r['l'] ?>B</small></li><?php endforeach; ?></ol>
                        <?php endif; ?>
                        <div class="tour-act">
                            <?php if ($t['winner']): ?>
                                <span class="pill gold"><?= icon('trophy', 'ico sm') ?> Vô địch: <?= e(Users::names()[$t['winner']] ?? $t['winner']) ?></span>
                            <?php elseif ($t['phase'] !== 'Đã kết thúc'): ?>
                                <?php if ($t['joined']): ?><span class="pill green">Đã tham gia</span><?php else: ?><button type="button" class="btn-gold sm" data-tour-join="<?= (int) $t['id'] ?>"><?= icon('user-plus', 'ico sm') ?> Tham gia</button><?php endif; ?>
                            <?php elseif ($isMgr || ($t['created_by'] ?? '') === $me): ?>
                                <button type="button" class="btn-gold sm" data-tour-award="<?= (int) $t['id'] ?>"><?= icon('trophy', 'ico sm') ?> Trao giải</button>
                            <?php endif; ?>
                            <a class="btn-ghost sm" href="<?= e(url('ql', ['e' => 'tournaments', 'id' => $t['id']])) ?>">Chi tiết</a>
                        </div>
                    </article>
                <?php endforeach; ?>
                </div>
            </section>
            <section class="panel" id="cua-hang">
                <?= ph('store', 'Cửa hàng vật phẩm', $canShop ? '<a class="more" href="' . e(url('ql', ['e' => 'game_rewards'])) . '">Quản lý quà</a> <a class="more" href="' . e(url('ql', ['e' => 'game_redemptions'])) . '">Phiếu đổi quà</a>' : '', 'đổi KA COIN lấy quà thật') ?>
                <?php if (!$rewards): ?>
                    <p class="muted"><?= $db ? 'Cửa hàng chưa có quà nào.' . ($canShop ? ' Bấm "Quản lý quà" để thêm quà và giá KA COIN.' : ' Phòng Nhân sự sẽ cập nhật quà sớm.') : 'Chưa kết nối cơ sở dữ liệu.' ?></p>
                <?php else: ?>
                <div class="shop-grid">
                    <?php foreach ($rewards as $r): $out = $r['stock'] !== null && (int) $r['stock'] <= 0; ?>
                        <div class="shop-item">
                            <span class="shop-ico"><?= icon('gift') ?></span>
                            <b><?= e($r['name']) ?></b>
                            <?php if ($r['description']): ?><small class="muted"><?= e(mb_strimwidth((string) $r['description'], 0, 90, '…')) ?></small><?php endif; ?>
                            <small><?= $r['stock'] === null ? 'Không giới hạn' : 'Còn ' . num((int) $r['stock']) ?></small>
                            <button type="button" class="btn-gold sm" data-redeem="<?= (int) $r['id'] ?>" data-cost="<?= (int) $r['cost'] ?>" data-name="<?= e($r['name']) ?>" <?= $out || ($balance ?? 0) < (int) $r['cost'] ? 'disabled' : '' ?>><?= num((int) $r['cost']) ?> KA · <?= $out ? 'Hết quà' : 'Đổi' ?></button>
                        </div>
                    <?php endforeach; ?>
                </div>
                <?php endif; ?>
                <?php if ($myRed): ?>
                    <h3 class="sub-h" id="lich-su-doi">Quà tôi đã đổi</h3>
                    <ul class="list">
                        <?php foreach ($myRed as $r): ?>
                            <li><?= icon('gift') ?><span class="t"><?= e($r['reward_name']) ?> <small class="muted"><?= e(date('d/m H:i', strtotime($r['created_at']))) ?></small></span><span class="pill <?= $r['status'] === 'Đã trao' ? 'green' : ($r['status'] === 'Chờ trao' ? 'gold' : 'red') ?>"><?= e($r['status']) ?></span><span class="r">-<?= num((int) $r['cost']) ?></span></li>
                        <?php endforeach; ?>
                    </ul>
                <?php endif; ?>
            </section>
        </div>
        <div class="dash-side">
            <section class="panel coin">
                <div class="coin-head"><span class="coin-ico">KA</span><div><small>KA COIN của <?= e($user['name']) ?></small>
                    <strong><span data-coin-balance><?= $balance === null ? '—' : num($balance) ?></span> <em>KA COIN</em></strong></div></div>
                <?php if (!$db): ?><p class="muted">Chưa kết nối cơ sở dữ liệu nên chưa lưu được KA COIN.</p><?php endif; ?>
                <div class="ai-actions">
                    <button type="button" data-coin-daily <?= !$db || $claimed ? 'disabled' : '' ?>><?= icon('gift', 'ico sm') ?><span><?= $claimed ? 'Đã nhận hôm nay' : 'Nhận ' . Game::DAILY . ' KA COIN hôm nay' ?></span></button>
                    <a href="#cua-hang"><?= icon('cart', 'ico sm') ?><span>Đổi vật phẩm</span></a>
                    <a href="#giai-dau"><?= icon('trophy', 'ico sm') ?><span>Giải đấu đang mở (<?= num(count(array_filter($tours, static fn ($t) => $t['phase'] !== 'Đã kết thúc'))) ?>)</span></a>
                </div>
            </section>
            <section class="panel" id="hoat-dong">
                <?= ph('activity', 'Hoạt động hôm nay', '', 'ở khu thư giãn') ?>
                <ul class="list lounge-log" data-lounge-log><li class="muted">Chưa có hoạt động nào hôm nay.</li></ul>
            </section>
            <section class="panel" id="choi-ngay">
                <?= ph('gamepad', 'Chơi ngay') ?>
                <div class="play-list">
                    <?php foreach ($gameList as [$k, $ic, $desc]): $gm = Game::GAMES[$k]; ?>
                        <button type="button" data-game="<?= e($k) ?>"><?= icon($ic) ?><span><b><?= e($gm['name']) ?></b><small><?= e($desc) ?> · thắng +<?= $gm['win'] ?><?= $gm['draw'] ? ', hoà +' . $gm['draw'] : '' ?></small><small class="gold" data-stat="<?= e($k) ?>"><?= e($rec($k)) ?></small></span></button>
                    <?php endforeach; ?>
                </div>
                <p class="muted small">Mỗi trò được thưởng tối đa <?= Game::REWARDED_PER_DAY ?> ván/ngày. Kết quả lưu theo tài khoản.</p>
            </section>
            <section class="panel" id="bxh">
                <?= ph('trophy', 'Bảng xếp hạng tháng ' . date('n')) ?>
                <nav class="tabs" style="width:100%;margin-bottom:8px">
                    <a class="<?= $tab === 'ca-nhan' ? 'on' : '' ?>" style="flex:1;text-align:center" href="<?= e(url('khu-thu-gian')) ?>">Cá nhân</a>
                    <a class="<?= $tab === 'phong-ban' ? 'on' : '' ?>" style="flex:1;text-align:center" href="<?= e(url('khu-thu-gian', ['bxh' => 'phong-ban'])) ?>">Phòng ban</a>
                </nav>
                <?php if (!$board): ?>
                    <p class="muted"><?= $board === null ? 'Chưa kết nối cơ sở dữ liệu.' : 'Tháng này chưa ai có KA COIN. Chơi một ván để lên bảng!' ?></p>
                <?php else: ?>
                <ul class="list">
                    <?php foreach ($board as $i => $b): ?>
                        <li><span class="rank r<?= $i + 1 ?>"><?= $i + 1 ?></span><span class="avatar sm"><?= e(mb_strtoupper(mb_substr(trim((string) preg_replace('/^.*\s/u', '', $b['name'])), 0, 1))) ?></span><span class="t"><?= e($b['name']) ?></span><span class="r gold"><b><?= num($b['total']) ?></b> KA</span></li>
                    <?php endforeach; ?>
                </ul>
                <?php endif; ?>
            </section>
        </div>
    </div>
</div>

<dialog class="game-modal" id="game-modal" aria-label="Trò chơi">
    <header><strong data-game-title></strong><span data-game-status></span><button type="button" class="icon-btn xs" data-game-close aria-label="Đóng"><?= icon('x', 'ico sm') ?></button></header>
    <div class="game-body" data-game-body></div>
    <footer><button type="button" class="btn-ghost" data-game-restart><?= icon('refresh', 'ico sm') ?> Ván mới</button></footer>
</dialog>
<script type="application/json" id="game-data"><?= json_encode(['api' => url('game-api'), 'csrf' => csrf_token(), 'db' => $db], JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_SLASHES) ?></script>
<script src="<?= e(asset('js/game-more.js')) ?>" defer></script>
<script src="<?= e(asset('js/game.js')) ?>" defer></script>
<script type="application/json" id="lounge-data"><?= json_encode(['api' => url('lounge-api'), 'csrf' => csrf_token(), 'db' => $db, 'zone' => $zone0, 'state' => $lstate, 'zones' => Lounge::ZONES, 'snacks' => Lounge::SNACKS, 'drinks' => Lounge::DRINKS, 'teas' => Lounge::TEAS, 'plants' => Lounge::PLANTS, 'fish' => Lounge::FISH, 'emotes' => Lounge::EMOTES, 'stages' => Lounge::STAGES], JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) ?></script>
<script src="<?= e(asset('js/season.js')) ?>" defer></script>
<script src="<?= e(asset('js/lounge.js')) ?>" defer></script>
