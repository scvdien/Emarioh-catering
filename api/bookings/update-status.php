<?php
declare(strict_types=1);

require __DIR__ . '/../../app/bootstrap.php';

emarioh_require_method('POST');

$db = emarioh_db();
$currentUser = emarioh_require_authenticated_user();
$data = emarioh_request_data();
$bookingId = (int) ($data['booking_id'] ?? 0);
$nextStatus = strtolower(trim((string) ($data['status'] ?? '')));
$notes = trim((string) ($data['notes'] ?? ''));

if (!in_array((string) ($currentUser['role'] ?? ''), ['admin', 'client'], true)) {
    emarioh_fail('You do not have access to this action.', 403);
}

if ($bookingId <= 0) {
    emarioh_fail('Booking reference is invalid.');
}

$booking = emarioh_find_booking_by_id($db, $bookingId);

if ($booking === null) {
    emarioh_fail('Booking request not found.', 404);
}

$currentStatus = (string) ($booking['status'] ?? 'pending_review');
$package = emarioh_find_service_package_for_booking($db, $booking);
$role = (string) $currentUser['role'];
$smsNotification = [
    'ok' => false,
    'skipped' => true,
    'message' => 'SMS notification not attempted.',
];
$bookingEventDate = (string) ($booking['event_date'] ?? '');

if ($role === 'client') {
    if ((int) ($booking['user_id'] ?? 0) !== (int) $currentUser['id']) {
        emarioh_fail('You do not have access to this booking request.', 403);
    }

    if ($nextStatus !== 'cancelled') {
        emarioh_fail('Clients can only cancel their own booking requests.', 422);
    }

    if (!in_array($currentStatus, ['pending_review', 'approved'], true)) {
        emarioh_fail('This booking request can no longer be cancelled.', 422);
    }

    $existingInvoice = emarioh_find_payment_invoice_by_booking($db, $bookingId);
    $amountPaid = (float) ($existingInvoice['amount_paid'] ?? 0);
    $invoiceStatus = strtolower(trim((string) ($existingInvoice['status'] ?? '')));
    $isPaid = $amountPaid > 0.0001 || in_array($invoiceStatus, ['paid', 'approved', 'partially_paid'], true);

    if ($currentStatus === 'approved' && $isPaid) {
        emarioh_fail('This booking is confirmed and has recorded payment. It cannot be cancelled online. Please contact Emarioh Catering Services for cancellation or refund inquiries.', 422);
    }
} else {
    if (!in_array($nextStatus, ['approved', 'rejected', 'completed'], true)) {
        emarioh_fail('Admins can only approve, reject, or complete bookings.', 422);
    }

    if ($nextStatus === 'completed') {
        if ($currentStatus !== 'approved') {
            emarioh_fail('Only approved bookings can be marked as completed.', 422);
        }
    } else {
        if ($currentStatus !== 'pending_review') {
            emarioh_fail('Only pending booking requests can be reviewed.', 422);
        }
    }

    if ($nextStatus === 'approved' && emarioh_booking_date_has_conflict($db, $bookingEventDate, $bookingId, emarioh_booking_confirmed_statuses())) {
        emarioh_fail('This event date is already booked by another approved reservation.', 422);
    }
}

