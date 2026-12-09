<?php
declare(strict_types=1);
require __DIR__.'/_bootstrap.php';
$error='';
if($_SERVER['REQUEST_METHOD']==='POST'){
    verify_csrf();
    try{
        $fast=max(500,min(10000,(int)($_POST['room_polling_interval']??1000)));
        $slow=max($fast,min(30000,max(1000,(int)($_POST['room_polling_slow_interval']??3000))));
        $avatarBytes=max(1024*1024,min(4*1024*1024,(int)($_POST['avatar_max_bytes']??2*1024*1024)));
        $avatarPixels=max(1000000,min(24000000,(int)($_POST['avatar_max_pixels']??16000000)));
        $theme=in_array((string)($_POST['site_theme']??''),['minimal','iranian'],true)?(string)$_POST['site_theme']:'minimal';
        $values=[
            'site_slogan'=>clean_text((string)($_POST['site_slogan']??''),160),
            'room_polling_interval'=>(string)$fast,
            'room_polling_slow_interval'=>(string)$slow,
            'avatar_max_bytes'=>(string)$avatarBytes,
            'avatar_max_pixels'=>(string)$avatarPixels,
            'site_theme'=>$theme,
        ];
        foreach(['guest_login_enabled','guest_records_default_visible','maintenance_mode','sound_effects_enabled','adaptive_polling_enabled','ai_judging_queue_enabled'] as $key){
            $values[$key]=!empty($_POST[$key])?'1':'0';
        }
        // Trusting client-supplied proxy headers changes the security boundary.
        // Only the super administrator may toggle it.
        if(($admin['role']??'')==='super_admin')$values['trusted_proxy_headers']=!empty($_POST['trusted_proxy_headers'])?'1':'0';
        foreach($values as $key=>$value)save_setting($key,$value);
        admin_log((int)$admin['id'],'settings_update',json_encode_db(['keys'=>array_keys($values)]));
        flash('success','تنظیمات ذخیره شد.');redirect('admin/settings.php');
    }catch(Throwable $exception){$error=public_error($exception);}
}
render_header('تنظیمات مدیریت','admin');render_flash();page_heading('تنظیمات سایت','مقادیر کلی و فاصله بروزرسانی اتاق‌ها.');admin_nav('settings');?>
<form method="post" class="card form-card admin-form"><?= csrf_field() ?><?php if($error):?><div class="alert alert-error"><?=e($error)?></div><?php endif;?>
<div class="form-grid two"><label class="field"><span>شعار سایت</span><input name="site_slogan" maxlength="160" value="<?= e(setting('site_slogan','بازی کن، بخند، دورهم باش')) ?>"></label><label class="field"><span>فاصله بروزرسانی اتاق</span><select name="room_polling_interval"><?php foreach([500=>'۰.۵ ثانیه',1000=>'۱ ثانیه',2000=>'۲ ثانیه',3000=>'۳ ثانیه',5000=>'۵ ثانیه',10000=>'۱۰ ثانیه'] as $v=>$t):?><option value="<?=$v?>" <?= (int)setting('room_polling_interval',1000)===$v?'selected':'' ?>><?=$t?></option><?php endforeach;?></select></label><label class="field"><span>تم اصلی</span><select name="site_theme"><option value="minimal" <?=setting('site_theme')==='minimal'?'selected':''?>>مینیمال</option><option value="iranian" <?=setting('site_theme')==='iranian'?'selected':''?>>شاد ایرانی</option></select></label><label class="field"><span>حداکثر حجم آواتار</span><select name="avatar_max_bytes"><?php foreach([1048576=>'۱ مگابایت',2097152=>'۲ مگابایت',4194304=>'۴ مگابایت'] as $v=>$t):?><option value="<?=$v?>" <?=(int)setting('avatar_max_bytes','2097152')===$v?'selected':''?>><?=$t?></option><?php endforeach;?></select></label></div>
<div class="switch-group admin-switches"><label class="switch-row"><input type="checkbox" name="ai_judging_queue_enabled" value="1" <?=setting('ai_judging_queue_enabled','0')==='1'?'checked':''?>><span class="switch"></span><span><strong>کمک‌داوری صفی اسم‌وفامیل</strong><small>نیازمند Cron؛ امتیاز اولیه فوری است و اصلاح انسانی اولویت دارد.</small></span></label><label class="switch-row"><input type="checkbox" name="sound_effects_enabled" value="1" <?=setting('sound_effects_enabled','1')==='1'?'checked':''?>><span class="switch"></span><span><strong>افکت‌های صوتی</strong><small>فعال‌بودن صداهای سبک شروع، پایان و مراحل بازی</small></span></label><label class="switch-row"><input type="checkbox" name="guest_login_enabled" value="1" <?=setting('guest_login_enabled','1')==='1'?'checked':''?>><span class="switch"></span><span><strong>ورود مهمان</strong><small>فعال یا غیرفعال کردن ورود مهمان</small></span></label><label class="switch-row"><input type="checkbox" name="guest_records_default_visible" value="1" <?=setting('guest_records_default_visible','0')==='1'?'checked':''?>><span class="switch"></span><span><strong>نمایش رکورد مهمان‌ها</strong><small>مقدار پیش‌فرض ثبت رکورد مهمان</small></span></label><label class="switch-row"><input type="checkbox" name="maintenance_mode" value="1" <?=setting('maintenance_mode','0')==='1'?'checked':''?>><span class="switch"></span><span><strong>حالت تعمیرات</strong><small>برای توسعه آینده آماده شده است</small></span></label><label class="field"><span>Polling آرام</span><select name="room_polling_slow_interval"><?php foreach([2000=>'۲ ثانیه',3000=>'۳ ثانیه',5000=>'۵ ثانیه',10000=>'۱۰ ثانیه'] as $v=>$t):?><option value="<?=$v?>" <?= (int)setting('room_polling_slow_interval',3000)===$v?'selected':'' ?>><?=$t?></option><?php endforeach;?></select></label><label class="field"><span>حداکثر پیکسل آواتار</span><input type="number" name="avatar_max_pixels" value="<?=e(setting('avatar_max_pixels','16000000'))?>" min="1000000" max="24000000"></label></div><div class="switch-group admin-switches"><label class="switch-row"><input type="checkbox" name="ai_judging_queue_enabled" value="1" <?=setting('ai_judging_queue_enabled','0')==='1'?'checked':''?>><span class="switch"></span><span><strong>کمک‌داوری صفی اسم‌وفامیل</strong><small>نیازمند Cron؛ امتیاز اولیه فوری است و اصلاح انسانی اولویت دارد.</small></span></label><label class="switch-row"><input type="checkbox" name="adaptive_polling_enabled" value="1" <?=setting('adaptive_polling_enabled','1')==='1'?'checked':''?>><span class="switch"></span><span><strong>Polling تطبیقی</strong><small>مرحله حساس سریع و حالت عادی/پس‌زمینه کندتر</small></span></label><?php if(($admin['role']??'')==='super_admin'):?><label class="switch-row"><input type="checkbox" name="trusted_proxy_headers" value="1" <?=setting('trusted_proxy_headers','0')==='1'?'checked':''?>><span class="switch"></span><span><strong>اعتماد به هدر Proxy/CDN</strong><small>فقط همراه APP_TRUST_PROXY و پس از محدودکردن دسترسی مستقیم به مبدا فعال کنید</small></span></label><?php endif;?></div><button class="btn btn-primary btn-lg">ذخیره تنظیمات</button></form>
<?php render_footer('admin'); ?>
