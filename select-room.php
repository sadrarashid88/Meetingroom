<?php
declare(strict_types=1);

require_once __DIR__ . '/bootstrap.php';
session_start();
require_once __DIR__ . '/functions.php';

$user = current_user();

// This page is only meaningful for a freshly logged-in, non-admin user.
// No session at all -> back to login. Admins never need to pick a room
// (their room is fixed on their account), so send them straight to the
// dashboard instead of showing this page.
if ($user === null) {
    header('Location: Responsive-Login-Form-master/login.php');
    exit;
}

if (($user['role'] ?? '') === 'admin') {
    header('Location: index.php');
    exit;
}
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
    <title>انتخاب سالن جلسات</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Vazirmatn:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="icon" type="image/png" href="assets/favicon.png">
    <link rel="stylesheet" href="assets/style.css">
    <link rel="stylesheet" href="assets/select-room.css">
</head>

<body>
    <main class="room-choice-page">
        <div class="room-choice-panel">
            <h1>سالن مورد نظر خود را انتخاب کنید</h1>
            <p class="room-choice-sub">برای مشاهده و رزرو، یکی از سالن‌های زیر را انتخاب کنید</p>

            <div class="room-choice-options">
                <?php foreach (ROOMS as $roomKey => $roomName): ?>
                <a class="room-choice-card" href="index.php?room=<?= h($roomKey) ?>"
                    style="background-image: linear-gradient(rgba(15, 22, 30, 0.15), rgba(15, 22, 30, 0.65)), url('assets/rooms/<?= h($roomKey) ?>.jpg');">
                    <span class="room-choice-card-text">
                        <span class="room-choice-card-title"><?= h($roomName) ?></span>
                        <span class="room-choice-card-capacity"><?= h(ROOM_CAPACITIES[$roomKey] ?? '') ?></span>
                    </span>
                </a>
                <?php endforeach; ?>
            </div>
        </div>
    </main>
</body>
</html>
