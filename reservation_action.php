<?php
declare(strict_types=1);

require_once __DIR__ . '/bootstrap.php';
session_start();
require_once __DIR__ . '/functions.php';

$week = (int) ($_POST['week'] ?? 0);
$redirectRoom = (string) ($_POST['room_filter'] ?? '');
if (!isset(ROOMS[$redirectRoom])) {
    $redirectRoom = array_key_first(ROOMS);
}
$action = (string) ($_POST['action'] ?? '');
$user = current_user();
$isAdmin = $user !== null && (($user['role'] ?? '') === 'admin');
$adminRoom = admin_room($user);
if ($adminRoom !== null) {
    $redirectRoom = $adminRoom;
}
$redirect = 'Location: index.php?week=' . $week . '&room=' . $redirectRoom;

try {
    if ($action === 'reserve') {
        if (!$user) {
            throw new RuntimeException('برای رزرو جلسه ابتدا باید وارد سیستم شوید.');
        }

        $reservationId = (int) ($_POST['reservation_id'] ?? 0);
        $reservationDate = (string) ($_POST['reservation_date'] ?? '');
        $startTime = (string) ($_POST['start_time'] ?? '');
        $endTime = (string) ($_POST['end_time'] ?? '');
        $description = trim((string) ($_POST['description'] ?? ''));
        $agendaInput = trim((string) ($_POST['agenda'] ?? ''));
        $agenda = $agendaInput === '' ? null : $agendaInput;
        $committeeInput = trim((string) ($_POST['committee'] ?? ''));
        $committee = $committeeInput === '' ? null : mb_substr($committeeInput, 0, 150);
        $userFullName = trim((string) ($_POST['user_full_name'] ?? ($user['full_name'] ?? '')));
        $office = trim((string) ($_POST['office'] ?? ''));
        $room = normalize_room((string) ($_POST['room'] ?? 'general'));
        $isPrivate = ($_POST['is_private'] ?? '') === '1';
        $inviteeNamesRaw = array_map('strval', (array) ($_POST['invitees'] ?? []));
        $inviteeMobilesRaw = array_map('strval', (array) ($_POST['invitee_mobiles'] ?? []));
        $inviteesData = [];
        foreach ($inviteeNamesRaw as $inviteeIndex => $inviteeName) {
            $inviteesData[] = ['name' => $inviteeName, 'mobile' => $inviteeMobilesRaw[$inviteeIndex] ?? ''];
        }
        $notifySms = ($_POST['notify_sms'] ?? '') === '1';
        if ($adminRoom !== null) {
            $room = $adminRoom;
        }

        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $reservationDate)) {
            throw new RuntimeException('تاریخ انتخاب‌شده معتبر نیست.');
        }

        $reservationDateObj = DateTimeImmutable::createFromFormat('Y-m-d', $reservationDate);
        $blockReason = $reservationDateObj !== false ? reservation_block_reason($reservationDateObj) : null;
        if ($blockReason !== null) {
            throw new RuntimeException(sprintf('این روز به دلیل «%s» تعطیل است و امکان رزرو وجود ندارد.', $blockReason));
        }

        $todayDate = (new DateTimeImmutable('today', new DateTimeZone('+03:30')))->format('Y-m-d');
        if ($reservationDate < $todayDate) {
            throw new RuntimeException('این تاریخ گذشته است و امکان رزرو برای روزهای گذشته وجود ندارد.');
        }

        if (!is_valid_slot_time($startTime) || !is_valid_slot_time($endTime)) {
            throw new RuntimeException('بازه زمانی انتخاب‌شده معتبر نیست.');
        }

        if (time_to_minutes($startTime) >= time_to_minutes($endTime)) {
            throw new RuntimeException('ساعت پایان باید بعد از ساعت شروع باشد.');
        }

        if ($description === '' || $userFullName === '' || $office === '') {
            throw new RuntimeException('عنوان جلسه، نام رزروکننده و دفتر الزامی است.');
        }

        if (!in_array($office, OFFICES, true)) {
            throw new RuntimeException('حوزه انتخاب‌شده معتبر نیست.');
        }

        // Only an already-*approved* booking blocks a new request. Two or
        // more people can still queue up a pending request for the same
        // slot — the admin later picks one to approve, which automatically
        // rejects the other pending competitors for that slot (see the
        // 'approve' action below).
        $overlapStmt = db()->prepare(
            "SELECT id FROM reservations
             WHERE reservation_date = ? AND start_time < ? AND end_time > ? AND id != ? AND status = 'approved' AND room = ?"
        );
        $overlapStmt->execute([$reservationDate, $endTime, $startTime, $reservationId, $room]);
        if ($overlapStmt->fetch()) {
            throw new RuntimeException(sprintf('این بازه زمانی قبلاً در %s برای فرد دیگری تایید شده است.', room_label($room)));
        }

        if ($reservationId > 0) {
            $stmt = db()->prepare('SELECT * FROM reservations WHERE id = ?');
            $stmt->execute([$reservationId]);
            $existing = $stmt->fetch();

            if (!$existing) {
                throw new RuntimeException('این رزرو یافت نشد (ممکن است قبلاً حذف شده باشد).');
            }

            $isOwner = $existing['user_id'] !== null
                && (int) $existing['user_id'] === (int) $user['id'];

            // A room-scoped admin's elevated edit rights only apply within
            // their own room — outside it they're treated like anyone else
            // (can only edit their own reservation, not act as admin).
            $existingRoom = normalize_room($existing['room'] ?? 'general');
            $isAdminHere = $isAdmin && ($adminRoom === null || $adminRoom === $existingRoom);

            if (!$isOwner && !$isAdminHere) {
                throw new RuntimeException('شما اجازه ویرایش این رزرو را ندارید.');
            }

            $newStatus = $isAdminHere ? 'approved' : 'pending';

            $updateStmt = db()->prepare(
                'UPDATE reservations
                 SET reservation_date = ?, start_time = ?, end_time = ?, description = ?, agenda = ?, committee = ?, user_full_name = ?, office = ?, room = ?, status = ?, is_private = ?, notify_sms = ?
                 WHERE id = ?'
            );
            $updateStmt->execute([$reservationDate, $startTime, $endTime, $description, $agenda, $committee, $userFullName, $office, $room, $newStatus, $isPrivate ? 1 : 0, $notifySms ? 1 : 0, $reservationId]);
            save_reservation_invitees($reservationId, $inviteesData);

            if ($notifySms && sms_feature_enabled()) {
                send_sms_to_invitees($reservationId, [
                    'description' => $description,
                    'reservation_date' => $reservationDate,
                    'start_time' => $startTime,
                    'end_time' => $endTime,
                ]);
            }

            log_activity_for_user(
                $user,
                'reservation_edit',
                sprintf(
                    '%s رزرو «%s» (%s، %s) را ویرایش کرد.',
                    $isAdminHere ? 'ادمین ' . $user['full_name'] : 'کاربر ' . $user['full_name'],
                    $description,
                    display_date(DateTimeImmutable::createFromFormat('Y-m-d', $reservationDate)),
                    room_label($room)
                ),
                'reservation',
                $reservationId
            );

            flash($isAdminHere
                ? 'رزرو با موفقیت ویرایش شد.'
                : 'ویرایش شما ثبت شد و برای تایید مجدد نزد ادمین ارسال شد.');
        } else {
            $status = $isAdmin ? 'approved' : 'pending';

            $insertStmt = db()->prepare(
                'INSERT INTO reservations (reservation_date, start_time, end_time, description, agenda, committee, user_full_name, office, room, user_id, status, is_private, notify_sms)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
            );
            $insertStmt->execute([$reservationDate, $startTime, $endTime, $description, $agenda, $committee, $userFullName, $office, $room, $user['id'], $status, $isPrivate ? 1 : 0, $notifySms ? 1 : 0]);
            $newReservationId = (int) db()->lastInsertId();
            save_reservation_invitees($newReservationId, $inviteesData);

            if ($notifySms && sms_feature_enabled()) {
                send_sms_to_invitees($newReservationId, [
                    'description' => $description,
                    'reservation_date' => $reservationDate,
                    'start_time' => $startTime,
                    'end_time' => $endTime,
                ]);
            }

            log_activity_for_user(
                $user,
                'reservation_create',
                sprintf(
                    '%s رزرو «%s» را برای تاریخ %s در %s ثبت کرد%s',
                    $isAdmin ? 'ادمین ' . $user['full_name'] : 'کاربر ' . $user['full_name'],
                    $description,
                    display_date(DateTimeImmutable::createFromFormat('Y-m-d', $reservationDate)),
                    room_label($room),
                    $isAdmin ? ' و آن را تایید کرد.' : ' (در انتظار تایید).'
                ),
                'reservation',
                $newReservationId
            );

            // Optional "repeat weekly" booking: the same weekday/time slot
            // gets created for up to 10 upcoming weeks in one go, so the
            // user doesn't have to come back and book each week by hand.
            // The first (this) week was already handled above by the
            // normal single-booking flow; here we only add weeks 2..N.
            // Each week is checked for conflicts on its own — a conflict
            // on one week is skipped rather than failing the whole batch.
            $repeatEnabled = ($_POST['repeat_enabled'] ?? '') === '1';
            $repeatWeeks = $repeatEnabled ? max(1, min(10, (int) ($_POST['repeat_weeks'] ?? 1))) : 1;
            $createdDates = [];
            $skippedDates = [];

            if ($repeatWeeks > 1) {
                $baseDate = DateTimeImmutable::createFromFormat('Y-m-d', $reservationDate);
                $repeatOverlapStmt = db()->prepare(
                    "SELECT id FROM reservations
                     WHERE reservation_date = ? AND start_time < ? AND end_time > ? AND status = 'approved' AND room = ?"
                );

                for ($week = 1; $week < $repeatWeeks; $week++) {
                    $occurrenceDate = $baseDate->modify('+' . $week . ' week');
                    $occurrenceDateStr = $occurrenceDate->format('Y-m-d');

                    $repeatOverlapStmt->execute([$occurrenceDateStr, $endTime, $startTime, $room]);
                    if ($repeatOverlapStmt->fetch()) {
                        $skippedDates[] = display_date($occurrenceDate);
                        continue;
                    }

                    // Repeated occurrences intentionally don't trigger their own
                    // SMS batch — only the base reservation created just above
                    // does — so opting into weekly repeats doesn't turn into a
                    // separate text blast per week.
                    $insertStmt->execute([$occurrenceDateStr, $startTime, $endTime, $description, $agenda, $committee, $userFullName, $office, $room, $user['id'], $status, $isPrivate ? 1 : 0, $notifySms ? 1 : 0]);
                    $occurrenceId = (int) db()->lastInsertId();
                    save_reservation_invitees($occurrenceId, $inviteesData);
                    $createdDates[] = display_date($occurrenceDate);

                    log_activity_for_user(
                        $user,
                        'reservation_create',
                        sprintf(
                            '%s رزرو تکرارشونده «%s» را برای تاریخ %s در %s ثبت کرد%s',
                            $isAdmin ? 'ادمین ' . $user['full_name'] : 'کاربر ' . $user['full_name'],
                            $description,
                            display_date($occurrenceDate),
                            room_label($room),
                            $isAdmin ? ' و آن را تایید کرد.' : ' (در انتظار تایید).'
                        ),
                        'reservation',
                        $occurrenceId
                    );
                }
            }

            $baseMessage = $isAdmin
                ? 'رزرو با موفقیت ذخیره شد.'
                : 'درخواست رزرو شما ثبت شد و در انتظار تایید ادمین است.';

            if ($createdDates) {
                $baseMessage .= sprintf(' همچنین برای %d هفته بعدی نیز رزرو ثبت شد.', count($createdDates));
            }
            if ($skippedDates) {
                $baseMessage .= sprintf(
                    ' %d هفته به دلیل تداخل با رزرو تایید‌شده دیگری ثبت نشد: %s.',
                    count($skippedDates),
                    implode('، ', $skippedDates)
                );
            }

            flash($baseMessage);
        }
    } elseif ($action === 'change_date') {
        // Lightweight counterpart to the full 'reserve' edit above: lets the
        // person who booked a reservation move it to a different date
        // and/or a different time slot, without touching (or re-submitting)
        // any of the other fields — title, office, room, privacy, invitees
        // all stay exactly as they were. Only whichever of date/time was
        // actually changed gets applied.
        if (!$user) {
            throw new RuntimeException('برای تغییر تاریخ رزرو ابتدا باید وارد سیستم شوید.');
        }

        $reservationId = (int) ($_POST['reservation_id'] ?? 0);
        $newDate = (string) ($_POST['reservation_date'] ?? '');
        $newStartTime = (string) ($_POST['start_time'] ?? '');
        $newEndTime = (string) ($_POST['end_time'] ?? '');

        if ($reservationId <= 0) {
            throw new RuntimeException('رزرو انتخاب‌شده معتبر نیست.');
        }

        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $newDate)) {
            throw new RuntimeException('تاریخ انتخاب‌شده معتبر نیست.');
        }

        if (!is_valid_slot_time($newStartTime) || !is_valid_slot_time($newEndTime)) {
            throw new RuntimeException('بازه زمانی انتخاب‌شده معتبر نیست.');
        }

        if (time_to_minutes($newStartTime) >= time_to_minutes($newEndTime)) {
            throw new RuntimeException('ساعت پایان باید بعد از ساعت شروع باشد.');
        }

        $stmt = db()->prepare('SELECT * FROM reservations WHERE id = ?');
        $stmt->execute([$reservationId]);
        $existing = $stmt->fetch();

        if (!$existing) {
            throw new RuntimeException('این رزرو یافت نشد (ممکن است قبلاً حذف شده باشد).');
        }

        // Only the person who made the reservation can use this shortcut —
        // matches the room-admin's own full edit rights, not this one.
        $isOwner = $existing['user_id'] !== null
            && (int) $existing['user_id'] === (int) $user['id'];

        if (!$isOwner) {
            throw new RuntimeException('فقط رزروکننده می‌تواند تاریخ یا ساعت این رزرو را تغییر دهد.');
        }

        $room = normalize_room($existing['room'] ?? 'general');
        $oldStartTime = substr((string) $existing['start_time'], 0, 5);
        $oldEndTime = substr((string) $existing['end_time'], 0, 5);
        $oldDate = (string) $existing['reservation_date'];

        $dateChanged = $newDate !== $oldDate;
        $timeChanged = $newStartTime !== $oldStartTime || $newEndTime !== $oldEndTime;

        if (!$dateChanged && !$timeChanged) {
            throw new RuntimeException('هیچ تغییری در تاریخ یا ساعت اعمال نشده است.');
        }

        $newDateObj = DateTimeImmutable::createFromFormat('Y-m-d', $newDate);
        if ($dateChanged) {
            $blockReason = $newDateObj !== false ? reservation_block_reason($newDateObj) : null;
            if ($blockReason !== null) {
                throw new RuntimeException(sprintf('این روز به دلیل «%s» تعطیل است و امکان رزرو وجود ندارد.', $blockReason));
            }

            $todayDate = (new DateTimeImmutable('today', new DateTimeZone('+03:30')))->format('Y-m-d');
            if ($newDate < $todayDate) {
                throw new RuntimeException('این تاریخ گذشته است و امکان رزرو برای روزهای گذشته وجود ندارد.');
            }
        }

        // Whatever the final date/time end up being — only the fields that
        // actually changed, everything else stays as it was.
        $overlapStmt = db()->prepare(
            "SELECT id FROM reservations
             WHERE reservation_date = ? AND start_time < ? AND end_time > ? AND id != ? AND status = 'approved' AND room = ?"
        );
        $overlapStmt->execute([$newDate, $newEndTime, $newStartTime, $reservationId, $room]);
        if ($overlapStmt->fetch()) {
            throw new RuntimeException(sprintf('این بازه زمانی قبلاً در %s برای فرد دیگری تایید شده است.', room_label($room)));
        }

        // A room-scoped admin editing their own booking keeps it approved,
        // same as the full edit path — anyone else's change goes back to
        // pending for the admin to re-confirm.
        $isAdminHere = $isAdmin && ($adminRoom === null || $adminRoom === $room);
        $newStatus = $isAdminHere ? 'approved' : 'pending';

        $updateStmt = db()->prepare(
            'UPDATE reservations SET reservation_date = ?, start_time = ?, end_time = ?, status = ? WHERE id = ?'
        );
        $updateStmt->execute([$newDate, $newStartTime, $newEndTime, $newStatus, $reservationId]);

        if ($dateChanged && $timeChanged) {
            $changeDescription = sprintf(
                'تاریخ را از %s به %s و ساعت را از %s تا %s به %s تا %s',
                display_date(DateTimeImmutable::createFromFormat('Y-m-d', $oldDate)),
                display_date($newDateObj),
                to_persian_digits($oldStartTime),
                to_persian_digits($oldEndTime),
                to_persian_digits($newStartTime),
                to_persian_digits($newEndTime)
            );
        } elseif ($dateChanged) {
            $changeDescription = sprintf(
                'تاریخ را از %s به %s',
                display_date(DateTimeImmutable::createFromFormat('Y-m-d', $oldDate)),
                display_date($newDateObj)
            );
        } else {
            $changeDescription = sprintf(
                'ساعت را از %s تا %s به %s تا %s',
                to_persian_digits($oldStartTime),
                to_persian_digits($oldEndTime),
                to_persian_digits($newStartTime),
                to_persian_digits($newEndTime)
            );
        }

        log_activity_for_user(
            $user,
            'reservation_change_date',
            sprintf(
                'کاربر %s در رزرو «%s» (%s) %s تغییر داد.',
                $user['full_name'],
                $existing['description'],
                room_label($room),
                $changeDescription
            ),
            'reservation',
            $reservationId
        );

        flash($isAdminHere
            ? 'رزرو با موفقیت تغییر کرد.'
            : 'درخواست تغییر ثبت شد و برای تایید مجدد نزد ادمین ارسال شد.');
    } elseif ($action === 'approve') {
        if (!$isAdmin) {
            throw new RuntimeException('فقط ادمین اجازه تایید رزرو را دارد.');
        }

        $reservationId = (int) ($_POST['reservation_id'] ?? 0);
        if ($reservationId <= 0) {
            throw new RuntimeException('رزرو انتخاب‌شده معتبر نیست.');
        }

        $stmt = db()->prepare("SELECT * FROM reservations WHERE id = ? AND status = 'pending'");
        $stmt->execute([$reservationId]);
        $reservation = $stmt->fetch();

        if (!$reservation) {
            throw new RuntimeException('این درخواست یافت نشد (ممکن است قبلاً بررسی شده باشد).');
        }

        if ($adminRoom !== null && normalize_room($reservation['room'] ?? 'general') !== $adminRoom) {
            throw new RuntimeException('شما فقط اجازه تایید درخواست‌های سالن خودتان را دارید.');
        }

        // The admin can adjust the requested time slot right on the approve
        // form before confirming it. If start_time/end_time weren't sent
        // (or are blank), fall back to whatever was originally requested.
        $approveStartTime = trim((string) ($_POST['start_time'] ?? ''));
        $approveEndTime = trim((string) ($_POST['end_time'] ?? ''));
        if ($approveStartTime === '') {
            $approveStartTime = substr((string) $reservation['start_time'], 0, 5);
        }
        if ($approveEndTime === '') {
            $approveEndTime = substr((string) $reservation['end_time'], 0, 5);
        }

        $timeWasChanged = $approveStartTime !== substr((string) $reservation['start_time'], 0, 5)
            || $approveEndTime !== substr((string) $reservation['end_time'], 0, 5);

        if ($timeWasChanged) {
            if (!is_valid_slot_time($approveStartTime) || !is_valid_slot_time($approveEndTime)) {
                throw new RuntimeException('ساعت انتخاب‌شده برای تایید معتبر نیست.');
            }
            if (time_to_minutes($approveStartTime) >= time_to_minutes($approveEndTime)) {
                throw new RuntimeException('ساعت پایان باید بعد از ساعت شروع باشد.');
            }
        }

        // If this slot was already approved for someone else in the meantime
        // (e.g. the admin booked directly), don't silently double-book it.
        $approvedConflictStmt = db()->prepare(
            "SELECT id FROM reservations
             WHERE reservation_date = ? AND start_time < ? AND end_time > ? AND id != ? AND status = 'approved' AND room = ?"
        );
        $approvedConflictStmt->execute([
            $reservation['reservation_date'],
            $approveEndTime,
            $approveStartTime,
            $reservationId,
            $reservation['room'] ?? 'general',
        ]);
        if ($approvedConflictStmt->fetch()) {
            throw new RuntimeException('این بازه با یک رزرو تایید شده دیگر تداخل دارد. ابتدا آن را لغو کنید.');
        }

        // This is the "choose between them" step: approving one request for
        // a slot automatically rejects the other pending requests that
        // compete for the same (overlapping) slot. Uses the (possibly
        // admin-adjusted) approved time, not the originally requested one.
        $competingStmt = db()->prepare(
            "SELECT id FROM reservations
             WHERE reservation_date = ? AND start_time < ? AND end_time > ? AND id != ? AND status = 'pending' AND room = ?"
        );
        $competingStmt->execute([
            $reservation['reservation_date'],
            $approveEndTime,
            $approveStartTime,
            $reservationId,
            $reservation['room'] ?? 'general',
        ]);
        $competing = $competingStmt->fetchAll();

        if ($competing) {
            $competingIds = array_column($competing, 'id');
            $placeholders = implode(',', array_fill(0, count($competingIds), '?'));

            db()->beginTransaction();
            try {
                $rejectStmt = db()->prepare("DELETE FROM reservations WHERE id IN ($placeholders)");
                $rejectStmt->execute($competingIds);

                $updateStmt = db()->prepare("UPDATE reservations SET status = 'approved', start_time = ?, end_time = ? WHERE id = ?");
                $updateStmt->execute([$approveStartTime, $approveEndTime, $reservationId]);

                db()->commit();
            } catch (Throwable $e) {
                db()->rollBack();
                throw $e;
            }

            foreach ($competing as $rejected) {
                log_activity_for_user(
                    $user,
                    'reservation_auto_reject',
                    sprintf(
                        'ادمین %s رزرو «%s» را تایید کرد و درخواست هم‌زمان «%s» (%s) به‌طور خودکار رد شد.',
                        $user['full_name'],
                        $reservation['description'],
                        $rejected['description'],
                        $rejected['user_full_name']
                    ),
                    'reservation',
                    (int) $rejected['id']
                );
            }
        } else {
            $updateStmt = db()->prepare("UPDATE reservations SET status = 'approved', start_time = ?, end_time = ? WHERE id = ?");
            $updateStmt->execute([$approveStartTime, $approveEndTime, $reservationId]);
        }

        log_activity_for_user(
            $user,
            'reservation_approve',
            sprintf(
                'ادمین %s رزرو «%s» (%s، %s) از %s را تایید کرد%s.',
                $user['full_name'],
                $reservation['description'],
                display_date(DateTimeImmutable::createFromFormat('Y-m-d', $reservation['reservation_date'])),
                room_label($reservation['room'] ?? 'general'),
                $reservation['user_full_name'],
                $timeWasChanged
                    ? sprintf(
                        ' و ساعت آن را به %s تغییر داد',
                        to_persian_digits($approveStartTime) . ' - ' . to_persian_digits($approveEndTime)
                    )
                    : ''
            ),
            'reservation',
            $reservationId
        );

        flash($competing
            ? sprintf('رزرو تایید شد و %d درخواست هم‌زمان دیگر به‌طور خودکار رد شد.', count($competing))
            : 'رزرو تایید شد.');
    } elseif ($action === 'cancel') {
        if (!$user) {
            throw new RuntimeException('برای حذف رزرو ابتدا باید وارد سیستم شوید.');
        }

        $reservationId = (int) ($_POST['reservation_id'] ?? 0);
        if ($reservationId <= 0) {
            throw new RuntimeException('رزرو انتخاب‌شده معتبر نیست.');
        }

        $stmt = db()->prepare('SELECT * FROM reservations WHERE id = ?');
        $stmt->execute([$reservationId]);
        $reservation = $stmt->fetch();

        if (!$reservation) {
            throw new RuntimeException('این رزرو یافت نشد (ممکن است قبلاً حذف شده باشد).');
        }

        $isOwner = $reservation['user_id'] !== null
            && (int) $reservation['user_id'] === (int) $user['id'];

        // Same room-scoping as the edit path above: an admin's elevated
        // "cancel anyone's reservation" right only applies within their
        // own room — outside it they're treated as a non-admin, so only
        // their own reservation (if any) can be cancelled.
        $reservationRoom = normalize_room($reservation['room'] ?? 'general');
        $isAdminHere = $isAdmin && ($adminRoom === null || $adminRoom === $reservationRoom);

        if (!$isOwner && !$isAdminHere) {
            throw new RuntimeException('شما اجازه حذف این رزرو را ندارید.');
        }

        $wasPending = $reservation['status'] === 'pending';

        $deleteStmt = db()->prepare('DELETE FROM reservations WHERE id = ?');
        $deleteStmt->execute([$reservationId]);

        $isRejection = $wasPending && $isAdminHere && !$isOwner;

        log_activity_for_user(
            $user,
            $isRejection ? 'reservation_reject' : 'reservation_cancel',
            sprintf(
                '%s رزرو «%s» (%s، %s) متعلق به %s را %s.',
                $isAdminHere ? 'ادمین ' . $user['full_name'] : 'کاربر ' . $user['full_name'],
                $reservation['description'],
                display_date(DateTimeImmutable::createFromFormat('Y-m-d', $reservation['reservation_date'])),
                room_label($reservation['room'] ?? 'general'),
                $reservation['user_full_name'],
                $isRejection ? 'رد کرد' : 'حذف کرد'
            ),
            'reservation',
            $reservationId
        );

        flash($wasPending && $isAdminHere
            ? 'درخواست رزرو رد شد.'
            : 'رزرو با موفقیت حذف شد.');
    } else {
        throw new RuntimeException('درخواست نامعتبر است.');
    }
} catch (RuntimeException $e) {
    // Intentional, user-facing validation/permission messages.
    flash($e->getMessage(), 'error');
} catch (Throwable $e) {
    // Unexpected system error (DB down, missing table/column, etc.) —
    // never show the raw message to the user, just log it and show a
    // generic error so internals aren't exposed.
    error_log('reservation_action error: ' . $e->getMessage());
    flash('خطایی در انجام عملیات رخ داد. لطفا دوباره تلاش کنید.', 'error');
}

header($redirect);
exit;
