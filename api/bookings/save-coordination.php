<?php
declare(strict_types=1);

require_once __DIR__ . '/../../app/bootstrap.php';

emarioh_require_method('POST');

$db = emarioh_db();
$currentUser = emarioh_require_authenticated_user();
$role = (string) ($currentUser['role'] ?? '');

if ($role !== 'client') {
    emarioh_fail('Only the client can schedule or reschedule their office visit.', 403);
}

emarioh_ensure_booking_coordination_columns($db);

$data = emarioh_request_data();
$bookingId = (int) ($data['booking_id'] ?? 0);
$coordDateRaw = trim((string) ($data['coordination_date'] ?? ''));
$coordTimeRaw = trim((string) ($data['coordination_time'] ?? ''));

if ($bookingId <= 0) {
    emarioh_fail('Booking reference is invalid.', 422);
}

$booking = emarioh_find_booking_by_id($db, $bookingId);
if ($booking === null) {
    emarioh_fail('Booking request not found.', 404);
}

if ((int) ($booking['user_id'] ?? 0) !== (int) ($currentUser['id'] ?? 0)) {
    emarioh_fail('You do not have access to this booking.', 403);
}

$status = strtolower(trim((string) ($booking['status'] ?? 'pending_review')));
if ($status !== 'approved') {
    emarioh_fail('Final coordination can only be scheduled for approved bookings.', 422);
}

$coordDateObj = DateTimeImmutable::createFromFormat('Y-m-d', $coordDateRaw);
if (!$coordDateObj instanceof DateTimeImmutable || $coordDateObj->format('Y-m-d') !== $coordDateRaw) {
    emarioh_fail('Please select a valid office visit date.', 422);
}

$todayObj = new DateTimeImmutable('today');
if ($coordDateObj < $todayObj) {
    emarioh_fail('Office visit date cannot be in the past.', 422);
}

$eventDateRaw = trim((string) ($booking['event_date'] ?? ''));
$eventDateObj = DateTimeImmutable::createFromFormat('Y-m-d', $eventDateRaw);
if ($eventDateObj instanceof DateTimeImmutable && $coordDateObj >= $eventDateObj) {
    emarioh_fail('Office visit date must be before your scheduled event date (' . $eventDateObj->format('F j, Y') . ').', 422);
}

if ($coordTimeRaw === '') {
    emarioh_fail('Please select a preferred office visit time.', 422);
}

$timeTs = strtotime('1970-01-01 ' . $coordTimeRaw);
if ($timeTs === false) {
    emarioh_fail('Please select a valid office visit time.', 422);
}
$normalizedTime = date('H:i:s', $timeTs);
$timeShort = date('H:i', $timeTs);
$formattedLabel = emarioh_format_coordination_label($coordDateRaw, $normalizedTime);

$hadPreviousSchedule = trim((string) ($booking['coordination_date'] ?? '')) !== '';
$clientName = trim((string) ($booking['primary_contact'] ?? 'Client'));
$reference = trim((string) ($booking['reference'] ?? 'BK-' . $bookingId));

try {
    $db->prepare('
        UPDATE booking_requests
        SET coordination_date = :coord_date,
            coordination_time = :coord_time
        WHERE id = :id
    ')->execute([
        ':coord_date' => $coordDateRaw,
        ':coord_time' => $normalizedTime,
        ':id' => $bookingId,
    ]);

    $logSummary = sprintf(
        'You %s your final coordination office visit for %s on %s.',
        $hadPreviousSchedule ? 'rescheduled' : 'scheduled',
        $reference,
        $formattedLabel
    );
    emarioh_log_booking_status(
        $db,
        $bookingId,
        (int) ($currentUser['id'] ?? 0),
        $status,
        'coordination_scheduled',
        $hadPreviousSchedule ? 'Office visit rescheduled' : 'Office visit scheduled',
        substr($logSummary, 0, 255),
        'Office visit / final coordination schedule saved by client.'
    );

    emarioh_create_admin_notification($db, [
        'type' => 'coordination_scheduled',
        'title' => $hadPreviousSchedule ? 'Office visit rescheduled' : 'Final coordination scheduled',
        'message' => sprintf(
            '%s %s an office visit for %s on %s.',
            $clientName,
            $hadPreviousSchedule ? 'rescheduled' : 'scheduled',
            $reference,
            $formattedLabel
        ),
        'reference' => $reference,
        'booking_id' => $bookingId,
        'href' => 'admin-bookings.php',
    ]);
} catch (Throwable $throwable) {
    emarioh_fail('Could not save office visit schedule right now. Please try again.', 500);
}

emarioh_success([
    'message' => 'Office visit scheduled for ' . $formattedLabel . '.',
    'booking_id' => $bookingId,
    'coordination_date' => $coordDateRaw,
    'coordination_time' => $timeShort,
    'coordination_label' => $formattedLabel,
]);
