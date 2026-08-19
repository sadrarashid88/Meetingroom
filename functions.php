<?php
declare(strict_types=1);

require_once __DIR__ . '/config.php';

const DAY_START_MINUTES = 7 * 60;  // 07:00
const DAY_END_MINUTES = 17 * 60;   // 17:00
const SLOT_STEP_MINUTES = 30;

// The fixed list of "حوزه" (office/division) options shown in the
// reservation form's dropdown. Add or rename an entry here later and it
// updates everywhere the list is used (the form and its validation) — the
// value stored on a reservation is just the plain-text label itself.
const OFFICES = [
    'حوزه مدیر عامل',
    'حوزه منابع انسانی',
    'حوزه مالی و پشتیبانی',
    'حوزه بهره‌برداری',
    'حوزه مهندسی',
    'حوزه مشترکین',
    'حوزه برنامه ریزی',
];

// After this many wrong passwords in a row, the username gets locked out
// for LOGIN_LOCKOUT_SECONDS before it can try again.
const LOGIN_MAX_ATTEMPTS = 3;
const LOGIN_LOCKOUT_SECONDS = 15 * 60; // 15 minutes

// The two bookable rooms. Keys are what's stored in `reservations`.`room`;
// values are what's shown to people. Add a third room here later by adding
// one more entry — the rest of the app (dropdown, badges, filter tabs,
// conflict checks) reads from this list instead of hardcoding room names.
const ROOMS = [
    'general' => 'سالن اجتماعات',
    'ceo'     => 'اتاق جلسات مدیر عامل محترم',
];

// Shown under each room's name on the room-selection page.
const ROOM_CAPACITIES = [
    'general' => 'ظرفیت سالن ۴۰ تا ۸۰ نفر',
    'ceo'     => 'ظرفیت سالن ۱۵ تا ۲۰ نفر',
];

function room_label(string $room): string
{
    return ROOMS[$room] ?? $room;
}

// Normalizes any user-supplied room value to a known ROOMS key, falling
// back to 'general' for anything unrecognized (missing field, tampered
// form value, old data, etc.) instead of failing the whole request.
function normalize_room(string $room): string
{
    return isset(ROOMS[$room]) ? $room : 'general';
}

const WEEK_DAYS = [
    6 => 'شنبه',
    0 => 'یکشنبه',
    1 => 'دوشنبه',
    2 => 'سه شنبه',
    3 => 'چهارشنبه',
    4 => 'پنجشنبه',
];

function h(?string $value): string
{
    return htmlspecialchars($value ?? '', ENT_QUOTES, 'UTF-8');
}

const JALALI_MONTHS = [
    1 => 'فروردین',
    2 => 'اردیبهشت',
    3 => 'خرداد',
    4 => 'تیر',
    5 => 'مرداد',
    6 => 'شهریور',
    7 => 'مهر',
    8 => 'آبان',
    9 => 'آذر',
    10 => 'دی',
    11 => 'بهمن',
    12 => 'اسفند',
];

// ---------------------------------------------------------------------
// Offline fallback holiday lists
// ---------------------------------------------------------------------
// These two constants used to be the *only* source of holidays and
// needed a manual code change every year. They're now only a last-resort
// fallback for the (hopefully rare) case where the online source further
// below can't be reached and nothing has been cached yet — see
// online_holidays() / jalali_holiday_label().

// Official Iranian holidays that fall on the same Jalali month/day every
// year (Nowruz, and a handful of fixed national anniversaries). Keyed as
// "jm-jd" => label.
const FIXED_JALALI_HOLIDAYS = [
    '1-1'   => 'جشن نوروز',
    '1-2'   => 'عید نوروز',
    '1-3'   => 'عید نوروز',
    '1-4'   => 'عید نوروز',
    '1-12'  => 'روز جمهوری اسلامی',
    '1-13'  => 'روز طبیعت (سیزده بدر)',
    '3-14'  => 'رحلت امام خمینی (ره)',
    '3-15'  => 'قیام ۱۵ خرداد',
    '11-22' => 'پیروزی انقلاب اسلامی',
    '12-29' => 'ملی شدن صنعت نفت',
];

