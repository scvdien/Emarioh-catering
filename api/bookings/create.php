<?php
declare(strict_types=1);

require __DIR__ . '/../../app/bootstrap.php';

emarioh_require_method('POST');

$db = emarioh_db();
$currentUser = emarioh_require_role('client');
$data = emarioh_request_data();
emarioh_ensure_booking_coordination_columns($db);
emarioh_ensure_booking_addons_table($db);

$blockingBooking = emarioh_find_client_active_upcoming_booking($db, (int) $currentUser['id']);

if ($blockingBooking !== null) {
    emarioh_fail(
        emarioh_client_active_booking_block_message($blockingBooking),
        409,
        [
            'blocking_booking' => emarioh_client_active_booking_payload($blockingBooking),
        ]
    );
}

$eventType = emarioh_normalize_name((string) ($data['event_type'] ?? ''));
$eventDateValue = trim((string) ($data['event_date'] ?? ''));
$eventTimeValue = trim((string) ($data['event_time'] ?? ''));
$coordinationDateValue = trim((string) ($data['coordination_date'] ?? ''));
$coordinationTimeValue = trim((string) ($data['coordination_time'] ?? ''));
$guestCount = (int) ($data['guest_count'] ?? 0);
$venueOption = strtolower(trim((string) ($data['venue_option'] ?? 'own')));
$venueName = emarioh_normalize_name((string) ($data['venue_name'] ?? ''));
$packageCategoryValue = trim((string) ($data['package_category_value'] ?? ''));
$packageSelectionValue = trim((string) ($data['package_selection_value'] ?? ''));
$packageLabel = trim((string) ($data['package_label'] ?? ''));
$packageTierLabel = trim((string) ($data['package_tier_label'] ?? ''));
$packageTierPrice = trim((string) ($data['package_tier_price'] ?? ''));
$packageAllowsDownPayment = !empty($data['package_allows_down_payment']);
$packageDownPaymentAmount = trim((string) ($data['package_down_payment_amount'] ?? ''));
$primaryContact = emarioh_format_person_name((string) ($data['primary_contact'] ?? ''));
$primaryMobile = emarioh_normalize_mobile((string) ($data['primary_mobile'] ?? ''));
$primaryEmail = strtolower(trim((string) ($data['primary_email'] ?? '')));
$alternateContact = trim((string) ($data['alternate_contact'] ?? ''));
$eventNotes = trim((string) ($data['event_notes'] ?? ''));
$requestedAddons = is_array($data['requested_addons'] ?? null) ? $data['requested_addons'] : [];

if ($eventType === '') {
    emarioh_fail('Please select an event type.');
}

$eventDate = DateTimeImmutable::createFromFormat('!Y-m-d', $eventDateValue);
$today = new DateTimeImmutable('today');
$minEventDate = emarioh_booking_minimum_event_date();
$minPrepDays = emarioh_booking_min_prep_days();

if (!$eventDate || $eventDate->format('Y-m-d') !== $eventDateValue) {
    emarioh_fail('Please choose a valid event date.');
}

if ($eventDate < $today) {
    emarioh_fail('Please choose an event date that is not in the past.');
}

if ($eventDate < $minEventDate) {
    emarioh_fail(sprintf(
        'Events require at least %d full days of preparation before the event date (earliest available: %s).',
        $minPrepDays,
        $minEventDate->format('F j, Y')
    ));
}

if (emarioh_booking_date_has_conflict($db, $eventDateValue)) {
    emarioh_fail('The selected event date is already reserved. Please choose another date.', 409);
}

$eventTime = DateTimeImmutable::createFromFormat('H:i', $eventTimeValue);

if (!$eventTime || $eventTime->format('H:i') !== $eventTimeValue) {
    emarioh_fail('Please choose a valid event start time.');
}

$coordAvailability = emarioh_compute_available_coordination_dates($db, $eventDateValue);
$allowedCoordDates = array_column($coordAvailability['dates'] ?? [], 'iso');
$allowedCoordTimes = array_column(emarioh_coordination_time_slots(), 'value');

if ($allowedCoordDates === []) {
    emarioh_fail('No office visit dates are available before this event date. Please choose a slightly later event date.', 422);
}

if ($coordinationDateValue === '' || !in_array($coordinationDateValue, $allowedCoordDates, true)) {
    emarioh_fail('Please choose one of the available office visit dates provided by the system (at least ' . emarioh_coordination_min_cutoff_days_before_event() . ' days before your event).', 422);
}

