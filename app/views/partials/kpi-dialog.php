<?php /** Hộp báo cáo kết quả + mã chạy, dùng chung cho trang Dự án, chi tiết dự án và trang một công việc. */ ?>
<dialog class="gv-dlg kp-dlg" id="kp-dlg" aria-label="Báo cáo kết quả">
    <form data-kp-form>
        <div class="gv-dlg-head"><strong>Hoàn thành công việc</strong><button type="button" class="icon-btn" data-kp-close aria-label="Đóng"><?= icon('x') ?></button></div>
        <div class="gv-dlg-body">
            <p class="gv-moving kp-dlg-title" data-kp-title></p>
            <label class="gv-f" data-kp-num hidden><span>Đạt được <small data-kp-target></small></span><input type="text" inputmode="decimal" name="actual" autocomplete="off"></label>
            <label class="gv-f"><span>Kết quả đã làm <small>không bắt buộc</small></span><textarea name="body" rows="5" maxlength="5000" placeholder="Đã làm được gì, link kết quả, khó khăn nếu có..."></textarea></label>
            <div class="gv-f"><span>Hình ảnh, tệp <small>tối đa <?= WorkKpi::MAX_FILES ?> tệp, dán ảnh bằng Ctrl+V cũng được</small></span>
                <div class="kp-pick"><label class="btn-ghost sm"><?= icon('camera', 'ico sm') ?> Thêm hình<input type="file" accept="image/*" multiple data-kp-file></label>
                    <label class="btn-ghost sm"><?= icon('file', 'ico sm') ?> Thêm tệp<input type="file" multiple data-kp-file></label></div>
                <div class="kp-atts" data-kp-atts hidden></div>
            </div>
        </div>
        <div class="gv-dlg-foot"><p class="bad" data-kp-msg role="alert"></p><button type="submit" class="btn-gold" data-kp-go><?= icon('check', 'ico sm') ?> <span>Hoàn thành</span></button></div>
    </form>
</dialog>
<script src="<?= e(asset('js/kpi.js')) ?>" data-max="<?= Chat::maxUpload() ?>" data-total="<?= WorkKpi::maxTotal() ?>" data-files="<?= WorkKpi::MAX_FILES ?>" defer></script>