// Official holidays that move from year to year because they follow the
// Hijri (lunar) calendar — Eid Fetr, Eid Ghorban, Ashura, martyrdom/birth
// anniversaries of the Shia Imams and the Prophet, etc. These have to be
// looked up per Jalali year since the Hijri-to-Jalali offset shifts by
// roughly 11 days every solar year. Keyed by Jalali year => ["jm-jd" =>
// label]. Currently covers 1405 and 1406 (a rolling ~year of coverage from
// when this was written); extend with the next Jalali year's dates here
// (from the official calendar published by the Institute of Geophysics,
// University of Tehran) before the calendar overview's 3-month rolling
// window runs past what's populated — otherwise it silently stops
// red-ringing the lunar holidays (the fixed ones above keep working
// regardless).
const MOVABLE_JALALI_HOLIDAYS = [
    1405 => [
        '1-25'  => 'شهادت امام جعفر صادق (ع)',
        '3-6'   => 'عید سعید قربان',
        // 14 خرداد همان روز رحلت امام خمینی (ره) در فهرست ثابت است.
        '4-4'   => 'تاسوعای حسینی',
        '4-5'   => 'عاشورای حسینی',
        '5-13'  => 'اربعین حسینی',
        '5-21'  => 'رحلت رسول اکرم (ص) و شهادت امام حسن مجتبی (ع)',
        '5-23'  => 'شهادت امام رضا (ع)',
        '5-30'  => 'شهادت امام حسن عسکری (ع)',
        '6-8'   => 'میلاد رسول اکرم (ص) و امام جعفر صادق (ع)',
        '10-2'  => 'ولادت امام علی (ع) - روز پدر',
        '10-16' => 'مبعث رسول اکرم (ص)',
        // فروردین، مرداد و اسفند ۱۴۰۵ پرتعطیل‌ترین ماه‌ها هستند؛ اردیبهشت،
        // مهر و آذر ۱۴۰۵ تعطیلی مناسبتی ندارند (به‌جز جمعه‌ها) و عمداً در
        // این لیست نیستند. عید فطر ۱۴۰۶ زودتر از موعد، در ۱۹ و ۲۰ اسفند
        // ۱۴۰۵ می‌افتد و همان‌جا لحاظ شده:
        '12-19' => 'عید سعید فطر',
        '12-20' => 'تعطیل به مناسبت عید سعید فطر',
    ],
    // منبع: تقویم رسمی مؤسسه ژئوفیزیک دانشگاه تهران. تاریخ‌های قمری («عید
    // فطر»، «عید قربان»، «عاشورا»، «اربعین» و...) با رؤیت هلال ماه تعیین
    // می‌شوند و ممکن است در اعلام نهایی یک روز جابه‌جا شوند؛ نزدیک هر
    // مناسبت با تقویم رسمی چک کنید. مقادیر «اربعین» ۱۴۰۶ بر پایه فاصلهٔ
    // ۴۰ روزه‌ی معمول تا عاشورا محاسبه شده و تقریبی است.
    1406 => [
        '1-25'  => 'شهادت امام جعفر صادق (ع)',
        '2-27'  => 'عید سعید قربان',
        '3-4'   => 'عید سعید غدیر خم',
        // 14 و 15 خرداد همان تعطیلات ثابت رحلت امام خمینی (ره) و قیام ۱۵ خرداد‌اند.
        '3-24'  => 'تاسوعای حسینی',
        '3-25'  => 'عاشورای حسینی',
        '5-3'   => 'اربعین حسینی (تقریبی)',
    ],
];

// ---------------------------------------------------------------------
// Online holiday calendar
// ---------------------------------------------------------------------
// Holidays are pulled from holidayapi.ir (a free public mirror of the
// official calendar published by the Institute of Geophysics, University
// of Tehran / time.ir) instead of being hand-typed into this file. A
// rolling window of "today .. today + HOLIDAY_WINDOW_DAYS" is fetched and
// cached to storage/holidays_cache.json so ordinary page loads never wait
// on the network — only the (at most monthly) cache refresh does.

const HOLIDAY_API_URL_TEMPLATE = 'https://holidayapi.ir/jalali/%d/%d/%d';
const HOLIDAY_CACHE_TTL_SECONDS = 30 * 24 * 60 * 60; // refresh the online list once a month
const HOLIDAY_WINDOW_DAYS = 150; // comfortably covers the 120-day date picker and the 3-month overview, with margin for a stale cache
const HOLIDAY_FETCH_CONCURRENCY = 20; // parallel requests when warming/refreshing the cache

function holiday_cache_path(): string
{
    return __DIR__ . '/storage/holidays_cache.json';
}

// Returns the cached online holiday data as ['days' => ["jy-jm-jd" =>
// label], 'checked' => ["jy-jm-jd" => true]] for every date in the
// currently-cached window, refreshing it first if it's missing or older
// than HOLIDAY_CACHE_TTL_SECONDS. Returns null if the online source
// couldn't be reached and there is no usable cache at all (first run
// while offline) — callers fall back to the hardcoded lists above in
// that case.
function online_holidays(): ?array
{
    static $memo = null;
    if ($memo !== null) {
        return $memo === false ? null : $memo;
    }

    $path = holiday_cache_path();
    $cached = null;
    if (is_file($path)) {
        $decoded = json_decode((string) file_get_contents($path), true);
        if (is_array($decoded) && isset($decoded['days'], $decoded['checked'], $decoded['fetched_at'])) {
            $cached = $decoded;
        }
    }

    $isStale = $cached === null || (time() - (int) $cached['fetched_at']) > HOLIDAY_CACHE_TTL_SECONDS;

    if ($isStale) {
        $fresh = refresh_online_holidays();
        if ($fresh !== null) {
            return $memo = $fresh;
        }
    }

    if ($cached !== null) {
        return $memo = $cached;
    }

    $memo = false;
    return null;
}

