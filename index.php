<?php
declare(strict_types=1);
require_once __DIR__ . '/includes/bootstrap.php';
require_once __DIR__ . '/includes/layout.php';
if (current_user()) redirect('dashboard.php');
$games = array_slice(game_catalog(), 0, 6, true);
render_header();
?>
<section class="landing">
  <div class="landing-copy">
    <a class="landing-brand" href="<?= e(url()) ?>"><span class="brand-mark"><?= icon('games') ?></span><span><?= e(APP_NAME) ?></span></a>
    <div class="eyebrow"><?= icon('sparkle') ?> یک دورهمی، چندین بازی</div>
    <h1>بازی کن، بخند،<br><span>دورهم باش</span></h1>
    <p>یک فضای فارسی، سبک و زیبا برای بازی‌های گروهی آنلاین؛ با اتاق خصوصی، دعوت دوستان، چت، رکورد و نقش‌های متنوع.</p>
    <div class="landing-actions" style="flex-wrap:wrap"><a class="btn btn-primary btn-lg" href="<?= e(url('login.php')) ?>">ورود به بازی <?= icon('chevron') ?></a><a class="btn btn-ghost btn-lg" href="<?= e(url('register.php')) ?>">ساخت حساب</a><a class="btn btn-soft btn-lg" href="<?= e(url('card_scores.php')) ?>">امتیازشمار حضوری</a><a class="btn btn-soft btn-lg" href="<?= e(url('board_scores.php')) ?>">بازی‌های رومیزی</a></div>
    <div class="trust-row"><span><?= icon('shield') ?> امن و خصوصی</span><span><?= icon('wifi') ?> بدون نصب</span><span><?= icon('users') ?> مناسب موبایل و دسکتاپ</span></div>
  </div>
  <div class="landing-visual">
    <img src="<?= e(asset('illustrations/hero.svg')) ?>" alt="دورهمی آنلاین">
    <div class="floating-card fc-one"><span class="dot online"></span><strong>اتاق شبانه</strong><small>۸ بازیکن آنلاین</small></div>
    <div class="floating-card fc-two"><strong>+۱۳</strong><small>بازی متنوع</small></div>
  </div>
</section>
<section class="landing-games">
  <div class="section-title"><div><span>نگاهی به بازی‌ها</span><h2>برای هر جمعی یک بازی</h2></div><a href="<?= e(url('login.php')) ?>">مشاهده همه <?= icon('chevron') ?></a></div>
  <div class="game-grid compact">
    <?php foreach ($games as $slug=>$game): ?>
      <article class="game-card color-<?= e($game['color']) ?>">
        <div class="game-icon"><img src="<?= e(asset('icons/games/'.$game['icon'].'.svg')) ?>" alt=""></div>
        <h3><?= e($game['title']) ?></h3><p><?= e($game['tagline']) ?></p>
      </article>
    <?php endforeach; ?>
  </div>
</section>
<footer class="landing-footer"><span>نسخه <?= e(fa_digits(APP_VERSION)) ?></span><span>طراحی شده برای دورهمی‌های فارسی</span></footer>
<?php render_footer(); ?>
