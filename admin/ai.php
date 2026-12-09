<?php
declare(strict_types=1);
require __DIR__.'/_bootstrap.php';
$testResult=null;$testProvider='';
$providers=['groq'=>'Groq','gemini'=>'Google Gemini','openrouter'=>'OpenRouter','openai'=>'OpenAI'];
if($_SERVER['REQUEST_METHOD']==='POST'){
    verify_csrf();$action=(string)($_POST['action']??'save');
    if($action==='save'){
        foreach(['ai_enabled','ai_word_validation_enabled','ai_moderation_enabled','ai_cache_enabled'] as $k)save_setting($k,isset($_POST[$k])?'1':'0');
        foreach(array_keys($providers) as $id)save_setting('ai_'.$id.'_enabled',isset($_POST['ai_'.$id.'_enabled'])?'1':'0');
        foreach(['ai_primary_provider','ai_fallback_provider_1','ai_fallback_provider_2','ai_fallback_provider_3','ai_cache_ttl','ai_connect_timeout','ai_request_timeout'] as $k)save_setting($k,clean_text((string)($_POST[$k]??''),80));
        foreach(array_keys($providers) as $id){
            foreach(['model','endpoint'] as $field)save_setting('ai_'.$id.'_'.$field,trim((string)($_POST['ai_'.$id.'_'.$field]??'')));
            $newKey=trim((string)($_POST['ai_'.$id.'_api_key']??''));if($newKey!=='')save_setting('ai_'.$id.'_api_key',encrypt_secret($newKey));
        }
        save_setting('ai_openrouter_site_url',trim((string)($_POST['ai_openrouter_site_url']??'')));
        save_setting('ai_openrouter_app_name',clean_text((string)($_POST['ai_openrouter_app_name']??APP_NAME),100));
        admin_log((int)$admin['id'],'ai_settings','multi-provider');flash('success','تنظیمات هوش مصنوعی ذخیره شد.');redirect('admin/ai.php');
    }
    if($action==='test'){$testProvider=strtolower(clean_text((string)($_POST['provider']??''),20));$testResult=(new AIManager())->test($testProvider!==''?$testProvider:null);}
    if($action==='clear_cache'){try{db()->exec('DELETE FROM ai_cache');admin_log((int)$admin['id'],'ai_cache_clear');flash('success','کش هوش مصنوعی پاک شد.');}catch(Throwable $e){app_log($e,'ai_cache_clear');flash('error','پاک‌سازی کش انجام نشد.');}redirect('admin/ai.php');}
    if($action==='reset_circuit'){try{$pid=strtolower(clean_text((string)($_POST['provider']??''),20));(new AIManager())->resetProviderCircuit($pid!==''?$pid:null);admin_log((int)$admin['id'],'ai_circuit_reset',$pid!==''?$pid:'all');flash('success',$pid!==''?'وضعیت موقت Provider بازنشانی شد.':'وضعیت همه Providerها بازنشانی شد.');}catch(Throwable $e){app_log($e,'ai_circuit_reset');flash('error','بازنشانی وضعیت Provider انجام نشد.');}redirect('admin/ai.php');}
}
$manager=new AIManager();$providerStates=[];foreach(array_keys($providers) as $pid)$providerStates[$pid]=$manager->providerStatus($pid);
$stats=[];try{$stats=db()->query("SELECT provider,status,COUNT(*) c,ROUND(AVG(latency_ms)) avg_ms FROM ai_logs WHERE created_at>=DATE_SUB(NOW(),INTERVAL 1 DAY) GROUP BY provider,status ORDER BY provider,status")->fetchAll(PDO::FETCH_ASSOC);}catch(Throwable){}
render_header('هوش مصنوعی','admin');render_flash();page_heading('هوش مصنوعی','مدیریت چند ارائه‌دهنده با Fallback، Cache، Circuit Breaker و لاگ بدون ذخیره Prompt.');admin_nav('ai');
?>
<?php if($testResult):?><div class="alert <?=$testResult['ok']?'alert-success':'alert-error'?>"><strong><?=$testResult['ok']?'اتصال موفق':'اتصال ناموفق'?></strong><p><?=e(($testResult['provider']??$testProvider)!==''?'Provider: '.($testResult['provider']??$testProvider).' — ':'')?><?=e($testResult['message'])?></p><?php $diag=is_array($testResult['diagnostics']??null)?$testResult['diagnostics']:[]; if($diag):?><div class="ai-diagnostics"><code dir="ltr">HTTP <?=e((string)($diag['http_status']??0))?> · Model <?=e((string)($diag['model']??''))?> · Host <?=e((string)($diag['endpoint_host']??''))?> · DNS <?=e((string)($diag['dns_ms']??0))?>ms · Connect <?=e((string)($diag['connect_ms']??0))?>ms · Total <?=e((string)($diag['latency_ms']??0))?>ms</code><?php if(!empty($diag['curl_error'])):?><p><strong>cURL:</strong> <span dir="ltr"><?=e((string)$diag['curl_error'])?></span></p><?php endif;?><?php if(!empty($diag['request_id'])):?><p><strong>Request ID:</strong> <span dir="ltr"><?=e((string)$diag['request_id'])?></span></p><?php endif;?><?php if(!empty($diag['response_excerpt'])):?><details><summary>متن پاسخ سرویس</summary><pre dir="ltr" style="white-space:pre-wrap"><?=e((string)$diag['response_excerpt'])?></pre></details><?php endif;?></div><?php endif;?></div><?php endif;?>
<form method="post" class="card form-card admin-form"><?=csrf_field()?><input type="hidden" name="action" value="save">
<div class="alert alert-info"><strong>معماری جدید:</strong> بازی‌ها دیگر مستقیم به یک API خاص وصل نمی‌شوند. AI Manager ابتدا Provider اصلی را صدا می‌زند و در خطا/429/Timeout به Fallbackها می‌رود. API Keyها فقط سمت سرور و رمزنگاری‌شده نگهداری می‌شوند.</div>
<div class="switch-group admin-switches">
<label class="switch-row"><input type="checkbox" name="ai_enabled" value="1" <?=setting('ai_enabled','0')==='1'?'checked':''?>><span class="switch"></span><span><strong>فعال‌سازی هوش مصنوعی</strong><small>کل قابلیت‌های اختیاری AI</small></span></label>
<label class="switch-row"><input type="checkbox" name="ai_word_validation_enabled" value="1" <?=setting('ai_word_validation_enabled','0')==='1'?'checked':''?>><span class="switch"></span><span><strong>کمک‌داور اسم و فامیل</strong><small>AI تصمیم نهایی بازی نیست</small></span></label>
<label class="switch-row"><input type="checkbox" name="ai_moderation_enabled" value="1" <?=setting('ai_moderation_enabled','0')==='1'?'checked':''?>><span class="switch"></span><span><strong>پالایش هوشمند چت</strong><small>در خطای AI پیام اصلی حذف نمی‌شود</small></span></label>
<label class="switch-row"><input type="checkbox" name="ai_cache_enabled" value="1" <?=setting('ai_cache_enabled','1')==='1'?'checked':''?>><span class="switch"></span><span><strong>کش پاسخ‌های تکراری</strong><small>Prompt ذخیره نمی‌شود؛ فقط Hash و JSON نتیجه</small></span></label>
</div>
<div class="form-grid two">
<label class="field"><span>Provider اصلی</span><select name="ai_primary_provider"><?php foreach($providers as $id=>$label):?><option value="<?=$id?>" <?=setting('ai_primary_provider','groq')===$id?'selected':''?>><?=e($label)?></option><?php endforeach;?></select></label>
<label class="field"><span>Fallback 1</span><select name="ai_fallback_provider_1"><option value="">بدون Fallback</option><?php foreach($providers as $id=>$label):?><option value="<?=$id?>" <?=setting('ai_fallback_provider_1','gemini')===$id?'selected':''?>><?=e($label)?></option><?php endforeach;?></select></label>
<label class="field"><span>Fallback 2</span><select name="ai_fallback_provider_2"><option value="">بدون Fallback</option><?php foreach($providers as $id=>$label):?><option value="<?=$id?>" <?=setting('ai_fallback_provider_2','openrouter')===$id?'selected':''?>><?=e($label)?></option><?php endforeach;?></select></label>
<label class="field"><span>Fallback 3</span><select name="ai_fallback_provider_3"><option value="">بدون Fallback</option><?php foreach($providers as $id=>$label):?><option value="<?=$id?>" <?=setting('ai_fallback_provider_3','openai')===$id?'selected':''?>><?=e($label)?></option><?php endforeach;?></select></label>
<label class="field"><span>زمان کش (ثانیه)</span><input type="number" min="60" max="86400" name="ai_cache_ttl" value="<?=e(setting('ai_cache_ttl','3600'))?>"></label><label class="field"><span>مهلت اتصال / DNS (ثانیه)</span><input type="number" min="5" max="30" name="ai_connect_timeout" value="<?=e(setting('ai_connect_timeout','10'))?>"></label><label class="field"><span>مهلت کل درخواست (ثانیه)</span><input type="number" min="8" max="60" name="ai_request_timeout" value="<?=e(setting('ai_request_timeout','20'))?>"></label>
</div>
<?php
$defaults=[
'groq'=>['openai/gpt-oss-20b','https://api.groq.com/openai/v1/chat/completions'],
'gemini'=>['gemini-2.5-flash-lite','https://generativelanguage.googleapis.com/v1beta/openai/chat/completions'],
'openrouter'=>['openrouter/free','https://openrouter.ai/api/v1/chat/completions'],
'openai'=>['','https://api.openai.com/v1/chat/completions'],
];
foreach($providers as $id=>$label):$d=$defaults[$id];$pst=$providerStates[$id]??['available'=>true,'fail_count'=>0,'circuit_open_until'=>null];?>
<details class="card ai-provider-card" <?=$id==='openrouter'?'open':''?>><summary><strong><?=e($label)?></strong><small> مدل، Endpoint و کلید اختصاصی</small></summary>
<div class="switch-group admin-switches"><label class="switch-row"><input type="checkbox" name="ai_<?=$id?>_enabled" value="1" <?=setting('ai_'.$id.'_enabled','1')==='1'?'checked':''?>><span class="switch"></span><span><strong>فعال در اجرای واقعی</strong><small>تست دستی حتی در حالت غیرفعال یا Circuit Open قابل اجرا است.</small></span></label></div>
<div class="alert <?=($pst['available']??true)?'alert-success':'alert-warning'?>"><strong>وضعیت:</strong> <?=($pst['available']??true)?'در دسترس برای Fallback':'موقتاً خارج از Fallback'?> · خطاهای متوالی: <?=e((string)($pst['fail_count']??0))?><?php if(!empty($pst['circuit_open_until'])):?> · تا <?=e((string)$pst['circuit_open_until'])?><?php endif;?></div>
<div class="form-grid two">
<label class="field"><span>Model</span><input name="ai_<?=$id?>_model" value="<?=e(setting('ai_'.$id.'_model',$d[0]))?>" dir="ltr"></label>
<label class="field"><span>API Key</span><input type="password" name="ai_<?=$id?>_api_key" value="" dir="ltr" autocomplete="new-password" placeholder="برای حفظ کلید فعلی خالی بگذارید"></label>
<label class="field span-2"><span>Endpoint</span><input name="ai_<?=$id?>_endpoint" value="<?=e(setting('ai_'.$id.'_endpoint',$d[1]))?>" dir="ltr"></label>
<?php if($id==='openrouter'):?><label class="field"><span>Site URL (اختیاری)</span><input name="ai_openrouter_site_url" value="<?=e(setting('ai_openrouter_site_url',''))?>" dir="ltr"></label><label class="field"><span>App Name</span><input name="ai_openrouter_app_name" value="<?=e(setting('ai_openrouter_app_name',APP_NAME))?>"></label><?php endif;?>
</div></details>
<?php endforeach;?>
<button class="btn btn-primary">ذخیره تنظیمات</button>
</form>
<div class="card"><h2>تست اتصال Providerها</h2><p>تست دستی مستقیم است و Circuit Breaker یا غیرفعال‌بودن Provider مانع آن نمی‌شود؛ بنابراین بعد از اصلاح Key/Model می‌توانید همان سرویس را فوراً دوباره تست کنید.</p><div class="actions"><?php foreach($providers as $id=>$label):?><form method="post" style="display:inline-flex"><?=csrf_field()?><input type="hidden" name="action" value="test"><input type="hidden" name="provider" value="<?=$id?>"><button class="btn btn-soft"><?=e('تست '.$label)?></button></form><?php endforeach;?></div><hr><div class="actions"><form method="post" style="display:inline-flex"><?=csrf_field()?><input type="hidden" name="action" value="reset_circuit"><button class="btn btn-soft">بازنشانی Circuit همه Providerها</button></form><?php foreach($providers as $id=>$label):?><form method="post" style="display:inline-flex"><?=csrf_field()?><input type="hidden" name="action" value="reset_circuit"><input type="hidden" name="provider" value="<?=$id?>"><button class="btn btn-soft"><?=e('Reset '.$label)?></button></form><?php endforeach;?></div></div>
<div class="card"><h2>وضعیت ۲۴ ساعت اخیر</h2><?php if(!$stats):?><p class="muted">هنوز لاگی ثبت نشده است.</p><?php else:?><div class="table-wrap"><table><thead><tr><th>Provider</th><th>وضعیت</th><th>تعداد</th><th>میانگین تأخیر</th></tr></thead><tbody><?php foreach($stats as $r):?><tr><td><?=e($r['provider'])?></td><td><?=e($r['status'])?></td><td><?=e((string)$r['c'])?></td><td><?=e((string)$r['avg_ms'])?> ms</td></tr><?php endforeach;?></tbody></table></div><?php endif;?><form method="post"><?=csrf_field()?><input type="hidden" name="action" value="clear_cache"><button class="btn btn-soft">پاک‌سازی کش AI</button></form></div>
<?php render_footer('admin'); ?>