// Re-downloads the holiday list for today .. today+HOLIDAY_WINDOW_DAYS
// from holidayapi.ir (one request per day, sent in parallel batches) and
// writes it to the cache file. Returns null — without touching the
// existing cache file — if the source can't be reached or a request in
// the window fails, so a temporary outage never wipes out a previously
// working cache or silently treats unreachable days as "not a holiday".
function refresh_online_holidays(): ?array
{
    if (!function_exists('curl_multi_init')) {
        return null; // no cURL extension; caller falls back to cache/hardcoded list
    }

    $tz = new DateTimeZone('+03:30');
    $today = new DateTimeImmutable('today', $tz);

    $queue = []; // "jy-jm-jd" => [jy, jm, jd]
    for ($i = 0; $i <= HOLIDAY_WINDOW_DAYS; $i++) {
        $date = $today->modify("+{$i} days");
        [$jy, $jm, $jd] = gregorian_to_jalali((int) $date->format('Y'), (int) $date->format('n'), (int) $date->format('j'));
        $queue[$jy . '-' . $jm . '-' . $jd] = [$jy, $jm, $jd];
    }

    $days = [];
    $checked = [];

    while (!empty($queue)) {
        $batch = array_splice($queue, 0, HOLIDAY_FETCH_CONCURRENCY);
        $multi = curl_multi_init();
        $handles = [];

        foreach ($batch as $key => [$jy, $jm, $jd]) {
            $ch = curl_init(sprintf(HOLIDAY_API_URL_TEMPLATE, $jy, $jm, $jd));
            curl_setopt_array($ch, [
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_CONNECTTIMEOUT => 3,
                CURLOPT_TIMEOUT => 5,
            ]);
            curl_multi_add_handle($multi, $ch);
            $handles[$key] = $ch;
        }

        $running = null;
        do {
            curl_multi_exec($multi, $running);
            curl_multi_select($multi);
        } while ($running > 0);

        $batchFailed = false;

        foreach ($handles as $key => $ch) {
            $body = curl_multi_getcontent($ch);
            $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
            curl_multi_remove_handle($multi, $ch);
            curl_close($ch);

            if ($batchFailed) {
                continue; // already bailing on this batch; just finish closing handles
            }

            $data = ($httpCode === 200 && $body !== false) ? json_decode($body, true) : null;
            if (!is_array($data)) {
                $batchFailed = true; // bail out on any failed/unreadable request in the window
                continue;
            }

            $checked[$key] = true;

            if (!empty($data['is_holiday'])) {
                $label = 'تعطیل رسمی';
                foreach ($data['events'] ?? [] as $event) {
                    if (!empty($event['is_holiday']) && !empty($event['description'])) {
                        $label = $event['description'];
                        break;
                    }
                }
                $days[$key] = $label;
            }
        }

        curl_multi_close($multi);

        if ($batchFailed) {
            return null;
        }
    }

    $result = ['fetched_at' => time(), 'days' => $days, 'checked' => $checked];

    $dir = dirname(holiday_cache_path());
    if (!is_dir($dir)) {
        mkdir($dir, 0777, true);
    }
    file_put_contents(holiday_cache_path(), json_encode($result, JSON_UNESCAPED_UNICODE), LOCK_EX);

    return $result;
}

// Returns the holiday label for a given Jalali date, or null if that date
// isn't an official holiday. Tries the online calendar first (trusting it
// completely for any date within its cached window, holiday or not);
// falls back to the hand-maintained FIXED/MOVABLE lists above for dates
// outside that window or if the online source is entirely unavailable.
function jalali_holiday_label(int $jy, int $jm, int $jd): ?string
{
    $key = $jy . '-' . $jm . '-' . $jd;

    $online = online_holidays();
    if ($online !== null && isset($online['checked'][$key])) {
        return $online['days'][$key] ?? null;
    }

    $fixedKey = $jm . '-' . $jd;

    if (isset(FIXED_JALALI_HOLIDAYS[$fixedKey])) {
        return FIXED_JALALI_HOLIDAYS[$fixedKey];
    }

    if (isset(MOVABLE_JALALI_HOLIDAYS[$jy][$fixedKey])) {
        return MOVABLE_JALALI_HOLIDAYS[$jy][$fixedKey];
    }

    return null;
}

// Returns the holiday label if reservations should be blocked on this date,
// or null if the date is bookable. Official holidays block booking, except
// when that holiday falls on a Thursday — Thursdays stay bookable either way.
function reservation_block_reason(DateTimeInterface $date): ?string
{
    if (WEEK_DAYS[(int) $date->format('w')] === 'پنجشنبه') {
        return null;
    }

    [$jy, $jm, $jd] = gregorian_to_jalali((int) $date->format('Y'), (int) $date->format('n'), (int) $date->format('j'));

    return jalali_holiday_label($jy, $jm, $jd);
}

function gregorian_to_jalali(int $gy, int $gm, int $gd): array
{
    $g_days_in_month = [0, 31, 59, 90, 120, 151, 181, 212, 243, 273, 304, 334];
    $gy2 = ($gm > 2) ? ($gy + 1) : $gy;

    $days = 355666
        + (365 * $gy)
        + intdiv($gy2 + 3, 4)
        - intdiv($gy2 + 99, 100)
        + intdiv($gy2 + 399, 400)
        + $gd
        + $g_days_in_month[$gm - 1];

    $jy = -1595 + (33 * intdiv($days, 12053));
    $days %= 12053;

    $jy += 4 * intdiv($days, 1461);
    $days %= 1461;

    if ($days > 365) {
        $jy += intdiv($days - 1, 365);
        $days = ($days - 1) % 365;
    }

    if ($days < 186) {
        $jm = 1 + intdiv($days, 31);
        $jd = 1 + ($days % 31);
    } else {
        $jm = 7 + intdiv($days - 186, 30);
        $jd = 1 + (($days - 186) % 30);
    }

    return [$jy, $jm, $jd];
}

function to_persian_digits(string $value): string
{
    $latin = ['0', '1', '2', '3', '4', '5', '6', '7', '8', '9'];
    $persian = ['۰', '۱', '۲', '۳', '۴', '۵', '۶', '۷', '۸', '۹'];

    return str_replace($latin, $persian, $value);
}

function display_date(DateTimeInterface $date): string
{
    [$jy, $jm, $jd] = gregorian_to_jalali((int) $date->format('Y'), (int) $date->format('n'), (int) $date->format('j'));

    return to_persian_digits(sprintf('%04d/%02d/%02d', $jy, $jm, $jd));
}

