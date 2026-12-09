<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/bootstrap.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    header('Allow: POST');
    exit('خروج فقط با درخواست امن انجام می‌شود.');
}
verify_csrf();
logout_user();
redirect('login.php');
