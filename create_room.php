<?php
declare(strict_types=1);
require_once __DIR__ . '/includes/bootstrap.php';
require_once __DIR__ . '/includes/layout.php';

$user=require_login();
if(($_SERVER['REQUEST_METHOD']??'GET')==='POST'){
    verify_csrf();
    $intent=(string)($_POST['create_intent']??'');
    if(isset($_SESSION['created_rooms'][$intent]))redirect('room.php?id='.(int)$_SESSION['created_rooms'][$intent]);
    if($intent===''||!isset($_SESSION['room_create_intents'][$intent])){flash('warning','فرم ساخت اتاق منقضی شده است؛ دوباره بازی را انتخاب کنید.');redirect('games.php');}
}
$createIntent=(string)($_POST['create_intent']??bin2hex(random_bytes(16)));
$_SESSION['room_create_intents'][$createIntent]=time();
$_SESSION['room_create_intents']=array_slice($_SESSION['room_create_intents'],-20,null,true);
$current=(new RoomService())->currentRoom((int)$user['id']);
$switching=!empty($_GET['switch'])||!empty($_POST['confirm_switch']);
if($current&&!$switching){
    flash('warning','برای ساخت بازی تازه، ابتدا گزینهٔ تغییر بازی را آگاهانه انتخاب کنید.');
    redirect('room.php?id='.$current['id']);
}

$slug=clean_text((string)($_GET['game']??$_POST['game']??''),60);
$meta=game_meta($slug);
if(!$meta)redirect('games.php');
$setup=game_room_setup($slug);
$isPost=($_SERVER['REQUEST_METHOD']??'GET')==='POST';
$postedSettings=is_array($_POST['settings']??null)?$_POST['settings']:[];
$defaultPreset='';
foreach($setup['presets']??[] as $presetId=>$preset){
    if(!empty($preset['recommended'])){$defaultPreset=(string)$presetId;break;}
}
if($defaultPreset===''&&($setup['presets']??[]))$defaultPreset=(string)array_key_first($setup['presets']);
$selectedPreset=clean_text((string)($_POST['setup_preset']??$defaultPreset),40);
$displaySettings=game_default_settings($slug);
if(!$isPost&&isset($setup['presets'][$selectedPreset]['settings'])){
    $displaySettings=array_replace($displaySettings,$setup['presets'][$selectedPreset]['settings']);
}elseif($isPost){
    $displaySettings=array_replace($displaySettings,$postedSettings);
}

$error='';
if($isPost){
    verify_csrf();
    try{
        $id=(new RoomService())->create((int)$user['id'],$slug,$_POST);
        $_SESSION['created_rooms'][$createIntent]=$id;
        $_SESSION['created_rooms']=array_slice($_SESSION['created_rooms'],-20,null,true);
        redirect('room.php?id='.$id);
    }catch(Throwable $e){
        $error=public_error($e);
    }
}