function display_today(): string
{
    $date = new DateTimeImmutable('now', new DateTimeZone('+03:30'));
    [$jy, $jm, $jd] = gregorian_to_jalali((int) $date->format('Y'), (int) $date->format('n'), (int) $date->format('j'));

    $dayName = WEEK_DAYS[(int) $date->format('w')];
    $monthName = JALALI_MONTHS[$jm];
    $formatted = sprintf('%s %d %s %d', $dayName, $jd, $monthName, $jy);

    return to_persian_digits($formatted);
}

// A Jalali-labeled list of upcoming dates for a plain <select>, used by the
// "change reservation date" shortcut so the person picks from the Persian
// calendar instead of the browser's native (Gregorian) date input. Each
// entry's value is the plain Y-m-d the backend expects; the label is the
// full Jalali day/month/year the same way display_today() formats it.
// Dates that reservation_block_reason() would reject (official holidays)
// are still listed but flagged so the UI can grey them out.
function reservation_date_options(int $days = 120): array
{
    $today = new DateTimeImmutable('today', new DateTimeZone('+03:30'));
    $options = [];

    for ($i = 0; $i < $days; $i++) {
        $date = $today->modify("+{$i} days");
        [$jy, $jm, $jd] = gregorian_to_jalali((int) $date->format('Y'), (int) $date->format('n'), (int) $date->format('j'));
        $dayName = WEEK_DAYS[(int) $date->format('w')];
        $monthName = JALALI_MONTHS[$jm];
        $blockReason = reservation_block_reason($date);

        $options[] = [
            'value' => $date->format('Y-m-d'),
            'label' => to_persian_digits(sprintf('%s %d %s %d', $dayName, $jd, $monthName, $jy))
                . ($blockReason !== null ? ' (' . $blockReason . ')' : ''),
            'blocked' => $blockReason !== null,
        ];
    }

    return $options;
}

function current_user(): ?array
{
    if (empty($_SESSION['user'])) {
        return null;
    }

    return $_SESSION['user'];
}

// The single room an admin is scoped to manage, or null if $user isn't a
// room-scoped admin (not an admin at all, or an admin with no room set —
// which shouldn't normally happen once ensure_users_room_column()/
// migrate_v12 has run, but is treated as "no access" rather than "access
// to everything" so a misconfigured row fails closed instead of open).
function admin_room(?array $user): ?string
{
    if ($user === null || ($user['role'] ?? '') !== 'admin') {
        return null;
    }

    $room = $user['room'] ?? null;

    return isset(ROOMS[$room]) ? $room : null;
}

const USER_ROLE_LABELS = [
    'user'  => 'کاربر',
    'admin' => 'ادمین',
];

function role_label(string $role): string
{
    return USER_ROLE_LABELS[$role] ?? $role;
}

// Label for the room shown next to an admin in the user-management list.
// Unlike room_label(), this can legitimately be "no room" — a $room of
// null/empty (not yet assigned, or the account isn't an admin) shows
// nothing rather than falling back to a room name.
function admin_room_label(?string $room): string
{
    return $room !== null && isset(ROOMS[$room]) ? room_label($room) : '';
}

const USER_STATUS_LABELS = [
    'pending'  => 'در انتظار تایید',
    'approved' => 'تایید شده',
    'rejected' => 'رد شده',
];

function user_status_label(string $status): string
{
    return USER_STATUS_LABELS[$status] ?? $status;
}

const ACTIVITY_ACTION_LABELS = [
    'reservation_create'      => 'ثبت رزرو',
    'reservation_edit'        => 'ویرایش رزرو',
    'reservation_approve'     => 'تایید رزرو',
    'reservation_auto_reject' => 'رد خودکار رزرو',
    'reservation_cancel'      => 'حذف رزرو',
    'reservation_reject'      => 'رد درخواست رزرو',
    'comment_create'          => 'ثبت نظر',
    'user_promote'            => 'ارتقا به ادمین',
    'user_demote'             => 'لغو ادمین',
    'user_delete'             => 'حذف کاربر',
    'user_approve_signup'     => 'تایید ثبت‌نام کاربر',
    'user_reject_signup'      => 'رد ثبت‌نام کاربر',
    'auth_login'              => 'ورود به سیستم',
    'auth_signup'             => 'ثبت نام',
    'auth_logout'             => 'خروج از سیستم',
];

function activity_action_label(string $actionType): string
{
    return ACTIVITY_ACTION_LABELS[$actionType] ?? $actionType;
}

// Filters an all_users()-style list for display to a room-scoped admin:
// ordinary users (role = 'user') are visible to every admin regardless of
// room, but another admin is only visible/manageable if they belong to the
// same room as $viewerRoom. Pass $viewerRoom = null to skip filtering
// entirely (e.g. for a legacy admin with no room set — treated as
// room-less rather than all-seeing, so it degrades to "only other
// room-less admins and ordinary users" rather than exposing everyone).
function visible_users_for_room(array $users, ?string $viewerRoom): array
{
    return array_values(array_filter($users, function (array $u) use ($viewerRoom): bool {
        if ($u['role'] !== 'admin') {
            return true;
        }

        return ($u['room'] ?? null) === $viewerRoom;
    }));
}

// Registered users who are already approved or rejected (from the `users`
// table), newest first. Used by the admin's "user management" popup —
// doesn't include the fixed/hardcoded روابط عمومی account since that one
// isn't a row in this table, and doesn't include users still awaiting
// approval since those are handled separately, see pending_users().
function all_users(): array
{
    try {
        $stmt = db()->query(
            "SELECT id, username, role, room, status FROM users WHERE status != 'pending' ORDER BY id DESC"
        );

        return $stmt->fetchAll();
    } catch (Throwable $e) {
        // db()'s ensure_users_status_column() normally prevents this, but
        // fail safe (e.g. no ALTER privilege) rather than take the whole
        // admin dashboard down: fall back to the pre-approval query.
        $stmt = db()->query('SELECT id, username, role, room FROM users ORDER BY id DESC');
        $rows = $stmt->fetchAll();
        foreach ($rows as &$row) {
            $row['status'] = 'approved';
        }
        return $rows;
    }
}

