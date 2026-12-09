<?php
declare(strict_types=1);
require __DIR__.'/_bootstrap.php';

$pdo=db();
$super=($admin['role']??'')==='super_admin';

if($_SERVER['REQUEST_METHOD']==='POST'){
    verify_csrf();
    $entity=(string)($_POST['entity']??'');$action=(string)($_POST['action']??'');
    $ids=array_slice(array_values(array_unique(array_filter(array_map('intval',(array)($_POST['ids']??[])),static fn(int $id):bool=>$id>0))),0,300);
    if(!$ids && isset($_POST['id']))$ids=[(int)$_POST['id']];
    if(!$ids)throw new RuntimeException('موردی انتخاب نشده است.');
    $ph=implode(',',array_fill(0,count($ids),'?'));$uid=(int)$admin['id'];
    if($action==='permanent' && !$super)throw new RuntimeException('حذف دائمی فقط برای مدیر کل مجاز است.');
    $pdo->beginTransaction();
    try{
        if($entity==='rooms'){
            if($action==='delete'){$st=$pdo->prepare("UPDATE rooms SET deleted_at=NOW(),deleted_by_user_id=?,is_locked=1,status=IF(status IN('waiting','playing','paused'),'closed',status),updated_at=NOW() WHERE id IN($ph)");$st->execute(array_merge([$uid],$ids));}
            elseif($action==='restore'){$st=$pdo->prepare("UPDATE rooms SET deleted_at=NULL,deleted_by_user_id=NULL WHERE id IN($ph)");$st->execute($ids);}
            elseif($action==='permanent'){$st=$pdo->prepare("DELETE FROM rooms WHERE id IN($ph)");$st->execute($ids);}else throw new RuntimeException('عملیات نامعتبر است.');
        }elseif($entity==='members'){
            if($action==='delete'){$st=$pdo->prepare("UPDATE room_members SET history_deleted_at=NOW(),history_deleted_by=? WHERE id IN($ph)");$st->execute(array_merge([$uid],$ids));}
            elseif($action==='restore'){$st=$pdo->prepare("UPDATE room_members SET history_deleted_at=NULL,history_deleted_by=NULL WHERE id IN($ph)");$st->execute($ids);}
            elseif($action==='permanent'){$st=$pdo->prepare("DELETE FROM room_members WHERE id IN($ph)");$st->execute($ids);}else throw new RuntimeException('عملیات نامعتبر است.');
        }elseif($entity==='records'){
            if($action==='delete'){$st=$pdo->prepare("UPDATE game_records SET is_deleted=1,deleted_at=NOW(),deleted_by_user_id=? WHERE id IN($ph)");$st->execute(array_merge([$uid],$ids));}
            elseif($action==='restore'){$st=$pdo->prepare("UPDATE game_records SET is_deleted=0,deleted_at=NULL,deleted_by_user_id=NULL WHERE id IN($ph)");$st->execute($ids);}
            elseif($action==='permanent'){$st=$pdo->prepare("DELETE FROM game_records WHERE id IN($ph)");$st->execute($ids);}else throw new RuntimeException('عملیات نامعتبر است.');
        }elseif($entity==='messages'){
            if($action==='delete'){$st=$pdo->prepare("UPDATE room_messages SET is_deleted=1,deleted_at=NOW(),deleted_by_user_id=? WHERE id IN($ph)");$st->execute(array_merge([$uid],$ids));}
            elseif($action==='restore'){$st=$pdo->prepare("UPDATE room_messages SET is_deleted=0,deleted_at=NULL,deleted_by_user_id=NULL WHERE id IN($ph)");$st->execute($ids);}
            elseif($action==='permanent'){$st=$pdo->prepare("DELETE FROM room_messages WHERE id IN($ph)");$st->execute($ids);}else throw new RuntimeException('عملیات نامعتبر است.');
        }else throw new RuntimeException('نوع تاریخچه نامعتبر است.');
        admin_log($uid,'history_'.$action,json_encode(['entity'=>$entity,'ids'=>$ids],JSON_UNESCAPED_UNICODE));
        $pdo->commit();flash('success','عملیات تاریخچه انجام شد.');redirect('admin/history.php?tab='.urlencode($entity));
    }catch(Throwable $e){if($pdo->inTransaction())$pdo->rollBack();app_log($e,'admin_history');flash('error',public_error($e));redirect('admin/history.php?tab='.urlencode($entity));}
}

