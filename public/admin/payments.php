<?php
declare(strict_types=1);

require dirname(__DIR__, 2) . '/app/bootstrap.php';

$db = emarioh_db();
$currentUser = emarioh_require_page_role('admin');
$approvedBookings = emarioh_fetch_booking_requests($db, [
    'statuses' => ['approved', 'completed'],
    'order_by' => 'submitted_desc',
]);
$escape = static fn (string $value): string => htmlspecialchars($value, ENT_QUOTES, 'UTF-8');

function emarioh_admin_payment_date_label(?string $value): string
{
    $normalizedValue = trim((string) $value);

    if ($normalizedValue === '') {
        return 'Date pending';
    }

    try {
        return (new DateTimeImmutable($normalizedValue))->format('F j, Y');
    } catch (Throwable $exception) {
        return 'Date pending';
    }
}

function emarioh_admin_payment_time_label(?string $value): string
{
    $normalizedValue = trim((string) $value);

    if ($normalizedValue === '') {
        return 'Time pending';
    }

    try {
        return (new DateTimeImmutable('1970-01-01 ' . $normalizedValue))->format('g:i A');
    } catch (Throwable $exception) {
        return 'Time pending';
    }
}

function emarioh_admin_payment_datetime_label(?string $value, string $fallback = 'Not provided'): string
{
    $normalizedValue = trim((string) $value);

    if ($normalizedValue === '') {
        return $fallback;
    }

    try {
        return (new DateTimeImmutable($normalizedValue))->format('F j, Y | g:i A');
    } catch (Throwable $exception) {
        return $fallback;
    }
}

function emarioh_admin_payment_status_meta(array $invoice, array $billingDetails, array $booking = []): array
{
    $invoiceStatus = strtolower(trim((string) ($invoice['status'] ?? 'pending')));
    $statusClass = strtolower(trim((string) ($billingDetails['statusPillClass'] ?? $invoiceStatus)));
    $statusLabel = trim((string) ($billingDetails['statusText'] ?? 'Open'));
    $dueDateValue = trim((string) ($invoice['due_date'] ?? ''));
    $eventDateValue = trim((string) ($booking['event_date'] ?? ''));
    $amountPaid = max(0, (float) ($invoice['amount_paid'] ?? 0));
    $today = new DateTimeImmutable('today');
    $isExpiredWithoutPayment = false;
    $isOverdue = false;

    if ($eventDateValue !== '' && in_array($invoiceStatus, ['pending', 'review'], true) && $amountPaid <= 0.00001) {
        try {
            $eventDate = new DateTimeImmutable($eventDateValue);
            $isExpiredWithoutPayment = $eventDate < $today;
        } catch (Throwable $exception) {
            $isExpiredWithoutPayment = false;
        }
    }

    if ($dueDateValue !== '' && in_array($invoiceStatus, ['pending', 'review'], true)) {
        try {
            $dueDate = new DateTimeImmutable($dueDateValue);
            $isOverdue = $dueDate < $today;
        } catch (Throwable $exception) {
            $isOverdue = false;
        }
    }

    if ($invoiceStatus === 'cancelled') {
        return [
            'class' => 'inactive',
            'label' => 'Cancelled',
            'filter' => 'inactive',
        ];
    }

    if ($isExpiredWithoutPayment) {
        return [
            'class' => 'rejected',
            'label' => 'Expired - No Payment',
            'filter' => 'rejected',
        ];
    }

    if ($isOverdue) {
        return [
            'class' => 'rejected',
            'label' => 'Overdue',
            'filter' => 'rejected',
        ];
    }

    if ($statusClass === '') {
        $statusClass = match ($invoiceStatus) {
            'approved' => 'approved',
            'review' => 'review',
            'rejected' => 'rejected',
            default => 'pending',
        };
    }

    if ($statusLabel === '') {
        $statusLabel = match ($statusClass) {
            'approved' => 'Paid',
            'review' => 'Partially Paid',
            'rejected' => 'Overdue',
            default => 'Open',
        };
    }

    return [
        'class' => $statusClass,
        'label' => $statusLabel,
        'filter' => in_array($statusClass, ['pending', 'review', 'approved', 'rejected'], true) ? $statusClass : 'all',
    ];
}