// Newly registered users still waiting for an admin to approve or reject
// their sign-up. Shown to the admin on the main dashboard, oldest request
// first, similar to pending_reservations().
function pending_users(): array
{
    try {
        $stmt = db()->query(
            "SELECT id, username, role, status FROM users WHERE status = 'pending' ORDER BY id ASC"
        );

        return $stmt->fetchAll();
    } catch (Throwable $e) {
        return [];
    }
}

// All comments/suggestions left by users from the box under the calendar on
// the main page, newest first — shown only to the admin on admin_comments.php.
function all_comments(): array
{
    try {
        $stmt = db()->query(
            'SELECT id, user_id, user_full_name, content, created_at FROM comments ORDER BY created_at DESC'
        );

        return $stmt->fetchAll();
    } catch (Throwable $e) {
        // Fail safe (e.g. `comments` table not migrated yet): show an
        // empty list instead of taking the admin comments page down.
        return [];
    }
}

function week_start(int $weekOffset = 0): DateTimeImmutable
{
    $today = new DateTimeImmutable('today', new DateTimeZone('+03:30'));
    $dayNumber = (int) $today->format('w');
    $daysSinceSaturday = ($dayNumber + 1) % 7;

    return $today
        ->modify("-{$daysSinceSaturday} days")
        ->modify(($weekOffset >= 0 ? '+' : '') . $weekOffset . ' weeks');
}

// Given any date, returns the same $weekOffset value that index.php expects
// in its ?week= query string so that date's Saturday-start week is shown.
function week_offset_for_date(DateTimeImmutable $date): int
{
    $dayNumber = (int) $date->format('w');
    $daysSinceSaturday = ($dayNumber + 1) % 7;
    $dateWeekStart = $date->modify("-{$daysSinceSaturday} days")->setTime(0, 0);

    $currentWeekStart = week_start(0)->setTime(0, 0);
    $diffDays = (int) round(($dateWeekStart->getTimestamp() - $currentWeekStart->getTimestamp()) / 86400);

    return intdiv($diffDays, 7);
}

function week_days(DateTimeImmutable $start): array
{
    $days = [];

    for ($i = 0; $i < 6; $i++) {
        $date = $start->modify("+{$i} days");
        [$jy, $jm, $jd] = gregorian_to_jalali((int) $date->format('Y'), (int) $date->format('n'), (int) $date->format('j'));
        $holidayLabel = jalali_holiday_label($jy, $jm, $jd);
        $days[] = [
            'day_name' => WEEK_DAYS[(int) $date->format('w')],
            'date' => $date,
            'mysql_date' => $date->format('Y-m-d'),
            'display_date' => display_date($date),
            'is_holiday' => $holidayLabel !== null,
            'holiday_label' => $holidayLabel,
            'block_reason' => reservation_block_reason($date),
        ];
    }

    return $days;
}

function reservations_for_week(DateTimeImmutable $start, ?string $room = null): array
{
    $end = $start->modify('+5 days');
    $params = [$start->format('Y-m-d'), $end->format('Y-m-d')];
    $sql = 'SELECT * FROM reservations WHERE reservation_date BETWEEN ? AND ?';

    if ($room !== null) {
        $sql .= ' AND room = ?';
        $params[] = $room;
    }

    $sql .= ' ORDER BY reservation_date, start_time';

    $stmt = db()->prepare($sql);
    $stmt->execute($params);

    $reservations = [];
    foreach ($stmt->fetchAll() as $row) {
        $reservations[$row['reservation_date']][] = $row;
    }

    return $reservations;
}

// Bulk-fetches the invited-people lists for several reservations at once
// (one query instead of one per reservation, since this is called from
// inside the week's render loop). Returns [reservation_id => [full_name,
// ...]] in the order they were originally typed on the form; reservation
// ids with no invitees simply don't appear in the result.
function invitees_for_reservations(array $reservationIds): array
{
    $reservationIds = array_values(array_unique(array_map('intval', $reservationIds)));
    if (!$reservationIds) {
        return [];
    }

    try {
        $placeholders = implode(',', array_fill(0, count($reservationIds), '?'));
        $stmt = db()->prepare(
            "SELECT reservation_id, full_name, mobile FROM reservation_invitees
             WHERE reservation_id IN ($placeholders)
             ORDER BY reservation_id, sort_order, id"
        );
        $stmt->execute($reservationIds);

        $result = [];
        foreach ($stmt->fetchAll() as $row) {
            $result[(int) $row['reservation_id']][] = [
                'name' => $row['full_name'],
                'mobile' => $row['mobile'],
            ];
        }

        return $result;
    } catch (Throwable $e) {
        // Fail safe (e.g. table not migrated yet): show no invitees rather
        // than taking the calendar down.
        return [];
    }
}