$normalizedCoordTimeShort = substr($coordinationTimeValue, 0, 5);
if ($normalizedCoordTimeShort === '' || !in_array($normalizedCoordTimeShort, $allowedCoordTimes, true)) {
    emarioh_fail('Please choose a valid office visit time between 9:00 AM and 5:00 PM.', 422);
}
$normalizedCoordTimeSql = $normalizedCoordTimeShort . ':00';
$formattedCoordLabel = emarioh_format_coordination_label($coordinationDateValue, $normalizedCoordTimeSql);

if ($packageSelectionValue === '' || $packageLabel === '') {
    emarioh_fail('Please choose a package before submitting your request.');
}

$packageCode = trim((string) explode('::', $packageSelectionValue, 2)[0]);
$packageRecord = emarioh_find_service_package_by_code($db, $packageCode);

if ($packageRecord !== null && strtolower(trim((string) ($packageRecord['group_key'] ?? ''))) === 'celebration') {
    $resolvedCelebrationGuests = emarioh_parse_guest_count_hint($packageTierLabel);
    if ($resolvedCelebrationGuests === null) {
        $resolvedCelebrationGuests = emarioh_parse_guest_count_hint((string) ($packageRecord['guest_label'] ?? ''));
    }
    $guestCount = $resolvedCelebrationGuests !== null && $resolvedCelebrationGuests >= 50
        ? $resolvedCelebrationGuests
        : 50;
}

if ($guestCount < 50) {
    emarioh_fail('Per-head and celebration packages require a minimum of 50 guests.');
}

if (!in_array($venueOption, ['own', 'emarioh'], true)) {
    emarioh_fail('Please choose a valid venue option.');
}

if ($venueOption === 'emarioh') {
    $venueName = 'Emarioh In-House Venue';
}

if ($venueName === '') {
    emarioh_fail('Please provide the venue or event location.');
}

if ($primaryContact === '') {
    emarioh_fail('Please provide the main contact name.');
}

if (!emarioh_is_valid_mobile($primaryMobile)) {
    emarioh_fail('Please enter a valid Philippine mobile number.');
}

if ($primaryEmail !== '' && filter_var($primaryEmail, FILTER_VALIDATE_EMAIL) === false) {
    emarioh_fail('Please enter a valid email address.');
}

if ($packageRecord !== null) {
    $currentPackageAllowsDownPayment = (int) ($packageRecord['allow_down_payment'] ?? 0) === 1;
    $currentPackageDownPaymentAmount = $currentPackageAllowsDownPayment
        ? emarioh_resolve_package_down_payment_amount_label($packageRecord, $packageTierLabel)
        : '';

    $packageAllowsDownPayment = $currentPackageAllowsDownPayment && $currentPackageDownPaymentAmount !== '';

    if ($currentPackageAllowsDownPayment) {
        $packageDownPaymentAmount = $currentPackageDownPaymentAmount;
    } else {
        $packageDownPaymentAmount = '';
    }
}

$reference = emarioh_generate_booking_reference($db);
$dateLockAcquired = false;