function emarioh_admin_payment_file_href(?string $value): string
{
    $normalizedValue = trim((string) $value);

    if ($normalizedValue === '') {
        return '';
    }

    if (preg_match('/^https?:\/\//i', $normalizedValue) === 1) {
        return $normalizedValue;
    }

    $normalizedValue = str_replace('\\', '/', $normalizedValue);
    $basePath = str_replace('\\', '/', EMARIOH_BASE_PATH);

    if (preg_match('/^[A-Za-z]:\//', $normalizedValue) === 1) {
        if (stripos($normalizedValue, $basePath) !== 0) {
            return '';
        }

        $normalizedValue = substr($normalizedValue, strlen($basePath));
    }

    return ltrim($normalizedValue, '/');
}

function emarioh_admin_payment_preview_href(?array $receipt): string
{
    $receiptHref = emarioh_admin_payment_file_href((string) ($receipt['stored_file_path'] ?? ''));

    if ($receiptHref === '') {
        return '';
    }

    $extension = strtolower(pathinfo($receiptHref, PATHINFO_EXTENSION));
    $previewableExtensions = ['avif', 'bmp', 'gif', 'jpeg', 'jpg', 'png', 'svg', 'webp'];

    return in_array($extension, $previewableExtensions, true) ? $receiptHref : '';
}

function emarioh_admin_payment_receipt_href(array $invoice, ?array $receipt, array $billingDetails): string
{
    $storedFileHref = emarioh_admin_payment_file_href((string) ($receipt['stored_file_path'] ?? ''));

    if ($storedFileHref !== '') {
        return $storedFileHref;
    }

    $receiptHref = trim((string) ($billingDetails['receiptHref'] ?? ''));

    if ($receiptHref !== '') {
        return $receiptHref;
    }

    return $receipt !== null && (int) ($receipt['id'] ?? 0) > 0
        ? 'client-payment-receipt.php?invoice=' . rawurlencode((string) ($invoice['invoice_number'] ?? '')) . '&receipt=' . (int) $receipt['id']
        : '';
}

