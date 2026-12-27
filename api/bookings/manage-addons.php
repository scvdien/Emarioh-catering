<?php
declare(strict_types=1);

require __DIR__ . '/../../app/bootstrap.php';

emarioh_require_method('POST');

$db = emarioh_db();
$currentUser = emarioh_require_role('admin');
$data = emarioh_request_data();

$bookingId = (int) ($data['booking_id'] ?? 0);
$action = strtolower(trim((string) ($data['action'] ?? 'add')));

if ($bookingId < 1) {
    emarioh_fail('Choose a valid booking first.');
}

if (!in_array($action, ['add', 'price', 'delete'], true)) {
    emarioh_fail('Invalid add-on action.');
}

emarioh_ensure_booking_addons_table($db);

$booking = emarioh_find_booking_by_id($db, $bookingId);
if ($booking === null) {
    emarioh_fail('Booking record not found.', 404);
}

$bookingStatus = strtolower(trim((string) ($booking['status'] ?? '')));
if ($bookingStatus !== 'approved') {
    emarioh_fail('Add-ons can only be priced or modified for approved bookings.', 422);
}

$catalogByKey = [];
foreach (emarioh_booking_addon_catalog() as $item) {
    $catalogByKey[$item['key']] = $item['name'];
}

$parsePrice = static function (mixed $raw): float {
    $str = trim((string) $raw);
    if ($str === '' || str_contains($str, '-')) {
        return -1.0;
    }
    $clean = preg_replace('/[^0-9.]/', '', $str) ?? '';
    if ($clean === '' || !is_numeric($clean)) {
        return -1.0;
    }
    return round((float) $clean, 2);
};

$actionSummaryText = '';
$notificationTitle = 'Booking add-ons updated';
$responsePayload = null;