try {
    $dateLockAcquired = emarioh_acquire_booking_date_lock($db, $eventDateValue);

    if (!$dateLockAcquired) {
        emarioh_fail('Another booking is being submitted for this date. Please try again in a moment.', 409);
    }

    $db->beginTransaction();

    if (emarioh_booking_date_has_conflict($db, $eventDateValue)) {
        $db->rollBack();
        emarioh_release_booking_date_lock($db, $eventDateValue);
        $dateLockAcquired = false;

        emarioh_fail('The selected event date was just reserved by another client. Please choose another date.', 409);
    }

    emarioh_upsert_client_profile(
        $db,
        (int) $currentUser['id'],
        $primaryEmail === '' ? null : $primaryEmail,
        $alternateContact === '' ? null : $alternateContact
    );

    $db->prepare('
        INSERT INTO booking_requests (
            reference,
            user_id,
            event_type,
            event_date,
            event_time,
            coordination_date,
            coordination_time,
            guest_count,
            venue_option,
            venue_name,
            package_category_value,
            package_selection_value,
            package_label,
            package_id,
            package_tier_label,
            package_tier_price,
            package_allows_down_payment,
            package_down_payment_amount,
            primary_contact,
            primary_mobile,
            primary_email,
            alternate_contact,
            event_notes,
            booking_source
        ) VALUES (
            :reference,
            :user_id,
            :event_type,
            :event_date,
            :event_time,
            :coordination_date,
            :coordination_time,
            :guest_count,
            :venue_option,
            :venue_name,
            :package_category_value,
            :package_selection_value,
            :package_label,
            :package_id,
            :package_tier_label,
            :package_tier_price,
            :package_allows_down_payment,
            :package_down_payment_amount,
            :primary_contact,
            :primary_mobile,
            :primary_email,
            :alternate_contact,
            :event_notes,
            :booking_source
        )
    ')->execute([
        ':reference' => $reference,
        ':user_id' => (int) $currentUser['id'],
        ':event_type' => $eventType,
        ':event_date' => $eventDateValue,
        ':event_time' => $eventTimeValue . ':00',
        ':coordination_date' => $coordinationDateValue,
        ':coordination_time' => $normalizedCoordTimeSql,
        ':guest_count' => $guestCount,
        ':venue_option' => $venueOption,
        ':venue_name' => $venueName,
        ':package_category_value' => $packageCategoryValue === '' ? null : $packageCategoryValue,
        ':package_selection_value' => $packageSelectionValue,
        ':package_label' => $packageLabel,
        ':package_id' => $packageRecord ? (int) $packageRecord['id'] : null,
        ':package_tier_label' => $packageTierLabel === '' ? null : $packageTierLabel,
        ':package_tier_price' => $packageTierPrice === '' ? null : $packageTierPrice,
        ':package_allows_down_payment' => $packageAllowsDownPayment ? 1 : 0,
        ':package_down_payment_amount' => $packageDownPaymentAmount === '' ? null : $packageDownPaymentAmount,
        ':primary_contact' => $primaryContact,
        ':primary_mobile' => $primaryMobile,
        ':primary_email' => $primaryEmail,
        ':alternate_contact' => $alternateContact === '' ? null : $alternateContact,
        ':event_notes' => $eventNotes === '' ? null : $eventNotes,
        ':booking_source' => 'client_portal',
    ]);

    $bookingId = (int) $db->lastInsertId();

    if ($requestedAddons !== []) {
        emarioh_insert_client_requested_addons($db, $bookingId, (int) $currentUser['id'], $requestedAddons);
    }

    emarioh_log_booking_status(
        $db,
        $bookingId,
        (int) $currentUser['id'],
        null,
        'pending_review',
        'Booking request submitted',
        substr(
            sprintf(
                'Your booking request for %s on %s was submitted (Office visit: %s) and is pending review.',
                $eventType,
                $eventDate->format('F j, Y'),
                $formattedCoordLabel !== '' ? $formattedCoordLabel : $coordinationDateValue
            ),
            0,
            255
        ),
        $eventNotes === '' ? null : $eventNotes
    );

    $db->commit();

    emarioh_release_booking_date_lock($db, $eventDateValue);
    $dateLockAcquired = false;
} catch (Throwable $throwable) {
    if ($db->inTransaction()) {
        $db->rollBack();
    }

    if ($dateLockAcquired) {
        emarioh_release_booking_date_lock($db, $eventDateValue);
    }

    emarioh_fail('Booking request could not be saved right now. Please try again in a moment.', 500);
}

$createdBooking = null;

try {
    $createdBooking = emarioh_find_booking_by_id($db, $bookingId);

    if ($createdBooking !== null) {
        emarioh_create_admin_booking_notification($db, $createdBooking);
    }
} catch (Throwable $throwable) {
    // Keep booking creation successful even if admin notification fails.
}

// Immediately respond to the client browser so submission is instant (< 1 second)
emarioh_fast_success([
    'message' => 'Booking request submitted successfully.',
    'booking_id' => $bookingId,
    'reference' => $reference,
    'redirect_url' => 'client-my-bookings.php',
], 201);

// Customer browser is now redirecting to My Bookings.
// Send confirmation SMS to client and alert SMS to admin asynchronously in the background.
if ($createdBooking !== null) {
    try {
        emarioh_send_booking_sms_template(
            $db,
            $createdBooking,
            'booking_received',
            [
                'trigger_label' => 'Booking received',
                'source_label' => 'Booking Management',
            ]
        );
    } catch (Throwable $throwable) {
        // Keep SMS failure silent in background
    }

    try {
        $adminAlertEventDate = emarioh_booking_sms_date_label($createdBooking);
        $adminAlertVisit = $formattedCoordLabel !== '' ? $formattedCoordLabel : $coordinationDateValue;
        emarioh_send_admin_booking_sms(
            $db,
            $createdBooking,
            "Emarioh Admin: New {$eventType} booking ({$reference}) from {$primaryContact} for {$adminAlertEventDate}. Office Visit: {$adminAlertVisit}.",
            [
                'trigger_label' => 'Admin new booking alert',
                'source_label' => 'Booking Submission',
                'dedupe' => true,
            ]
        );
    } catch (Throwable $throwable) {
        // Keep admin SMS failure silent in background
    }
}

exit;
