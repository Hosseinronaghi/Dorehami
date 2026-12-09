<?php
declare(strict_types=1);

function csrf_token(): string
{
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = random_token(32);
    }
    return $_SESSION['csrf_token'];
}

function csrf_field(): string
{
    return '<input type="hidden" name="csrf_token" value="' . e(csrf_token()) . '">';
}

function verify_csrf(): void
{
    if(($_SERVER['REQUEST_METHOD']??'GET')!=='POST'){http_response_code(405);header('Allow: POST');if(str_contains((string)($_SERVER['SCRIPT_NAME']??''),'/api/'))json_response(['ok'=>false,'message'=>'این درخواست باید POST باشد.'],405);exit('Method not allowed');}
    $token = $_POST['csrf_token'] ?? ($_SERVER['HTTP_X_CSRF_TOKEN'] ?? '');
    if (!$token || !hash_equals((string)($_SESSION['csrf_token'] ?? ''), (string)$token)) {
        if (str_contains($_SERVER['REQUEST_URI'] ?? '', '/api/')) {
            json_response(['ok'=>false, 'message'=>'نشست شما منقضی شده است. صفحه را تازه‌سازی کنید.'], 403);
        }
        http_response_code(403);
        exit('درخواست نامعتبر است.');
    }
}
