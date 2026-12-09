<?php
declare(strict_types=1);

/** Online Party Games 3.0.0 room-lookup compatibility bridge. */
final class OPGV230
{
    public static function normalizeDigits(string $value): string
    {
        return strtr(trim($value), [
            '۰'=>'0','۱'=>'1','۲'=>'2','۳'=>'3','۴'=>'4','۵'=>'5','۶'=>'6','۷'=>'7','۸'=>'8','۹'=>'9',
            '٠'=>'0','١'=>'1','٢'=>'2','٣'=>'3','٤'=>'4','٥'=>'5','٦'=>'6','٧'=>'7','٨'=>'8','٩'=>'9',
        ]);
    }

    public static function normalizePersian(string $value): string
    {
        $value = self::normalizeDigits($value);
        $value = strtr($value, ['ي'=>'ی','ى'=>'ی','ك'=>'ک','ۀ'=>'ه','ة'=>'ه','ؤ'=>'و','إ'=>'ا','أ'=>'ا','ٱ'=>'ا']);
        $value = preg_replace('/[\x{064B}-\x{065F}\x{0670}\x{06D6}-\x{06ED}]/u', '', $value) ?? $value;
        $value = str_replace(["\xE2\x80\x8C", "\xE2\x80\x8D"], ' ', $value);
        $value = preg_replace('/\s+/u', ' ', trim($value)) ?? trim($value);
        return $value;
    }

    public static function requestId(): string
    {
        static $id = null;
        if ($id !== null) return $id;
        $incoming = $_SERVER['HTTP_X_REQUEST_ID'] ?? '';
        $id = preg_match('/^[a-f0-9-]{12,80}$/i', $incoming) ? $incoming : bin2hex(random_bytes(12));
        return $id;
    }

    public static function jsonError(Throwable $e, int $status = 400): never
    {
        http_response_code($status);
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: no-store, private');
        header('X-Request-ID: '.self::requestId());
        echo json_encode([
            'ok'=>false,
            'error'=>'عملیات انجام نشد. شناسه پیگیری: '.self::requestId(),
            'request_id'=>self::requestId(),
        ], JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES);
        exit;
    }

    public static function pdo(): PDO
    {
        if (function_exists('db')) {
            $db = db();
            if ($db instanceof PDO) return $db;
        }
        foreach (['pdo','db','database'] as $key) {
            if (($GLOBALS[$key] ?? null) instanceof PDO) return $GLOBALS[$key];
        }
        foreach ([['Database','connection'],['Database','getConnection'],['DB','connection'],['DB','pdo']] as [$c,$m]) {
            if (class_exists($c) && is_callable([$c,$m])) {
                $db = $c::$m();
                if ($db instanceof PDO) return $db;
            }
        }
        throw new RuntimeException('Database connection is unavailable.');
    }
}

if (!function_exists('opg_normalize_digits')) {
    function opg_normalize_digits(string $value): string { return OPGV230::normalizeDigits($value); }
}
if (!function_exists('opg_normalize_persian')) {
    function opg_normalize_persian(string $value): string { return OPGV230::normalizePersian($value); }
}