$icons=room_icon_catalog_for_game($slug);
$visibility=is_array($setup['visibility']??null)?$setup['visibility']:[];
$renderField=static function(string $key,array $field,mixed $value,array $condition=[]) use($slug):void{
    $label=(string)($field[0]??$key);
    $type=(string)($field[1]??'text');
    $help=game_setting_help($slug,$key);
    $conditionAttr=$condition?' data-visible-when="'.e(json_encode($condition,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES)).'"':'';
    $wide=in_array($type,['textarea','multicheck'],true)?' setting-field-wide':'';
    echo '<div class="setting-field'.$wide.'" data-setting-field="'.e($key).'"'.$conditionAttr.'>';
    if($type==='checkbox'){
        echo '<input type="hidden" name="settings['.e($key).']" value="0">';
        echo '<label class="switch-row setting-switch"><input type="checkbox" name="settings['.e($key).']" value="1"'.(!empty($value)?' checked':'').'><span class="switch"></span><span><strong>'.e($label).'</strong>'.($help!==''?'<small>'.e($help).'</small>':'').'</span></label>';
    }elseif($type==='select'){
        echo '<label class="field"><span>'.e($label).'</span><select name="settings['.e($key).']" data-setting-input="'.e($key).'">';
        foreach(($field[3]??[]) as $option=>$text){
            echo '<option value="'.e($option).'"'.((string)$option===(string)$value?' selected':'').'>'.e($text).'</option>';
        }
        echo '</select>'.($help!==''?'<small class="field-help">'.e($help).'</small>':'').'</label>';
    }elseif($type==='number'){
        echo '<label class="field"><span>'.e($label).'</span><input type="number" name="settings['.e($key).']" value="'.e(is_scalar($value)?$value:'').'" min="'.e($field[3]??0).'" max="'.e($field[4]??9999).'" inputmode="numeric" data-setting-input="'.e($key).'">'.($help!==''?'<small class="field-help">'.e($help).'</small>':'').'</label>';
    }elseif($type==='textarea'){
        echo '<label class="field"><span>'.e($label).'</span><textarea name="settings['.e($key).']" rows="4" data-setting-input="'.e($key).'">'.e(is_scalar($value)?$value:'').'</textarea>'.($help!==''?'<small class="field-help">'.e($help).'</small>':'').'</label>';
    }elseif($type==='multicheck'){
        $chosen=is_array($value)?array_map('strval',$value):array_filter(array_map('trim',explode(',',(string)$value)));
        echo '<fieldset class="choice-field"><legend>'.e($label).'</legend><input type="hidden" name="settings['.e($key).'][]" value="">';
        echo '<div class="choice-grid" data-multicheck="'.e($key).'">';
        foreach(($field[3]??[]) as $option=>$text){
            echo '<label class="choice-option"><input type="checkbox" name="settings['.e($key).'][]" value="'.e($option).'"'.(in_array((string)$option,$chosen,true)?' checked':'').'><span>'.icon('check').'<strong>'.e($text).'</strong></span></label>';
        }
        echo '</div>'.($help!==''?'<small class="field-help">'.e($help).'</small>':'').'</fieldset>';
    }else{
        echo '<label class="field"><span>'.e($label).'</span><input name="settings['.e($key).']" value="'.e(is_scalar($value)?$value:'').'" maxlength="500" data-setting-input="'.e($key).'">'.($help!==''?'<small class="field-help">'.e($help).'</small>':'').'</label>';
    }
    echo '</div>';
};

render_header('ساخت '.$meta['title'],'games');
?>
<div class="room-builder-head color-<?=e($meta['color'])?>">
  <a class="room-builder-back" href="<?=e(url('games.php'))?>"><?=icon('chevron')?> انتخاب بازی دیگر</a>
  <div class="room-builder-identity">
    <span class="game-icon hero"><img src="<?=e(asset('icons/games/'.$meta['icon'].'.svg'))?>" alt=""></span>
    <div><span>ساخت اتاق اختصاصی</span><h1><?=e($meta['title'])?></h1><p><?=e($setup['intro']??$meta['description'])?></p></div>
  </div>
  <ol class="builder-progress" aria-label="مراحل ساخت اتاق">
    <li class="done"><b>۱</b><span>انتخاب بازی</span></li>
    <li class="active"><b>۲</b><span>تنظیم بازی</span></li>
    <li><b>۳</b><span>ساخت و دعوت</span></li>
  </ol>
</div>

