<?php
declare(strict_types=1);
require_once __DIR__ . '/../includes/bootstrap.php';
require_once __DIR__ . '/../includes/layout.php';
$admin=require_admin();
$currentAdminArea=basename((string)($_SERVER['SCRIPT_NAME']??''),'.php');
if($currentAdminArea==='_bootstrap')$currentAdminArea='index';
$areaAlias=['server_test'=>'server','content_io'=>'contentio'];
$currentAdminArea=$areaAlias[$currentAdminArea]??$currentAdminArea;
if(!admin_can_area($currentAdminArea,$admin)){http_response_code(403);exit('به این بخش مدیریت دسترسی ندارید.');}
function admin_nav(string $active=''): void { global $admin; $items=['index'=>['خلاصه','index.php'],'settings'=>['تنظیمات','settings.php'],'update'=>['به‌روزرسانی','update.php'],'users'=>['کاربران','users.php'],'rooms'=>['اتاق‌ها','rooms.php'],'history'=>['تاریخچه','history.php'],'games'=>['بازی‌ها','games.php'],'contents'=>['محتوا','contents.php'],'contentio'=>['ورود/خروج محتوا','content_io.php'],'chat'=>['چت','chat.php'],'reports'=>['گزارش‌ها','reports.php'],'server'=>['تست سرور','server_test.php'],'debug'=>['خطایاب','debug.php'],'ai'=>['هوش مصنوعی','ai.php']]; echo '<nav class="admin-tabs">';foreach($items as $k=>$i){if(!admin_can_area($k,$admin))continue;echo '<a class="'.($active===$k?'active':'').'" href="'.e(url('admin/'.$i[1])).'">'.e($i[0]).'</a>';}echo '</nav>'; }
function admin_log(int $id,string $action,string $details=''):void{db()->prepare('INSERT INTO admin_logs(admin_user_id,action,details,created_at) VALUES(?,?,?,NOW())')->execute([$id,$action,$details]);}