function emarioh_render_admin_payment_rows(PDO $db, array $bookings, callable $escape): string
{
    if ($bookings === []) {
        return '<tr><td colspan="7" class="text-center text-secondary">No payment records yet.</td></tr>';
    }

    $rows = [];

    foreach ($bookings as $booking) {
        $package = emarioh_find_service_package_for_booking($db, $booking);
        $invoice = emarioh_find_payment_invoice_by_booking($db, (int) ($booking['id'] ?? 0));

        if ($invoice === null) {
            $invoice = emarioh_ensure_payment_invoice_for_booking(
                $db,
                $booking,
                $package,
                (int) ($booking['reviewed_by_user_id'] ?? 0) > 0 ? (int) $booking['reviewed_by_user_id'] : null
            );
        }

        if ($invoice === null) {
            continue;
        }

        $billingDetails = emarioh_build_client_portal_billing_details($db, $booking, $package);

        if ($billingDetails === null) {
            continue;
        }

        $invoice = emarioh_find_payment_invoice_by_booking($db, (int) ($booking['id'] ?? 0)) ?? $invoice;
        $receipt = emarioh_find_payment_receipt_by_invoice($db, (int) ($invoice['id'] ?? 0));
        $logs = emarioh_fetch_payment_logs_for_invoice($db, (int) ($invoice['id'] ?? 0));
        $latestLog = $logs !== [] ? $logs[array_key_last($logs)] : null;
        $statusMeta = emarioh_admin_payment_status_meta($invoice, $billingDetails, $booking);

        if (in_array((string) ($statusMeta['label'] ?? ''), ['Overdue', 'Expired - No Payment'], true)) {
            emarioh_create_admin_overdue_payment_notification($db, $booking, $invoice);
        }

        $invoiceNumber = (string) ($billingDetails['invoiceNumber'] ?? $invoice['invoice_number'] ?? 'INV-TBA');
        $bookingReference = (string) ($booking['reference'] ?? 'BK-TBA');
        $clientName = trim((string) ($booking['primary_contact'] ?? 'Client'));
        $eventName = trim((string) ($billingDetails['description'] ?? $invoice['title'] ?? $booking['event_type'] ?? 'Booking Payment'));
        $eventSchedule = emarioh_admin_payment_date_label((string) ($booking['event_date'] ?? ''))
            . ' | '
            . emarioh_admin_payment_time_label((string) ($booking['event_time'] ?? ''));
        $amountLabel = (string) ($billingDetails['totalAmount'] ?? emarioh_format_money_amount((float) ($invoice['amount_due'] ?? 0)));
        $totalPaidLabel = (string) ($billingDetails['totalPaid'] ?? emarioh_format_money_amount((float) ($invoice['amount_paid'] ?? 0)));
        $pendingBalanceLabel = (string) ($billingDetails['pendingBalance'] ?? emarioh_format_money_amount((float) ($invoice['balance_due'] ?? 0)));
        $totalAmountValue = max(0, (float) ($invoice['amount_due'] ?? 0));
        $totalPaidValue = max(0, (float) ($invoice['amount_paid'] ?? 0));
        $pendingBalanceValue = max(0, (float) ($invoice['balance_due'] ?? 0));

        if ($pendingBalanceValue <= 0.00001) {
            $pendingBalanceValue = max(0, $totalAmountValue - $totalPaidValue);
            $pendingBalanceLabel = emarioh_format_money_amount($pendingBalanceValue);
        }

        $lastPaymentLabel = emarioh_admin_payment_datetime_label(
            (string) ($billingDetails['lastPayment'] ?? $invoice['last_payment_at'] ?? ''),
            'No payment posted yet'
        );
        $loggedOnLabel = emarioh_admin_payment_datetime_label(
            (string) ($latestLog['created_at'] ?? $invoice['last_payment_at'] ?? $invoice['created_at'] ?? ''),
            'Not provided'
        );
        $loggedOnParts = explode(' | ', $loggedOnLabel, 2);
        $loggedOnDate = $loggedOnParts[0] ?? $loggedOnLabel;
        $loggedOnTime = $loggedOnParts[1] ?? '';
        $paymentUpdateTitle = trim((string) ($latestLog['title'] ?? $invoice['stage_label'] ?? 'Awaiting Payment'));
        $paymentUpdateSummary = trim((string) ($latestLog['summary'] ?? $latestLog['notes'] ?? $invoice['note_text'] ?? ''));

        if ($paymentUpdateSummary === '') {
            $paymentUpdateSummary = trim((string) ($latestLog['status_label'] ?? $statusMeta['label']));
        }

        $paymentNote = trim((string) ($latestLog['notes'] ?? $billingDetails['paymentNote'] ?? $invoice['note_text'] ?? ''));

        if ($paymentNote === '') {
            $paymentNote = 'Payment details are ready for admin review.';
        }

        $receiptHref = emarioh_admin_payment_receipt_href($invoice, $receipt, $billingDetails);
        $receiptPreviewHref = emarioh_admin_payment_preview_href($receipt);
        $receiptUploadedAt = trim((string) ($receipt['uploaded_at'] ?? $receipt['reviewed_at'] ?? $invoice['gateway_paid_at'] ?? $invoice['last_payment_at'] ?? ''));
        $receiptUploadedAtLabel = $receiptHref !== ''
            ? emarioh_admin_payment_datetime_label($receiptUploadedAt, 'Available to open')
            : '';
        $receiptFileName = trim((string) ($receipt['original_file_name'] ?? $receipt['receipt_reference'] ?? ''));

        if ($receiptFileName === '' && $receiptHref !== '') {
            $receiptFileName = 'Receipt ' . $invoiceNumber;
        }

        $receiptNote = trim((string) ($receipt['notes'] ?? ''));

        if ($receiptNote === '' && $receiptHref !== '') {
            $receiptNote = 'Open the receipt to review the posted payment.';
        }

        $canSyncStatus = trim((string) ($invoice['gateway_checkout_session_id'] ?? '')) !== ''
            && emarioh_paymongo_has_secret_key()
            && !in_array(strtolower(trim((string) ($invoice['status'] ?? 'pending'))), ['approved', 'cancelled'], true);
        $canRecordManualPayment = $pendingBalanceValue > 0.00001
            && !in_array(strtolower(trim((string) ($invoice['status'] ?? 'pending'))), ['approved', 'cancelled'], true);
        $manualPaymentReference = $canRecordManualPayment ? emarioh_generate_manual_payment_reference() : '';
        $canSendDownPaymentReminder = emarioh_can_send_downpayment_reminder($booking, $invoice);
        $searchText = strtolower(implode(' ', array_filter([
            $clientName,
            $eventName,
            $invoiceNumber,
            $bookingReference,
            $statusMeta['label'],
            $paymentUpdateTitle,
            (string) ($invoice['payment_method'] ?? 'PayMongo QRPh'),
        ])));

        $rows[] = '
            <tr data-payment-row data-payment-status="' . $escape((string) $statusMeta['filter']) . '" data-payment-search="' . $escape($searchText) . '">
                <td>
                    <div class="payment-meta-cell">
                        <strong>' . $escape($clientName) . '</strong>
                        <span>' . $escape($eventName) . '</span>
                        <span>' . $escape((string) ($billingDetails['paymentMethod'] ?? 'PayMongo QRPh')) . '</span>
                    </div>
                </td>
                <td>
                    <div class="payment-meta-cell">
                        <strong>' . $escape($invoiceNumber) . '</strong>
                        <span>' . $escape($bookingReference) . '</span>
                    </div>
                </td>
                <td>
                    <div class="payment-meta-cell">
                        <strong>' . $escape($paymentUpdateTitle) . '</strong>
                        <span>' . $escape($paymentUpdateSummary) . '</span>
                    </div>
                </td>
                <td>
                    <div class="payment-meta-cell">
                        <strong>' . $escape($loggedOnDate) . '</strong>
                        <span>' . $escape($loggedOnTime !== '' ? $loggedOnTime : 'Not provided') . '</span>
                    </div>
                </td>
                <td><strong class="payment-amount">' . $escape($amountLabel) . '</strong></td>
                <td><span class="status-pill status-pill--' . $escape((string) $statusMeta['class']) . '">' . $escape((string) $statusMeta['label']) . '</span></td>
                <td>
                    <button
                        class="action-btn action-btn--ghost"
                        type="button"
                        data-payment-view
                        data-payment-source-type="admin-db"
                        data-booking-id="' . (int) ($booking['id'] ?? 0) . '"
                        data-payment-invoice-number="' . $escape($invoiceNumber) . '"
                        data-payment-title="' . $escape($invoiceNumber) . '"
                        data-client-name="' . $escape($clientName) . '"
                        data-booking-reference="' . $escape($bookingReference) . '"
                        data-event-name="' . $escape($eventName) . '"
                        data-event-schedule="' . $escape($eventSchedule) . '"
                        data-amount="' . $escape($amountLabel) . '"
                        data-payment-total-amount-value="' . $escape(number_format($totalAmountValue, 2, '.', '')) . '"
                        data-payment-total-paid-value="' . $escape(number_format($totalPaidValue, 2, '.', '')) . '"
                        data-payment-pending-balance-value="' . $escape(number_format($pendingBalanceValue, 2, '.', '')) . '"
                        data-due-date="' . $escape(emarioh_admin_payment_date_label((string) ($invoice['due_date'] ?? ''))) . '"
                        data-method="' . $escape((string) ($billingDetails['paymentMethod'] ?? 'PayMongo QRPh')) . '"
                        data-status-label="' . $escape((string) $statusMeta['label']) . '"
                        data-status-class="' . $escape((string) $statusMeta['class']) . '"
                        data-payment-note="' . $escape($paymentNote) . '"
                        data-payment-total-paid="' . $escape($totalPaidLabel) . '"
                        data-payment-pending-balance="' . $escape($pendingBalanceLabel) . '"
                        data-payment-last-payment="' . $escape($lastPaymentLabel) . '"
                        data-payment-logged-at="' . $escape($loggedOnLabel) . '"
                        data-payment-stage="' . $escape((string) ($billingDetails['paymentStage'] ?? ($invoice['stage_label'] ?? 'Awaiting Payment'))) . '"
                        data-payment-log="' . $escape((string) ($billingDetails['paymentLog'] ?? '')) . '"
                        data-booking-href="admin-bookings.php"
                        data-receipt-href="' . $escape($receiptHref) . '"
                        data-receipt-data-url="' . $escape($receiptPreviewHref) . '"
                        data-receipt-uploaded-at="' . $escape($receiptUploadedAtLabel) . '"
                        data-receipt-file-name="' . $escape($receiptFileName) . '"
                        data-receipt-note="' . $escape($receiptNote) . '"
                        data-receipt-empty-label="' . $escape($receiptHref !== '' ? 'Receipt ready to open.' : 'No receipt yet.') . '"
                        data-payment-confirm-mode="' . $escape($canSyncStatus ? 'admin-sync' : '') . '"
                        data-payment-confirm-label="' . $escape($canSyncStatus ? 'Refresh Status' : '') . '"
                        data-payment-can-record-manual="' . $escape($canRecordManualPayment ? 'true' : 'false') . '"
                        data-manual-payment-reference="' . $escape($manualPaymentReference) . '"
                        data-payment-reminder-template="' . $escape($canSendDownPaymentReminder ? 'downpayment_reminder' : '') . '"
                        data-payment-reminder-label="' . $escape($canSendDownPaymentReminder ? 'Down Payment Reminder' : '') . '"
                    >View</button>
                </td>
            </tr>
        ';
    }

    if ($rows === []) {
        return '<tr><td colspan="7" class="text-center text-secondary">No payment records yet.</td></tr>';
    }

    return implode("\n", $rows);
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Emarioh Catering Services Payments</title>
    <?= emarioh_render_vendor_head_assets(); ?>
    <link rel="stylesheet" href="assets/css/index.css?v=20261204a">
    <link rel="stylesheet" href="assets/css/pages/admin-payments.css?v=20261204a">
    <link rel="stylesheet" href="assets/css/admin-mobile-notification.css?v=20260710d">
</head>
<body class="admin-dashboard-page admin-payments-page" data-auth-guard="admin" data-payment-source="db-only">
    <div class="dashboard-shell container-fluid">
        <div class="dashboard-frame">
            <aside class="dashboard-sidebar offcanvas-xl offcanvas-start border-0" tabindex="-1" id="dashboardSidebar" aria-labelledby="dashboardSidebarLabel">
                <div class="offcanvas-header sidebar-mobile-header d-xl-none">
                    <div class="sidebar-mobile-brand">
                        <span class="sidebar-brand__frame sidebar-brand__frame--small">
                            <img src="assets/images/logo.jpg" alt="Emarioh Catering Services" class="sidebar-brand__logo">
                        </span>
                        <div class="sidebar-brand__copy">
                            <span class="sidebar-brand__name">Emarioh</span>
                            <span class="sidebar-brand__sub">Admin Portal</span>
                        </div>
                    </div>
                    <button type="button" class="btn-close" data-bs-dismiss="offcanvas" aria-label="Close"></button>
                </div>

                <div class="offcanvas-body p-0">
                    <div class="sidebar-inner d-flex flex-column h-100">
                        <div class="sidebar-brand">
                            <a href="index.php" class="sidebar-brand__link text-decoration-none" id="dashboardSidebarLabel" aria-label="Emarioh Catering Services Admin Portal">
                                <span class="sidebar-brand__frame">
                                    <img src="assets/images/logo.jpg" alt="Emarioh Catering Services" class="sidebar-brand__logo">
                                </span>
                                <span class="sidebar-brand__copy">
                                    <span class="sidebar-brand__name">Emarioh</span>
                                    <span class="sidebar-brand__sub">Admin Portal</span>
                                </span>
                            </a>
                        </div>

                        <div class="sidebar-divider" aria-hidden="true"></div>

                        <nav class="dashboard-nav nav flex-column" aria-label="Admin navigation">
                            <a class="nav-link" href="index.php"><span class="nav-link__icon"><i class="bi bi-grid-1x2-fill"></i></span><span>Dashboard</span></a>
                            <?= emarioh_render_admin_notification_nav_link($db) ?>
                            <a class="nav-link" href="admin-events.php"><span class="nav-link__icon"><i class="bi bi-calendar-event"></i></span><span>Booking Calendar</span></a>
                            <?= emarioh_render_admin_booking_nav_link($db, false) ?>
                            <a class="nav-link" href="admin-clients.php"><span class="nav-link__icon"><i class="bi bi-people"></i></span><span>Clients</span></a>
                            <a class="nav-link active" href="admin-payments.php"><span class="nav-link__icon"><i class="bi bi-wallet2"></i></span><span>Payment</span></a>
                            <?= emarioh_render_admin_inquiry_nav_link($db, false) ?>
                            <a class="nav-link" href="admin-settings.php"><span class="nav-link__icon"><i class="bi bi-gear"></i></span><span>Settings</span></a>
                        </nav>

                        <div class="sidebar-footer mt-auto">
                            <a class="sidebar-logout" href="logout.php">
                                <span class="sidebar-logout__icon">
                                    <i class="bi bi-box-arrow-right"></i>
                                </span>
                                <span class="sidebar-logout__label">Log out</span>
                            </a>
                        </div>
                    </div>
                </div>
            </aside>

            <div class="dashboard-main">
                <header class="dashboard-topbar">
                    <div class="topbar-leading">
                        <button class="btn mobile-menu-button d-xl-none" type="button" data-bs-toggle="offcanvas" data-bs-target="#dashboardSidebar" aria-controls="dashboardSidebar" aria-label="Open navigation">
                            <i class="bi bi-list"></i>
                        </button>

                        <div class="topbar-copy">
                            <h1 class="topbar-copy__title">Payments</h1>
                        </div>
                    </div>
                    <?= emarioh_render_admin_mobile_notification_button($db) ?>
                </header>

                <main class="dashboard-content">
                    <section class="dashboard-primary">
                        <section class="surface-card surface-card--payment-queue payment-queue-card">
                            <div class="admin-toolbar payment-toolbar">
                                <label class="admin-search" for="paymentSearchInput">
                                    <span class="admin-search__icon"><i class="bi bi-search"></i></span>
                                    <input class="admin-search__input" type="search" id="paymentSearchInput" placeholder="Search client, invoice, booking">
                                </label>
                                <label class="payment-status-select-wrap" for="paymentStatusSelect">
                                    <select class="payment-status-select" id="paymentStatusSelect" aria-label="Filter payments by status">
                                        <option value="all" selected>All</option>
                                        <option value="pending">Open</option>
                                        <option value="review">Needs Review</option>
                                        <option value="approved">Paid</option>
                                        <option value="rejected">Overdue / No Payment</option>
                                    </select>
                                </label>
                            </div>

                            <div class="table-responsive dashboard-table-wrap payment-queue-table">
                                <table class="admin-table admin-table--payments">
                                    <thead>
                                        <tr>
                                            <th>Client</th>
                                            <th>Invoice &amp; Booking</th>
                                            <th>Payment Update</th>
                                            <th>Logged On</th>
                                            <th>Amount</th>
                                            <th>Status</th>
                                            <th>Action</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?= emarioh_render_admin_payment_rows($db, $approvedBookings, $escape) ?>
                                    </tbody>
                                </table>
                            </div>
                            <p class="booking-filter-empty" data-payment-empty hidden>No matching client payment logs found.</p>
                        </section>
                    </section>
                </main>

                <?= emarioh_render_admin_mobile_nav(basename((string) ($_SERVER['SCRIPT_NAME'] ?? 'index.php'))) ?>
            </div>
        </div>
    </div>

    <div class="modal fade booking-modal booking-details-modal" id="paymentDetailsModal" tabindex="-1" aria-labelledby="paymentDetailsModalLabel" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable pmd-dialog">
            <div class="modal-content booking-modal__content pmd-content">
                <div class="modal-header booking-modal__header pmd-header">
                    <div class="pmd-header__info">
                        <div class="pmd-header__kicker-row">
                            <span class="panel-heading__eyebrow">Invoice Details</span>
                            <span class="pmd-ref-badge" id="paymentDetailsBookingReference">-</span>
                        </div>
                        <h2 class="booking-modal__title pmd-header__title" id="paymentDetailsModalLabel">Invoice</h2>
                        <div class="pmd-header__meta">
                            <span class="pmd-meta-item">
                                <i class="bi bi-person" aria-hidden="true"></i>
                                <strong id="paymentDetailsSummary">Client</strong>
                            </span>
                            <span class="pmd-meta-sep" aria-hidden="true">&middot;</span>
                            <span class="pmd-meta-item">
                                <i class="bi bi-stars" aria-hidden="true"></i>
                                <span id="paymentDetailsEventName">Event</span>
                            </span>
                            <span class="pmd-meta-sep" aria-hidden="true">&middot;</span>
                            <span class="pmd-meta-item">
                                <i class="bi bi-calendar-event" aria-hidden="true"></i>
                                <span id="paymentDetailsEventSchedule">Schedule</span>
                            </span>
                        </div>
                    </div>
                    <div class="booking-details-modal__header-actions pmd-header__actions">
                        <span class="status-pill status-pill--pending" id="paymentDetailsStatus">Open</span>
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                    </div>
                </div>

                <div class="modal-body booking-modal__body pmd-body">
                    <div class="pmd-finance-strip" aria-label="Payment financial summary">
                        <article class="pmd-fin-tile">
                            <span class="pmd-fin-tile__label">Total Amount</span>
                            <strong class="pmd-fin-tile__value" id="paymentDetailsAmount">PHP 0.00</strong>
                            <p class="pmd-fin-tile__sub" id="paymentDetailsDueDate">Due date pending</p>
                        </article>
                        <article class="pmd-fin-tile pmd-fin-tile--paid">
                            <span class="pmd-fin-tile__label">Paid</span>
                            <strong class="pmd-fin-tile__value" id="paymentDetailsTotalPaid">PHP 0.00</strong>
                            <p class="pmd-fin-tile__sub">Posted payments</p>
                        </article>
                        <article class="pmd-fin-tile pmd-fin-tile--balance">
                            <span class="pmd-fin-tile__label">Remaining Balance</span>
                            <strong class="pmd-fin-tile__value" id="paymentDetailsPendingBalance">PHP 0.00</strong>
                            <p class="pmd-fin-tile__sub">Pending collection</p>
                        </article>
                    </div>

                    <div class="pmd-info-pair">
                        <article class="pmd-info-card">
                            <span class="pmd-info-card__label"><i class="bi bi-credit-card-2-front" aria-hidden="true"></i>Payment Method</span>
                            <strong class="pmd-info-card__value" id="paymentDetailsMethod">PayMongo QRPh</strong>
                            <p class="pmd-info-card__sub" id="paymentDetailsStage">Awaiting payment</p>
                        </article>
                        <article class="pmd-info-card">
                            <span class="pmd-info-card__label"><i class="bi bi-clock-history" aria-hidden="true"></i>Last Update</span>
                            <strong class="pmd-info-card__value" id="paymentDetailsLastPayment">No payment posted yet</strong>
                        </article>
                    </div>

                    <section class="pmd-section-card payment-manual-card" id="paymentManualPaymentCard" hidden>
                        <div class="pmd-section-card__head">
                            <h3 class="pmd-section-card__title"><i class="bi bi-cash-coin" aria-hidden="true"></i>Record Manual Payment</h3>
                        </div>
                        <form class="payment-manual-form" id="paymentManualPaymentForm" autocomplete="off">
                            <div class="payment-manual-grid">
                                <label class="payment-manual-field" for="paymentManualAmount">
                                    <span>Amount Paid</span>
                                    <input class="form-control" id="paymentManualAmount" name="amount" type="number" min="0.01" step="0.01" placeholder="0.00" required>
                                </label>
                                <label class="payment-manual-field" for="paymentManualMethod">
                                    <span>Method</span>
                                    <select class="form-control" id="paymentManualMethod" name="payment_method">
                                        <option value="personal_gcash">Personal GCash</option>
                                        <option value="cash">Cash</option>
                                        <option value="bank_transfer">Bank Transfer</option>
                                        <option value="other">Other</option>
                                    </select>
                                </label>
                                <label class="payment-manual-field payment-manual-field--full" for="paymentManualReference">
                                    <span>System Reference</span>
                                    <input class="form-control" id="paymentManualReference" name="reference_number" type="text" maxlength="100" placeholder="Generated by system" readonly aria-readonly="true">
                                </label>
                                <label class="payment-manual-field payment-manual-field--full" for="paymentManualNote">
                                    <span>Note</span>
                                    <textarea class="form-control" id="paymentManualNote" name="notes" rows="2" maxlength="500" placeholder="Optional admin note"></textarea>
                                </label>
                            </div>
                            <p class="payment-manual-feedback" id="paymentManualPaymentFeedback" aria-live="polite"></p>
                            <div class="payment-manual-actions">
                                <button class="action-btn action-btn--ghost" id="paymentManualCancelButton" type="button">Cancel</button>
                                <button class="action-btn action-btn--primary" id="paymentManualSubmitButton" type="submit">Save Payment</button>
                            </div>
                        </form>
                    </section>

                    <section class="pmd-section-card">
                        <div class="pmd-section-card__head">
                            <h3 class="pmd-section-card__title"><i class="bi bi-receipt" aria-hidden="true"></i>Receipt</h3>
                            <button class="action-btn action-btn--soft pmd-receipt-open-btn" id="paymentDetailsOpenReceiptButton" type="button" hidden>
                                <i class="bi bi-box-arrow-up-right" aria-hidden="true"></i>
                                <span>Open Receipt</span>
                            </button>
                        </div>
                        <div class="payment-receipt-empty" id="paymentDetailsReceiptEmpty">No receipt uploaded yet.</div>
                        <div class="payment-receipt-preview" id="paymentDetailsReceiptPreview" hidden>
                            <div class="payment-receipt-preview__frame">
                                <img id="paymentDetailsReceiptImage" alt="Client receipt preview">
                            </div>
                            <div class="payment-receipt-preview__meta">
                                <article class="payment-receipt-preview__item">
                                    <span>Uploaded</span>
                                    <strong id="paymentDetailsReceiptUploadedAt">Not provided</strong>
                                </article>
                                <article class="payment-receipt-preview__item">
                                    <span>File Name</span>
                                    <strong id="paymentDetailsReceiptFileName">Not provided</strong>
                                </article>
                            </div>
                            <p class="payment-receipt-preview__note" id="paymentDetailsReceiptNote">No receipt note provided.</p>
                        </div>
                    </section>

                    <section class="pmd-section-card pmd-section-card--soft">
                        <div class="pmd-section-card__head">
                            <h3 class="pmd-section-card__title"><i class="bi bi-journal-check" aria-hidden="true"></i>Payment Log</h3>
                        </div>
                        <div class="payment-log-timeline" id="paymentDetailsLog"></div>
                        <p class="payment-log-empty" id="paymentDetailsLogEmpty" hidden>No updates yet.</p>
                    </section>
                </div>

                <div class="modal-footer booking-modal__footer pmd-footer" id="paymentDetailsFooter">
                    <button class="action-btn action-btn--ghost" type="button" data-bs-dismiss="modal">Close</button>
                    <div class="pmd-footer__actions" id="paymentDetailsFooterActions">
                        <button class="action-btn action-btn--soft" id="paymentDetailsReminderButton" type="button" hidden>Down Payment Reminder</button>
                        <button class="action-btn action-btn--primary" id="paymentDetailsManualPaymentButton" type="button" hidden>Record Manual Payment</button>
                        <button class="action-btn action-btn--primary" id="paymentDetailsConfirmButton" type="button" hidden>Refresh Status</button>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <div class="modal fade booking-modal" id="paymentActionFeedbackModal" tabindex="-1" aria-labelledby="paymentActionFeedbackModalLabel" aria-hidden="true" data-bs-backdrop="false">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content booking-modal__content">
                <div class="modal-header booking-modal__header booking-details-modal__header">
                    <div>
                        <h2 class="booking-modal__title" id="paymentActionFeedbackModalLabel">Reminder Sent</h2>
                        <p class="booking-details-modal__subtitle" id="paymentActionFeedbackText">Down payment reminder sent successfully.</p>
                    </div>
                    <div class="booking-details-modal__header-actions">
                        <span class="status-pill status-pill--approved" id="paymentActionFeedbackStatus">Success</span>
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                    </div>
                </div>
                <div class="modal-footer booking-modal__footer">
                    <button class="action-btn action-btn--primary" type="button" data-bs-dismiss="modal">OK</button>
                </div>
            </div>
        </div>
    </div>

    <?= emarioh_render_vendor_runtime_assets(true); ?>
    <script src="assets/js/auth-api.js"></script>
    <script src="assets/js/logout-confirmation.js"></script>
    <script src="assets/js/pages/index.js?v=20261204c"></script>
</body>
</html>
