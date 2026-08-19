<?php
declare(strict_types=1);

require_once __DIR__ . '/bootstrap.php';
session_start();
require_once __DIR__ . '/functions.php';

$user = current_user();
$calendars = build_jalali_calendars(3);
$todayDisplay = display_today();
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
    <title>نمای تقویم | سیستم رزرو اتاق جلسات</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Vazirmatn:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="icon" type="image/png" href="assets/favicon.png">
    <link rel="stylesheet" href="assets/style.css">
    <link rel="stylesheet" href="assets/calendar-overview.css">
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
            <h1>سیستم رزرو اتاق جلسات</h1>
            <p class="site-header-sub">نمای سه‌ماهه تقویم سازمانی — تاریخ را بررسی کنید و وارد جدول رزرو شوید</p>
        </div>
    </header>

    <main class="page calendar-overview-page">
        <div class="table-actions">
            <?php if ($user): ?>
                <a href="index.php" class="profile-btn" title="جدول رزرو" aria-label="رفتن به جدول رزرو">
                    <svg width="18" height="18" viewBox="0 0 24 24" fill="none" xmlns="http://www.w3.org/2000/svg">
                        <rect x="3" y="4" width="18" height="17" rx="2" stroke="currentColor" stroke-width="2"/>
                        <path d="M3 9H21" stroke="currentColor" stroke-width="2" stroke-linecap="round"/>
                        <path d="M8 2V6M16 2V6" stroke="currentColor" stroke-width="2" stroke-linecap="round"/>
                        <path d="M8 13H10M14 13H16M8 17H10M14 17H16" stroke="currentColor" stroke-width="2" stroke-linecap="round"/>
                    </svg>
                </a>
                <div class="user-badge">
                    <a href="profile.php" class="user-avatar user-avatar-link" title="پروفایل کاربری" aria-label="پروفایل کاربری">
                        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" xmlns="http://www.w3.org/2000/svg">
                            <circle cx="12" cy="8" r="4" stroke="currentColor" stroke-width="2"/>
                            <path d="M4 20C4 16.6863 7.58172 14 12 14C16.4183 14 20 16.6863 20 20" stroke="currentColor" stroke-width="2" stroke-linecap="round"/>
                        </svg>
                    </a>
                    <span class="user-name"><?= h($user['full_name']) ?></span>
                    <a href="logout.php" class="user-logout" title="خروج">
                        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" xmlns="http://www.w3.org/2000/svg">
                            <path d="M9 21H5C4.46957 21 3.96086 20.7893 3.58579 20.4142C3.21071 20.0391 3 19.5304 3 19V5C3 4.46957 3.21071 3.96086 3.58579 3.58579C3.96086 3.21071 4.46957 3 5 3H9" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/>
                            <path d="M16 17L21 12L16 7" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/>
                            <path d="M21 12H9" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/>
                        </svg>
                    </a>
                </div>
            <?php else: ?>
                <a href="Responsive-Login-Form-master/login.php" class="login-btn">
                    <svg width="18" height="18" viewBox="0 0 24 24" fill="none" xmlns="http://www.w3.org/2000/svg">
                        <path d="M15 3H19C19.5304 3 20.0391 3.21071 20.4142 3.58579C20.7893 3.96086 21 4.46957 21 5V19C21 19.5304 20.7893 20.0391 20.4142 20.4142C20.0391 20.7893 19.5304 21 19 21H15" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/>
                        <path d="M10 17L15 12L10 7" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/>
                        <path d="M15 12H3" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/>
                    </svg>
                    <span>ورود</span>
                </a>
                <a href="SignUp-Form/SignUp.php" class="login-btn">
                    <svg width="18" height="18" viewBox="0 0 24 24" fill="none" xmlns="http://www.w3.org/2000/svg">
                        <path d="M15 3H19C19.5304 3 20.0391 3.21071 20.4142 3.58579C20.7893 3.96086 21 4.46957 21 5V19C21 19.5304 20.7893 20.0391 20.4142 20.4142C20.0391 20.7893 19.5304 21 19 21H15" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/>
                        <path d="M10 17L15 12L10 7" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/>
                        <path d="M15 12H3" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/>
                    </svg>
                    <span>ثبت نام</span>
                </a>
            <?php endif; ?>
        </div>

        <section class="overview-toolbar">
            <span class="overview-toolbar-eyebrow">امروز</span>
            <strong class="overview-toolbar-date"><?= h($todayDisplay) ?></strong>
        </section>

        <section class="calendar-grid-3">
            <?php foreach ($calendars as $idx => $cal): ?>
                <article class="month-card<?= $idx === 0 ? ' is-current' : '' ?>">
                    <header class="month-card-head">
                        <h2>
                            <?= h($cal['month_name']) ?>
                            <span class="month-card-year"><?= h(to_persian_digits((string) $cal['jy'])) ?></span>
                        </h2>
                        <?php if ($idx === 0): ?>
                            <span class="month-card-badge">ماه جاری</span>
                        <?php endif; ?>
                    </header>

                    <div class="month-card-weekdays">
                        <span>ش</span><span>ی</span><span>د</span><span>س</span><span>چ</span><span>پ</span><span class="is-friday">ج</span>
                    </div>

                    <div class="month-card-body">
                        <?php foreach ($cal['weeks'] as $week): ?>
                            <div class="month-card-row">
                                <?php foreach ($week as $cell): ?>
                                    <?php if ($cell === null): ?>
                                        <span class="month-day is-empty" aria-hidden="true"></span>
                                    <?php else: ?>
                                        <?php
                                        $cellDate = DateTimeImmutable::createFromFormat('Y-m-d', $cell['gregorian'], new DateTimeZone('+03:30'));
                                        $cellWeekOffset = week_offset_for_date($cellDate);
                                        // جمعه‌ها همیشه‌خودشان قرمز نمایش داده می‌شوند؛ دور قرمز
                                        // تعطیلی رسمی فقط برای بقیه‌ی روزها اضافه می‌شود تا با
                                        // رنگ جمعه قاطی نشود.
                                        $showHolidayRing = $cell['is_holiday'] && !$cell['is_friday'];
                                        ?>
                                        <a
                                            class="month-day<?= $cell['is_today'] ? ' is-today' : '' ?><?= $cell['is_friday'] ? ' is-friday' : '' ?><?= $cell['is_thursday'] ? ' is-thursday' : '' ?><?= $showHolidayRing ? ' is-holiday' : '' ?>"
                                            href="index.php?week=<?= $cellWeekOffset ?>"
                                            title="<?= $showHolidayRing ? h($cell['holiday_label']) . ' - ' : '' ?>ورود به جدول رزرو - <?= h(display_date($cellDate)) ?>"
                                        ><?= h(to_persian_digits((string) $cell['day'])) ?></a>
                                    <?php endif; ?>
                                <?php endforeach; ?>
                            </div>
                        <?php endforeach; ?>
                    </div>
                </article>
            <?php endforeach; ?>
        </section>

        <section class="overview-cta">
            <div class="overview-cta-copy">
                <h2>آماده‌اید رزرو کنید؟</h2>
                <p>برای مشاهده بازه‌های آزاد، ثبت درخواست جدید یا مدیریت رزروهای خود، وارد جدول هفتگی رزرو شوید.</p>
            </div>
            <a href="index.php" class="enter-table-btn">
                <span>ورود به جدول رزرو</span>
                <svg width="20" height="20" viewBox="0 0 24 24" fill="none" xmlns="http://www.w3.org/2000/svg">
                    <path d="M15 5L8 12L15 19" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/>
                </svg>
            </a>
        </section>
    </main>

    <script src="assets/app.js"></script>
</body>

</html>
