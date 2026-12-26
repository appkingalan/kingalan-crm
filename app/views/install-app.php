<?php /** Trang ?p=cai-app: cài CRM lên điện thoại. @var bool $in đã đăng nhập */ ?>
<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <title>Cài app KING ALAN lên điện thoại</title>
    <link rel="icon" type="image/png" href="<?= e(asset('img/ka-mark.png')) ?>">
    <link href="https://fonts.googleapis.com/css2?family=Be+Vietnam+Pro:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="<?= e(asset('css/app.css')) ?>">
    <?= view('partials/app-head') ?>
</head>
<body class="login-page">
    <div class="login-glow" aria-hidden="true"></div>
    <main class="ia-wrap" data-install-page>
        <header class="ia-head">
            <img src="<?= e(asset('img/app/icon-192.png')) ?>" alt="KING ALAN">
            <div>
                <h1>Cài app KING ALAN lên điện thoại</h1>
                <p>Miễn phí, khoảng 1 phút. Mở toàn màn hình như app và nhận thông báo công việc.</p>
            </div>
        </header>

        <section class="ia-card" data-ia="done" hidden>
            <h2>Máy này đã cài app</h2>
            <p>Lần sau bấm biểu tượng KING ALAN trên màn hình chính để mở CRM.</p>
            <a class="btn-gold block" href="<?= e(url()) ?>">Vào CRM</a>
        </section>

        <section class="ia-card" data-ia="inapp" hidden>
            <h2>Mở trang này bằng <span data-ia-browser>trình duyệt</span></h2>
            <p>Bạn đang xem trong Zalo, Facebook hoặc ứng dụng khác nên chưa cài được. Bấm nút ba chấm ở góc màn hình, chọn mở bằng trình duyệt, hoặc sao chép link rồi dán vào <span data-ia-browser>trình duyệt</span>.</p>
            <a class="btn-gold block" data-ia-chrome hidden href="#">Mở bằng Chrome</a>
            <button class="btn-ghost block" type="button" data-ia-copy style="margin-top:10px">Sao chép link</button>
        </section>

        <section class="ia-card" data-ia="prompt" hidden>
            <h2>Cài bằng một nút bấm</h2>
            <p>Bấm nút dưới, rồi chọn <b>Cài đặt</b> trong khung hiện ra.</p>
            <button class="btn-gold block" type="button" data-install>Cài app ngay</button>
        </section>

        <section class="ia-card ia-qr" data-ia="desktop" hidden>
            <img src="<?= e(asset('img/app/qr-cai-app.svg')) ?>" alt="Mã QR mở trang cài app" width="150" height="150">
            <div>
                <h2>Quét mã bằng điện thoại</h2>
                <p>Mở camera điện thoại, quét mã để mở trang này rồi làm theo các bước. Hoặc gửi link cho nhân viên:</p>
                <button class="btn-gold sm" type="button" data-ia-copy>Sao chép link</button>
            </div>
        </section>

        <div class="ia-tabs" role="group" aria-label="Loại điện thoại">
            <button type="button" data-ia-tab="ios" aria-pressed="true">iPhone</button>
            <button type="button" data-ia-tab="android" aria-pressed="false">Android</button>
        </div>

        <section class="ia-card" data-ia-steps="ios">
            <h2>Cài trên iPhone</h2>
            <ol class="ia-steps">
                <li><div>Mở trang này bằng <b>Safari</b>.</div></li>
                <li><div>Bấm nút <b>Chia sẻ</b> (ô vuông có mũi tên lên).<small>Không thấy thì bấm nút menu của trang (ba chấm) cạnh thanh địa chỉ, rồi chọn Chia sẻ.</small></div></li>
                <li><div>Kéo xuống, chọn <b>Thêm vào Màn hình chính</b>.<small>Một số máy ghi là "Thêm vào MH chính".</small></div></li>
                <li><div>Nếu có dòng <b>Mở dưới dạng ứng dụng web</b> thì bật lên, rồi bấm <b>Thêm</b>.</div></li>
                <li><div>Mở <b>KING ALAN</b> từ màn hình chính và đăng nhập.<small>Lần đầu app báo "Máy này chưa được xác nhận": chờ quản trị bấm Cho phép, app tự vào.</small></div></li>
                <li><div>Bấm <b>Bật thông báo</b>, chọn <b>Cho phép</b>.</div></li>
            </ol>
        </section>

        <section class="ia-card" data-ia-steps="android" hidden>
            <h2>Cài trên Android</h2>
            <ol class="ia-steps">
                <li><div>Mở trang này bằng <b>Chrome</b>.</div></li>
                <li><div>Có nút <b>Cài app ngay</b> ở trên thì bấm nút đó.<small>Không có thì bấm nút ba chấm góc phải trên của Chrome, chọn Thêm vào màn hình chính, rồi Cài đặt.</small></div></li>
                <li><div>Mở <b>KING ALAN</b> từ màn hình chính và đăng nhập.<small>Nếu báo "Máy này chưa được xác nhận": chờ quản trị bấm Cho phép, app tự vào.</small></div></li>
                <li><div>Bấm <b>Bật thông báo</b>, chọn <b>Cho phép</b>.</div></li>
            </ol>
        </section>

        <a class="ia-back" href="<?= e(url($in ? '' : 'login')) ?>"><?= $in ? 'Về CRM' : 'Đến trang đăng nhập' ?></a>
    </main>
    <div class="toast" id="toast" role="status" aria-live="polite"></div>
    <script src="<?= e(asset('js/install.js')) ?>" defer></script>
</body>
</html>
