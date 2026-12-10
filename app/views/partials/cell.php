<?php
/** Hiển thị 1 ô bảng: "ok|Chữ" => nhãn màu, "%78" => thanh tiến độ. @var string $cell */
if (preg_match('/^(ok|warn|bad|info|gold)\|(.*)$/u', $cell, $m)) {
    echo '<span class="pill ' . e($m[1]) . '">' . e($m[2]) . '</span>';
} elseif (preg_match('/^%(\d{1,3})$/', $cell, $m)) {
    $v = min(150, (int) $m[1]);
    echo '<span class="progress"><i style="width:' . min(100, $v) . '%"></i></span><span class="progress-num">' . $v . '%</span>';
} else {
    echo e($cell);
}