// Replaces the full invited-people list for one reservation: deletes
// whatever was there before and inserts $names in order. Used on both
// create and edit — edit always resubmits the complete current list from
// the form, so "replace everything" is simpler and safer than trying to
// diff against what was there before. Blank/whitespace-only names are
// dropped and the rest are trimmed and length-capped to match the column.
// $invitees is a list of either plain name strings, or ['name' =>
// ..., 'mobile' => ...] pairs (the shape the reservation form submits
// now that invitees can carry a mobile number for SMS).
function save_reservation_invitees(int $reservationId, array $invitees): void
{
    $deleteStmt = db()->prepare('DELETE FROM reservation_invitees WHERE reservation_id = ?');
    $deleteStmt->execute([$reservationId]);

    $clean = [];
    foreach ($invitees as $invitee) {
        if (is_array($invitee)) {
            $name = trim((string) ($invitee['name'] ?? ''));
            $mobile = trim((string) ($invitee['mobile'] ?? ''));
        } else {
            $name = trim((string) $invitee);
            $mobile = '';
        }

        if ($name === '') {
            continue;
        }

        $clean[] = [
            'name' => mb_substr($name, 0, 120),
            'mobile' => $mobile === '' ? null : mb_substr($mobile, 0, 20),
        ];

        if (count($clean) >= 100) {
            // Sane upper bound so a pasted wall of text can't flood the table.
            break;
        }
    }

    if (!$clean) {
        return;
    }

    $insertStmt = db()->prepare(
        'INSERT INTO reservation_invitees (reservation_id, full_name, mobile, sort_order) VALUES (?, ?, ?, ?)'
    );
    foreach ($clean as $index => $invitee) {
        $insertStmt->execute([$reservationId, $invitee['name'], $invitee['mobile'], $index]);
    }

    record_added_users($clean);
}

// Adds any names in $invitees that aren't already in `added_users` to
// it (or refreshes their mobile number if one wasn't on file before) —
// building up the local directory used by added_users_search.php for
// autocomplete. Failures here (e.g. migration not run yet) are
// swallowed so a reservation can still be saved even if this table
// doesn't exist.
function record_added_users(array $invitees): void
{
    if (!$invitees) {
        return;
    }

    try {
        $stmt = db()->prepare(
            "INSERT INTO added_users (full_name, mobile) VALUES (?, ?)
             ON DUPLICATE KEY UPDATE mobile = COALESCE(NULLIF(VALUES(mobile), ''), mobile)"
        );
        foreach ($invitees as $invitee) {
            $stmt->execute([$invitee['name'], $invitee['mobile']]);
        }
    } catch (Throwable $e) {
        error_log('record_added_users error: ' . $e->getMessage());
    }
}

// Autocomplete lookup for the invitee field: names (and their mobile
// number, if known) from `added_users` — people typed into a
// reservation before — that start with or contain $query. Returns
// [['full_name' => ..., 'mobile' => ...], ...], same shape as
// employee_directory_search.php so the frontend can merge both lists.
function search_added_users(string $query, int $limit = 10): array
{
    $query = trim($query);
    if ($query === '') {
        return [];
    }

    try {
        $stmt = db()->prepare(
            'SELECT full_name, mobile FROM added_users
             WHERE full_name LIKE ?
             ORDER BY (full_name LIKE ?) DESC, full_name
             LIMIT ' . max(1, min($limit, 25))
        );
        $like = '%' . str_replace(['%', '_'], ['\\%', '\\_'], $query) . '%';
        $prefixLike = str_replace(['%', '_'], ['\\%', '\\_'], $query) . '%';
        $stmt->execute([$like, $prefixLike]);

        return $stmt->fetchAll();
    } catch (Throwable $e) {
        error_log('search_added_users error: ' . $e->getMessage());
        return [];
    }
}

// The mobile numbers to text for one reservation's invitees — only the
// ones that actually have a number on file. Used by
// send_sms_to_invitees() in sms_service.php.
function invitee_mobiles_for_reservation(int $reservationId): array
{
    try {
        $stmt = db()->prepare(
            "SELECT full_name, mobile FROM reservation_invitees
             WHERE reservation_id = ? AND mobile IS NOT NULL AND mobile <> ''
             ORDER BY sort_order, id"
        );
        $stmt->execute([$reservationId]);

        return $stmt->fetchAll();
    } catch (Throwable $e) {
        error_log('invitee_mobiles_for_reservation error: ' . $e->getMessage());
        return [];
    }
}

// Admin-only per-reservation SMS toggle (see toggle_reservation_sms.php
// and the "notify_sms" checkbox in the reservation form/modal).
function set_reservation_notify_sms(int $reservationId, bool $enabled): void
{
    $stmt = db()->prepare('UPDATE reservations SET notify_sms = ? WHERE id = ?');
    $stmt->execute([$enabled ? 1 : 0, $reservationId]);
}

function pending_reservations(?string $room = null): array
{
    if ($room !== null) {
        $stmt = db()->prepare(
            "SELECT * FROM reservations WHERE status = 'pending' AND room = ? ORDER BY reservation_date, start_time"
        );
        $stmt->execute([$room]);

        return $stmt->fetchAll();
    }

    $stmt = db()->query(
        "SELECT * FROM reservations WHERE status = 'pending' ORDER BY reservation_date, start_time"
    );

    return $stmt->fetchAll();
}

// Groups pending reservations that overlap each other (same date, overlapping
// start/end range) so the admin can see competing requests for the same slot
// side by side and choose which one to approve. A group with a single item
// has no competitor. Transitive overlaps (A~B, B~C) end up in the same group.
function group_conflicting_pending(array $pending): array
{
    $groups = [];

    foreach ($pending as $reservation) {
        $placed = false;

        foreach ($groups as $groupIndex => $group) {
            foreach ($group as $existing) {
                $sameDay = $existing['reservation_date'] === $reservation['reservation_date'];
                $sameRoom = ($existing['room'] ?? 'general') === ($reservation['room'] ?? 'general');
                $overlaps = $existing['start_time'] < $reservation['end_time']
                    && $reservation['start_time'] < $existing['end_time'];

                if ($sameDay && $sameRoom && $overlaps) {
                    $groups[$groupIndex][] = $reservation;
                    $placed = true;
                    break 2;
                }
            }
        }

        if (!$placed) {
            $groups[] = [$reservation];
        }
    }

    return $groups;
}

