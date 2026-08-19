<?php
declare(strict_types=1);

require_once __DIR__ . '/bootstrap.php';
session_start();
require_once __DIR__ . '/functions.php';

$weekOffset = (int) ($_GET['week'] ?? 0);
$start = week_start($weekOffset);
$days = week_days($start);

$user = current_user();
$isAdmin = $user !== null && (($user['role'] ?? '') === 'admin');
$adminRoom = admin_room($user);
$now = new DateTimeImmutable('now', new DateTimeZone('+03:30'));
$smsFeatureEnabled = sms_feature_enabled();

// Which room's calendar is being viewed. There's no combined "all rooms"
// view — the person always looks at exactly one room's timeline, switched
// via the tabs below. Booking uses the room dropdown inside the
// reservation form (defaults to whichever room's tab is currently open).
// A room-scoped admin can't switch to the other room's tab at all — their
// view is pinned to $adminRoom regardless of what ?room= says.
$roomFilter = (string) ($_GET['room'] ?? '');
if (!isset(ROOMS[$roomFilter])) {
    $roomFilter = array_key_first(ROOMS);
}
if ($adminRoom !== null) {
    $roomFilter = $adminRoom;
}

// If the database is unreachable (or a required table/column is missing
// and couldn't self-heal — see config.php's ensure_*() guards), don't
// crash the whole page with a raw PHP error: show the calendar shell with
// empty data plus a clear error message instead, so the page still loads.
$dbError = false;
try {
    $reservations = reservations_for_week($start, $roomFilter);
    $pending = $isAdmin ? pending_reservations($roomFilter) : [];
    $pendingGroups = $isAdmin ? group_conflicting_pending($pending) : [];
    $allUsers = $isAdmin ? visible_users_for_room(all_users(), $adminRoom) : [];
    $pendingUsers = $isAdmin ? pending_users() : [];

    $weekReservationIds = [];
    foreach ($reservations as $dayReservations) {
        foreach ($dayReservations as $reservation) {
            $weekReservationIds[] = (int) $reservation['id'];
        }
    }
    $inviteesByReservation = invitees_for_reservations($weekReservationIds);
} catch (Throwable $e) {
    error_log('index.php data load error: ' . $e->getMessage());
    $dbError = true;
    $reservations = [];
    $pending = [];
    $pendingGroups = [];
    $allUsers = [];
    $pendingUsers = [];
    $inviteesByReservation = [];
}

