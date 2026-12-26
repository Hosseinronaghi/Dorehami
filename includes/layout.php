<?php
declare(strict_types=1);

function avatar_url(array $user): string
{
    $path=(string)($user['avatar_path'] ?? '');
    // Legacy presets are rendered through the v3 self-hosted set without mutating accounts.
    $map=[
        'princess.svg'=>'woman_sunrise.svg','queen.svg'=>'woman_lilac.svg',
        'human_woman_1.svg'=>'woman_sunrise.svg','human_woman_2.svg'=>'woman_lilac.svg',
        'human_woman_3.svg'=>'woman_sunrise.svg','human_woman_4.svg'=>'woman_lilac.svg',
        'human_woman_5.svg'=>'woman_sunrise.svg','human_woman_6.svg'=>'woman_lilac.svg',
        'king.svg'=>'man_ocean.svg','cowboy.svg'=>'man_amber.svg',
        'human_man_1.svg'=>'man_ocean.svg','human_man_2.svg'=>'man_amber.svg',
        'human_man_3.svg'=>'man_ocean.svg','human_man_4.svg'=>'man_amber.svg',
        'human_man_5.svg'=>'man_ocean.svg','human_man_6.svg'=>'man_amber.svg',
        'robot-antenna-waving.svg'=>'robot_orbit.svg','robot.svg'=>'robot_orbit.svg',
        'cat-character-clapping.svg'=>'cat_mint.svg','cat.svg'=>'cat_mint.svg',
        'dog-character-clapping.svg'=>'fox_coral.svg','dog.svg'=>'fox_coral.svg','fox.svg'=>'fox_coral.svg',
        'panda-character-clapping.svg'=>'panda_cloud.svg','panda.svg'=>'panda_cloud.svg',
        'alien.svg'=>'alien_neon.svg','astronaut.svg'=>'astronaut_nova.svg',
        'wizard.svg'=>'alien_neon.svg','ninja.svg'=>'astronaut_nova.svg','hero.svg'=>'robot_orbit.svg',
    ];
    if ($path !== '' && preg_match('~koboyo\.com/icons/svg/([^/?#]+)~i',$path,$m)) {
        $path='assets/avatars/v3/'.($map[strtolower($m[1])] ?? 'robot_orbit.svg');
    } elseif (preg_match('~^assets/avatars/v2/([^/?#]+)$~i',$path,$m)) {
        $path='assets/avatars/v3/'.($map[strtolower($m[1])] ?? 'robot_orbit.svg');
    } elseif (preg_match('~^assets/avatars/presets/(female|male)_([0-9]{2})\.svg$~i',$path,$m)) {
        $number=(int)$m[2];
        $path='assets/avatars/v3/'.(strtolower($m[1])==='female'
            ? ($number%2===0?'woman_lilac.svg':'woman_sunrise.svg')
            : ($number%2===0?'man_amber.svg':'man_ocean.svg'));
    } elseif (preg_match('~^https?://~i',$path)) {
        $path='assets/avatars/v3/robot_orbit.svg';
    }
    return url($path !== '' ? $path : 'assets/avatars/default.svg');
}

function avatar(array $user, string $class = 'avatar'): string
{
    return '<img class="' . e($class) . '" src="' . e(avatar_url($user)) . '" alt="' . e($user['display_name'] ?? '') . '">';
}