function time_to_minutes(string $time): int
{
    [$hours, $minutes] = array_map('intval', explode(':', $time));

    return ($hours * 60) + $minutes;
}

function minutes_to_time(int $minutes): string
{
    return sprintf('%02d:%02d', intdiv($minutes, 60), $minutes % 60);
}

function is_valid_slot_time(string $time): bool
{
    if (!preg_match('/^\d{2}:\d{2}$/', $time)) {
        return false;
    }

    $minutes = time_to_minutes($time);

    return $minutes >= DAY_START_MINUTES
        && $minutes <= DAY_END_MINUTES
        && ($minutes - DAY_START_MINUTES) % SLOT_STEP_MINUTES === 0;
}

function time_options(): array
{
    $options = [];
    for ($minutes = DAY_START_MINUTES; $minutes <= DAY_END_MINUTES; $minutes += SLOT_STEP_MINUTES) {
        $time = minutes_to_time($minutes);
        $options[$time] = to_persian_digits($time);
    }

    return $options;
}

function hour_marks(): array
{
    $marks = [];
    for ($minutes = DAY_START_MINUTES; $minutes <= DAY_END_MINUTES; $minutes += 60) {
        $marks[] = [
            'hour' => to_persian_digits((string) intdiv($minutes, 60)),
            'percent' => round((($minutes - DAY_START_MINUTES) / (DAY_END_MINUTES - DAY_START_MINUTES)) * 100, 3),
        ];
    }

    return $marks;
}

// Records one row in the admin-only activity log. actor_* is a snapshot
// (not a live reference) so the log still reads correctly even after the
// actor is renamed, promoted/demoted, or deleted. Never throws on failure —
// a logging problem should never block the actual action from completing.
function log_activity(
    ?int $actorId,
    string $actorName,
    string $actorRole,
    string $actionType,
    string $description,
    ?string $targetType = null,
    ?int $targetId = null
): void {
    try {
        $stmt = db()->prepare(
            'INSERT INTO activity_logs (actor_user_id, actor_name, actor_role, action_type, description, target_type, target_id)
             VALUES (?, ?, ?, ?, ?, ?, ?)'
        );
        $stmt->execute([$actorId, $actorName, $actorRole, $actionType, $description, $targetType, $targetId]);
    } catch (Throwable $e) {
        // Swallow logging errors on purpose (e.g. table not migrated yet).
    }
}

// Convenience wrapper: logs an action performed by the currently signed-in
// user (from the session), falling back gracefully if somehow called with
// no user in session.
function log_activity_for_user(
    ?array $user,
    string $actionType,
    string $description,
    ?string $targetType = null,
    ?int $targetId = null
): void {
    $actorId = $user['id'] ?? null;
    $actorName = $user['full_name'] ?? 'ناشناس';
    $actorRole = $user['role'] ?? 'unknown';

    log_activity($actorId === null ? null : (int) $actorId, $actorName, $actorRole, $actionType, $description, $targetType, $targetId);
}

// Same Saturday-start week used by the calendar, but the log covers all 7
// days (activity can happen on Friday too, unlike reservations).
function activity_log_week_range(DateTimeImmutable $start): array
{
    $end = $start->modify('+7 days');

    return [$start, $end];
}

// All log rows whose created_at falls within the given week, newest first.
function activity_logs_for_week(DateTimeImmutable $start): array
{
    [$rangeStart, $rangeEnd] = activity_log_week_range($start);

    try {
        $stmt = db()->prepare(
            'SELECT * FROM activity_logs WHERE created_at >= ? AND created_at < ? ORDER BY created_at DESC'
        );
        $stmt->execute([$rangeStart->format('Y-m-d H:i:s'), $rangeEnd->format('Y-m-d H:i:s')]);

        return $stmt->fetchAll();
    } catch (Throwable $e) {
        // Fail safe (e.g. `activity_logs` table not migrated yet): show an
        // empty log instead of taking the admin log page down.
        return [];
    }
}

function display_datetime(DateTimeInterface $date): string
{
    $time = to_persian_digits($date->format('H:i'));

    return display_date($date) . ' - ساعت ' . $time;
}

