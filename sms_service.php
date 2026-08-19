<?php
declare(strict_types=1);

require_once __DIR__ . '/sms_config.php';

// ---------------------------------------------------------------------
// SMS webservice connector — matches webservice-postman-collection.json
// (endpoint: POST {base_url}/webservice/rest/sendMessageOneToMany).
//
// send_sms() is the only function that talks to the panel. It sends one
// message to a batch of destinations in a single request (that's what
// "OneToMany" means here) and reads the panel's errorModel.errorCode to
// decide success/failure. Fill in SMS_API_BASE_URL / SMS_API_USERNAME /
// SMS_API_PASSWORD / SMS_ORIGINATOR in config.php with your real account
// details — the request shape itself already matches the panel's API.
// ---------------------------------------------------------------------

// Error codes the panel returns in errorModel.errorCode (from the
// Postman collection's docs) — used only for clearer log messages.
const SMS_ERROR_MESSAGES = [
    0 => 'success',
    -101 => 'authentication error',
    -103 => 'invalid originator',
    -104 => 'low credit',
    -105 => 'malformed request',
    -107 => 'invalid destination',
    -110 => 'invalid ip',
    -119 => 'service not active',
    -201 => 'internal error',
];

// Whether the admin has turned the "ارسال پیامک به افراد دعوت‌شده"
// checkbox on for everyone. Stored in app_settings (setting_key =
// 'sms_enabled'), '1' = on, anything else = off.
function sms_feature_enabled(): bool
{
    try {
        $stmt = db()->prepare("SELECT setting_value FROM app_settings WHERE setting_key = 'sms_enabled'");
        $stmt->execute();
        return $stmt->fetchColumn() === '1';
    } catch (Throwable $e) {
        // If the settings table isn't reachable for some reason, default
        // to "feature off" rather than silently sending SMS nobody asked for.
        return false;
    }
}

// Admin-only toggle for the feature above.
function set_sms_feature_enabled(bool $enabled): void
{
    $stmt = db()->prepare(
        "INSERT INTO app_settings (setting_key, setting_value) VALUES ('sms_enabled', ?)
         ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value)"
    );
    $stmt->execute([$enabled ? '1' : '0']);
}

// Sends one message to a batch of mobile numbers via sendMessageOneToMany.
// Returns true only when the HTTP call succeeds AND the panel's own
// errorModel.errorCode is 0 (its definition of success). Never throws —
// a failed text should never break the reservation that triggered it.
function send_sms(string $message, array $destinations): bool
{
    $destinations = array_values(array_filter(array_map('trim', $destinations), function ($d) {
        return $d !== '';
    }));
    if (!$destinations || SMS_API_BASE_URL === '' || SMS_API_USERNAME === '') {
        return false;
    }

    $payload = [
        'username' => SMS_API_USERNAME,
        'password' => SMS_API_PASSWORD,
        'originator' => SMS_ORIGINATOR,
        'content' => $message,
        'destinations' => $destinations,
    ];

    $url = rtrim(SMS_API_BASE_URL, '/') . '/webservice/rest/sendMessageOneToMany';

    try {
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_POST => true,
            CURLOPT_HTTPHEADER => ['Content-Type: application/json'],
            CURLOPT_POSTFIELDS => json_encode($payload, JSON_UNESCAPED_UNICODE),
            CURLOPT_TIMEOUT => 10,
        ]);
        $response = curl_exec($ch);
        $status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $curlError = curl_error($ch);
        curl_close($ch);

        if ($response === false) {
            error_log('send_sms curl error: ' . $curlError);
            return false;
        }

        $data = json_decode($response, true);
        $errorCode = $data['errorModel']['errorCode'] ?? null;

        if ($status < 200 || $status >= 300 || $errorCode !== 0) {
            error_log(sprintf(
                'send_sms failed: HTTP %d, errorCode=%s (%s), message=%s, body=%s',
                $status,
                $errorCode === null ? 'null' : (string) $errorCode,
                SMS_ERROR_MESSAGES[$errorCode] ?? 'unknown',
                (string) ($data['errorModel']['message'] ?? ''),
                $response
            ));
            return false;
        }

        return true;
    } catch (Throwable $e) {
        error_log('send_sms error: ' . $e->getMessage());
        return false;
    }
}

// The text every invited person receives. This is only a placeholder —
// replace it with your own wording/format whenever you're ready
// (that's the "template" mentioned as being added later).
function build_invitee_sms_message(array $reservation): string
{
    $dateObj = DateTimeImmutable::createFromFormat('Y-m-d', (string) $reservation['reservation_date']);

    return sprintf(
        'جلسه «%s» در تاریخ %s ساعت %s تا %s برگزار می‌شود.',
        (string) $reservation['description'],
        $dateObj !== false ? display_date($dateObj) : (string) $reservation['reservation_date'],
        to_persian_digits(substr((string) $reservation['start_time'], 0, 5)),
        to_persian_digits(substr((string) $reservation['end_time'], 0, 5))
    );
}

// Sends the same message, in one request, to every invitee saved for
// this reservation who has a mobile number on file. Only called when the
// admin has the feature turned on AND the person submitting the form
// checked the box. A provider-side failure is logged and doesn't break
// the reservation flow that triggered it.
function send_sms_to_invitees(int $reservationId, array $reservation): void
{
    if (!sms_feature_enabled()) {
        return;
    }

    $invitees = invitee_mobiles_for_reservation($reservationId);
    if (!$invitees) {
        return;
    }

    $message = build_invitee_sms_message($reservation);
    $destinations = array_column($invitees, 'mobile');

    send_sms($message, $destinations);
}
