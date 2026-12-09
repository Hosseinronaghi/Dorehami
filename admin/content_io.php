<?php
declare(strict_types=1);
require __DIR__.'/_bootstrap.php';

$catalog = game_catalog();
$games = db()->query('SELECT slug,title FROM games ORDER BY sort_order,title')->fetchAll();
$validSlugs = array_fill_keys(array_map(static fn(array $game): string => (string)$game['slug'],$games),true);

if (isset($_GET['export'])) {
    $slug = clean_text((string)$_GET['export'],60);
    if (!isset($catalog[$slug],$validSlugs[$slug])) {
        http_response_code(404);
        exit('بازی پیدا نشد.');
    }
    $statement = db()->prepare('SELECT game_slug,content_type,title,body,level,is_adult,content_json,is_active FROM game_contents WHERE game_slug=? ORDER BY id');
    $statement->execute([$slug]);
    header('Content-Type: application/json; charset=utf-8');
    header('Content-Disposition: attachment; filename="content-'.$slug.'.json"');
    header('X-Content-Type-Options: nosniff');
    echo json_encode($statement->fetchAll(),JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES|JSON_PRETTY_PRINT);
    exit;
}

$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    try {
        $slug = clean_text((string)($_POST['game_slug'] ?? ''),60);
        if (!isset($catalog[$slug],$validSlugs[$slug])) throw new RuntimeException('بازی نامعتبر است.');
        $upload = $_FILES['content_file'] ?? null;
        if (!is_array($upload) || ($upload['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK || !is_uploaded_file((string)($upload['tmp_name'] ?? ''))) {
            throw new RuntimeException('فایل به‌درستی بارگذاری نشده است.');
        }
        $size = (int)($upload['size'] ?? 0);
        if ($size < 2 || $size > 5 * 1024 * 1024) throw new RuntimeException('حجم فایل JSON باید کمتر از ۵ مگابایت باشد.');
        $raw = file_get_contents((string)$upload['tmp_name']);
        try {
            $items = json_decode((string)$raw,true,64,JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            throw new RuntimeException('JSON نامعتبر است.');
        }
        if (!is_array($items) || !array_is_list($items)) throw new RuntimeException('ریشه فایل JSON باید فهرستی از محتواها باشد.');
        if (count($items) > 2000) throw new RuntimeException('هر فایل حداکثر می‌تواند ۲۰۰۰ محتوا داشته باشد.');

        $pdo = db();
        $pdo->beginTransaction();
        try {
            $statement = $pdo->prepare(
                'INSERT INTO game_contents(game_slug,content_type,title,body,level,is_adult,content_json,is_active,created_at,updated_at) '
                .'VALUES(?,?,?,?,?,?,?,?,NOW(),NOW()) ON DUPLICATE KEY UPDATE body=VALUES(body),level=VALUES(level),'
                .'is_adult=VALUES(is_adult),content_json=VALUES(content_json),is_active=VALUES(is_active),updated_at=NOW()'
            );
            $processed = 0;
            foreach ($items as $item) {
                if (!is_array($item)) throw new RuntimeException('یکی از ردیف‌های فایل ساختار معتبری ندارد.');
                $type = strtolower(clean_text((string)($item['content_type'] ?? ''),60));
                $title = clean_text((string)($item['title'] ?? ''),255);
                if (!preg_match('/^[a-z0-9][a-z0-9_-]{0,59}$/',$type) || $title === '') {
                    throw new RuntimeException('نوع یا عنوان یکی از محتواها معتبر نیست.');
                }
                $extra = $item['content_json'] ?? [];
                if (is_string($extra)) {
                    try {
                        $extra = json_decode($extra,true,64,JSON_THROW_ON_ERROR);
                    } catch (JsonException) {
                        throw new RuntimeException('JSON تکمیلی یکی از محتواها معتبر نیست.');
                    }
                }
                if (!is_array($extra)) throw new RuntimeException('JSON تکمیلی یکی از محتواها باید آرایه یا شیء باشد.');
                $extra=validate_content_data($extra);
                $statement->execute([
                    $slug,$type,$title,clean_text((string)($item['body'] ?? ''),2000),clean_text((string)($item['level'] ?? ''),60),
                    !empty($item['is_adult'])?1:0,json_encode_db($extra),!array_key_exists('is_active',$item)||!empty($item['is_active'])?1:0,
                ]);
                $processed++;
            }
            $pdo->commit();
        } catch (Throwable $exception) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            throw $exception;
        }
        admin_log((int)$admin['id'],'content_import',json_encode_db(['game'=>$slug,'count'=>$processed]));
        flash('success',fa_digits($processed).' محتوا وارد یا بروزرسانی شد.');
        redirect('admin/content_io.php');
    } catch (Throwable $exception) {
        $error = public_error($exception);
    }
}

render_header('ورود/خروج محتوا','admin');
render_flash();
page_heading('ورود/خروج بانک محتوا','JSON استاندارد برای پشتیبان‌گیری و توسعه بانک بازی‌ها.');
admin_nav('contentio');
?>
<section class="card form-card"><?php if($error):?><div class="alert alert-error"><?=e($error)?></div><?php endif;?><form method="post" enctype="multipart/form-data" class="form-grid two"><?=csrf_field()?><label class="field"><span>بازی</span><select name="game_slug"><?php foreach($games as $g):?><option value="<?=e($g['slug'])?>"><?=e($g['title'])?></option><?php endforeach;?></select></label><label class="field"><span>فایل JSON (حداکثر ۵ مگابایت و ۲۰۰۰ ردیف)</span><input type="file" name="content_file" accept="application/json,.json" required></label><button class="btn btn-primary">ورود و بروزرسانی</button></form><hr><div class="button-row"><?php foreach($games as $g):?><a class="btn btn-soft" href="?export=<?=e($g['slug'])?>">خروجی <?=e($g['title'])?></a><?php endforeach;?></div></section>
<?php render_footer('admin');?>