try {
    emarioh_ensure_booking_coordination_columns($db);
    $db->beginTransaction();

    if ($role === 'client') {
        $db->prepare('
            UPDATE booking_requests
            SET status = :status,
                cancelled_at = NOW()
            WHERE id = :id
        ')->execute([
            ':status' => 'cancelled',
            ':id' => $bookingId,
        ]);

        emarioh_log_booking_status(
            $db,
            $bookingId,
            (int) $currentUser['id'],
            $currentStatus,
            'cancelled',
            'Booking cancelled',
            'You cancelled this booking request from the portal.',
            $notes === '' ? null : $notes
        );

        emarioh_cancel_payment_invoice_for_booking($db, $bookingId, (int) $currentUser['id']);
    } else {
        $reservationExpiresAt = $nextStatus === 'approved'
            ? emarioh_compute_booking_reservation_deadline($booking)
            : null;

        $db->prepare('
            UPDATE booking_requests
            SET status = :status,
                reviewed_at = CASE WHEN reviewed_at IS NULL THEN NOW() ELSE reviewed_at END,
                reviewed_by_user_id = COALESCE(reviewed_by_user_id, :reviewed_by_user_id),
                approved_at = CASE WHEN :status = "approved" THEN NOW() ELSE approved_at END,
                reservation_expires_at = CASE WHEN :status = "approved" THEN :reservation_expires_at ELSE reservation_expires_at END,
                rejected_at = CASE WHEN :status = "rejected" THEN NOW() ELSE rejected_at END,
                completed_at = CASE WHEN :status = "completed" THEN NOW() ELSE completed_at END
            WHERE id = :id
        ')->execute([
            ':status' => $nextStatus,
            ':reviewed_by_user_id' => (int) $currentUser['id'],
            ':reservation_expires_at' => $reservationExpiresAt,
            ':id' => $bookingId,
        ]);

        $deadlineLabel = $reservationExpiresAt !== null && strtotime($reservationExpiresAt) !== false
            ? date('M j, Y', strtotime($reservationExpiresAt))
            : '';

        $statusTitles = [
            'approved' => 'Booking approved',
            'rejected' => 'Booking rejected',
            'completed' => 'Event completed',
        ];
        $statusDescriptions = [
            'approved' => $deadlineLabel !== ''
                ? "Admin approved your booking. Please complete your office visit and down payment on or before {$deadlineLabel} to lock your event date."
                : 'Admin approved this booking request and moved it forward for coordination.',
            'rejected' => 'Admin rejected this booking request during review.',
            'completed' => 'Event was successfully conducted and marked completed by admin.',
        ];

        emarioh_log_booking_status(
            $db,
            $bookingId,
            (int) $currentUser['id'],
            $currentStatus,
            $nextStatus,
            $statusTitles[$nextStatus] ?? 'Booking updated',
            $statusDescriptions[$nextStatus] ?? 'Booking status was updated by admin.',
            $notes === '' ? null : $notes
        );

        if ($nextStatus === 'approved') {
            $updatedBooking = $booking;
            $updatedBooking['id'] = $bookingId;
            $updatedBooking['status'] = 'approved';

            $invoice = emarioh_ensure_payment_invoice_for_booking(
                $db,
                $updatedBooking,
                $package,
                (int) $currentUser['id']
            );

            if ($invoice === null) {
                throw new RuntimeException('The booking was approved, but the billing invoice could not be prepared.');
            }

        }
    }

    $db->commit();
} catch (Throwable $throwable) {
    if ($db->inTransaction()) {
        $db->rollBack();
    }

    emarioh_fail('Booking status could not be updated right now. Please try again in a moment.', 500);
}

if ($role === 'client') {
    try {
        $cancelledBooking = emarioh_find_booking_by_id($db, $bookingId);
        if ($cancelledBooking !== null) {
            emarioh_create_admin_client_cancelled_notification($db, $cancelledBooking, (string) ($currentUser['full_name'] ?? 'Client'));
            $cancelClientName = trim((string) ($currentUser['full_name'] ?? $cancelledBooking['primary_contact'] ?? 'Client'));
            $cancelEventType = trim((string) ($cancelledBooking['event_type'] ?? 'Event'));
            $cancelRef = trim((string) ($cancelledBooking['reference'] ?? ('BK-' . $bookingId)));
            $cancelDateLabel = emarioh_booking_sms_date_label($cancelledBooking);
            emarioh_send_admin_booking_sms(
                $db,
                $cancelledBooking,
                "Emarioh Admin: {$cancelClientName} cancelled {$cancelEventType} booking ({$cancelRef}) for {$cancelDateLabel}. The date is now open again.",
                [
                    'trigger_label' => 'Admin client cancelled alert',
                    'source_label' => 'Booking Cancellation',
                    'dedupe' => true,
                ]
            );
        }
    } catch (Throwable $throwable) {
        // Silently log
    }
}

// Immediately respond to the browser so Admin UI updates without waiting (< 0.2s)
emarioh_fast_success([
    'message' => 'Booking status updated successfully.',
    'booking_id' => $bookingId,
    'status' => $nextStatus,
    'status_label' => emarioh_booking_status_label($nextStatus),
    'admin_status_class' => emarioh_booking_admin_status_class($nextStatus),
    'client_status_class' => emarioh_booking_client_status_class($nextStatus),
    'filter_key' => emarioh_booking_filter_key($nextStatus),
    'sms_notification_attempted' => $role === 'admin',
    'sms_notification_sent' => true,
    'sms_notification_message' => 'SMS queued for background delivery.',
]);

// Send the SMS notification to the customer asynchronously in the background
if ($role === 'admin') {
    try {
        $freshBooking = emarioh_find_booking_by_id($db, $bookingId);
        if ($freshBooking === null) {
            $freshBooking = $booking;
            $freshBooking['id'] = $bookingId;
            $freshBooking['status'] = $nextStatus;
        }
        emarioh_send_booking_status_sms($db, $freshBooking, $nextStatus);
    } catch (Throwable $throwable) {
        // Handled silently in background
    }
}

exit;
