<?php
declare(strict_types=1);
require __DIR__ . '/../_core/bootstrap.php';

if (!is_post()) {
    http_response_code(405);
    exit('Method Not Allowed');
}
if (!csrf_ok($_POST['csrf'] ?? '')) {
    http_response_code(419);
    exit('نشست شما منقضی شده است. صفحه را دوباره بارگذاری کنید.');
}
admin_logout();
redirect('login.php');
