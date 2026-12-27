<?php
declare(strict_types=1);

require_once __DIR__ . '/../../app/bootstrap.php';

emarioh_require_method('POST');

$db = emarioh_db();
$currentUser = emarioh_require_authenticated_user();
$role = (string) ($currentUser['role'] ?? '');

if ($role !== 'client') {
    emarioh_fail('Only the client can schedule their office visit.', 403);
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

$existingCoordDate = trim((string) ($booking['coordination_date'] ?? ''));
if ($existingCoordDate !== '') {
    emarioh_fail('Your office visit schedule is already fixed and cannot be rescheduled online. Please contact Emarioh Catering Services directly for urgent concerns.', 422);
}

$coordDateObj = DateTimeImmutable::createFromFormat('!Y-m-d', $coordDateRaw);
if (!$coordDateObj instanceof DateTimeImmutable || $coordDateObj->format('Y-m-d') !== $coordDateRaw) {
    emarioh_fail('Please select a valid office visit date.', 422);
}

$todayObj = new DateTimeImmutable('today');
if ($coordDateObj < $todayObj) {
    emarioh_fail('Office visit date cannot be in the past.', 422);
}

$eventDateRaw = trim((string) ($booking['event_date'] ?? ''));
$eventDateObj = DateTimeImmutable::createFromFormat('!Y-m-d', $eventDateRaw);
$cutoffDays = emarioh_coordination_min_cutoff_days_before_event();
if ($eventDateObj instanceof DateTimeImmutable) {
    $hardMaxDateObj = $eventDateObj->modify('-' . $cutoffDays . ' days');
    if ($coordDateObj > $hardMaxDateObj) {
        emarioh_fail(sprintf(
            'Office visit must be scheduled at least %d days before your event date (latest allowed: %s).',
            $cutoffDays,
            $hardMaxDateObj->format('F j, Y')
        ), 422);
    }
}

$amountPaid = max(0.0, (float) ($booking['invoice_amount_paid'] ?? 0));
$invoiceStatus = strtolower(trim((string) ($booking['invoice_status'] ?? '')));
$isPaid = $amountPaid > 0.009 || in_array($invoiceStatus, ['approved', 'paid', 'partially_paid'], true);
$expiresAtRaw = trim((string) ($booking['reservation_expires_at'] ?? ''));
$capMaxIso = null;

if (!$isPaid && $expiresAtRaw !== '') {
    $expTs = strtotime($expiresAtRaw);
    if ($expTs !== false) {
        $capMaxIso = date('Y-m-d', $expTs);
        $capDateObj = DateTimeImmutable::createFromFormat('!Y-m-d', $capMaxIso);
        if ($capDateObj instanceof DateTimeImmutable && $coordDateObj > $capDateObj) {
            emarioh_fail(
                'Unpaid reservations must complete their office visit on or before ' . $capDateObj->format('F j, Y') . '. Settle your down payment first to reschedule to a later date.',
                422
            );
        }
    }
}

$availability = emarioh_compute_available_coordination_dates(
    $db,
    $eventDateRaw,
    $bookingId,
    $todayObj->format('Y-m-d'),
    $capMaxIso,
    $isPaid ? 8 : 5
);
$allowedDateIsos = array_column($availability['dates'] ?? [], 'iso');
if (!in_array($coordDateRaw, $allowedDateIsos, true)) {
    emarioh_fail('That office visit date is not available. Please select one of the available office visit dates shown by the system.', 422);
}

if ($coordTimeRaw === '') {
    emarioh_fail('Please select a preferred office visit time.', 422);
}

$allowedTimeSlots = array_column(emarioh_coordination_time_slots(), 'value');
$timeShortCandidate = substr($coordTimeRaw, 0, 5);
if (!in_array($timeShortCandidate, $allowedTimeSlots, true)) {
    emarioh_fail('Please select a valid office visit time between 9:00 AM and 5:00 PM.', 422);
}

$timeTs = strtotime('1970-01-01 ' . $timeShortCandidate . ':00');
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