<div class="room-builder-layout">
<form method="post" class="room-builder-form color-<?=e($meta['color'])?>" data-room-builder data-game="<?=e($slug)?>">
  <?=csrf_field()?>
  <input type="hidden" name="create_intent" value="<?=e($createIntent)?>">
  <input type="hidden" name="game" value="<?=e($slug)?>">
  <input type="hidden" name="setup_preset" value="<?=e($selectedPreset)?>" data-selected-preset>
  <?php if($switching):?><input type="hidden" name="confirm_switch" value="1"><?php endif;?>
  <?php if($error):?><div class="alert alert-error" role="alert"><?=e($error)?></div><?php endif;?>

  <?php if(!empty($setup['presets'])):?><section class="builder-section card">
    <header class="builder-section-head"><span class="builder-section-icon"><?=icon('sparkle')?></span><div><span>شروع سریع</span><h2>حالت بازی را انتخاب کنید</h2><p>هر حالت فقط تنظیمات همین بازی را آماده می‌کند و بعداً قابل تغییر است.</p></div></header>
    <div class="preset-grid">
      <?php foreach($setup['presets'] as $presetId=>$preset):?>
      <button type="button" class="preset-card <?=$selectedPreset===(string)$presetId?'active':''?>" data-room-preset="<?=e($presetId)?>" data-preset-values="<?=e(json_encode($preset['settings'],JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES))?>" aria-pressed="<?=$selectedPreset===(string)$presetId?'true':'false'?>">
        <span><?=!empty($preset['recommended'])?'پیشنهادی':'حالت آماده'?></span><strong><?=e($preset['title'])?></strong><small><?=e($preset['description'])?></small><?=icon('check','preset-check')?>
      </button>
      <?php endforeach;?>
    </div>
  </section><?php endif;?>

  <?php foreach($setup['sections']??[] as $section):?>
  <section class="builder-section card">
    <header class="builder-section-head"><span class="builder-section-icon"><?=icon((string)($section['icon']??'settings'))?></span><div><span>ویژهٔ <?=e($meta['title'])?></span><h2><?=e($section['title']??'تنظیمات بازی')?></h2><p><?=e($section['description']??'')?></p></div></header>
    <div class="setting-grid">
      <?php foreach($section['fields']??[] as $key){if(isset($meta['settings'][$key]))$renderField((string)$key,$meta['settings'][$key],$displaySettings[$key]??$meta['settings'][$key][2]??'',is_array($visibility[$key]??null)?$visibility[$key]:[]);}?>
    </div>
  </section>
  <?php endforeach;?>

  <section class="builder-section card">
    <header class="builder-section-head"><span class="builder-section-icon"><?=icon('rooms')?></span><div><span>اطلاعات مشترک اتاق</span><h2>نام، ظرفیت و دسترسی</h2><p>این بخش روی ورود مهمان‌ها و دیده‌شدن اتاق اثر می‌گذارد.</p></div></header>
    <div class="setting-grid">
      <div class="setting-field"><label class="field"><span>نام دورهمی</span><div class="input-wrap"><?=icon('rooms')?><input name="room_name" required minlength="2" maxlength="90" value="<?=e(is_scalar($_POST['room_name']??'')?$_POST['room_name']:'')?>" placeholder="مثلاً دورهمی شب جمعه"></div><small class="field-help">نامی کوتاه و قابل تشخیص برای مهمان‌ها.</small></label></div>
      <div class="setting-field"><label class="field"><span>ظرفیت بازیکنان</span><div class="input-wrap"><?=icon('users')?><input type="number" name="max_players" min="<?=(int)$meta['min']?>" max="<?=(int)$meta['max']?>" value="<?=e(is_scalar($_POST['max_players']??null)?$_POST['max_players']:min(12,(int)$meta['max']))?>" inputmode="numeric"></div><small class="field-help">حداقل شروع <?=fa_digits((int)$meta['min'])?> نفر؛ حداکثر <?=fa_digits((int)$meta['max'])?> نفر.</small></label></div>
      <div class="setting-field"><label class="field"><span>رمز اتاق (اختیاری)</span><div class="input-wrap"><?=icon('lock')?><input type="password" name="password" maxlength="50" autocomplete="new-password" placeholder="بدون رمز"></div><small class="field-help">در صفحه ورود فقط برای اتاق رمزدار نمایش داده می‌شود.</small></label></div>
      <div class="setting-field access-switches">
        <input type="hidden" name="is_public" value="0"><label class="switch-row setting-switch"><input type="checkbox" name="is_public" value="1" <?=!$isPost||!empty($_POST['is_public'])?'checked':''?>><span class="switch"></span><span><strong>نمایش در اتاق‌های عمومی</strong><small>خاموش باشد، فقط با کد یا لینک قابل ورود است.</small></span></label>
        <input type="hidden" name="allow_spectators" value="0"><label class="switch-row setting-switch"><input type="checkbox" name="allow_spectators" value="1" <?=!$isPost||!empty($_POST['allow_spectators'])?'checked':''?>><span class="switch"></span><span><strong>اجازهٔ تماشاگر</strong><small>تماشاگر در بازی و امتیاز شرکت نمی‌کند.</small></span></label>
        <input type="hidden" name="spectators_can_chat" value="0"><label class="switch-row setting-switch"><input type="checkbox" name="spectators_can_chat" value="1" <?=!empty($_POST['spectators_can_chat'])?'checked':''?>><span class="switch"></span><span><strong>چت تماشاگران</strong><small>فقط در صورت اجازهٔ ورود تماشاگر کاربرد دارد.</small></span></label>
      </div>
    </div>
  </section>

  <?php if(GameCapabilities::supportsTeams($slug)):?>
  <section class="builder-section card team-builder" data-team-config>
    <header class="builder-section-head"><span class="builder-section-icon"><?=icon('users')?></span><div><span>حالت تیمی</span><h2>نام تیم‌ها</h2><p><?=$slug==='dowr'?'هر تیم بازی دور دقیقاً دو عضو خواهد داشت.':'برای شروع پانتومیم تیمی، هر تیم حداقل دو عضو می‌خواهد.'?></p></div></header>
    <div class="team-name-grid">
      <?php $teamDefaults=['تیم آبی','تیم قرمز','تیم سبز','تیم زرد','تیم بنفش','تیم نارنجی'];foreach($teamDefaults as $index=>$default):?>
      <label class="field team-field team-color-<?=e(['blue','red','green','yellow','violet','orange'][$index])?>"><span>تیم <?=fa_digits($index+1)?></span><input name="team_names[]" maxlength="40" value="<?=e(is_scalar($_POST['team_names'][$index]??null)?$_POST['team_names'][$index]:$default)?>"></label>
      <?php endforeach;?>
    </div>
  </section>
  <?php endif;?>

  <details class="builder-rules card">
    <summary><span><?=icon('shield')?><span><strong>قوانین قابل نمایش در اتاق</strong><small>متن پیش‌فرض مخصوص <?=e($meta['title'])?> آماده است؛ در صورت نیاز ویرایش کنید.</small></span></span><?=icon('chevron')?></summary>
    <div><label class="field"><span>قوانین <?=e($meta['title'])?></span><textarea name="settings[rules]" rows="5" maxlength="2000"><?=e(is_scalar($displaySettings['rules']??'')?$displaySettings['rules']:'')?></textarea></label></div>
  </details>

  <details class="builder-rules card" <?=isset($_POST['room_icon'])?'open':''?>>
    <summary><span><?=icon('sparkle')?><span><strong>ظاهر اختیاری اتاق</strong><small>آیکون اختصاصی <?=e($meta['title'])?> به‌صورت پیش‌فرض انتخاب شده است.</small></span></span><?=icon('chevron')?></summary>
    <div><fieldset class="choice-field room-icon-field"><legend>آیکون اتاق</legend><div class="room-icon-picker compact">
      <?php foreach($icons as $iconKey=>$iconLabel):?>
      <label class="room-icon-option"><input type="radio" name="room_icon" value="<?=e($iconKey)?>" <?=$iconKey===($_POST['room_icon']??('game_'.$slug))?'checked':''?>><span><img src="<?=e(asset('icons/rooms/'.$iconKey.'.svg'))?>" alt=""><small><?=e($iconLabel)?></small></span></label>
      <?php endforeach;?>
    </div></fieldset></div>
  </details>

  <div class="builder-submit card">
    <div><?=icon('check')?><span><strong>همه‌چیز آماده است</strong><small>پس از ساخت، لینک دعوت و کد ۶ رقمی دریافت می‌کنید.</small></span></div>
    <button class="btn btn-primary btn-lg" type="submit">ساخت اتاق <?=e($meta['title'])?> <?=icon('chevron')?></button>
  </div>
</form>

<aside class="builder-summary color-<?=e($meta['color'])?>">
  <div class="builder-summary-card card">
    <span class="game-icon hero"><img src="<?=e(asset('icons/games/'.$meta['icon'].'.svg'))?>" alt=""></span>
    <small><?=e($meta['tagline'])?></small><h2><?=e($meta['title'])?></h2><p><?=e($meta['description'])?></p>
    <div class="builder-facts"><span><?=icon('users')?> <?=fa_digits((int)$meta['min'])?> تا <?=fa_digits((int)$meta['max'])?> بازیکن</span><span><?=icon('shield')?> تنظیمات اعتبارسنجی‌شده</span><span><?=icon('sparkle')?> سه حالت آماده</span></div>
    <div class="builder-live-summary" aria-live="polite"><small>حالت انتخاب‌شده</small><strong data-preset-summary><?=e($setup['presets'][$selectedPreset]['title']??'تنظیم دلخواه')?></strong></div>
    <?php if(!empty($setup['player_hint'])):?><div class="builder-tip"><?=icon('help')?><p><?=e($setup['player_hint'])?></p></div><?php endif;?>
  </div>
</aside>
</div>
<?php render_footer('games',['js/create-room.js']);?>
