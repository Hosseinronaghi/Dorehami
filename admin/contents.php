<?php
declare(strict_types=1);
require __DIR__.'/_bootstrap.php';

$scope = admin_allowed_games($admin);
$allowedCatalog = game_catalog();
if (is_array($scope)) $allowedCatalog = array_intersect_key($allowedCatalog, array_flip($scope));
$defaultGame = (string)(array_key_first($allowedCatalog) ?? '');
$game = clean_text((string)($_GET['game'] ?? $defaultGame), 60);
if (!isset($allowedCatalog[$game])) $game = $defaultGame;
$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    try {
        $action = (string)($_POST['action'] ?? 'add');
        $postedGame = clean_text((string)($_POST['game_slug'] ?? ''), 60);
        if (!isset($allowedCatalog[$postedGame])) throw new RuntimeException('به این بازی دسترسی ندارید.');

        if ($action === 'delete') {
            $id = (int)($_POST['id'] ?? 0);
            if ($id < 1) throw new RuntimeException('محتوا نامعتبر است.');
            // Mutations are scoped too, not only the visible list.
            $statement = db()->prepare('DELETE FROM game_contents WHERE id=? AND game_slug=?');
            $statement->execute([$id,$postedGame]);
            if ($statement->rowCount() !== 1) throw new RuntimeException('محتوا پیدا نشد یا اجازه حذف آن را ندارید.');
        } elseif ($action === 'add') {
            $type = strtolower(clean_text((string)($_POST['content_type'] ?? ''), 60));
            if (!preg_match('/^[a-z0-9][a-z0-9_-]{0,59}$/', $type)) throw new RuntimeException('نوع محتوا باید با حروف انگلیسی، عدد، خط تیره یا زیرخط نوشته شود.');
            $title = clean_text((string)($_POST['title'] ?? ''), 255);
            if ($title === '') throw new RuntimeException('عنوان محتوا الزامی است.');
            $rawJson = trim((string)($_POST['content_json'] ?? ''));
            try {
                $decoded = $rawJson === '' ? [] : json_decode($rawJson, true, 64, JSON_THROW_ON_ERROR);
            } catch (JsonException) {
                throw new RuntimeException('JSON تکمیلی معتبر نیست.');
            }
            if (!is_array($decoded)) throw new RuntimeException('JSON تکمیلی باید یک شیء یا آرایه باشد.');
            $decoded=validate_content_data($decoded);
            db()->prepare(
                'INSERT INTO game_contents(game_slug,content_type,title,body,level,is_adult,content_json,is_active,created_at,updated_at) '
                .'VALUES(?,?,?,?,?,?,?,1,NOW(),NOW())'
            )->execute([
                $postedGame,$type,$title,clean_text((string)($_POST['body'] ?? ''),2000),
                clean_text((string)($_POST['level'] ?? ''),60),!empty($_POST['is_adult']) ? 1 : 0,json_encode_db($decoded),
            ]);
        } else {
            throw new RuntimeException('عملیات نامعتبر است.');
        }
        admin_log((int)$admin['id'],'content_'.$action,json_encode_db(['game'=>$postedGame]));
        redirect('admin/contents.php?game='.urlencode($postedGame));
    } catch (Throwable $exception) {
        $error = public_error($exception);
    }
}

$items = $game !== '' ? (new ContentService())->list($game) : [];
render_header('مدیریت محتوا','admin');
page_heading('بانک محتوای بازی‌ها','سؤال، کلمه، تصویر، صوت، فیلم و کوییز.');
admin_nav('contents');
?>
<?php if($error):?><div class="alert alert-error"><?=e($error)?></div><?php endif;?>
<?php if(!$allowedCatalog):?>
<section class="card empty-state"><p>هیچ بازی در محدودهٔ دسترسی شما تعریف نشده است.</p></section>
<?php else:?>
<div class="content-admin-layout"><section class="card"><div class="chips"><?php foreach($allowedCatalog as $slug=>$m):?><a class="chip <?=$slug===$game?'active':''?>" href="?game=<?=e($slug)?>"><?=e($m['title'])?></a><?php endforeach;?></div><div class="table-wrap"><table><thead><tr><th>نوع</th><th>عنوان</th><th>سطح</th><th>+۱۸</th><th></th></tr></thead><tbody><?php foreach($items as $i):?><tr><td><?=e($i['content_type'])?></td><td><?=e($i['title'])?></td><td><?=e($i['level'])?></td><td><?=$i['is_adult']?'بله':'خیر'?></td><td><form method="post"><?=csrf_field()?><input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="<?=$i['id']?>"><input type="hidden" name="game_slug" value="<?=e($game)?>"><button class="btn btn-danger-outline">حذف</button></form></td></tr><?php endforeach;?></tbody></table></div></section><form method="post" class="card form-stack"><?=csrf_field()?><input type="hidden" name="action" value="add"><label class="field"><span>بازی</span><select name="game_slug"><?php foreach($allowedCatalog as $slug=>$m):?><option value="<?=e($slug)?>" <?=$slug===$game?'selected':''?>><?=e($m['title'])?></option><?php endforeach;?></select></label><label class="field"><span>نوع محتوا</span><input name="content_type" required pattern="[A-Za-z0-9][A-Za-z0-9_-]{0,59}" placeholder="word / question / challenge"></label><label class="field"><span>عنوان یا پاسخ</span><input name="title" maxlength="255" required></label><label class="field"><span>توضیح یا نشانه</span><textarea name="body" maxlength="2000"></textarea></label><label class="field"><span>سطح</span><input name="level" maxlength="60" placeholder="easy / normal / hard"></label><label class="field"><span>JSON تکمیلی</span><textarea name="content_json" dir="ltr" placeholder='{"answer":"...","media_path":"..."}'></textarea></label><label class="switch-row single"><input type="checkbox" name="is_adult" value="1"><span class="switch"></span><span><strong>محتوای +۱۸</strong></span></label><button class="btn btn-primary">افزودن محتوا</button></form></div>
<?php endif;?>
<?php render_footer('admin'); ?>