$tab=(string)($_GET['tab']??'rooms');if(!in_array($tab,['rooms','members','records','messages'],true))$tab='rooms';
$q=clean_text((string)($_GET['q']??''),100);$showDeleted=(string)($_GET['deleted']??'0')==='1';
$params=[];$where=[];
if($tab==='rooms'){
    $where[]=$showDeleted?'r.deleted_at IS NOT NULL':'r.deleted_at IS NULL';
    if($q!==''){$where[]='(r.room_name LIKE ? OR r.room_code LIKE ? OR u.display_name LIKE ?)';$like='%'.$q.'%';$params=[$like,$like,$like];}
    $sql='SELECT r.*,g.title game_title,u.display_name host_name,(SELECT COUNT(*) FROM room_members rm WHERE rm.room_id=r.id) member_count FROM rooms r JOIN games g ON g.slug=r.game_slug JOIN users u ON u.id=r.host_user_id WHERE '.implode(' AND ',$where).' ORDER BY r.id DESC LIMIT 300';
}elseif($tab==='members'){
    $where[]=$showDeleted?'rm.history_deleted_at IS NOT NULL':'rm.history_deleted_at IS NULL';
    if($q!==''){$where[]='(rm.display_name LIKE ? OR u.username LIKE ? OR r.room_name LIKE ?)';$like='%'.$q.'%';$params=[$like,$like,$like];}
    $sql='SELECT rm.*,u.username,r.room_name,g.title game_title FROM room_members rm JOIN users u ON u.id=rm.user_id JOIN rooms r ON r.id=rm.room_id JOIN games g ON g.slug=r.game_slug WHERE '.implode(' AND ',$where).' ORDER BY rm.id DESC LIMIT 300';
}elseif($tab==='records'){
    $where[]=$showDeleted?'gr.is_deleted=1':'gr.is_deleted=0';
    if($q!==''){$where[]='(u.display_name LIKE ? OR u.username LIKE ? OR COALESCE(r.room_name,"") LIKE ? OR g.title LIKE ?)';$like='%'.$q.'%';$params=[$like,$like,$like,$like];}
    $sql='SELECT gr.*,u.display_name,u.username,COALESCE(r.room_name,"-") room_name,g.title game_title FROM game_records gr JOIN users u ON u.id=gr.user_id LEFT JOIN rooms r ON r.id=gr.room_id JOIN games g ON g.slug=gr.game_slug WHERE '.implode(' AND ',$where).' ORDER BY gr.id DESC LIMIT 300';
}else{
    $where[]=$showDeleted?'m.is_deleted=1':'m.is_deleted=0';
    if($q!==''){$where[]='(u.display_name LIKE ? OR r.room_name LIKE ? OR m.message LIKE ?)';$like='%'.$q.'%';$params=[$like,$like,$like];}
    $sql='SELECT m.*,u.display_name,r.room_name FROM room_messages m JOIN users u ON u.id=m.user_id JOIN rooms r ON r.id=m.room_id WHERE '.implode(' AND ',$where).' ORDER BY m.id DESC LIMIT 300';
}
$st=$pdo->prepare($sql);$st->execute($params);$rows=$st->fetchAll();