$flash = flash();
if ($dbError) {
    $flash = ['message' => 'در حال حاضر امکان اتصال به پایگاه‌داده وجود ندارد. لطفا کمی بعد دوباره تلاش کنید.', 'type' => 'error'];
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
    <title>سیستم رزرو اتاق جلسات</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Vazirmatn:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="icon" type="image/png" href="assets/favicon.png">
    <link rel="stylesheet" href="assets/style.css">
    <link rel="stylesheet" href="assets/toast.css">
</head>

<body>
    <header class="site-header">
        <span class="site-header-bg room-bg-<?= h($roomFilter) ?>"
            style="background-image: url('assets/rooms/<?= h($roomFilter) ?>.jpg');"></span>
        <span class="site-header-overlay"></span>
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
            <h1><?= h(room_label($roomFilter)) ?></h1>
        </div>
    </header>


    <main class="page">
        <div class="table-actions">
            <?php if ($user): ?>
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

        <nav class="room-tabs" aria-label="انتخاب سالن">
            <?php foreach (ROOMS as $roomKey => $roomName): ?>
                <?php if ($adminRoom !== null && $roomKey !== $adminRoom) { continue; } ?>
                <a href="?week=<?= $weekOffset ?>&room=<?= h($roomKey) ?>" class="room-tab<?= $roomFilter === $roomKey ? ' is-active' : '' ?>"><?= h($roomName) ?></a>
            <?php endforeach; ?>
        </nav>

        <section class="toolbar">
            <label for="current_date">تاریخ فعلی</label>
            <input id="current_date" type="text" value="<?= h(display_today()) ?>" disabled>

            <nav class="week-nav" aria-label="Week navigation">

                <a href="?week=<?= $weekOffset - 1 ?>&room=<?= h($roomFilter) ?>">هفته قبل</a>
                <a href="?week=0&room=<?= h($roomFilter) ?>">هفته جاری</a>
                <a href="?week=<?= $weekOffset + 1 ?>&room=<?= h($roomFilter) ?>">هفته بعد</a>
                <a href="calendar-overview.php">نمای تقویم</a>
            </nav>
        </section>

        <div class="dashboard-layout">
        <section class="calendar-panel">
            <table class="calendar-table">
                <thead>
                    <tr>
                        <th>روز</th>
                        <th>تاریخ</th>
                        <th>ساعت رزرو (۷ تا ۱۷)</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($days as $day): ?>
                        <?php
                        $isThursday = in_array($day['day_name'], ['پنجشنبه'], true);
                        $isVacation = $isThursday || $day['is_holiday'];
                        $blockReason = $day['block_reason'] ?? null;
                        $dayReservations = $reservations[$day['mysql_date']] ?? [];
                        $locked = !$user;
                        $isPastDay = $day['mysql_date'] < $now->format('Y-m-d');
                        ?>
                        <tr class="<?= $isVacation ? 'vacation-row' : '' ?>" title="<?= $day['is_holiday'] ? h($day['holiday_label']) : '' ?>">
                            <td class="day-name<?= $isVacation ? ' vacation-day' : '' ?>">
                                <?= h($day['day_name']) ?></td>
                            <td><?= h($day['display_date']) ?></td>
                            <td class="timeline-cell">
                                <?php if ($blockReason !== null): ?>
                                    <div class="holiday-reason"><?= h($blockReason) ?></div>
                                <?php else: ?>
                                <div class="timeline" data-date="<?= h($day['mysql_date']) ?>"
                                    data-display-date="<?= h($day['display_date']) ?>" data-day="<?= h($day['day_name']) ?>"
                                    data-locked="<?= $locked ? '1' : '0' ?>" data-past="<?= $isPastDay ? '1' : '0' ?>">
                                    <?php $hourMarksList = hour_marks(); $hourMarksCount = count($hourMarksList); ?>
                                    <?php foreach ($hourMarksList as $markIndex => $mark): ?>
                                        <?php
                                        $edgeClass = $markIndex === 0
                                            ? ' hour-tick-start'
                                            : ($markIndex === $hourMarksCount - 1 ? ' hour-tick-end' : '');
                                        ?>
                                        <span class="hour-tick<?= $edgeClass ?>" style="right: <?= $mark['percent'] ?>%;"><?= $mark['hour'] ?></span>
                                    <?php endforeach; ?>

                                    <?php foreach ($dayReservations as $reservation): ?>
                                        <?php
                                        $isPending = $reservation['status'] === 'pending';
                                        $ownerMatch = $user
                                            && $reservation['user_id'] !== null
                                            && (int) $reservation['user_id'] === (int) $user['id'];

                                        // Someone else's pending request stays off the shared timeline
                                        // until the admin approves it.
                                        if ($isPending && !$ownerMatch && !$isAdmin) {
                                            continue;
                                        }

                                        $startMinutes = time_to_minutes(substr($reservation['start_time'], 0, 5));
                                        $endMinutes = time_to_minutes(substr($reservation['end_time'], 0, 5));
                                        $leftPercent = round((($startMinutes - DAY_START_MINUTES) / (DAY_END_MINUTES - DAY_START_MINUTES)) * 100, 3);
                                        $widthPercent = round((($endMinutes - $startMinutes) / (DAY_END_MINUTES - DAY_START_MINUTES)) * 100, 3);

                                        $canManage = $ownerMatch;
                                        $canCancel = $canManage || $isAdmin;
                                        $office = $reservation['office'] ?? '';
                                        $room = normalize_room($reservation['room'] ?? 'general');
                                        $roomName = room_label($room);
                                        $timeLabel = to_persian_digits(substr($reservation['start_time'], 0, 5))
                                            . ' - ' . to_persian_digits(substr($reservation['end_time'], 0, 5));
                                        $statusClass = $isPending ? 'pending' : 'approved';

                                        $reservationEndDateTime = DateTimeImmutable::createFromFormat(
                                            'Y-m-d H:i',
                                            $reservation['reservation_date'] . ' ' . substr($reservation['end_time'], 0, 5),
                                            new DateTimeZone('+03:30')
                                        );
                                        $isEnded = $reservationEndDateTime !== false && $reservationEndDateTime < $now;

                                        // A private reservation hides its title/reserver/office/
                                        // invitees from everyone except the admin and the person
                                        // who booked it — everyone else only sees the time slot
                                        // and the word "رزرو شده" on both the bar and its tooltip.
                                        $isPrivate = !empty($reservation['is_private']);
                                        $canViewDetails = $isAdmin || $ownerMatch || !$isPrivate;
                                        $reservationInvitees = $inviteesByReservation[(int) $reservation['id']] ?? [];

                                        if ($canViewDetails) {
                                            $nameWithOffice = $reservation['user_full_name'] . ($office !== '' ? ' - ' . $office : '');
                                            $tooltip = $reservation['description'] . ' (' . $nameWithOffice . ', ' . $timeLabel . ', ' . $roomName . ')'
                                                . ($isPending ? ' - در انتظار تایید' : '');
                                            $barLabel = $reservation['description'] . ($isPending ? ' (در انتظار تایید)' : '');
                                        } else {
                                            $nameWithOffice = '';
                                            $tooltip = 'رزرو شده' . ' (' . $timeLabel . ', ' . $roomName . ')';
                                            $barLabel = 'رزرو شده';
                                            $reservationInvitees = [];
                                        }
                                        ?>
                                        <div class="reservation-bar <?= $statusClass ?> room-<?= h($room) ?><?= $canManage ? ' own' : ($canCancel ? ' cancelable' : '') ?><?= $isEnded ? ' ended' : '' ?>"
                                            style="right: <?= $leftPercent ?>%; width: <?= $widthPercent ?>%;"
                                            data-reservation-id="<?= h((string) $reservation['id']) ?>"
                                            data-start="<?= h(substr($reservation['start_time'], 0, 5)) ?>"
                                            data-end="<?= h(substr($reservation['end_time'], 0, 5)) ?>"
                                            data-description="<?= $canViewDetails ? h($reservation['description']) : '' ?>"
                                            data-agenda="<?= $canViewDetails ? h($reservation['agenda'] ?? '') : '' ?>"
                                            data-committee="<?= $canViewDetails ? h($reservation['committee'] ?? '') : '' ?>"
                                            data-name="<?= $canViewDetails ? h($reservation['user_full_name']) : '' ?>"
                                            data-office="<?= $canViewDetails ? h($office) : '' ?>"
                                            data-room="<?= h($room) ?>"
                                            data-private="<?= $isPrivate ? '1' : '0' ?>"
                                            data-notify-sms="<?= !empty($reservation['notify_sms']) ? '1' : '0' ?>"
                                            data-details-hidden="<?= $canViewDetails ? '0' : '1' ?>"
                                            data-invitees="<?= h(json_encode($reservationInvitees, JSON_UNESCAPED_UNICODE)) ?>"
                                            data-can-manage="<?= $canManage ? '1' : '0' ?>"
                                            data-can-cancel="<?= $canCancel ? '1' : '0' ?>"
                                            data-tooltip="<?= h($tooltip) ?>"
                                            title="<?= h($tooltip) ?>">
                                            <span class="reservation-bar-label">
                                                <?= h($barLabel) ?>
                                                <?php if ($isEnded): ?>
                                                    <span class="reservation-bar-ended">جلسه به اتمام رسیده</span>
                                                <?php endif; ?>
                                            </span>
                                        </div>
                                    <?php endforeach; ?>
                                </div>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </section>

        <?php if ($isAdmin): ?>
            <aside class="admin-panel">
                <h2>درخواست‌های رزرو</h2>
                <?php if (!$pending): ?>
                    <p class="admin-panel-empty">درخواست در انتظار تاییدی وجود ندارد.</p>
                <?php else: ?>
                    <div class="admin-panel-groups">
                        <?php foreach ($pendingGroups as $group): ?>
                            <?php $hasConflict = count($group) > 1; ?>
                            <div class="admin-panel-group<?= $hasConflict ? ' has-conflict' : '' ?>">
                                <?php if ($hasConflict): ?>
                                    <p class="admin-panel-group-label">
                                        <?= h((string) count($group)) ?> نفر برای این بازه درخواست داده‌اند —
                                        یکی را تایید کنید تا بقیه خودکار رد شوند
                                    </p>
                                <?php endif; ?>
                                <ul class="admin-panel-list">
                                    <?php foreach ($group as $request): ?>
                                        <?php
                                        $reqDate = DateTimeImmutable::createFromFormat('Y-m-d', $request['reservation_date']);
                                        $reqStart = substr($request['start_time'], 0, 5);
                                        $reqEnd = substr($request['end_time'], 0, 5);
                                        $reqTimeLabel = to_persian_digits($reqStart) . ' - ' . to_persian_digits($reqEnd);
                                        ?>
                                        <li class="admin-panel-item">
                                            <div class="admin-panel-item-header">
                                                <span class="admin-panel-item-date"><?= $reqDate ? h(display_date($reqDate)) : h($request['reservation_date']) ?></span>
                                                <span class="admin-panel-item-time"><?= h($reqTimeLabel) ?></span>
                                            </div>
                                            <p class="admin-panel-item-desc"><?= h($request['description']) ?></p>
                                            <p class="admin-panel-item-user">
                                                <?= h($request['user_full_name']) ?><?php if (!empty($request['office'])): ?>
                                                    <span class="admin-panel-item-office"><?= h($request['office']) ?></span>
                                                <?php endif; ?>
                                            </p>
                                            <form method="post" action="reservation_action.php" class="admin-request-form">
                                                <input type="hidden" name="reservation_id" value="<?= h((string) $request['id']) ?>">
                                                <input type="hidden" name="week" value="<?= $weekOffset ?>">
                                                <input type="hidden" name="room_filter" value="<?= h($roomFilter) ?>">

                                                <div class="admin-approve-time-row">
                                                    <label>
                                                        <span>از</span>
                                                        <select name="start_time" title="می‌توانید قبل از تایید ساعت شروع را تغییر دهید">
                                                            <?php foreach (time_options() as $value => $label): ?>
                                                                <option value="<?= h($value) ?>" <?= $value === $reqStart ? 'selected' : '' ?>><?= h($label) ?></option>
                                                            <?php endforeach; ?>
                                                        </select>
                                                    </label>
                                                    <label>
                                                        <span>تا</span>
                                                        <select name="end_time" title="می‌توانید قبل از تایید ساعت پایان را تغییر دهید">
                                                            <?php foreach (time_options() as $value => $label): ?>
                                                                <option value="<?= h($value) ?>" <?= $value === $reqEnd ? 'selected' : '' ?>><?= h($label) ?></option>
                                                            <?php endforeach; ?>
                                                        </select>
                                                    </label>
                                                </div>

                                                <div class="admin-panel-item-actions">
                                                    <button type="submit" name="action" value="approve" class="approve-btn"><?= $hasConflict ? 'انتخاب و تایید' : 'تایید' ?></button>
                                                    <button type="submit" name="action" value="cancel" class="danger-btn">لغو</button>
                                                </div>
                                            </form>
                                        </li>
                                    <?php endforeach; ?>
                                </ul>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>

                <h2 class="admin-panel-secondary-heading">درخواست‌های ثبت‌نام</h2>
                <?php if (!$pendingUsers): ?>
                    <p class="admin-panel-empty">درخواست ثبت‌نام در انتظار تاییدی وجود ندارد.</p>
                <?php else: ?>
                    <ul class="admin-panel-list">
                        <?php foreach ($pendingUsers as $pendingUser): ?>
                            <li class="admin-panel-item">
                                <p class="admin-panel-item-user"><?= h($pendingUser['username']) ?></p>
                                <div class="admin-panel-item-actions">
                                    <form method="post" action="user_action.php" class="approve-signup-form">
                                        <input type="hidden" name="action" value="approve_signup">
                                        <input type="hidden" name="user_id" value="<?= h((string) $pendingUser['id']) ?>">
                                        <button type="submit" class="approve-btn">تایید</button>
                                    </form>
                                    <form method="post" action="user_action.php" class="reject-signup-form">
                                        <input type="hidden" name="action" value="reject_signup">
                                        <input type="hidden" name="user_id" value="<?= h((string) $pendingUser['id']) ?>">
                                        <button type="submit" class="danger-btn">رد</button>
                                    </form>
                                </div>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                <?php endif; ?>
            </aside>
        <?php endif; ?>
        </div>

        <section class="comments-panel" id="comments">
            <div class="comments-panel-heading">
                <svg width="20" height="20" viewBox="0 0 24 24" fill="none" xmlns="http://www.w3.org/2000/svg">
                    <path d="M21 11.5C21.0034 12.8199 20.6951 14.1219 20.1 15.3C19.3944 16.7118 18.3097 17.8992 16.9674 18.7293C15.6251 19.5594 14.0782 19.9994 12.5 20C11.1801 20.0035 9.87812 19.6951 8.7 19.1L3 21L4.9 15.3C4.30493 14.1219 3.99656 12.8199 4 11.5C4.00061 9.92176 4.44061 8.37485 5.27072 7.03258C6.10083 5.6903 7.28825 4.6056 8.7 3.90003C9.87812 3.30496 11.1801 2.99659 12.5 3.00003H13C15.0843 3.11502 17.053 3.99479 18.5291 5.47089C20.0052 6.94699 20.885 8.91568 21 11V11.5Z"
                        stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" />
                </svg>
                <h2>نظر یا پیشنهاد شما</h2>
            </div>

            <?php if ($user): ?>
                <p class="comments-panel-hint">نظر شما مستقیم برای مدیر سیستم ارسال می‌شود و برای سایر کاربران نمایش
                    داده نمی‌شود.</p>
                <form method="post" action="comment_action.php" class="comment-form">
                    <input type="hidden" name="week" value="<?= $weekOffset ?>">
                    <textarea name="content" id="comment_content" rows="4" maxlength="500"
                        placeholder="نظر یا پیشنهاد خود را اینجا بنویسید..." required></textarea>
                    <div class="comment-form-actions">
                        <span class="comment-form-hint">حداکثر ۵۰۰ کاراکتر</span>
                        <button type="submit" class="comment-submit-btn">
                            <span>ارسال نظر</span>
                            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" xmlns="http://www.w3.org/2000/svg">
                                <path d="M12 19V5M12 5L5 12M12 5L19 12" stroke="currentColor" stroke-width="2"
                                    stroke-linecap="round" stroke-linejoin="round" />
                            </svg>
                        </button>
                    </div>
                </form>
            <?php else: ?>
                <p class="comments-panel-hint">برای ثبت نظر یا پیشنهاد ابتدا باید
                    <a href="Responsive-Login-Form-master/login.php">وارد سیستم شوید</a>.
                </p>
            <?php endif; ?>
        </section>
    </main>

    <div class="modal-backdrop" id="reservation_modal" hidden>
        <div class="modal" role="dialog" aria-modal="true" aria-labelledby="modal_title">
            <h2 id="modal_title">رزرو اتاق جلسات</h2>
            <p id="modal_slot_info" class="modal-info"></p>
            <p id="modal_private_note" class="modal-info modal-private-note" hidden>این رزرو خصوصی است؛ جزئیات آن فقط برای ادمین و جلسه قابل مشاهده است.</p>

            <form id="reservation_form" method="post" action="reservation_action.php">
                <input type="hidden" name="action" value="reserve">
                <input type="hidden" name="reservation_date" id="reservation_date">
                <input type="hidden" name="reservation_id" id="edit_reservation_id" value="">
                <input type="hidden" name="week" value="<?= $weekOffset ?>">
                    <input type="hidden" name="room_filter" value="<?= h($roomFilter) ?>">

                <div class="time-range-row">
                    <div>
                        <label for="start_time">ساعت شروع</label>
                        <select id="start_time" name="start_time">
                            <?php foreach (time_options() as $value => $label): ?>
                                <option value="<?= h($value) ?>"><?= h($label) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div>
                        <label for="end_time">ساعت پایان</label>
                        <select id="end_time" name="end_time">
                            <?php foreach (time_options() as $value => $label): ?>
                                <option value="<?= h($value) ?>"><?= h($label) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </div>

                <label for="room">سالن</label>
                <select id="room" name="room" <?= $adminRoom !== null ? 'disabled' : '' ?>>
                    <?php foreach (ROOMS as $roomKey => $roomName): ?>
                        <?php if ($adminRoom !== null && $roomKey !== $adminRoom) { continue; } ?>
                        <option value="<?= h($roomKey) ?>" <?= $roomFilter === $roomKey ? 'selected' : '' ?>><?= h($roomName) ?></option>
                    <?php endforeach; ?>
                </select>
                <?php if ($adminRoom !== null): ?>
                    <!-- disabled selects aren't submitted, so a hidden field carries the value through -->
                    <input type="hidden" name="room" value="<?= h($adminRoom) ?>">
                <?php endif; ?>

                <label for="description">عنوان جلسه</label>
                <textarea id="description" name="description" rows="3" required></textarea>

                <label for="agenda">دستور جلسه</label>
                <textarea id="agenda" name="agenda" rows="3"></textarea>

                <label for="committee">کمیته</label>
                <input id="committee" name="committee" type="text" maxlength="150" placeholder="نام کمیته">

                

                <label for="user_full_name">نام و نام خانوادگی رزرو کننده</label>
                <input readonly id="user_full_name" name="user_full_name" type="text" value="<?= h($user['full_name'] ?? '') ?>"
                >

                <label for="office">حوزه</label>
                <select id="office" name="office" required>
                    <option value="">انتخاب کنید...</option>
                    <?php foreach (OFFICES as $officeName): ?>
                        <option value="<?= h($officeName) ?>"><?= h($officeName) ?></option>
                    <?php endforeach; ?>
                </select>

                <div class="privacy-option" id="privacy_option">
                    <label class="repeat-checkbox-label">
                        <input type="checkbox" id="is_private" name="is_private" value="1">
                        <span>محرمانه (کاربران قادر به دیدن جزئیات این رزرو نیستند)</span>
                    </label>
                </div>

                <div class="invitees-option" id="invitees_option">
                    <label>افراد دعوت‌شده به جلسه</label>
                    <ul class="invitees-list" id="invitees_list"></ul>
                    <div class="invitee-add-row" id="invitee_add_row">
                        <input type="text" id="invitee_name_input" placeholder="نام و نام خانوادگی" maxlength="120"
                            list="invitee_suggestions" autocomplete="off">
                        <datalist id="invitee_suggestions"></datalist>
                        <button type="button" id="invitee_add_btn" class="secondary">افزودن</button>
                    </div>
                </div>

                <?php if ($smsFeatureEnabled): ?>
                <div class="privacy-option" id="notify_sms_option">
                    <label class="repeat-checkbox-label">
                        <input type="checkbox" id="notify_sms" name="notify_sms" value="1">
                        <span>ارسال پیامک به افراد دعوت‌شده (فقط برای افرادی که شماره موبایل دارند)</span>
                    </label>
                </div>
                <?php endif; ?>

                <div class="repeat-option" id="repeat_option">
                    <label class="repeat-checkbox-label">
                        <input type="checkbox" id="repeat_enabled" name="repeat_enabled" value="1">
                        <span>تکرار همین ساعت در هفته‌های بعد</span>
                    </label>
                    <div class="repeat-count-row" id="repeat_count_row" hidden>
                        <label for="repeat_weeks">تعداد هفته‌ها (شامل همین هفته)</label>
                        <input type="number" id="repeat_weeks" name="repeat_weeks" min="1" max="10" value="4">
                    </div>
                </div>

                <div class="modal-actions">
                    <button type="button" class="secondary" data-close-modal>انصراف</button>
                    <button type="button" id="change_date_btn" class="secondary" hidden>تغییر تاریخ / ساعت</button>
                    <button type="submit" id="reserve_button">ذخیره رزرو</button>
                </div>
            </form>

            <form id="change_date_form" method="post" action="reservation_action.php" hidden>
                <input type="hidden" name="action" value="change_date">
                <input type="hidden" name="reservation_id" id="change_date_reservation_id">
                <input type="hidden" name="week" value="<?= $weekOffset ?>">
                    <input type="hidden" name="room_filter" value="<?= h($roomFilter) ?>">

                <p class="modal-info">فقط تاریخ و/یا ساعت این رزرو تغییر می‌کند؛ عنوان، دفتر، سالن و بقیه جزئیات همان‌طور که بود باقی می‌ماند. هرکدام را که تغییر ندهید همان مقدار قبلی ثبت می‌شود.</p>

                <label for="new_reservation_date">تاریخ جدید</label>
                <select id="new_reservation_date" name="reservation_date" required>
                    <?php foreach (reservation_date_options() as $dateOption): ?>
                        <option value="<?= h($dateOption['value']) ?>" <?= $dateOption['blocked'] ? 'disabled' : '' ?>>
                            <?= h($dateOption['label']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>

                <div class="time-range-row">
                    <div>
                        <label for="change_start_time">ساعت شروع</label>
                        <select id="change_start_time" name="start_time">
                            <?php foreach (time_options() as $value => $label): ?>
                                <option value="<?= h($value) ?>"><?= h($label) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div>
                        <label for="change_end_time">ساعت پایان</label>
                        <select id="change_end_time" name="end_time">
                            <?php foreach (time_options() as $value => $label): ?>
                                <option value="<?= h($value) ?>"><?= h($label) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </div>

                <div class="modal-actions">
                    <button type="button" class="secondary" id="change_date_back_btn">بازگشت</button>
                    <button type="submit">ثبت تغییرات</button>
                </div>
            </form>

            <form id="cancel_form" method="post" action="reservation_action.php" hidden>
                <input type="hidden" name="action" value="cancel">
                <input type="hidden" name="reservation_id" id="reservation_id">
                <input type="hidden" name="week" value="<?= $weekOffset ?>">
                    <input type="hidden" name="room_filter" value="<?= h($roomFilter) ?>">
                <div class="modal-actions">
                    <button type="submit" class="danger-btn">حذف این رزرو</button>
                </div>
            </form>

        </div>
    </div>

    <div class="confirm-backdrop" id="confirm_modal" hidden>
        <div class="confirm-box">
            <p id="confirm_modal_text"></p>
            <div class="confirm-actions">
                <button type="button" id="confirm_modal_yes" class="confirm-yes">تایید</button>
                <button type="button" id="confirm_modal_no" class="confirm-no">انصراف</button>
            </div>
        </div>
    </div>

    <?php if ($isAdmin): ?>
        <a href="admin_log.php" id="log_fab" class="users-fab log-fab" title="گزارش فعالیت‌ها">
            <svg width="24" height="24" viewBox="0 0 24 24" fill="none" xmlns="http://www.w3.org/2000/svg">
                <path d="M14 2H6C5.46957 2 4.96086 2.21071 4.58579 2.58579C4.21071 2.96086 4 3.46957 4 4V20C4 20.5304 4.21071 21.0391 4.58579 21.4142C4.96086 21.7893 5.46957 22 6 22H18C18.5304 22 19.0391 21.7893 19.4142 21.4142C19.7893 21.0391 20 20.5304 20 20V8L14 2Z" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/>
                <path d="M14 2V8H20" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/>
                <path d="M8 13H16" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/>
                <path d="M8 17H16" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/>
                <path d="M8 9H10" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/>
            </svg>
        </a>

        <a href="sms_settings.php" id="sms_fab" class="users-fab sms-fab" title="تنظیمات پیامک">
            <svg width="22" height="22" viewBox="0 0 24 24" fill="none" xmlns="http://www.w3.org/2000/svg">
                <path d="M18 8C18 6.4087 17.3679 4.88258 16.2426 3.75736C15.1174 2.63214 13.5913 2 12 2C10.4087 2 8.88258 2.63214 7.75736 3.75736C6.63214 4.88258 6 6.4087 6 8C6 15 3 17 3 17H21C21 17 18 15 18 8Z"
                    stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" />
                <path d="M13.73 21C13.5542 21.3031 13.3018 21.5547 12.9982 21.7295C12.6946 21.9044 12.3504 21.9965 12 21.9965C11.6496 21.9965 11.3054 21.9044 11.0018 21.7295C10.6982 21.5547 10.4458 21.3031 10.27 21"
                    stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" />
            </svg>
        </a>

        <a href="admin_comments.php" id="comments_fab" class="users-fab comments-fab" title="نظرات و پیشنهادات">
            <svg width="22" height="22" viewBox="0 0 24 24" fill="none" xmlns="http://www.w3.org/2000/svg">
                <path d="M21 11.5C21.0034 12.8199 20.6951 14.1219 20.1 15.3C19.3944 16.7118 18.3097 17.8992 16.9674 18.7293C15.6251 19.5594 14.0782 19.9994 12.5 20C11.1801 20.0035 9.87812 19.6951 8.7 19.1L3 21L4.9 15.3C4.30493 14.1219 3.99656 12.8199 4 11.5C4.00061 9.92176 4.44061 8.37485 5.27072 7.03258C6.10083 5.6903 7.28825 4.6056 8.7 3.90003C9.87812 3.30496 11.1801 2.99659 12.5 3.00003H13C15.0843 3.11502 17.053 3.99479 18.5291 5.47089C20.0052 6.94699 20.885 8.91568 21 11V11.5Z"
                    stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" />
            </svg>
        </a>

        <button type="button" id="users_fab" class="users-fab" title="مدیریت کاربران" aria-haspopup="dialog"
            aria-controls="users_modal">
            <svg width="24" height="24" viewBox="0 0 24 24" fill="none" xmlns="http://www.w3.org/2000/svg">
                <path d="M17 21V19C17 17.9391 16.5786 16.9217 15.8284 16.1716C15.0783 15.4214 14.0609 15 13 15H5C3.93913 15 2.92172 15.4214 2.17157 16.1716C1.42143 16.9217 1 17.9391 1 19V21"
                    stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" />
                <path d="M9 11C11.2091 11 13 9.20914 13 7C13 4.79086 11.2091 3 9 3C6.79086 3 5 4.79086 5 7C5 9.20914 6.79086 11 9 11Z"
                    stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" />
                <path d="M23 21V19C22.9993 18.1137 22.7044 17.2528 22.1614 16.5523C21.6184 15.8519 20.8581 15.3516 20 15.13"
                    stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" />
                <path d="M16 3.13C16.8604 3.35031 17.623 3.85071 18.1676 4.55232C18.7122 5.25392 19.0078 6.11683 19.0078 7.005C19.0078 7.89317 18.7122 8.75608 18.1676 9.45768C17.623 10.1593 16.8604 10.6597 16 10.88"
                    stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" />
            </svg>
        </button>

        <div class="modal-backdrop" id="users_modal" hidden>
            <div class="modal users-modal" role="dialog" aria-modal="true" aria-labelledby="users_modal_title">
                <button type="button" class="modal-close" data-close-users-modal aria-label="بستن">&times;</button>
                <h2 id="users_modal_title">مدیریت کاربران</h2>
                <p class="modal-info">کاربران ثبت‌نام‌شده را می‌توانید به ادمین ارتقا دهید یا برای همیشه حذف کنید.
                    هنگام ارتقا باید مشخص کنید کاربر مدیریت کدام سالن را بر عهده بگیرد؛ از آن پس، آن ادمین فقط به
                    همان سالن دسترسی خواهد داشت.</p>

                <?php if (!$allUsers): ?>
                    <p class="admin-panel-empty">هیچ کاربری ثبت‌نام نکرده است.</p>
                <?php else: ?>
                    <ul class="users-list">
                        <?php foreach ($allUsers as $u): ?>
                            <?php $isSelf = $user['id'] !== null && (int) $u['id'] === (int) $user['id']; ?>
                            <li class="users-list-item">
                                <div class="users-list-item-info">
                                    <span class="users-list-item-name"><?= h($u['username']) ?></span>
                                    <span
                                        class="users-list-item-role<?= $u['role'] === 'admin' ? ' is-admin' : '' ?>"><?= h(role_label($u['role'])) ?><?= $u['role'] === 'admin' && admin_room_label($u['room'] ?? null) !== '' ? ' - ' . h(admin_room_label($u['room'])) : '' ?></span>
                                    <?php if ($u['status'] === 'rejected'): ?>
                                        <span class="users-list-item-role is-rejected"><?= h(user_status_label($u['status'])) ?></span>
                                    <?php endif; ?>
                                </div>
                                <?php if ($isSelf): ?>
                                    <span class="users-list-item-self">حساب شما</span>
                                <?php else: ?>
                                    <div class="users-list-item-actions">
                                        <?php if ($u['status'] === 'rejected'): ?>
                                            <!-- rejected sign-ups can only be deleted, not promoted -->
                                        <?php elseif ($u['role'] !== 'admin'): ?>
                                            <form method="post" action="user_action.php" class="promote-form">
                                                <input type="hidden" name="action" value="promote">
                                                <input type="hidden" name="user_id" value="<?= h((string) $u['id']) ?>">
                                                <?php if ($adminRoom !== null): ?>
                                                    <input type="hidden" name="room" value="<?= h($adminRoom) ?>">
                                                <?php else: ?>
                                                    <select name="room" required>
                                                        <option value="">سالن...</option>
                                                        <?php foreach (ROOMS as $roomKey => $roomName): ?>
                                                            <option value="<?= h($roomKey) ?>"><?= h($roomName) ?></option>
                                                        <?php endforeach; ?>
                                                    </select>
                                                <?php endif; ?>
                                                <button type="submit" class="approve-btn">ارتقا به ادمین</button>
                                            </form>
                                        <?php else: ?>
                                            <form method="post" action="user_action.php" class="demote-form">
                                                <input type="hidden" name="action" value="demote">
                                                <input type="hidden" name="user_id" value="<?= h((string) $u['id']) ?>">
                                                <button type="submit" class="secondary">لغو ادمین</button>
                                            </form>
                                        <?php endif; ?>
                                        <form method="post" action="user_action.php" class="user-delete-form">
                                            <input type="hidden" name="action" value="delete">
                                            <input type="hidden" name="user_id" value="<?= h((string) $u['id']) ?>">
                                            <button type="submit" class="danger-btn">حذف</button>
                                        </form>
                                    </div>
                                <?php endif; ?>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                <?php endif; ?>
            </div>
        </div>
    <?php endif; ?>

    <script src="assets/toast.js"></script>
    <script>window.SERVER_TODAY_DATE = <?= json_encode($now->format('Y-m-d')) ?>;</script>
    <script>window.IS_ADMIN = <?= $isAdmin ? 'true' : 'false' ?>;</script>
    <script src="assets/app.js"></script>
    <?php if ($flash): ?>
        <script>
            showToast(<?= json_encode($flash['message'], JSON_UNESCAPED_UNICODE) ?>, <?= json_encode($flash['type']) ?>);
        </script>
    <?php endif; ?>
</body>

</html>
