<?php
declare(strict_types=1);

// AJAX endpoint used by the "notify_sms" checkbox inside the reservation
// details modal when an admin is looking at a reservation that isn't
// their own (so the normal edit form isn't available to them). Lets an
// admin turn SMS on/off for one specific reservation regardless of who
// booked it, without touching any other field on the reservation.

require_once __DIR__ . '/bootstrap.php';
session_start();
require_once __DIR__ . '/functions.php';

header('Content-Type: application/json; charset=utf-8');

$user = current_user();
$isAdmin = $user !== null && (($user['role'] ?? '') === 'admin');

if (!$isAdmin) {
    http_response_code(403);
    echo json_encode(['ok' => false, 'error' => 'forbidden'], JSON_UNESCAPED_UNICODE);
    exit;
}

$reservationId = (int) ($_POST['reservation_id'] ?? 0);
$enabled = ($_POST['notify_sms'] ?? '') === '1';

if ($reservationId <= 0) {
    http_response_code(400);
    echo json_encode(['ok' => false, 'error' => 'invalid_id'], JSON_UNESCAPED_UNICODE);
    exit;
}

try {
    $stmt = db()->prepare('SELECT * FROM reservations WHERE id = ?');
    $stmt->execute([$reservationId]);
    $reservation = $stmt->fetch();

    if (!$reservation) {
        http_response_code(404);
        echo json_encode(['ok' => false, 'error' => 'not_found'], JSON_UNESCAPED_UNICODE);
        exit;
    }

    // Same room-scoping as every other admin action in reservation_action.php:
    // a room-scoped admin can only touch reservations inside their own room.
    $adminRoom = admin_room($user);
    $reservationRoom = normalize_room($reservation['room'] ?? 'general');
    if ($adminRoom !== null && $adminRoom !== $reservationRoom) {
        http_response_code(403);
        echo json_encode(['ok' => false, 'error' => 'out_of_scope'], JSON_UNESCAPED_UNICODE);
        exit;
    }

    set_reservation_notify_sms($reservationId, $enabled);

    log_activity_for_user(
        $user,
        'sms_settings_change',
        sprintf(
            'ادمین %s ارسال پیامک برای رزرو «%s» را %s کرد.',
            $user['full_name'],
            $reservation['description'],
            $enabled ? 'فعال' : 'غیرفعال'
        ),
        'reservation',
        $reservationId
    );

    echo json_encode(['ok' => true, 'notify_sms' => $enabled], JSON_UNESCAPED_UNICODE);
} catch (Throwable $e) {
    error_log('toggle_reservation_sms error: ' . $e->getMessage());
    http_response_code(500);
    echo json_encode(['ok' => false, 'error' => 'server_error'], JSON_UNESCAPED_UNICODE);
}