// Builds $count consecutive Jalali month calendars starting with the current
// month, for the date-overview landing page. Each month has its Jalali
// year/month, a display name, and a 7-column (Sat..Fri) week grid where each
// cell is either null (padding) or day info (day number, matching Gregorian
// date, and today/Thursday/Friday flags). Works entirely off the existing
// gregorian_to_jalali() conversion — no reverse (Jalali-to-Gregorian) helper
// is needed since we walk forward day by day from today.
function build_jalali_calendars(int $count = 3): array
{
    $tz = new DateTimeZone('+03:30');
    $today = new DateTimeImmutable('today', $tz);
    $todayYmd = $today->format('Y-m-d');

    // Walk backward from today to the 1st of the current Jalali month.
    $cursor = $today;
    for ($i = 0; $i < 40; $i++) {
        [, , $jd] = gregorian_to_jalali((int) $cursor->format('Y'), (int) $cursor->format('n'), (int) $cursor->format('j'));
        if ($jd === 1) {
            break;
        }
        $cursor = $cursor->modify('-1 day');
    }

    $months = [];
    $order = [];
    $maxDays = 31 * ($count + 1) + 5;
    $d = $cursor;

    for ($i = 0; $i < $maxDays; $i++) {
        [$jy, $jm, $jd] = gregorian_to_jalali((int) $d->format('Y'), (int) $d->format('n'), (int) $d->format('j'));
        $key = $jy . '-' . $jm;

        if (!isset($months[$key])) {
            if (count($order) >= $count) {
                break;
            }
            $months[$key] = ['jy' => $jy, 'jm' => $jm, 'days' => []];
            $order[] = $key;
        }

        $phpDow = (int) $d->format('w'); // 0 = Sunday ... 6 = Saturday
        $holidayLabel = jalali_holiday_label($jy, $jm, $jd);
        $months[$key]['days'][] = [
            'day' => $jd,
            'col' => ($phpDow + 1) % 7, // 0 = Saturday ... 6 = Friday
            'gregorian' => $d->format('Y-m-d'),
            'is_today' => $d->format('Y-m-d') === $todayYmd,
            'is_friday' => $phpDow === 5,
            'is_thursday' => $phpDow === 4,
            'is_holiday' => $holidayLabel !== null,
            'holiday_label' => $holidayLabel,
        ];
        $d = $d->modify('+1 day');
    }

    $result = [];
    foreach ($order as $key) {
        $month = $months[$key];
        $weeks = [];
        $week = array_fill(0, 7, null);

        foreach ($month['days'] as $dayInfo) {
            $week[$dayInfo['col']] = $dayInfo;
            if ($dayInfo['col'] === 6) {
                $weeks[] = $week;
                $week = array_fill(0, 7, null);
            }
        }

        $hasTrailingDay = false;
        foreach ($week as $cell) {
            if ($cell !== null) {
                $hasTrailingDay = true;
                break;
            }
        }
        if ($hasTrailingDay) {
            $weeks[] = $week;
        }

        $result[] = [
            'jy' => $month['jy'],
            'jm' => $month['jm'],
            'month_name' => JALALI_MONTHS[$month['jm']],
            'weeks' => $weeks,
        ];
    }

    return $result;
}

function flash(?string $message = null, string $type = 'success'): ?array
{
    if ($message !== null) {
        $_SESSION['flash'] = ['message' => $message, 'type' => $type];
        return null;
    }

    if (empty($_SESSION['flash'])) {
        return null;
    }

    $flash = $_SESSION['flash'];
    unset($_SESSION['flash']);
    return $flash;
}

// ---------------------------------------------------------------------
// Login lockout (brute-force protection)
// ---------------------------------------------------------------------
// Tracked per-username in a small JSON file (not in $_SESSION), so the
// lockout applies no matter which browser/device the attempts come from,
// and it works for the hardcoded admin account too (which isn't a row in
// `users`). flock() keeps concurrent requests from racing each other.

function login_attempts_path(): string
{
    return __DIR__ . '/storage/login_attempts.json';
}

function login_attempts_key(string $username): string
{
    return mb_strtolower(trim($username));
}

// Opens the attempts file with an exclusive lock, hands the decoded data
// to $callback by reference, then persists whatever $callback did to it.
// Fails safe: if the file can't be opened for some reason, login is not
// blocked (an empty attempts table is used and simply not saved).
function with_login_attempts_lock(callable $callback)
{
    $path = login_attempts_path();
    $dir = dirname($path);
    if (!is_dir($dir)) {
        mkdir($dir, 0777, true);
    }

    $handle = fopen($path, 'c+');
    if ($handle === false) {
        $data = [];
        return $callback($data);
    }

    flock($handle, LOCK_EX);

    $raw = stream_get_contents($handle);
    $data = json_decode((string) $raw, true);
    if (!is_array($data)) {
        $data = [];
    }

    $result = $callback($data);

    ftruncate($handle, 0);
    rewind($handle);
    fwrite($handle, json_encode($data, JSON_UNESCAPED_UNICODE));
    fflush($handle);
    flock($handle, LOCK_UN);
    fclose($handle);

    return $result;
}

// Returns how many seconds are left before $username can try again, or
// null if it isn't currently locked out.
function get_login_lockout_seconds(string $username): ?int
{
    return with_login_attempts_lock(function (array &$data) use ($username): ?int {
        $key = login_attempts_key($username);

        if (!isset($data[$key]['locked_until'])) {
            return null;
        }

        $remaining = $data[$key]['locked_until'] - time();

        if ($remaining <= 0) {
            // Lock already expired on its own; clean it up.
            unset($data[$key]);
            return null;
        }

        return $remaining;
    });
}

// Records one wrong-password attempt for $username. Once it reaches
// LOGIN_MAX_ATTEMPTS in a row, locks the username out for
// LOGIN_LOCKOUT_SECONDS and resets the counter. Returns true if this call
// is the one that just triggered a new lockout.
function register_failed_login(string $username): bool
{
    return with_login_attempts_lock(function (array &$data) use ($username): bool {
        $key = login_attempts_key($username);
        $attempts = ($data[$key]['attempts'] ?? 0) + 1;

        if ($attempts >= LOGIN_MAX_ATTEMPTS) {
            $data[$key] = ['attempts' => 0, 'locked_until' => time() + LOGIN_LOCKOUT_SECONDS];
            return true;
        }

        $data[$key] = ['attempts' => $attempts, 'locked_until' => null];
        return false;
    });
}

// Clears any failed-attempt record for $username. Called after a
// successful login.
function clear_login_attempts(string $username): void
{
    with_login_attempts_lock(function (array &$data) use ($username): void {
        unset($data[login_attempts_key($username)]);
    });
}
