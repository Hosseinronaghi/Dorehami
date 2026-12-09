<?php
declare(strict_types=1);require_once __DIR__.'/_bootstrap.php';
if($_SERVER['REQUEST_METHOD']==='POST'){verify_csrf();$id=(int)($_POST['id']??0);$action=(string)($_POST['action']??'');try{
 $target=(new UserService())->find($id)??throw new RuntimeException('کاربر پیدا نشد.');
 if($admin['role']!=='super_admin' && $target['role']==='super_admin') throw new RuntimeException('مدیر معمولی اجازه تغییر مدیر کل را ندارد.');
 if(in_array($action,['status','role','delete'],true) && $target['role']==='super_admin'){
   $count=(int)db()->query('SELECT COUNT(*) FROM users WHERE role="super_admin" AND status="active"')->fetchColumn();
   $wouldRemove=($action==='status' && ($_POST['status']??'active')!=='active') || ($action==='role' && ($_POST['access_role']??'user')!=='super_admin') || $action==='delete';
   if($wouldRemove && $count<=1) throw new RuntimeException('آخرین مدیر کل فعال قابل مسدود یا تنزل نیست.');
 }
 if($action==='status'){$status=in_array($_POST['status']??'',['active','blocked'],true)?$_POST['status']:'active';db()->prepare('UPDATE users SET status=?,updated_at=NOW() WHERE id=?')->execute([$status,$id]);admin_log((int)$admin['id'],'user_status',json_encode(['target'=>$id,'status'=>$status]));}
 elseif($action==='role'){
   if($admin['role']!=='super_admin')throw new RuntimeException('فقط مدیر کل اجازه تغییر نقش مدیریتی دارد.');
   $access=(string)($_POST['access_role']??'user');
   $allowedAccess=['user','super_admin','deputy','games_all','games_selected'];
   if(!in_array($access,$allowedAccess,true))$access='user';
   $games=array_values(array_unique(array_filter(array_map('strval',is_array($_POST['game_slugs']??null)?$_POST['game_slugs']:[]))));
   $validGameRows=db()->query('SELECT slug FROM games')->fetchAll(PDO::FETCH_COLUMN);$games=array_values(array_intersect($games,$validGameRows));
   if($access==='super_admin'){
      db()->prepare('UPDATE users SET role="super_admin",updated_at=NOW() WHERE id=?')->execute([$id]);
      db()->prepare('DELETE FROM admin_assignments WHERE user_id=?')->execute([$id]);
   }elseif($access==='user'){
      db()->prepare('UPDATE users SET role="user",updated_at=NOW() WHERE id=?')->execute([$id]);
      db()->prepare('DELETE FROM admin_assignments WHERE user_id=?')->execute([$id]);
   }else{
      if($access==='games_selected' && !$games)throw new RuntimeException('برای مدیر بازی حداقل یک بازی را انتخاب کنید.');
      db()->prepare('UPDATE users SET role="admin",updated_at=NOW() WHERE id=?')->execute([$id]);
      db()->prepare('INSERT INTO admin_assignments(user_id,admin_level,game_slugs_json,updated_by_user_id,updated_at) VALUES(?,?,?,?,NOW()) ON DUPLICATE KEY UPDATE admin_level=VALUES(admin_level),game_slugs_json=VALUES(game_slugs_json),updated_by_user_id=VALUES(updated_by_user_id),updated_at=NOW()')->execute([$id,$access,json_encode_db($games),(int)$admin['id']]);
   }
   admin_log((int)$admin['id'],'user_role',json_encode(['target'=>$id,'access_role'=>$access,'games'=>$games],JSON_UNESCAPED_UNICODE));
 }
 elseif($action==='delete'){
   if($id===(int)$admin['id']) throw new RuntimeException('حذف حساب مدیریتی که با آن وارد شده‌اید مجاز نیست.');
   (new UserService())->anonymizeAccount($id,true);
   admin_log((int)$admin['id'],'user_soft_delete',json_encode(['target'=>$id],JSON_UNESCAPED_UNICODE));
 }
 elseif($action==='password_reset'){
   if($admin['role']!=='super_admin') throw new RuntimeException('فقط مدیر کل می‌تواند رمز کاربران را تغییر دهد.');
   if((int)$target['is_guest']===1) throw new RuntimeException('حساب مهمان رمز عبور دائمی ندارد.');
   if($id===(int)$admin['id']) throw new RuntimeException('برای تغییر رمز حساب خود از بخش امنیت حساب استفاده کنید.');
   $new=(string)($_POST['new_password']??'');
   if(strlen($new)<PASSWORD_MIN_LENGTH) throw new RuntimeException('رمز جدید باید حداقل '.fa_digits(PASSWORD_MIN_LENGTH).' کاراکتر باشد.');
   $force=!empty($_POST['force_change'])?1:0;
   db()->prepare('UPDATE users SET password_hash=?,must_change_password=?,auth_version=auth_version+1,updated_at=NOW() WHERE id=?')->execute([password_hash($new,PASSWORD_DEFAULT),$force,$id]);
   admin_log((int)$admin['id'],'user_password_reset',json_encode(['target'=>$id,'force_change'=>$force,'sessions_revoked'=>true],JSON_UNESCAPED_UNICODE));
 }
 elseif($action==='guest_visibility'){db()->prepare('UPDATE users SET guest_records_visible=? WHERE id=? AND is_guest=1')->execute([!empty($_POST['visible'])?1:0,$id]);admin_log((int)$admin['id'],'guest_visibility',json_encode(['target'=>$id]));}
 flash('success','تغییرات ذخیره شد.');redirect('admin/users.php');
}catch(Throwable $e){$error=public_error($e);}}
$q=clean_text((string)($_GET['q']??''),80);$stmt=db()->prepare('SELECT * FROM users WHERE status<>"deleted" AND (?="" OR display_name LIKE ? OR username LIKE ?) ORDER BY id DESC LIMIT 150');$like='%'.$q.'%';$stmt->execute([$q,$like,$like]);$users=$stmt->fetchAll();
$gameOptions=db()->query('SELECT slug,title FROM games ORDER BY sort_order,title')->fetchAll();
$assignments=[];try{foreach(db()->query('SELECT user_id,admin_level,game_slugs_json FROM admin_assignments')->fetchAll() as $a)$assignments[(int)$a['user_id']]=$a;}catch(Throwable){}
render_header('مدیریت کاربران','admin');render_flash();
page_heading('کاربران','وضعیت، سطح دسترسی و نمایش رکورد مهمان‌ها. IP و دستگاه در مدیریت اتاق‌ها دیده می‌شود.');admin_nav('users');
?>
<form class="filter-bar"><div class="search-box"><?=icon('search')?><input name="q" value="<?=e($q)?>" placeholder="جست‌وجوی کاربر"></div><button class="btn btn-soft">جست‌وجو</button></form>
<section class="card"><div class="table-wrap"><table><thead><tr><th>کاربر</th><th>نوع</th><th>نقش</th><th>وضعیت</th><th>رکورد مهمان</th><th>آخرین ورود</th><th>عملیات</th></tr></thead><tbody>
<?php foreach($users as $u):?>
<tr>
<td><div class="table-user"><a href="<?=e(url('user.php?id='.$u['id']))?>"><?=avatar($u,'avatar avatar-xs')?></a><span><strong><?=e($u['display_name'])?></strong><small>@<?=e($u['username'])?></small></span></div></td>
<td><?=$u['is_guest']?'مهمان':'عضو'?></td>
<td>
<?php if($admin['role']==='super_admin'): $as=$assignments[(int)$u['id']]??null; $currentAccess=$u['role']==='super_admin'?'super_admin':($u['role']==='admin'?($as['admin_level']??'games_all'):'user'); $selectedGames=$as?json_decode_array((string)($as['game_slugs_json']??'[]')):[]; ?><form method="post" class="admin-role-form"><?=csrf_field()?><input type="hidden" name="id" value="<?=$u['id']?>"><input type="hidden" name="action" value="role"><select name="access_role" class="admin-access-select"><option value="user" <?=$currentAccess==='user'?'selected':''?>>کاربر</option><option value="games_selected" <?=$currentAccess==='games_selected'?'selected':''?>>مدیر بازی‌های انتخابی</option><option value="games_all" <?=$currentAccess==='games_all'?'selected':''?>>مدیر همه بازی‌ها</option><option value="deputy" <?=$currentAccess==='deputy'?'selected':''?>>معاون / مدیر ارشد</option><option value="super_admin" <?=$currentAccess==='super_admin'?'selected':''?>>مدیر کل</option></select><div class="admin-game-scope" <?=$currentAccess==='games_selected'?'':'hidden'?>><?php foreach($gameOptions as $g):?><label><input type="checkbox" name="game_slugs[]" value="<?=e($g['slug'])?>" <?=in_array($g['slug'],$selectedGames,true)?'checked':''?>> <?=e($g['title'])?></label><?php endforeach;?></div><button class="btn btn-soft">ثبت دسترسی</button></form><?php else:?><?=e($u['role'])?><?php endif;?>
</td>
<td><?=e($u['status'])?></td>
<td><?php if($u['is_guest']):?><form method="post" class="table-actions"><?=csrf_field()?><input type="hidden" name="id" value="<?=$u['id']?>"><input type="hidden" name="action" value="guest_visibility"><select name="visible"><option value="1" <?=$u['guest_records_visible']?'selected':''?>>نمایان</option><option value="0" <?=!$u['guest_records_visible']?'selected':''?>>مخفی</option></select><button class="btn btn-soft">ثبت</button></form><?php else:?>—<?php endif;?></td>
<td><?=e(time_ago($u['last_login_at']))?></td>
<td><div class="table-actions"><form method="post" class="table-actions"><?=csrf_field()?><input type="hidden" name="id" value="<?=$u['id']?>"><input type="hidden" name="action" value="status"><select name="status"><option value="active" <?=$u['status']==='active'?'selected':''?>>فعال</option><option value="blocked" <?=$u['status']==='blocked'?'selected':''?>>مسدود</option></select><button class="btn btn-soft">اعمال</button></form><?php if($admin['role']==='super_admin' && !$u['is_guest'] && (int)$u['id']!==(int)$admin['id'] && $u['status']!=='deleted'):?><details class="admin-password-reset"><summary class="btn btn-soft">تغییر رمز</summary><form method="post" class="form-stack compact" onsubmit="return confirm('رمز این کاربر تغییر کند و همه نشست‌های فعال او خارج شوند؟')"><?=csrf_field()?><input type="hidden" name="id" value="<?=$u['id']?>"><input type="hidden" name="action" value="password_reset"><label class="field"><span>رمز جدید</span><input type="password" name="new_password" minlength="<?=PASSWORD_MIN_LENGTH?>" required autocomplete="new-password"></label><label class="check-row"><input type="checkbox" name="force_change" value="1" checked> اجبار به تغییر رمز در ورود بعدی</label><button class="btn btn-primary">ثبت رمز جدید</button></form></details><?php endif;?><?php if($u['status']!=='deleted' && (int)$u['id']!==(int)$admin['id']):?><form method="post" onsubmit="return confirm('کاربر حذف نرم شود؟ سوابق برای بازیابی حفظ می‌شوند.')"><?=csrf_field()?><input type="hidden" name="id" value="<?=$u['id']?>"><input type="hidden" name="action" value="delete"><button class="btn btn-danger-outline">حذف</button></form><?php endif;?></div></td>
</tr>
<?php endforeach;?>
</tbody></table></div></section>
<script>document.querySelectorAll('.admin-role-form').forEach(f=>{const s=f.querySelector('.admin-access-select'),box=f.querySelector('.admin-game-scope');const sync=()=>{if(box)box.hidden=s.value!=='games_selected'};s?.addEventListener('change',sync);sync();});</script>
<?php render_footer('admin'); ?>
