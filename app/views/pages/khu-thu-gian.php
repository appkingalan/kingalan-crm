<?php
/** @var array $user @var array $info */
$tab = ($_GET['bxh'] ?? '') === 'phong-ban' ? 'phong-ban' : 'ca-nhan';
$board = $tab === 'ca-nhan'
    ? [['Nguyễn Minh Anh', 5820], ['Trần Quang Huy', 4910], ['Lê Thu Trang', 4560], ['Phạm Đức Long', 3980], ['Vũ Ngọc Mai', 3750]]
    : [['Phòng Marketing', 21450], ['Phòng TMĐT', 18920], ['Phòng Kinh doanh', 16380], ['Phòng KOL/KOC', 12710], ['Phòng Tài chính', 9640]];
$games = [['Bida', 'gamepad'], ['Cờ tướng', 'crown'], ['Cờ vua', 'crown'], ['Cờ caro', 'apps'], ['Bóng bàn', 'activity'], ['Máy game arcade', 'gamepad'], ['Đua xe chibi', 'zap'], ['Góc cà phê', 'coffee'], ['Khu đọc sách', 'book']];
?>
<div class="dash">
    <div class="dash-grid wide-side">
        <div class="dash-col">
            <section class="hero game-hero">
                <img src="<?= e(asset('img/art/game-hero.jpg')) ?>" alt="Khu thư giãn KA Game Center: bida, cờ tướng, cờ vua, cờ caro, bóng bàn, máy game arcade, đua xe chibi, góc cà phê, khu đọc sách">
            </section>
            <nav class="game-chips" aria-label="Trò chơi">
                <?php foreach ($games as [$g, $ic]): ?>
                    <button type="button" data-demo="<?= e($g) ?>"><?= icon($ic, 'ico sm') ?><?= e($g) ?></button>
                <?php endforeach; ?>
            </nav>
        </div>
        <div class="dash-side">
            <section class="panel coin">
                <div class="coin-head"><span class="coin-ico">KA</span><div><small>KA COIN của anh · <?= data_tag(false) ?></small><strong>2.500 <em>KA COIN</em></strong></div></div>
                <div class="ai-actions">
                    <button type="button" data-demo="Nhận KA COIN"><?= icon('gift', 'ico sm') ?><span>Nhận KA COIN</span></button>
                    <button type="button" data-demo="Đổi vật phẩm"><?= icon('cart', 'ico sm') ?><span>Đổi vật phẩm</span></button>
                    <button type="button" data-demo="Cửa hàng vật phẩm"><?= icon('store', 'ico sm') ?><span>Cửa hàng vật phẩm</span></button>
                </div>
            </section>
            <section class="panel">
                <?= ph('trophy', 'Bảng xếp hạng', data_tag(false)) ?>
                <nav class="tabs" style="width:100%;margin-bottom:8px">
                    <a class="<?= $tab === 'ca-nhan' ? 'on' : '' ?>" style="flex:1;text-align:center" href="<?= e(url('khu-thu-gian')) ?>">Cá nhân</a>
                    <a class="<?= $tab === 'phong-ban' ? 'on' : '' ?>" style="flex:1;text-align:center" href="<?= e(url('khu-thu-gian', ['bxh' => 'phong-ban'])) ?>">Phòng ban</a>
                </nav>
                <ul class="list">
                    <?php foreach ($board as $i => [$n, $c]): ?>
                        <li><span class="rank r<?= $i + 1 ?>"><?= $i + 1 ?></span><span class="avatar sm"><?= e(mb_substr($n, 0, 1)) ?></span><span class="t"><?= e($n) ?></span><span class="r gold"><b><?= num($c) ?></b> KA</span></li>
                    <?php endforeach; ?>
                </ul>
            </section>
        </div>
    </div>
    <div class="game-bottom">
        <?php foreach ([['Trò chơi cá nhân', 'gamepad'], ['Trò chơi đối kháng', 'zap'], ['Trò chơi đồng đội', 'users'], ['Giải đấu KINGALAN', 'trophy'], ['Cửa hàng vật phẩm', 'cart'], ['Góc thư giãn', 'coffee'], ['Sự kiện nội bộ', 'calendar']] as [$t, $ic]): ?>
            <button type="button" class="tile" data-demo="<?= e($t) ?>"><?= icon($ic) ?><span><?= e(mb_strtoupper($t)) ?></span></button>
        <?php endforeach; ?>
        <div class="game-cta">
            <button type="button" class="btn-ghost blue" data-demo="Mời đồng nghiệp"><?= icon('user-plus', 'ico sm') ?>MỜI ĐỒNG NGHIỆP</button>
            <button type="button" class="btn-gold" data-demo="Tạo giải đấu"><?= icon('trophy', 'ico sm') ?>TẠO GIẢI ĐẤU</button>
        </div>
    </div>
</div>
