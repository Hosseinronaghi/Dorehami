<?php
declare(strict_types=1);
require __DIR__.'/_bootstrap.php';
if(($admin['role']??'')!=='super_admin'){http_response_code(403);exit('فقط مدیر کل به خطایاب دسترسی دارد.');}
$logDir=dirname(__DIR__).'/storage/logs';if(!is_dir($logDir))@mkdir($logDir,0750,true);
if($_SERVER['REQUEST_METHOD']==='POST'){
    verify_csrf();$action=(string)($_POST['action']??'');
    if($action==='clear'){
        foreach(glob($logDir.'/*.log')?:[] as $f)@unlink($f);
        try{db()->exec('DELETE FROM debug_events');}catch(Throwable){}
        admin_log((int)$admin['id'],'debug_logs_clear');flash('success','گزارش خطاها پاک شد.');redirect('admin/debug.php');
    }
    if($action==='test'){
        $marker='DEBUG-TEST-'.date('Ymd-His').'-'.bin2hex(random_bytes(2));
        app_log($marker,'debug_self_test');
        flash('success','خطای آزمایشی با شناسه '.$marker.' ثبت شد. اگر در فهرست پایین دیده شود، خطایاب سالم است.');redirect('admin/debug.php');
    }
}
$dbRows=[];
try{
    $dbRows=db()->query('SELECT id,event_type,request_id,message,user_id,room_id,route,context_json,stack_trace,created_at FROM debug_events WHERE deleted_at IS NULL ORDER BY id DESC LIMIT 500')->fetchAll();
}catch(Throwable $e){app_log($e,'debug_db_read');}
$files=glob($logDir.'/*.log')?:[];rsort($files);$lines=[];foreach(array_slice($files,0,7) as $file){$content=@file($file,FILE_IGNORE_NEW_LINES|FILE_SKIP_EMPTY_LINES)?:[];foreach(array_slice($content,-200) as $line)$lines[]=['file'=>basename($file),'line'=>$line];}$lines=array_slice(array_reverse($lines),0,300);
$checks=[];
try{db()->query('SELECT 1')->fetchColumn();$checks[]=['دیتابیس','متصل',true];}catch(Throwable $e){$checks[]=['دیتابیس','خطا',false];app_log($e,'debug_db');}
$checks[]=['PHP',PHP_VERSION,version_compare(PHP_VERSION,'8.1','>=')];$checks[]=['ZipArchive',class_exists('ZipArchive')?'فعال':'غیرفعال',class_exists('ZipArchive')];$checks[]=['پوشه logs',is_writable($logDir)?'قابل نوشتن':'غیرقابل نوشتن',is_writable($logDir)];$checks[]=['ثبت دیتابیسی خطا','فعال',true];
render_header('خطایاب','admin');render_flash();page_heading('خطایاب و گزارش خطا','خطاهای سرور و مرورگر با شناسه درخواست واحد در دیتابیس و فایل ثبت می‌شوند.');admin_nav('debug');
?>
<section class="card"><div class="card-head"><div><span>سلامت پایه</span><h2>وضعیت سیستم</h2></div><div class="actions"><form method="post"><?=csrf_field()?><input type="hidden" name="action" value="test"><button class="btn btn-soft">ثبت خطای آزمایشی</button></form><a class="btn btn-soft" href="<?=e(url('admin/server_test.php'))?>">تست کامل سرور</a></div></div><div class="test-grid"><?php foreach($checks as $c):?><article class="test-card <?=$c[2]?'ok':'bad'?>"><strong><?=e($c[0])?></strong><p><?=e($c[1])?></p></article><?php endforeach;?></div></section>
<section class="card"><div class="card-head"><div><span><?=fa_digits((string)count($dbRows))?> رویداد دیتابیسی اخیر</span><h2>خطاهای ثبت‌شده</h2></div><div class="actions"><?php if($dbRows):?><button class="btn btn-soft" type="button" id="copyAllDebug">کپی همه خطاها</button><?php endif;?><form method="post" onsubmit="return confirm('همه گزارش‌ها پاک شوند؟')"><?=csrf_field()?><input type="hidden" name="action" value="clear"><button class="btn btn-danger-outline">پاک کردن گزارش‌ها</button></form></div></div><?php if(!$dbRows):?><div class="empty-state"><h3>هنوز رویداد دیتابیسی ثبت نشده است</h3><p>روی «ثبت خطای آزمایشی» بزنید. سپس خطای بازی را دوباره ایجاد کنید.</p></div><?php else:?><div class="debug-log-list" id="debugDbList"><?php foreach($dbRows as $r):$ctx=json_decode_array((string)($r['context_json']??''));$context=(string)($ctx['context']??$r['event_type']);$source=(string)($ctx['source']??'');$detail=trim((string)$r['message']."\n".(string)($r['stack_trace']??''));$copyText=$r['created_at'].' · '.$context.' · Request: '.($r['request_id']?:'-').' · User: '.($r['user_id']??0).' · Room: '.($r['room_id']??0)."\n".($r['route']?:'')."\n".$source."\n".$detail;?><article class="debug-log-row" data-debug-copy="<?=e($copyText)?>"><div class="debug-row-actions"><button class="btn btn-xs btn-soft copy-debug-row" type="button">کپی این خطا</button></div><small><?=e($r['created_at'])?> · <?=e($context)?> · Request: <?=e($r['request_id']?:'-')?> · User: <?=fa_digits((string)($r['user_id']??0))?> · Room: <?=fa_digits((string)($r['room_id']??0))?></small><?php if($r['route']):?><small dir="ltr"><?=e($r['route'])?></small><?php endif;?><?php if($source):?><small dir="ltr"><?=e($source)?></small><?php endif;?><pre><?=e($detail)?></pre></article><?php endforeach;?></div><?php endif;?></section>
<section class="card"><div class="card-head"><div><span>Fallback فایل</span><h2>لاگ‌های فایل</h2></div></div><?php if(!$lines):?><div class="empty-state"><p>لاگ فایلی موجود نیست. اگر «پوشه logs» غیرقابل نوشتن باشد، گزارش‌های دیتابیسی بالا همچنان کار می‌کنند.</p></div><?php else:?><div class="debug-log-list"><?php foreach($lines as $row):?><article class="debug-log-row"><small><?=e($row['file'])?></small><pre><?=e($row['line'])?></pre></article><?php endforeach;?></div><?php endif;?></section>
<script>
(()=>{
  const copy=async text=>{try{await navigator.clipboard.writeText(text);if(window.toast)toast('کپی شد','success');else alert('کپی شد');}catch{const t=document.createElement('textarea');t.value=text;document.body.appendChild(t);t.select();document.execCommand('copy');t.remove();}};
  document.querySelectorAll('.copy-debug-row').forEach(b=>b.addEventListener('click',()=>copy(b.closest('[data-debug-copy]')?.dataset.debugCopy||'')));
  document.getElementById('copyAllDebug')?.addEventListener('click',()=>copy([...document.querySelectorAll('[data-debug-copy]')].map(x=>x.dataset.debugCopy).join('\n\n--------------------\n\n')));
})();
</script>
<?php render_footer('admin'); ?>
