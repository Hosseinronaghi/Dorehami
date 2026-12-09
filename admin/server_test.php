<?php
declare(strict_types=1);
require __DIR__.'/_bootstrap.php';
$tests=[];
$tests[]=['PHP',PHP_VERSION,version_compare(PHP_VERSION,'8.1','>=')];
foreach(['pdo_mysql'=>'PDO MySQL','mbstring'=>'Mbstring','gd'=>'GD','fileinfo'=>'Fileinfo','curl'=>'cURL','json'=>'JSON','openssl'=>'OpenSSL','zip'=>'ZipArchive'] as $ext=>$title)$tests[]=[$title,extension_loaded($ext)?'فعال':'غیرفعال',extension_loaded($ext)];
try{db()->query('SELECT 1');$dbOk=true;$dbText='اتصال موفق';}catch(Throwable $e){$dbOk=false;$dbText=$e->getMessage();}$tests[]=['MySQL',$dbText,$dbOk];
foreach(['uploads/profiles','uploads/game-media','storage/logs','storage/cache'] as $d)$tests[]=['نوشتن در '.$d,is_writable(__DIR__.'/../'.$d)?'مجاز':'غیرمجاز',is_writable(__DIR__.'/../'.$d)];
$tests[]=['نوشتن در ریشه پروژه',is_writable(dirname(__DIR__))?'مجاز':'غیرمجاز',is_writable(dirname(__DIR__))];
$tests[]=['مسیر مدیریت',is_file(__DIR__.'/index.php')?'admin/index.php موجود است':'فایل پیدا نشد',is_file(__DIR__.'/index.php')];
render_header('تست سرور','admin');page_heading('تست اتصال و امکانات سرور','این صفحه از منوی مدیریت قابل دسترسی است و مسیر مستقیم /admin/ نیز به index.php هدایت می‌شود.');admin_nav('server');
?><div class="test-grid"><?php foreach($tests as $t):?><article class="card test-card <?=$t[2]?'ok':'bad'?>"><span><?=$t[2]?icon('check'):icon('x')?></span><div><strong><?=e($t[0])?></strong><p><?=e($t[1])?></p></div></article><?php endforeach;?></div><section class="card server-info"><h2>اطلاعات محیط</h2><div class="info-grid"><div><span>وب‌سرور</span><strong><?=e($_SERVER['SERVER_SOFTWARE']??'نامشخص')?></strong></div><div><span>سیستم عامل</span><strong><?=e(PHP_OS_FAMILY)?></strong></div><div><span>Memory Limit</span><strong><?=e(ini_get('memory_limit'))?></strong></div><div><span>Upload Max</span><strong><?=e(ini_get('upload_max_filesize'))?></strong></div><div><span>Timezone</span><strong><?=e(date_default_timezone_get())?></strong></div><div><span>نسخه پروژه</span><strong><?=e(APP_VERSION)?></strong></div><div><span>مسیر مدیریت</span><strong><?=e(url('admin/'))?></strong></div><div><span>مسیر جایگزین</span><strong><?=e(url('manage.php'))?></strong></div></div></section><?php render_footer('admin'); ?>