function render_header(string $title = '', string $active = '', array $styles = []): void
{
    $user = current_user();
    $pageTitle = $title ? $title . ' | ' . APP_NAME : APP_NAME;
    $poll = max(1000, (int)setting('room_polling_interval', '1000'));
    $slowPoll=max($poll,(int)setting('room_polling_slow_interval','3000'));
    $theme = setting('site_theme', 'minimal');
    echo '<!doctype html><html lang="fa" dir="rtl" data-theme="' . e($theme) . '"><head>';
    echo '<meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1,viewport-fit=cover">';
    echo '<meta name="theme-color" content="#6552e8"><meta name="color-scheme" content="light dark">';
    echo '<title>' . e($pageTitle) . '</title>';
    echo '<link rel="manifest" href="' . e(url('manifest.webmanifest')) . '">';
    echo '<link rel="icon" href="' . e(asset('icons/app.svg')) . '">';
    echo '<link rel="stylesheet" href="' . e(asset('css/app.css?v=' . APP_VERSION)) . '">';
    echo '<link rel="stylesheet" href="' . e(asset('css/reliability.css?v=' . APP_VERSION)) . '">';
    foreach ($styles as $style) echo '<link rel="stylesheet" href="' . e(asset($style . '?v=' . APP_VERSION)) . '">';
    echo '<script>window.OPG=' . json_encode([
        'baseUrl'=>base_url(), 'csrf'=>csrf_token(), 'pollingInterval'=>$poll,
        'userId'=>(int)($user['id'] ?? 0), 'version'=>APP_VERSION, 'slowPollingInterval'=>$slowPoll, 'adaptivePolling'=>setting('adaptive_polling_enabled','1')==='1',
        'soundEnabled'=>setting('sound_effects_enabled','1')==='1', 'soundBase'=>asset('sounds')
    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) . ';</script>';
    echo '</head><body><div class="ambient ambient-a"></div><div class="ambient ambient-b"></div>';

    if (!$user) {
        echo '<main class="public-shell">';
        return;
    }

    echo '<div class="app-shell">';
    echo '<aside class="sidebar">';
    echo '<a class="brand" href="' . e(url('dashboard.php')) . '"><span class="brand-mark">' . icon('games') . '</span><span><strong>' . e(APP_NAME) . '</strong><small>' . e((string)setting('site_slogan','بازی کن، بخند، دورهم باش')) . '</small></span></a>';
    echo '<nav class="side-nav">';
    $nav = [
        'dashboard'=>['پیشخوان','dashboard.php','home'],
        'games'=>['بازی‌ها','games.php','games'],
        'rooms'=>['اتاق‌ها','rooms.php','rooms'],
        'records'=>['رکوردها','records.php','trophy'],
        'card_scores'=>['امتیازشمار حضوری','card_scores.php','trophy'],
        'board_scores'=>['بازی‌های رومیزی','board_scores.php','games'],
        'friends'=>['دوستان','friends.php','users'],
        'messages'=>['پیام‌ها','messages.php','message'],
        'help'=>['راهنما','help.php','help'],
    ];
    if (is_admin($user)) $nav['admin'] = ['مدیریت','admin/index.php','settings'];
    foreach ($nav as $key=>$item) {
        echo '<a class="nav-link ' . ($active === $key ? 'active' : '') . '"'.($active===$key?' aria-current="page"':'').' href="' . e(url($item[1])) . '">' . icon($item[2]) . '<span>' . e($item[0]) . '</span></a>';
    }
    echo '</nav>';
    echo '<div class="sidebar-foot"><button class="theme-toggle" data-sound-toggle>' . icon('bell') . '<span>صدای بازی</span></button><button class="theme-toggle" data-theme-toggle>' . icon('moon') . '<span>حالت نمایش</span></button><form method="post" action="' . e(url('logout.php')) . '">' . csrf_field() . '<button class="nav-link danger-link" type="submit">' . icon('logout') . '<span>خروج</span></button></form></div>';
    echo '</aside>';

    echo '<div class="content-shell">';
    echo '<header class="topbar">';
    echo '<div class="mobile-brand"><span class="brand-mark">' . icon('games') . '</span><strong>' . e(APP_NAME) . '</strong></div>';
    echo '<div class="topbar-actions"><button class="icon-btn" data-sound-toggle aria-label="قطع و وصل صدای بازی">' . icon('bell') . '</button><button class="icon-btn" data-theme-toggle aria-label="حالت شب و روز">' . icon('moon') . '</button><a class="icon-btn" href="' . e(url('notifications.php')) . '" aria-label="اعلان‌ها">' . icon('bell') . '</a>';
    if (is_admin($user)) echo '<a class="icon-btn mobile-admin-link" href="' . e(url('admin/index.php')) . '" aria-label="مدیریت" title="مدیریت">' . icon('settings') . '</a>';
    echo '<a class="user-chip" href="' . e(url('profile.php')) . '">' . avatar($user, 'avatar avatar-sm') . '<span><strong>' . e($user['display_name']) . '</strong><small>@' . e($user['username']) . '</small></span></a></div>';
    echo '</header><main class="page-content">';
}

function render_footer(string $active = '', array $scripts = []): void
{
    $user = current_user();
    if (!$user) {
        echo '</main><script src="' . e(asset('js/app.js?v=' . APP_VERSION)) . '"></script>';
        foreach($scripts as $script) echo '<script src="' . e(asset(ltrim((string)$script,'/').'?v='.APP_VERSION)) . '"></script>';
        echo '
</body></html>';
        return;
    }
    echo '</main></div></div>';
    $mobile = [
        'dashboard'=>['خانه','dashboard.php','home'],
        'rooms'=>['اتاق‌ها','rooms.php','rooms'],
        'games'=>['بازی‌ها','games.php','games'],
        'records'=>['رکورد','records.php','trophy'],
    ];
    echo '<nav class="mobile-nav">';
    foreach ($mobile as $key=>$item) {
        echo '<a class="' . ($active === $key ? 'active' : '') . '" href="' . e(url($item[1])) . '">' . icon($item[2]) . '<span>' . e($item[0]) . '</span></a>';
    }
    echo '<button type="button" data-mobile-more-toggle aria-expanded="false">' . icon('more') . '<span>بیشتر</span></button>';
    echo '</nav>';
    echo '<div class="mobile-more-backdrop" data-mobile-more-close hidden></div><aside class="mobile-more-sheet" id="mobileMoreSheet" hidden aria-label="دسترسی‌های بیشتر"><header><strong>دسترسی‌های بیشتر</strong><button type="button" class="icon-btn" data-mobile-more-close aria-label="بستن">×</button></header><nav>';
    foreach ([['امتیازشمار حضوری','card_scores.php','trophy'],['بازی‌های رومیزی','board_scores.php','games'],['پیام‌ها','messages.php','message'],['دوستان','friends.php','users'],['راهنما','help.php','help'],['پروفایل','profile.php','user']] as $item) {
        echo '<a href="' . e(url($item[1])) . '">' . icon($item[2]) . '<span>' . e($item[0]) . '</span></a>';
    }
    if (is_admin($user)) echo '<a href="' . e(url('admin/index.php')) . '">' . icon('settings') . '<span>مدیریت</span></a>';
    echo '<form method="post" action="' . e(url('logout.php')) . '">' . csrf_field() . '<button class="danger-link" type="submit">' . icon('logout') . '<span>خروج امن</span></button></form></nav></aside>';
    echo '<div id="toastRoot" class="toast-root" role="status" aria-live="polite" aria-atomic="false"></div>';
    echo '<script src="' . e(asset('js/app.js?v=' . APP_VERSION)) . '"></script>';
    foreach($scripts as $script) echo '<script src="' . e(asset(ltrim((string)$script,'/').'?v='.APP_VERSION)) . '"></script>';
    echo '</body></html>';
}

function render_flash(): void
{
    foreach (['success','error','warning','info'] as $type) {
        if ($message = flash($type)) {
            echo '<div class="alert alert-' . e($type) . '">' . e($message) . '</div>';
        }
    }
}

function page_heading(string $title, string $subtitle = '', string $actions = ''): void
{
    echo '<section class="page-heading"><div><h1>' . e($title) . '</h1>';
    if ($subtitle) echo '<p>' . e($subtitle) . '</p>';
    echo '</div><div class="heading-actions">' . $actions . '</div></section>';
}

function empty_state(string $title, string $text, string $iconName = 'sparkle'): void
{
    echo '<div class="empty-state"><span class="empty-icon">' . icon($iconName) . '</span><h3>' . e($title) . '</h3><p>' . e($text) . '</p></div>';
}
