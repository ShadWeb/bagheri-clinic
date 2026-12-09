<?php
declare(strict_types=1);
require __DIR__ . '/../_core/bootstrap.php';

if (is_post() && csrf_ok($_POST['csrf'] ?? '')) {
    admin_logout();
} else {
    admin_logout();
}
redirect('login.php');
