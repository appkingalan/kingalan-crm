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
$canShop = Perm::can('nhan-su');
$soon = '<em class="soon-tag">Sắp có</em>';
// Vị trí nhãn (%) khớp với ảnh khu game. kind: play = chơi được, link = mở trang, soon = chưa có (ghi rõ).
$games = [
    ['Bida', 'gamepad', 18.2, 26.3, 'soon', null], ['Cờ tướng', 'crown', 40.3, 21.6, 'soon', null], ['Cờ vua', 'crown', 61.9, 21.6, 'soon', null],
    ['Cờ caro', 'apps', 84.4, 21.6, 'play', 'caro'], ['Bóng bàn', 'activity', 14.6, 49.9, 'soon', null], ['Máy game arcade', 'gamepad', 89.1, 43.0, 'play', 'lat-the'],
    ['Đua xe chibi', 'zap', 83.8, 68.2, 'soon', null], ['Góc cà phê', 'coffee', 18.2, 72.1, 'link', url('chat')], ['Khu đọc sách', 'book', 47.6, 76.5, 'link', url('tri-thuc')],
];
$tiles = [
    ['Trò chơi cá nhân', 'gamepad', 'href', '#choi-ngay'], ['Trò chơi đối kháng', 'zap', 'href', '#choi-ngay'], ['Trò chơi đồng đội', 'users', 'href', url('khu-thu-gian', ['bxh' => 'phong-ban']) . '#bxh'],
    ['Giải đấu KINGALAN', 'trophy', 'href', '#giai-dau'], ['Cửa hàng vật phẩm', 'cart', 'href', '#cua-hang'], ['Góc thư giãn', 'coffee', 'href', url('chat')],
    ['Sự kiện nội bộ', 'calendar', 'href', url('ql', ['e' => 'events', 'kind' => 'Sự kiện'])],
];
$rec = static fn (string $g) => isset($stats[$g]) ? "Thắng {$stats[$g]['w']} · Hoà {$stats[$g]['d']} · Thua {$stats[$g]['l']}" : 'Chưa chơi ván nào';
?>
<div class="dash">
    <div class="dash-grid wide-side">
        <div class="dash-col">
            <section class="game-scene" aria-label="Khu thư giãn KA Game Center">
                <picture>
                    <source srcset="<?= e(asset('img/art/game-hero.webp')) ?>" type="image/webp">
                    <img src="<?= e(asset('img/art/game-hero.jpg')) ?>" alt="Khu thư giãn KA Game Center" width="2216" height="1354">
                </picture>
                <div class="game-title"><?= icon('gamepad') ?><div><h1>Khu thư giãn</h1><strong>KA GAME CENTER</strong><small>Giải trí · Thư giãn · Kết nối</small></div></div>
                <?php foreach ($games as [$g, $ic, $x, $y, $kind, $target]): $pos = "left:{$x}%;top:{$y}%"; ?>
                    <?php if ($kind === 'play'): ?>
                        <button type="button" class="game-spot play" style="<?= $pos ?>" data-game="<?= e($target) ?>"><?= icon($ic, 'ico sm') ?><?= e($g) ?></button>
                    <?php elseif ($kind === 'link'): ?>
                        <a class="game-spot" style="<?= $pos ?>" href="<?= e($target) ?>"><?= icon($ic, 'ico sm') ?><?= e($g) ?></a>
                    <?php else: ?>
                        <span class="game-spot off" style="<?= $pos ?>" title="Trò chơi này chưa phát triển"><?= icon($ic, 'ico sm') ?><?= e($g) ?><?= $soon ?></span>
                    <?php endif; ?>
                <?php endforeach; ?>
            </section>
            <div class="game-bottom">
                <?php foreach ($tiles as [$t, $ic, $kind, $href]): ?>
                    <?php if ($kind === 'href'): ?>
                        <a class="tile" href="<?= e($href) ?>"><?= icon($ic) ?><span><?= e(mb_strtoupper($t)) ?></span></a>
                    <?php else: ?>
                        <span class="tile off" title="Chức năng chưa phát triển"><?= icon($ic) ?><span><?= e(mb_strtoupper($t)) ?></span><?= $soon ?></span>
                    <?php endif; ?>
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
            <section class="panel" id="choi-ngay">
                <?= ph('gamepad', 'Chơi ngay') ?>
                <div class="play-list">
                    <button type="button" data-game="caro"><?= icon('apps') ?><span><b>Cờ caro</b><small>Đấu với máy · 5 quân liên tiếp thắng · thắng +<?= Game::GAMES['caro']['win'] ?>, hoà +<?= Game::GAMES['caro']['draw'] ?></small><small class="gold" data-stat="caro"><?= e($rec('caro')) ?></small></span></button>
                    <button type="button" data-game="lat-the"><?= icon('gamepad') ?><span><b>Lật thẻ trí nhớ</b><small>Lật hết 8 cặp thẻ · hoàn thành +<?= Game::GAMES['lat-the']['win'] ?></small><small class="gold" data-stat="lat-the"><?= e($rec('lat-the')) ?></small></span></button>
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
<script src="<?= e(asset('js/game.js')) ?>" defer></script>