render_header('تاریخچه','admin');render_flash();page_heading('مدیریت تاریخچه','حذف نرم و بازیابی برای مدیران؛ حذف دائمی فقط برای مدیر کل و با ثبت Audit Log.');admin_nav('history');
?>
<div class="admin-tabs history-subtabs"><?php foreach(['rooms'=>'اتاق‌ها','members'=>'بازیکنان','records'=>'رکوردها','messages'=>'پیام‌های اتاق'] as $k=>$title):?><a class="<?=$tab===$k?'active':''?>" href="<?=e(url('admin/history.php?tab='.$k))?>"><?=e($title)?></a><?php endforeach;?></div>
<section class="card"><form method="get" class="history-filter"><input type="hidden" name="tab" value="<?=e($tab)?>"><label class="field"><span>جستجو</span><input name="q" value="<?=e($q)?>" placeholder="نام اتاق، کاربر یا محتوا"></label><label class="switch-row single"><input type="checkbox" name="deleted" value="1" <?=$showDeleted?'checked':''?>><span class="switch"></span><span><strong>نمایش حذف‌شده‌ها</strong></span></label><button class="btn btn-soft">فیلتر</button></form></section>
<form method="post" id="historyBulkForm"><?=csrf_field()?><input type="hidden" name="entity" value="<?=e($tab)?>"><section class="card"><div class="card-head"><div><span><?=fa_digits(count($rows))?> مورد</span><h2><?= $showDeleted?'سطل تاریخچه':'داده‌های تاریخچه' ?></h2></div><div class="button-row"><button class="btn btn-danger-outline" name="action" value="<?=$showDeleted?'restore':'delete'?>"><?=$showDeleted?'بازیابی انتخاب‌شده':'حذف نرم انتخاب‌شده'?></button><?php if($showDeleted&&$super):?><button class="btn btn-danger" name="action" value="permanent" onclick="return confirm('حذف دائمی قابل بازگشت نیست. ادامه می‌دهید؟')">حذف دائمی</button><?php endif;?></div></div><div class="table-wrap"><table><thead><tr><th><input type="checkbox" id="historySelectAll" aria-label="انتخاب همه"></th><th>شناسه</th><th>شرح</th><th>جزئیات</th><th>زمان</th></tr></thead><tbody>
<?php foreach($rows as $r):?><tr><td><input type="checkbox" name="ids[]" value="<?=(int)$r['id']?>"></td><td><?=fa_digits((int)$r['id'])?></td><td><?php if($tab==='rooms'):?><strong><?=e($r['room_name'])?></strong><small><?=e($r['game_title'])?> · <?=e($r['host_name'])?></small><?php elseif($tab==='members'):?><strong><?=e($r['display_name'])?></strong><small>@<?=e($r['username'])?> · <?=e($r['room_name'])?></small><?php elseif($tab==='records'):?><strong><?=e($r['display_name'])?></strong><small><?=e($r['game_title'])?> · <?=e($r['room_name'])?></small><?php else:?><strong><?=e($r['display_name'])?></strong><small><?=e($r['room_name'])?></small><?php endif;?></td><td><?php if($tab==='rooms'):?>کد <?=fa_digits($r['room_code'])?> · <?=fa_digits((int)$r['member_count'])?> عضو · <?=e(room_status_title($r['status']))?><?php elseif($tab==='members'):?><?=e(role_title($r['room_role']))?> · <?=e($r['left_at']?'خارج‌شده':'حاضر')?><?php elseif($tab==='records'):?>امتیاز <?=fa_digits((int)$r['score'])?> · رتبه <?=fa_digits((int)($r['rank_no']??0))?><?php else:?><?=e(mb_substr($r['message'],0,120))?><?php endif;?></td><td><?=e($r['created_at']??$r['joined_at']??'')?></td></tr><?php endforeach;?>
<?php if(!$rows):?><tr><td colspan="5"><div class="empty-state"><p>موردی پیدا نشد.</p></div></td></tr><?php endif;?></tbody></table></div></section></form>
<script>document.getElementById('historySelectAll')?.addEventListener('change',e=>document.querySelectorAll('#historyBulkForm input[name="ids[]"]').forEach(x=>x.checked=e.target.checked));</script>
<?php render_footer('admin'); ?>
