<?php
// Chỉ nhận trạng thái và thông báo đã xác định trong bộ định tuyến.
$title = [403=>'Bạn chưa có quyền truy cập',404=>'Không tìm thấy trang',405=>'Thao tác chưa phù hợp',503=>'Hệ thống tạm thời chưa sẵn sàng'][$code] ?? 'Không thể truy cập';
$role = AccessPolicy::role($_SESSION['user'] ?? []);
$target = in_array($role, AccessPolicy::MANAGEMENT, true) ? '/dashboard' : (empty($_SESSION['user']['id']) ? '/auth/login' : '/pos');
$label = $target === '/dashboard' ? 'Về tổng quan' : ($target === '/pos' ? 'Về màn hình bán hàng' : 'Đăng nhập');
?>
<!doctype html><html lang="vi"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title><?= htmlspecialchars($title,ENT_QUOTES,'UTF-8') ?> | SMART F&B POS</title>
<link rel="stylesheet" href="<?= htmlspecialchars(BASE_URL,ENT_QUOTES,'UTF-8') ?>/css/access.css?v=20261229">
</head><body><main class="access-card">
<div class="access-brand">SMART F&B POS</div>
<div class="access-icon" aria-hidden="true"><span>!</span></div>
<p class="access-code"><?= (int)$code ?></p>
<h1><?= htmlspecialchars($title,ENT_QUOTES,'UTF-8') ?></h1>
<p><?= htmlspecialchars($message,ENT_QUOTES,'UTF-8') ?></p>
<?php if ($code===403): ?><p class="access-help">Nếu cần sử dụng chức năng này, vui lòng liên hệ quản lý để được hỗ trợ.</p><?php endif; ?>
<a class="access-button" href="<?= htmlspecialchars(BASE_URL.$target,ENT_QUOTES,'UTF-8') ?>"><?= htmlspecialchars($label,ENT_QUOTES,'UTF-8') ?> <span aria-hidden="true">→</span></a>
</main></body></html>
