<?php
declare(strict_types=1);

require_once __DIR__ . '/bootstrap.php';
session_start();
require_once __DIR__ . '/functions.php';

$user = current_user();

if ($user === null) {
    header('Location: Responsive-Login-Form-master/login.php');
    exit;
}

$roleLabel   = role_label($user['role'] ?? 'user');
$roomLabel   = isset($user['room']) && $user['room'] ? room_label($user['room']) : '—';
$avatarChar  = mb_substr($user['full_name'], 0, 1);
$photoB64    = $user['photo'] ?? null;
$photoSrc    = $photoB64 ? 'data:image/jpeg;base64,' . $photoB64 : null;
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
    <title>پروفایل کاربری | سیستم رزرو اتاق جلسات</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Vazirmatn:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="icon" type="image/png" href="assets/favicon.png">
    <link rel="stylesheet" href="assets/style.css">
    <style>
        .profile-page {
            max-width: 520px;
            margin: 40px auto;
            padding: 0 16px 60px;
        }

        .profile-card {
            background: var(--panel);
            border: 1px solid var(--border);
            border-radius: 18px;
            overflow: hidden;
            box-shadow: 0 4px 24px rgba(0,0,0,.07);
        }

        .profile-card-header {
            background: linear-gradient(135deg, var(--accent), var(--accent-dark));
            padding: 36px 32px 28px;
            display: flex;
            flex-direction: column;
            align-items: center;
            gap: 14px;
            text-align: center;
        }

        .profile-big-avatar {
            width: 80px;
            height: 80px;
            border-radius: 50%;
            background: rgba(255,255,255,0.22);
            border: 3px solid rgba(255,255,255,0.55);
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 32px;
            font-weight: 800;
            color: #fff;
            overflow: hidden;
        }

        .profile-big-avatar--photo {
            background: none;
            padding: 0;
        }

        .profile-big-avatar img {
            width: 100%;
            height: 100%;
            object-fit: cover;
            border-radius: 50%;
        }

        .profile-card-name {
            font-size: 20px;
            font-weight: 700;
            color: #fff;
            margin: 0;
        }

        .profile-card-role {
            font-size: 13px;
            font-weight: 500;
            color: rgba(255,255,255,0.82);
            background: rgba(255,255,255,0.18);
            border-radius: 999px;
            padding: 4px 14px;
        }

        .profile-card-body {
            padding: 28px 32px;
            display: flex;
            flex-direction: column;
            gap: 16px;
        }

        .profile-row {
            display: flex;
            align-items: center;
            gap: 14px;
            padding: 14px 16px;
            background: var(--surface);
            border: 1px solid var(--border);
            border-radius: 12px;
        }

        .profile-row-icon {
            flex-shrink: 0;
            width: 38px;
            height: 38px;
            border-radius: 10px;
            background: linear-gradient(135deg, var(--accent), var(--accent-dark));
            color: #fff;
            display: flex;
            align-items: center;
            justify-content: center;
        }

        .profile-row-content {
            display: flex;
            flex-direction: column;
            gap: 2px;
        }

        .profile-row-label {
            font-size: 12px;
            color: var(--text-muted);
            font-weight: 500;
        }

        .profile-row-value {
            font-size: 15px;
            font-weight: 600;
            color: var(--text);
        }

        .profile-actions {
            padding: 0 32px 28px;
            display: flex;
            gap: 10px;
        }

        .profile-back-btn {
            display: inline-flex;
            align-items: center;
            gap: 8px;
            background: linear-gradient(135deg, var(--accent), var(--accent-dark));
            color: var(--on-accent);
            padding: 10px 22px;
            border-radius: 999px;
            font-weight: 700;
            font-size: 15px;
            text-decoration: none;
            box-shadow: 0 8px 18px rgba(51, 149, 214, 0.35);
            transition: transform .2s ease, box-shadow .2s ease;
        }

        .profile-back-btn:hover {
            box-shadow: 0 10px 22px rgba(51, 149, 214, 0.45);
            transform: translateY(-1px);
        }

        .profile-logout-btn {
            display: inline-flex;
            align-items: center;
            gap: 8px;
            background: var(--surface);
            color: var(--text-muted);
            border: 1px solid var(--border);
            padding: 10px 22px;
            border-radius: 999px;
            font-weight: 600;
            font-size: 15px;
            text-decoration: none;
            transition: background .2s ease, color .2s ease, transform .2s ease;
        }

        .profile-logout-btn:hover {
            background: #fee2e2;
            color: #b91c1c;
            border-color: #fca5a5;
            transform: translateY(-1px);
        }

        .profile-page-title {
            font-size: 22px;
            font-weight: 800;
            color: var(--text);
            margin: 0 0 20px;
        }

        @media (max-width: 560px) {
            .profile-page { margin-top: 24px; }
            .profile-card-header { padding: 28px 20px 22px; }
            .profile-card-body { padding: 20px; gap: 12px; }
            .profile-actions { padding: 0 20px 22px; flex-direction: column; }
            .profile-back-btn, .profile-logout-btn { justify-content: center; }
        }
    </style>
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
            <p class="site-header-sub">پروفایل کاربری</p>
        </div>
    </header>

    <main class="profile-page">
        <h2 class="profile-page-title">اطلاعات کاربری</h2>

        <div class="profile-card">
            <div class="profile-card-header">
                <?php if ($photoSrc): ?>
                    <div class="profile-big-avatar profile-big-avatar--photo">
                        <img src="<?= h($photoSrc) ?>" alt="<?= h($user['full_name']) ?>">
                    </div>
                <?php else: ?>
                    <div class="profile-big-avatar"><?= h($avatarChar) ?></div>
                <?php endif; ?>
                <p class="profile-card-name"><?= h($user['full_name']) ?></p>
                <span class="profile-card-role"><?= h($roleLabel) ?></span>
            </div>

            <div class="profile-card-body">
                <!-- نام کاربری -->
                <div class="profile-row">
                    <div class="profile-row-icon">
                        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" xmlns="http://www.w3.org/2000/svg">
                            <circle cx="12" cy="8" r="4" stroke="currentColor" stroke-width="2"/>
                            <path d="M4 20C4 16.6863 7.58172 14 12 14C16.4183 14 20 16.6863 20 20" stroke="currentColor" stroke-width="2" stroke-linecap="round"/>
                        </svg>
                    </div>
                    <div class="profile-row-content">
                        <span class="profile-row-label">نام کاربری</span>
                        <span class="profile-row-value"><?= h($user['full_name']) ?></span>
                    </div>
                </div>

                <!-- نقش -->
                <div class="profile-row">
                    <div class="profile-row-icon">
                        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" xmlns="http://www.w3.org/2000/svg">
                            <path d="M12 2L15.09 8.26L22 9.27L17 14.14L18.18 21.02L12 17.77L5.82 21.02L7 14.14L2 9.27L8.91 8.26L12 2Z" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/>
                        </svg>
                    </div>
                    <div class="profile-row-content">
                        <span class="profile-row-label">نقش</span>
                        <span class="profile-row-value"><?= h($roleLabel) ?></span>
                    </div>
                </div>

                <!-- سالن -->
                <?php if (($user['role'] ?? '') === 'admin'): ?>
                <div class="profile-row">
                    <div class="profile-row-icon">
                        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" xmlns="http://www.w3.org/2000/svg">
                            <path d="M3 9l9-7 9 7v11a2 2 0 01-2 2H5a2 2 0 01-2-2V9z" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/>
                            <path d="M9 22V12h6v10" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/>
                        </svg>
                    </div>
                    <div class="profile-row-content">
                        <span class="profile-row-label">سالن مدیریتی</span>
                        <span class="profile-row-value"><?= h($roomLabel) ?></span>
                    </div>
                </div>
                <?php endif; ?>

                <!-- شناسه -->
                <?php if (!empty($user['id'])): ?>
                <div class="profile-row">
                    <div class="profile-row-icon">
                        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" xmlns="http://www.w3.org/2000/svg">
                            <rect x="2" y="5" width="20" height="14" rx="2" stroke="currentColor" stroke-width="2"/>
                            <path d="M16 10H16.01M8 10H8.01M12 10H12.01M16 14H16.01M8 14H8.01M12 14H12.01" stroke="currentColor" stroke-width="2" stroke-linecap="round"/>
                        </svg>
                    </div>
                    <div class="profile-row-content">
                        <span class="profile-row-label">شناسه کاربر</span>
                        <span class="profile-row-value">#<?= h((string)$user['id']) ?></span>
                    </div>
                </div>
                <?php endif; ?>
            </div>

            <div class="profile-actions">
                <a href="calendar-overview.php" class="profile-back-btn">
                    <svg width="16" height="16" viewBox="0 0 24 24" fill="none" xmlns="http://www.w3.org/2000/svg">
                        <path d="M19 12H5M5 12L12 19M5 12L12 5" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/>
                    </svg>
                    بازگشت به تقویم
                </a>
                <a href="index.php" class="profile-back-btn">
                    <svg width="16" height="16" viewBox="0 0 24 24" fill="none" xmlns="http://www.w3.org/2000/svg">
                        <path d="M19 12H5M5 12L12 19M5 12L12 5" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/>
                    </svg>
                    بازگشت به جدول
                </a>
                <a href="logout.php" class="profile-logout-btn">
                    <svg width="16" height="16" viewBox="0 0 24 24" fill="none" xmlns="http://www.w3.org/2000/svg">
                        <path d="M9 21H5C4.46957 21 3.96086 20.7893 3.58579 20.4142C3.21071 20.0391 3 19.5304 3 19V5C3 4.46957 3.21071 3.96086 3.58579 3.58579C3.96086 3.21071 4.46957 3 5 3H9" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/>
                        <path d="M16 17L21 12L16 7" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/>
                        <path d="M21 12H9" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/>
                    </svg>
                    خروج از حساب
                </a>
            </div>
        </div>
    </main>

    <script src="assets/app.js"></script>
</body>
</html>
