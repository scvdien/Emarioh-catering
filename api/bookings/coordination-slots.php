<?php
declare(strict_types=1);

require_once __DIR__ . '/../../app/bootstrap.php';

emarioh_require_method('GET');

$db = emarioh_db();
$currentUser = emarioh_require_authenticated_user();
$role = strtolower(trim((string) ($currentUser['role'] ?? '')));

if (!in_array($role, ['client', 'admin'], true)) {
    emarioh_fail('You do not have access to office visit availability.', 403);
}

$eventDateRaw = trim((string) ($_GET['event_date'] ?? ''));
$bookingId = (int) ($_GET['booking_id'] ?? 0);
$excludeBookingId = null;
$anchorStartIso = null;
$capMaxIso = null;
$isUnpaidCapped = false;
$reservationExpiresLabel = '';
$targetOptionCount = 5;

if ($bookingId > 0) {
    $booking = emarioh_find_booking_by_id($db, $bookingId);
    if ($booking === null) {
        emarioh_fail('Booking record not found.', 404);
    }

    if ($role === 'client' && (int) ($booking['user_id'] ?? 0) !== (int) ($currentUser['id'] ?? 0)) {
        emarioh_fail('You do not have access to this booking.', 403);
    }

    $excludeBookingId = $bookingId;
    $eventDateRaw = trim((string) ($booking['event_date'] ?? $eventDateRaw));
    $anchorStartIso = (new DateTimeImmutable('today'))->format('Y-m-d');

    $amountPaid = max(0.0, (float) ($booking['invoice_amount_paid'] ?? 0));
    $invoiceStatus = strtolower(trim((string) ($booking['invoice_status'] ?? '')));
    $isPaid = $amountPaid > 0.009 || in_array($invoiceStatus, ['approved', 'paid', 'partially_paid'], true);
    $expiresAtRaw = trim((string) ($booking['reservation_expires_at'] ?? ''));

    if (!$isPaid && $expiresAtRaw !== '') {
        $expTs = strtotime($expiresAtRaw);
        if ($expTs !== false) {
            $capMaxIso = date('Y-m-d', $expTs);
            $isUnpaidCapped = true;
            $reservationExpiresLabel = date('M j, Y', $expTs);
        }
    } elseif ($isPaid) {
        $targetOptionCount = 8;
    }
}

$eventDateObj = DateTimeImmutable::createFromFormat('!Y-m-d', $eventDateRaw);
if (!$eventDateObj instanceof DateTimeImmutable || $eventDateObj->format('Y-m-d') !== $eventDateRaw) {
    emarioh_fail('Please choose a valid event date first.', 422);
}

$availability = emarioh_compute_available_coordination_dates(
    $db,
    $eventDateRaw,
    $excludeBookingId,
    $anchorStartIso,
    $capMaxIso,
    $targetOptionCount
);

emarioh_success([
    'event_date' => $eventDateRaw,
    'dates' => $availability['dates'],
    'time_slots' => $availability['time_slots'],
    'hard_max_iso' => $availability['hard_max_iso'],
    'hard_max_label' => $availability['hard_max_label'],
    'effective_max_iso' => $availability['effective_max_iso'],
    'effective_max_label' => $availability['effective_max_label'],
    'cutoff_days' => $availability['cutoff_days'],
    'max_visits_per_day' => $availability['max_visits_per_day'],
    'skipped_busy_count' => $availability['skipped_busy_count'],
    'is_unpaid_capped' => $isUnpaidCapped,
    'reservation_expires_label' => $reservationExpiresLabel,
]);