try {
    $db->beginTransaction();

    if ($action === 'add') {
        $rawItems = is_array($data['items'] ?? null) && ($data['items'] !== [])
            ? $data['items']
            : [[
                'addon_key' => $data['addon_key'] ?? 'custom',
                'item_name' => $data['item_name'] ?? '',
                'specs_note' => $data['specs_note'] ?? '',
                'quantity' => $data['quantity'] ?? 1,
                'unit_price' => $data['unit_price'] ?? '',
            ]];

        $insertStmt = $db->prepare('
            INSERT INTO booking_addons (
                booking_id,
                addon_key,
                item_name,
                specs_note,
                quantity,
                unit_price,
                line_total,
                status,
                requested_by,
                created_by_user_id
            ) VALUES (
                :booking_id,
                :addon_key,
                :item_name,
                :specs_note,
                :quantity,
                :unit_price,
                :line_total,
                \'priced\',
                \'admin\',
                :created_by_user_id
            )
        ');

        $addedParts = [];
        foreach ($rawItems as $idx => $entry) {
            if (!is_array($entry)) {
                continue;
            }
            $rowNum = $idx + 1;
            $addonKey = strtolower(trim((string) ($entry['addon_key'] ?? 'custom')));
            $customName = trim((string) ($entry['item_name'] ?? ''));
            $itemName = isset($catalogByKey[$addonKey])
                ? $catalogByKey[$addonKey]
                : substr($customName, 0, 150);

            if ($itemName === '') {
                throw new InvalidArgumentException(
                    count($rawItems) > 1
                        ? "Row #{$rowNum}: Please choose an add-on or enter a custom add-on name."
                        : 'Please choose an add-on or enter a custom add-on name.',
                    422
                );
            }

            $quantity = max(1, min(999, (int) ($entry['quantity'] ?? 1)));
            $unitPrice = $parsePrice($entry['unit_price'] ?? '');
            if ($unitPrice <= 0.0) {
                throw new InvalidArgumentException(
                    count($rawItems) > 1
                        ? "Row #{$rowNum} ({$itemName}): Please enter a valid price greater than 0."
                        : 'Please enter a valid price greater than 0.',
                    422
                );
            }

            $specsNote = substr(trim((string) ($entry['specs_note'] ?? '')), 0, 255);
            $lineTotal = round($unitPrice * $quantity, 2);

            $insertStmt->execute([
                ':booking_id' => $bookingId,
                ':addon_key' => isset($catalogByKey[$addonKey]) ? $addonKey : 'custom',
                ':item_name' => $itemName,
                ':specs_note' => $specsNote !== '' ? $specsNote : null,
                ':quantity' => $quantity,
                ':unit_price' => number_format($unitPrice, 2, '.', ''),
                ':line_total' => number_format($lineTotal, 2, '.', ''),
                ':created_by_user_id' => (int) $currentUser['id'],
            ]);

            $addedParts[] = sprintf(
                '%s%s (%s)',
                $itemName,
                $quantity > 1 ? ' × ' . $quantity : '',
                emarioh_format_money_amount($lineTotal)
            );
        }

        if ($addedParts === []) {
            throw new InvalidArgumentException('Please enter at least one valid add-on item.', 422);
        }

        $actionSummaryText = 'Added ' . implode(', ', $addedParts);
    } elseif ($action === 'price') {
        $addonId = (int) ($data['addon_id'] ?? 0);
        if ($addonId < 1) {
            throw new InvalidArgumentException('Choose a valid add-on item to update.', 422);
        }

        $findStmt = $db->prepare('SELECT * FROM booking_addons WHERE id = :id AND booking_id = :booking_id LIMIT 1 FOR UPDATE');
        $findStmt->execute([':id' => $addonId, ':booking_id' => $bookingId]);
        $existingAddon = $findStmt->fetch(PDO::FETCH_ASSOC);

        if (!is_array($existingAddon)) {
            throw new RuntimeException('Add-on item not found.', 404);
        }

        $isPaidLocked = strtolower((string) ($existingAddon['status'] ?? '')) === 'priced'
            && trim((string) ($existingAddon['paid_at'] ?? '')) !== '';
        if ($isPaidLocked) {
            throw new InvalidArgumentException(
                'Cannot update this add-on because it has already been paid.',
                422
            );
        }

        $quantity = max(1, min(999, (int) ($data['quantity'] ?? ($existingAddon['quantity'] ?? 1))));
        $unitPrice = $parsePrice($data['unit_price'] ?? '');
        if ($unitPrice <= 0.0) {
            throw new InvalidArgumentException('Please enter a valid price greater than 0.', 422);
        }

        $specsNote = substr(trim((string) ($data['specs_note'] ?? '')), 0, 255);
        $lineTotal = round($unitPrice * $quantity, 2);

        $currentInvoice = emarioh_find_payment_invoice_by_booking($db, $bookingId);
        $amountPaid = max(0.0, (float) ($currentInvoice['amount_paid'] ?? 0));
        $oldLineTotal = strtolower((string) ($existingAddon['status'] ?? '')) === 'priced'
            ? max(0.0, (float) ($existingAddon['line_total'] ?? 0))
            : 0.0;
        $package = emarioh_find_service_package_for_booking($db, $booking);
        $baseAmount = emarioh_resolve_booking_base_amount_value($booking, $package);
        $currentAddonsTotal = max(0.0, (float) ($booking['addons_total'] ?? 0));
        $projectedFull = round($baseAmount + max(0.0, $currentAddonsTotal - $oldLineTotal + $lineTotal), 2);

        if ($amountPaid > 0.009 && $projectedFull + 0.009 < $amountPaid) {
            throw new InvalidArgumentException(
                'Cannot reduce the total contract below the amount already paid (' . emarioh_format_money_amount($amountPaid) . ').',
                422
            );
        }

        $db->prepare('
            UPDATE booking_addons
            SET specs_note = :specs_note,
                quantity = :quantity,
                unit_price = :unit_price,
                line_total = :line_total,
                status = \'priced\'
            WHERE id = :id AND booking_id = :booking_id
        ')->execute([
            ':specs_note' => $specsNote !== '' ? $specsNote : null,
            ':quantity' => $quantity,
            ':unit_price' => number_format($unitPrice, 2, '.', ''),
            ':line_total' => number_format($lineTotal, 2, '.', ''),
            ':id' => $addonId,
            ':booking_id' => $bookingId,
        ]);

        $actionSummaryText = sprintf(
            'Finalized price for %s%s (%s)',
            (string) ($existingAddon['item_name'] ?? 'Add-on'),
            $quantity > 1 ? ' × ' . $quantity : '',
            emarioh_format_money_amount($lineTotal)
        );
    } elseif ($action === 'delete') {
        $addonId = (int) ($data['addon_id'] ?? 0);
        if ($addonId < 1) {
            throw new InvalidArgumentException('Choose a valid add-on item to remove.', 422);
        }

        $findStmt = $db->prepare('SELECT * FROM booking_addons WHERE id = :id AND booking_id = :booking_id LIMIT 1 FOR UPDATE');
        $findStmt->execute([':id' => $addonId, ':booking_id' => $bookingId]);
        $existingAddon = $findStmt->fetch(PDO::FETCH_ASSOC);

        if (!is_array($existingAddon)) {
            throw new RuntimeException('Add-on item not found.', 404);
        }

        $isPaidLocked = strtolower((string) ($existingAddon['status'] ?? '')) === 'priced'
            && trim((string) ($existingAddon['paid_at'] ?? '')) !== '';
        if ($isPaidLocked) {
            throw new InvalidArgumentException(
                'Cannot remove this add-on because it has already been paid.',
                422
            );
        }

        $currentInvoice = emarioh_find_payment_invoice_by_booking($db, $bookingId);
        $amountPaid = max(0.0, (float) ($currentInvoice['amount_paid'] ?? 0));
        $oldLineTotal = strtolower((string) ($existingAddon['status'] ?? '')) === 'priced'
            ? max(0.0, (float) ($existingAddon['line_total'] ?? 0))
            : 0.0;

        if ($oldLineTotal > 0.009 && $amountPaid > 0.009) {
            $package = emarioh_find_service_package_for_booking($db, $booking);
            $baseAmount = emarioh_resolve_booking_base_amount_value($booking, $package);
            $currentAddonsTotal = max(0.0, (float) ($booking['addons_total'] ?? 0));
            $projectedFull = round($baseAmount + max(0.0, $currentAddonsTotal - $oldLineTotal), 2);
            if ($projectedFull + 0.009 < $amountPaid) {
                throw new InvalidArgumentException(
                    'Cannot remove this add-on because it is already covered by the client\'s paid amount (' . emarioh_format_money_amount($amountPaid) . ').',
                    422
                );
            }
        }

        $db->prepare('DELETE FROM booking_addons WHERE id = :id AND booking_id = :booking_id')->execute([
            ':id' => $addonId,
            ':booking_id' => $bookingId,
        ]);

        $actionSummaryText = sprintf(
            'Removed add-on %s',
            (string) ($existingAddon['item_name'] ?? 'item')
        );
    }

    // Re-fetch booking with fresh addons_total and sync invoice automatically
    $refreshedBooking = emarioh_find_booking_by_id($db, $bookingId);
    $package = emarioh_find_service_package_for_booking($db, $refreshedBooking ?? $booking);
    $updatedInvoice = $refreshedBooking !== null
        ? emarioh_ensure_payment_invoice_for_booking($db, $refreshedBooking, $package, (int) $currentUser['id'])
        : null;

    $newBalance = max(0.0, (float) ($updatedInvoice['balance_due'] ?? 0));
    $newPaid = max(0.0, (float) ($updatedInvoice['amount_paid'] ?? 0));
    if ($updatedInvoice !== null && $newPaid > 0.009 && $newBalance <= 0.009) {
        emarioh_mark_booking_addons_paid(
            $db,
            $bookingId,
            (string) ($updatedInvoice['last_payment_at'] ?? '')
        );
    }

    $addonsRows = emarioh_fetch_booking_addons($db, $bookingId);
    $serializedAddons = array_map('emarioh_serialize_booking_addon', $addonsRows);
    $addonsTotal = emarioh_calculate_booking_addons_total($addonsRows);
    $baseAmount = emarioh_resolve_booking_base_amount_value($refreshedBooking ?? $booking, $package);
    $newTotal = max(0.0, (float) ($updatedInvoice['amount_due'] ?? ($baseAmount + $addonsTotal)));

    if ($updatedInvoice !== null && (int) ($updatedInvoice['id'] ?? 0) > 0) {
        emarioh_log_payment_status(
            $db,
            (int) $updatedInvoice['id'],
            $bookingId,
            (int) $currentUser['id'],
            'Booking Add-ons Updated',
            substr($actionSummaryText . '. Updated contract total: ' . emarioh_format_money_amount($newTotal) . '.', 0, 255),
            (string) ($updatedInvoice['invoice_number'] ?? ''),
            emarioh_format_money_amount($newTotal),
            $newBalance > 0.009 ? 'review' : 'approved',
            $newBalance > 0.009 ? 'Balance Updated' : 'Settled',
            'Remaining balance: ' . emarioh_format_money_amount($newBalance)
        );
    }

    // Notify client once per save
    $clientSummary = $actionSummaryText
        . '. Updated contract total: ' . emarioh_format_money_amount($newTotal)
        . ($newBalance > 0.009
            ? ' (Remaining balance: ' . emarioh_format_money_amount($newBalance) . ').'
            : ' (Fully paid).');

    emarioh_log_booking_status(
        $db,
        $bookingId,
        (int) $currentUser['id'],
        'approved',
        'addons_updated',
        $notificationTitle,
        substr($clientSummary, 0, 255),
        $actionSummaryText
    );

    if ($db->inTransaction()) {
        $db->commit();
    }

    $responsePayload = [
        'message' => $actionSummaryText . '. Invoice and balance updated.',
        'booking_id' => $bookingId,
        'addons' => $serializedAddons,
        'addons_total' => $addonsTotal,
        'addons_total_label' => emarioh_format_money_amount($addonsTotal),
        'base_amount' => $baseAmount,
        'base_amount_label' => emarioh_format_money_amount($baseAmount),
        'invoice' => [
            'invoice_number' => (string) ($updatedInvoice['invoice_number'] ?? ''),
            'amount_due' => $newTotal,
            'amount_due_label' => emarioh_format_money_amount($newTotal),
            'amount_paid' => $newPaid,
            'amount_paid_label' => emarioh_format_money_amount($newPaid),
            'balance_due' => $newBalance,
            'balance_due_label' => emarioh_format_money_amount($newBalance),
            'status' => (string) ($updatedInvoice['status'] ?? 'pending'),
        ],
    ];
} catch (Throwable $throwable) {
    if ($db->inTransaction()) {
        $db->rollBack();
    }

    $code = (int) $throwable->getCode();
    if ($code < 400 || $code >= 600) {
        $code = 500;
        emarioh_write_runtime_log('booking-addons', 'Failed to update booking add-ons.', [
            'booking_id' => $bookingId,
            'action' => $action,
            'error' => $throwable->getMessage(),
        ]);
    }

    emarioh_fail(
        $code >= 500
            ? 'Could not update booking add-ons right now. Please try again.'
            : $throwable->getMessage(),
        $code
    );
}

emarioh_success($responsePayload);
