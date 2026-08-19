<?php
declare(strict_types=1);

require_once __DIR__ . '/bootstrap.php';
session_start();
require_once __DIR__ . '/functions.php';

$user = current_user();
$isAdmin = $user !== null && (($user['role'] ?? '') === 'admin');

if (!$isAdmin) {
    flash('شما اجازه دسترسی به این بخش را ندارید.', 'error');
    header('Location: index.php');
    exit;
}

$comments = all_comments();

$flash = flash();
?>
<!doctype html>
<html lang="fa" dir="rtl" data-theme="light">

<head>
    <meta charset="utf-8">
    <script>
        (function () {
            try {
                var saved = localStorage.getItem('theme');
                var theme = (saved === 'dark' || saved === 'light')
                    ? saved
                    : ((window.matchMedia && window.matchMedia('(prefers-color-scheme: dark)').matches) ? 'dark' : 'light');
                document.documentElement.setAttribute('data-theme', theme);
            } catch (e) {}
        })();
    </script>
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>نظرات و پیشنهادات</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Vazirmatn:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="icon" type="image/png" href="assets/favicon.png">
    <link rel="stylesheet" href="assets/style.css">
    <link rel="stylesheet" href="assets/toast.css">
</head>

<body>
    <header class="site-header">
        <button type="button" id="theme_toggle" class="theme-toggle" title="تغییر تم روشن/تاریک" aria-label="تغییر تم روشن و تاریک">
            <svg class="icon-sun" width="20" height="20" viewBox="0 0 24 24" fill="none" xmlns="http://www.w3.org/2000/svg">
                <circle cx="12" cy="12" r="4.5" stroke="currentColor" stroke-width="2"/>
                <path d="M12 2.5V4.5M12 19.5V21.5M4.5 12H2.5M21.5 12H19.5M5.6 5.6L4.2 4.2M19.8 19.8L18.4 18.4M18.4 5.6L19.8 4.2M4.2 19.8L5.6 18.4" stroke="currentColor" stroke-width="2" stroke-linecap="round"/>
            </svg>
            <svg class="icon-moon" width="20" height="20" viewBox="0 0 24 24" fill="none" xmlns="http://www.w3.org/2000/svg">
                <path d="M20.5 14.2C19.3 14.8 17.9 15.1 16.5 15.1C11.8 15.1 8 11.3 8 6.6C8 5.1 8.4 3.7 9 2.5C5.3 3.6 2.6 7 2.6 11.1C2.6 16.1 6.7 20.2 11.7 20.2C15.7 20.2 19.1 17.6 20.3 14C20.4 14.1 20.4 14.2 20.5 14.2Z"
                    stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/>
            </svg>
        </button>
        <div class="site-header-inner">
            <h1>نظرات و پیشنهادات کاربران</h1>
        </div>
    </header>

    <main class="page">
        <div class="table-actions">
            <div class="user-badge">
                <span class="user-avatar"><?= h(mb_substr($user['full_name'], 0, 1)) ?></span>
                <span class="user-name"><?= h($user['full_name']) ?></span>
                <a href="logout.php" class="user-logout" title="خروج">
                    <svg width="16" height="16" viewBox="0 0 24 24" fill="none" xmlns="http://www.w3.org/2000/svg">
                        <path d="M9 21H5C4.46957 21 3.96086 20.7893 3.58579 20.4142C3.21071 20.0391 3 19.5304 3 19V5C3 4.46957 3.21071 3.96086 3.58579 3.58579C3.96086 3.21071 4.46957 3 5 3H9" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/>
                        <path d="M16 17L21 12L16 7" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/>
                        <path d="M21 12H9" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/>
                    </svg>
                </a>
            </div>
            <a href="index.php" class="login-btn">
                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" xmlns="http://www.w3.org/2000/svg">
                    <path d="M19 12H5" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/>
                    <path d="M12 19L5 12L12 5" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/>
                </svg>
                <span>بازگشت به تقویم رزرو</span>
            </a>
        </div>

        <p class="log-note">
            این صفحه فقط برای ادمین قابل مشاهده است و تمام نظرات و پیشنهاداتی را که کاربران از پایین صفحه اصلی
            ثبت کرده‌اند نشان می‌دهد؛ هیچ نظری برای سایر کاربران عادی نمایش داده نمی‌شود و همه چیز در پایگاه‌داده
            نگهداری می‌شود.
        </p>

        <section class="calendar-panel log-panel">
            <?php if (!$comments): ?>
                <p class="admin-panel-empty log-empty">هنوز هیچ نظر یا پیشنهادی ثبت نشده است.</p>
            <?php else: ?>
                <table class="calendar-table log-table comments-table">
                    <thead>
                        <tr>
                            <th>زمان</th>
                            <th>کاربر</th>
                            <th>متن نظر / پیشنهاد</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($comments as $comment): ?>
                            <?php
                            $createdAt = DateTimeImmutable::createFromFormat('Y-m-d H:i:s', $comment['created_at']);
                            ?>
                            <tr>
                                <td class="log-time"><?= $createdAt ? h(display_datetime($createdAt)) : h($comment['created_at']) ?></td>
                                <td class="log-actor">
                                    <span class="log-actor-name"><?= h($comment['user_full_name']) ?></span>
                                </td>
                                <td class="log-desc comment-content"><?= nl2br(h($comment['content'])) ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            <?php endif; ?>
        </section>
    </main>

    <script src="assets/toast.js"></script>
    <script src="assets/theme.js"></script>
    <?php if ($flash): ?>
        <script>
            showToast(<?= json_encode($flash['message'], JSON_UNESCAPED_UNICODE) ?>, <?= json_encode($flash['type']) ?>);
        </script>
    <?php endif; ?>
</body>

</html>
