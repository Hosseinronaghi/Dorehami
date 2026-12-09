<?php
declare(strict_types=1);
require __DIR__.'/_bootstrap.php';
if(($admin['role']??'')!=='super_admin'){http_response_code(403);exit('فقط مدیر کل اجازه بروزرسانی نرم‌افزار را دارد.');}
$error='';$report=[];

function run_latest_db_update(): array {
    $migration=dirname(__DIR__).'/update/migrate.php';
    if(!is_file($migration))throw new RuntimeException('فایل مهاجرت دیتابیس پیدا نشد.');
    $runner=require $migration;
    if(!is_callable($runner))throw new RuntimeException('فایل مهاجرت دیتابیس معتبر نیست.');
    return (array)$runner(db(),(string)setting('app_db_version','0.0.0'),APP_VERSION);
}

if($_SERVER['REQUEST_METHOD']==='POST'){
    verify_csrf();
    try{
        $action=(string)($_POST['action']??'');
        if($action==='db_update'){
            $report=run_latest_db_update();admin_log((int)$admin['id'],'database_update_latest',implode(' | ',$report));flash('success','دیتابیس تا نسخه '.APP_VERSION.' بررسی و بروزرسانی شد.');redirect('admin/update.php');
        }
        if($action==='package_update'){
            $service=new UpdateService();$result=$service->installUploadedPackage($_FILES['update_zip']??[],(int)$admin['id']);
            flash('success','بروزرسانی فایل‌ها به نسخه '.$result['version'].' با موفقیت انجام شد. نسخه پشتیبان فایل‌ها نیز ساخته شد.');redirect('admin/update.php?updated=1');
        }
        throw new RuntimeException('عملیات بروزرسانی نامعتبر است.');
    }catch(Throwable $e){app_log($e,'admin_update');$error=public_error($e);}
}
$requirements=(new UpdateService())->requirements();$dbVersion=(string)setting('app_db_version','نامشخص');
render_header('به‌روزرسانی','admin');render_flash();page_heading('به‌روزرسانی نرم‌افزار','نسخه نصب‌شده: '.APP_VERSION.' · نسخه دیتابیس: '.$dbVersion);admin_nav('update');
?>
<?php if($error):?><div class="alert alert-error"><?=e($error)?></div><?php endif;?>
<section class="card form-card admin-form">
  <div class="card-head"><div><span>شبیه بروزرسانی قالب/افزونه</span><h2>آپلود فایل ZIP نسخه جدید</h2></div><span class="status <?=$requirements['ziparchive']?'waiting':'playing'?>"><?=$requirements['ziparchive']?'ZipArchive فعال':'ZipArchive غیرفعال'?></span></div>
  <p>فایل ZIP رسمی پروژه را انتخاب کنید. سیستم مسیرها و پیوندهای ناامن را رد می‌کند، اندازه و SHA-256 همه فایل‌ها را با Manifest می‌سنجد، از فایل‌های عمومی Backup می‌گیرد و <code>config/local.php</code>، <code>uploads/</code> و <code>storage/</code> را حفظ می‌کند.</p>
  <div class="alert alert-warning"><strong>مهم:</strong> پیش از ارتقای بزرگ، از دیتابیس در cPanel/phpMyAdmin نیز Backup بگیرید. Rollback خودکار فایل‌ها را برمی‌گرداند؛ مهاجرت‌های دیتابیس افزایشی و قابل اجرای مجدد هستند.</div>
  <form method="post" enctype="multipart/form-data" class="form-stack"><?=csrf_field()?><input type="hidden" name="action" value="package_update"><label class="field"><span>فایل ZIP بروزرسانی</span><input type="file" name="update_zip" accept=".zip,application/zip" required></label><button class="btn btn-primary btn-lg" <?=$requirements['ziparchive']?'':'disabled'?>>آپلود، بررسی و نصب بروزرسانی</button></form>
</section>
<section class="card form-card admin-form">
  <div class="card-head"><div><span>بررسی سازگاری دیتابیس</span><h2>ارتقای دیتابیس تا نسخه <?=e(APP_VERSION)?></h2></div></div>
  <p>این ابزار برای نصب تازه ضروری نیست. در سایت‌های ارتقایافته از نسخه‌های قدیمی، ساختار دیتابیس را به‌صورت idempotent بررسی می‌کند و فقط موارد جاافتاده را اضافه می‌کند.</p>
  <form method="post"><?=csrf_field()?><input type="hidden" name="action" value="db_update"><button class="btn btn-soft btn-lg" onclick="return confirm('قبل از ادامه از دیتابیس نسخه پشتیبان گرفته‌اید؟')">بررسی و بروزرسانی دیتابیس</button></form>
</section>
<section class="card"><div class="card-head"><div><span>پیش‌نیاز</span><h2>وضعیت بروزرسان خودکار</h2></div></div><div class="info-grid"><div><span>ZipArchive</span><strong><?=$requirements['ziparchive']?'فعال':'غیرفعال'?></strong></div><div><span>نوشتن در ریشه پروژه</span><strong><?=$requirements['writable_root']?'مجاز':'غیرمجاز'?></strong></div><div><span>نوشتن در storage</span><strong><?=$requirements['writable_storage']?'مجاز':'غیرمجاز'?></strong></div></div></section>
<?php render_footer('admin'); ?>
