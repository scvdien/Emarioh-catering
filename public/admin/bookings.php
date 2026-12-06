<?php
declare(strict_types=1);

require dirname(__DIR__, 2) . '/app/bootstrap.php';

$db = emarioh_db();
$currentUser = emarioh_require_page_role('admin');
$bookings = emarioh_fetch_booking_requests($db, [
    'order_by' => 'pending_queue_asc',
]);
$finalReminderMap = emarioh_fetch_final_reminder_sent_map($db, array_column($bookings, 'id'));
$bookingAddonsMap = emarioh_fetch_booking_addons_map($db, array_column($bookings, 'id'));
$bookingAddonCatalog = emarioh_booking_addon_catalog();

$escape = static fn (string $value): string => htmlspecialchars($value, ENT_QUOTES, 'UTF-8');

$noticeMessage = '';
$noticeClass = 'success';

if (isset($_GET['error'])) {
    $noticeMessage = 'The booking status could not be updated right now. Please try again.';
    $noticeClass = 'danger';
}

function emarioh_admin_datetime_label(?string $value): string
{
    $timestamp = strtotime((string) $value);

    if ($timestamp === false) {
        return 'Not provided';
    }

    return date('F j, Y | g:i A', $timestamp);
}

function emarioh_admin_compact_datetime_label(?string $value): string
{
    $timestamp = strtotime((string) $value);

    if ($timestamp === false) {
        return 'Not provided';
    }

    return date('M j, Y · g:i A', $timestamp);
}

function emarioh_admin_compact_date_label(?string $value): string
{
    $timestamp = strtotime((string) $value);
    return $timestamp === false ? 'Date pending' : date('M j, Y', $timestamp);
}

function emarioh_admin_compact_coord_label(string $coordDate, string $coordTime, string $fallbackLabel): string
{
    $dateTs = $coordDate !== '' ? strtotime($coordDate) : false;
    $timeTs = $coordTime !== '' ? strtotime('1970-01-01 ' . $coordTime) : false;

    if ($dateTs !== false && $timeTs !== false) {
        return date('M j, Y · g:i A', strtotime(date('Y-m-d', $dateTs) . ' ' . date('H:i:s', $timeTs)));
    }

    if ($dateTs !== false) {
        return date('M j, Y', $dateTs);
    }

    return $fallbackLabel;
}

function emarioh_admin_compact_package_label(string $label): string
{
    $trimmed = trim($label);
    if ($trimmed === '') {
        return 'Package to follow';
    }

    if (preg_match('/^(.+?)\s*-\s*PHP\s*([\d,]+)\s*\/\s*HEAD$/i', $trimmed, $matches)) {
        $baseTitle = trim($matches[1]);
        $priceDigits = str_replace(',', '', $matches[2]);
        $baseDigits = str_replace(',', '', $baseTitle);
        if (str_contains($baseDigits, $priceDigits)) {
            return $baseTitle;
        }
    }

    return $trimmed;
}

function emarioh_admin_date_label(?string $value): string
{
    $timestamp = strtotime((string) $value);
    return $timestamp === false ? 'Date pending' : date('F j, Y', $timestamp);
}

function emarioh_admin_time_label(?string $value): string
{
    $timestamp = strtotime((string) $value);
    return $timestamp === false ? 'Time pending' : date('g:i A', $timestamp);
}

function emarioh_admin_booking_notes(array $booking): string
{
    $notes = [];
    $eventNotes = trim((string) ($booking['event_notes'] ?? ''));
    $adminNotes = trim((string) ($booking['admin_notes'] ?? ''));

    if ($eventNotes !== '') {
        $notes[] = $eventNotes;
    }

    if ($adminNotes !== '') {
        $notes[] = 'Admin notes: ' . $adminNotes;
    }

    return $notes === [] ? 'No notes provided.' : implode("\n\n", $notes);
}

function emarioh_render_admin_booking_rows(array $bookings, callable $escape, array $finalReminderMap = [], array $bookingAddonsMap = []): string
{
    if ($bookings === []) {
        return '<tr><td colspan="5" class="text-center text-secondary">No booking requests yet.</td></tr>';
    }

    $rows = [];

    foreach ($bookings as $booking) {
        $bookingId = (int) ($booking['id'] ?? 0);
        $status = (string) ($booking['status'] ?? 'pending_review');
        $statusLabel = emarioh_booking_status_label($status);
        $statusClass = emarioh_booking_admin_status_class($status);
        $filterKey = emarioh_booking_filter_key($status);
        $reference = (string) ($booking['reference'] ?? 'BK-TBA');
        $clientName = (string) ($booking['primary_contact'] ?? 'Client');
        $mobile = emarioh_format_mobile((string) ($booking['primary_mobile'] ?? ''));
        $eventType = (string) ($booking['event_type'] ?? 'Event');
        $eventDateRaw = trim((string) ($booking['event_date'] ?? ''));
        $eventDate = emarioh_admin_date_label($eventDateRaw);
        $eventTime = emarioh_admin_time_label((string) ($booking['event_time'] ?? ''));
        $coordDateRaw = trim((string) ($booking['coordination_date'] ?? ''));
        $coordTimeRaw = trim((string) ($booking['coordination_time'] ?? ''));
        $coordTimeTs = $coordTimeRaw !== '' ? strtotime('1970-01-01 ' . $coordTimeRaw) : false;
        $coordTimeShort = $coordTimeTs !== false ? date('H:i', $coordTimeTs) : '';
        $coordLabel = emarioh_format_coordination_label($coordDateRaw, $coordTimeRaw);
        $packageLabel = trim((string) ($booking['package_label'] ?? '')) ?: 'Package to follow';
        $venueOptionLabel = emarioh_booking_venue_option_label((string) ($booking['venue_option'] ?? 'own'));
        $venueName = (string) ($booking['venue_name'] ?? 'Venue to follow');
        $submittedAt = emarioh_admin_datetime_label((string) ($booking['submitted_at'] ?? ''));
        $guestCount = (int) ($booking['guest_count'] ?? 0);
        $notes = emarioh_admin_booking_notes($booking);
        $reminderSentAt = (string) ($finalReminderMap[$bookingId] ?? '');
        $finalReminderStatus = $reminderSentAt !== ''
            ? 'Sent (' . emarioh_admin_datetime_label($reminderSentAt) . ')'
            : 'Auto-sends 1 day before event';

        $amountDue = max(0.0, (float) ($booking['invoice_amount_due'] ?? 0));
        $amountPaid = max(0.0, (float) ($booking['invoice_amount_paid'] ?? 0));
        $balanceDue = max(0.0, (float) ($booking['invoice_balance_due'] ?? 0));
        $bookingAddons = $bookingAddonsMap[$bookingId] ?? [];
        $addonsTotal = emarioh_calculate_booking_addons_total($bookingAddons);
        $addonsJson = json_encode($bookingAddons, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?: '[]';
        $paymentMeta = '';

        if ($status === 'completed') {
            if ($amountPaid > 0 && $balanceDue <= 0.0001) {
                $paymentMeta = '<span class="booking-payment-meta booking-payment-meta--paid"><span class="booking-payment-meta__dot" aria-hidden="true"></span>Fully Paid</span>';
            } elseif ($balanceDue > 0.0001) {
                $paymentMeta = '<span class="booking-payment-meta booking-payment-meta--balance"><span class="booking-payment-meta__dot" aria-hidden="true"></span>Bal: ₱' . number_format($balanceDue, 2) . '</span>';
            }
        } elseif ($status === 'approved') {
            if ($coordLabel !== '') {
                $compactCoordLabel = emarioh_admin_compact_coord_label($coordDateRaw, $coordTimeRaw, $coordLabel);
                $paymentMeta = '<span class="booking-coord-meta booking-coord-meta--set" data-row-coord-meta><i class="bi bi-building-check" aria-hidden="true"></i><span>' . $escape($compactCoordLabel) . '</span></span>';
            } else {
                $paymentMeta = '<span class="booking-coord-meta booking-coord-meta--pending" data-row-coord-meta><i class="bi bi-calendar-plus" aria-hidden="true"></i><span>Visit: Not set</span></span>';
            }
        }

        $compactSubmittedAt = emarioh_admin_compact_datetime_label((string) ($booking['submitted_at'] ?? ''));
        $compactEventDate = emarioh_admin_compact_date_label($eventDateRaw);
        $compactPackageLabel = emarioh_admin_compact_package_label($packageLabel);

        $searchIndex = strtolower(implode(' ', array_filter([
            $clientName,
            $mobile,
            $reference,
            $eventType,
            $eventDate,
            $eventTime,
            $coordLabel,
            $packageLabel,
            $venueName,
            $venueOptionLabel,
            $statusLabel,
            $notes,
        ])));

        $rows[] = '
            <tr
                class="admin-booking-row"
                data-booking-row
                data-booking-id="' . $bookingId . '"
                data-booking-status="' . $escape($filterKey) . '"
                data-booking-search="' . $escape($searchIndex) . '"
                data-reference="' . $escape($reference) . '"
                data-submitted-at="' . $escape($submittedAt) . '"
                data-client-name="' . $escape($clientName) . '"
                data-mobile="' . $escape($mobile) . '"
                data-event-type="' . $escape($eventType) . '"
                data-event-date="' . $escape($eventDate) . '"
                data-event-date-iso="' . $escape($eventDateRaw) . '"
                data-event-time="' . $escape($eventTime) . '"
                data-coordination-date="' . $escape($coordDateRaw) . '"
                data-coordination-time="' . $escape($coordTimeShort) . '"
                data-coordination-label="' . $escape($coordLabel) . '"
                data-guest-count="' . $escape($guestCount > 0 ? $guestCount . ' pax' : 'TBA') . '"
                data-venue-option="' . $escape($venueOptionLabel) . '"
                data-venue="' . $escape($venueName) . '"
                data-package="' . $escape($packageLabel) . '"
                data-status-label="' . $escape($statusLabel) . '"
                data-status-class="' . $escape($statusClass) . '"
                data-notes="' . $escape($notes) . '"
                data-final-reminder-status="' . $escape($finalReminderStatus) . '"
                data-addons="' . $escape($addonsJson) . '"
                data-addons-total="' . $escape(number_format($addonsTotal, 2, '.', '')) . '"
                data-invoice-due="' . $escape(number_format($amountDue, 2, '.', '')) . '"
                data-invoice-paid="' . $escape(number_format($amountPaid, 2, '.', '')) . '"
                data-invoice-balance="' . $escape(number_format($balanceDue, 2, '.', '')) . '"
            >
                <td>
                    <div class="admin-booking-cell-stack">
                        <span class="admin-booking-primary">' . $escape($clientName) . '</span>
                        <span class="admin-booking-meta">' . $escape($mobile) . '</span>
                    </div>
                </td>
                <td>
                    <div class="admin-booking-cell-stack">
                        <span class="admin-booking-ref">' . $escape($reference) . '</span>
                        <span class="admin-booking-meta">' . $escape($compactSubmittedAt) . '</span>
                    </div>
                </td>
                <td>
                    <div class="admin-booking-cell-stack">
                        <span class="admin-booking-primary">' . $escape($eventType) . '</span>
                        <span class="admin-booking-schedule">' . $escape($compactEventDate . ' · ' . $eventTime) . '</span>
                        <span class="admin-booking-meta">' . $escape($compactPackageLabel) . '</span>
                    </div>
                </td>
                <td class="booking-status-cell">
                    <div class="booking-status-group">
                        <span class="status-pill status-pill--' . $escape($statusClass) . '">' . $escape($statusLabel) . '</span>
                        ' . $paymentMeta . '
                    </div>
                </td>
                <td>
                    <div class="booking-row-actions">
                        <button
                            class="action-btn action-btn--soft booking-row-actions__view"
                            type="button"
                            data-booking-view
                            aria-label="View booking ' . $escape($reference) . ' for ' . $escape($clientName) . '"
                        >
                            <i class="bi bi-eye" aria-hidden="true"></i>
                            <span>View</span>
                        </button>
                    </div>
                </td>
            </tr>
        ';
    }

    return implode("\n", $rows);
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Emarioh Catering Services Booking Management</title>
    <?= emarioh_render_vendor_head_assets(); ?>
    <link rel="stylesheet" href="assets/css/index.css?v=20261204a">
    <link rel="stylesheet" href="assets/css/pages/admin-bookings.css?v=20261206h">
    <link rel="stylesheet" href="assets/css/admin-mobile-notification.css?v=20260710d">
</head>
<body class="admin-dashboard-page admin-bookings-page" data-auth-guard="admin">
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
                            <?= emarioh_render_admin_booking_nav_link($db, true) ?>
                            <a class="nav-link" href="admin-clients.php"><span class="nav-link__icon"><i class="bi bi-people"></i></span><span>Clients</span></a>
                            <a class="nav-link" href="admin-payments.php"><span class="nav-link__icon"><i class="bi bi-wallet2"></i></span><span>Payment</span></a>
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
                            <h1 class="topbar-copy__title">Booking Management</h1>
                        </div>
                    </div>
                    <?= emarioh_render_admin_mobile_notification_button($db) ?>
                </header>

                <main class="dashboard-content">
                    <section class="dashboard-primary">
                        <section class="surface-card surface-card--booking-queue booking-queue-card">
                            <?php if ($noticeMessage !== ''): ?>
                                <div class="alert alert-<?= $escape($noticeClass) ?> mb-4" role="alert">
                                    <?= $escape($noticeMessage) ?>
                                </div>
                            <?php endif; ?>

                            <div class="admin-toolbar booking-toolbar">
                                <label class="admin-search" for="bookingSearchInput">
                                    <span class="admin-search__icon"><i class="bi bi-search"></i></span>
                                    <input class="admin-search__input" type="search" id="bookingSearchInput" placeholder="Search client, reference, event">
                                </label>
                                <label class="booking-status-select-wrap" for="bookingStatusSelect">
                                    <select class="booking-status-select" id="bookingStatusSelect" aria-label="Filter bookings by status">
                                        <option value="all" selected>All</option>
                                        <option value="pending">Pending</option>
                                        <option value="approved">Approved</option>
                                        <option value="completed">Completed</option>
                                        <option value="rejected">Rejected</option>
                                        <option value="cancelled">Cancelled</option>
                                    </select>
                                </label>
                            </div>

                            <div class="table-responsive dashboard-table-wrap booking-queue-table">
                                <table class="admin-table admin-table--bookings">
                                    <thead>
                                        <tr>
                                            <th>Client</th>
                                            <th>Reference</th>
                                            <th>Event &amp; Package</th>
                                            <th>Status</th>
                                            <th>Action</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?= emarioh_render_admin_booking_rows($bookings, $escape, $finalReminderMap, $bookingAddonsMap) ?>
                                    </tbody>
                                </table>
                            </div>

                            <p class="booking-filter-empty" data-booking-empty hidden>No bookings found for this filter.</p>
                        </section>
                    </section>
                </main>

                <?= emarioh_render_admin_mobile_nav(basename((string) ($_SERVER['SCRIPT_NAME'] ?? 'index.php'))) ?>
            </div>
        </div>
    </div>

    <div class="modal fade booking-modal booking-details-modal" id="bookingDetailsModal" tabindex="-1" aria-labelledby="bookingDetailsModalLabel" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable bkd-dialog">
            <div class="modal-content booking-modal__content bkd-content">
                <div class="modal-header booking-modal__header bkd-header">
                    <div class="bkd-header__info">
                        <div class="bkd-header__kicker-row">
                            <span class="panel-heading__eyebrow">Booking Details</span>
                            <span class="bkd-ref-badge" id="bookingDetailsReference">-</span>
                        </div>
                        <h2 class="booking-modal__title bkd-header__name" id="bookingDetailsModalLabel">Client Name</h2>
                        <div class="bkd-header__meta">
                            <a class="bkd-meta-item bkd-mobile-link" id="bookingDetailsMobileLink" href="#">
                                <i class="bi bi-telephone" aria-hidden="true"></i>
                                <span id="bookingDetailsMobile">-</span>
                            </a>
                            <span class="bkd-meta-sep" aria-hidden="true">&middot;</span>
                            <span class="bkd-meta-item">
                                <i class="bi bi-clock-history" aria-hidden="true"></i>
                                <span>Submitted <span id="bookingDetailsSubmittedAt">-</span></span>
                            </span>
                        </div>
                    </div>
                    <div class="booking-details-modal__header-actions bkd-header__actions">
                        <span class="status-pill status-pill--pending" id="bookingDetailsStatus">Pending</span>
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                    </div>
                </div>

                <div class="modal-body booking-modal__body bkd-body">
                    <div class="bkd-highlights" aria-label="Event summary">
                        <div class="bkd-tile">
                            <span class="bkd-tile__icon" aria-hidden="true"><i class="bi bi-stars"></i></span>
                            <div class="bkd-tile__copy">
                                <span class="bkd-tile__label">Event</span>
                                <strong class="bkd-tile__value" id="bookingDetailsEventType">-</strong>
                            </div>
                        </div>
                        <div class="bkd-tile">
                            <span class="bkd-tile__icon" aria-hidden="true"><i class="bi bi-calendar-event"></i></span>
                            <div class="bkd-tile__copy">
                                <span class="bkd-tile__label">Date</span>
                                <strong class="bkd-tile__value" id="bookingDetailsEventDate">-</strong>
                            </div>
                        </div>
                        <div class="bkd-tile">
                            <span class="bkd-tile__icon" aria-hidden="true"><i class="bi bi-clock"></i></span>
                            <div class="bkd-tile__copy">
                                <span class="bkd-tile__label">Time</span>
                                <strong class="bkd-tile__value" id="bookingDetailsEventTime">-</strong>
                            </div>
                        </div>
                        <div class="bkd-tile">
                            <span class="bkd-tile__icon" aria-hidden="true"><i class="bi bi-people"></i></span>
                            <div class="bkd-tile__copy">
                                <span class="bkd-tile__label">Guests</span>
                                <strong class="bkd-tile__value" id="bookingDetailsGuestCount">-</strong>
                            </div>
                        </div>
                    </div>

                    <div class="bkd-pair-grid">
                        <section class="bkd-card">
                            <div class="bkd-card__head">
                                <span class="bkd-card__title"><i class="bi bi-journal-richtext" aria-hidden="true"></i>Selected Package</span>
                            </div>
                            <p class="bkd-card__primary" id="bookingDetailsPackage">-</p>
                        </section>

                        <section class="bkd-card">
                            <div class="bkd-card__head">
                                <span class="bkd-card__title"><i class="bi bi-geo-alt" aria-hidden="true"></i>Venue</span>
                                <span class="bkd-venue-badge" id="bookingDetailsVenueOption">-</span>
                            </div>
                            <p class="bkd-card__primary" id="bookingDetailsVenue">-</p>
                        </section>
                    </div>

                    <section class="bkd-card bkd-card--notes">
                        <div class="bkd-card__head">
                            <span class="bkd-card__title"><i class="bi bi-card-text" aria-hidden="true"></i>Notes &amp; Menu Selection</span>
                        </div>
                        <p class="booking-details-note bkd-notes-text" id="bookingDetailsNotes">No notes provided.</p>
                    </section>

                    <section class="bkd-card bkd-coord-card" id="bookingDetailsCoordCard" hidden>
                        <div class="bkd-coord-card__copy">
                            <span class="bkd-card__title"><i class="bi bi-building-check" aria-hidden="true"></i>Final Coordination (Office Visit)</span>
                            <p class="bkd-coord-value" id="bookingDetailsCoordLabel">Not scheduled yet — waiting for client to choose an office visit date.</p>
                        </div>
                        <span class="bkd-coord-badge bkd-coord-badge--pending" id="bookingDetailsCoordBadge">Not Set</span>
                    </section>

                    <section class="bkd-card bkd-addons-card" id="bookingDetailsAddonsCard" hidden>
                        <div class="bkd-card__head">
                            <span class="bkd-card__title"><i class="bi bi-stars" aria-hidden="true"></i>Event Add-ons</span>
                            <div class="bkd-addons-head-actions">
                                <span class="bkd-addons-badge" id="bookingDetailsAddonsBadge">No Add-ons</span>
                                <button type="button" class="action-btn action-btn--soft bkd-addons-toggle-btn" id="adminAddonToggleFormBtn" hidden>
                                    <i class="bi bi-plus-lg" aria-hidden="true"></i>
                                    <span>Add Add-on</span>
                                </button>
                            </div>
                        </div>

                        <div class="bkd-addons-list" id="bookingDetailsAddonsList"></div>

                        <div class="bkd-addons-totals" id="bookingDetailsAddonsTotals" hidden>
                            <div class="bkd-addons-total-chip">
                                <span>Add-ons Total</span>
                                <strong id="bookingDetailsAddonsTotalValue">PHP 0.00</strong>
                            </div>
                            <div class="bkd-addons-total-chip">
                                <span>Updated Contract</span>
                                <strong id="bookingDetailsContractTotalValue">PHP 0.00</strong>
                            </div>
                            <div class="bkd-addons-total-chip">
                                <span>Remaining Balance</span>
                                <strong id="bookingDetailsBalanceValue">PHP 0.00</strong>
                            </div>
                        </div>

                        <form class="bkd-addons-form" id="bookingAddonsForm" novalidate hidden>
                            <div class="bkd-addons-form__head">
                                <p class="bkd-addons-form__label">Add agreed office-visit add-ons (auto-updates client invoice &amp; balance)</p>
                                <span class="bkd-addons-draft-subtotal" id="adminAddonDraftSubtotal" hidden>Draft Subtotal: PHP 0.00</span>
                            </div>

                            <div class="bkd-addons-rows" id="adminAddonRowsContainer"></div>

                            <template id="adminAddonRowTemplate">
                                <div class="bkd-addons-row-card" data-addon-draft-row>
                                    <div class="bkd-addons-row-card__bar" data-addon-row-bar hidden>
                                        <span class="bkd-addons-row-card__num" data-addon-row-num>Item #1</span>
                                        <button type="button" class="bkd-addon-row-remove" data-addon-row-remove title="Remove row">
                                            <i class="bi bi-x-lg" aria-hidden="true"></i>
                                            <span>Remove</span>
                                        </button>
                                    </div>
                                    <div class="bkd-addons-form__grid">
                                        <div class="bkd-addons-field">
                                            <span>Add-on Item</span>
                                            <select data-draft-field="addon_key" required>
                                                <option value="" disabled selected>Select add-on</option>
                                                <?php foreach ($bookingAddonCatalog as $addonItem): ?>
                                                    <option value="<?= $escape($addonItem['key']) ?>"><?= $escape($addonItem['name']) ?></option>
                                                <?php endforeach; ?>
                                                <option value="custom">Other / Custom Add-on</option>
                                            </select>
                                            <div class="bkd-addon-custom-wrap" data-draft-custom-wrap hidden>
                                                <input type="text" data-draft-field="item_name" placeholder="Type custom add-on (e.g. Extra 10 Guests)">
                                                <button type="button" class="bkd-addon-custom-reset" data-draft-custom-reset title="Back to add-on list">
                                                    <i class="bi bi-x-lg" aria-hidden="true"></i>
                                                    <span>List</span>
                                                </button>
                                            </div>
                                        </div>
                                        <label class="bkd-addons-field">
                                            <span>Specs / Note (Optional)</span>
                                            <input type="text" data-draft-field="specs_note" placeholder="e.g. 15kg, Black Label, Red theme">
                                        </label>
                                        <label class="bkd-addons-field bkd-addons-field--qty">
                                            <span>Qty</span>
                                            <input type="number" data-draft-field="quantity" value="1" min="1" max="999" required>
                                        </label>
                                        <label class="bkd-addons-field bkd-addons-field--price">
                                            <span>Unit Price (PHP)</span>
                                            <input type="number" data-draft-field="unit_price" placeholder="0.00" min="1" step="0.01" required>
                                        </label>
                                    </div>
                                </div>
                            </template>

                            <div class="bkd-addons-form__actions">
                                <button type="button" class="action-btn action-btn--soft bkd-addons-add-row-btn" id="adminAddonAddRowBtn">
                                    <i class="bi bi-plus-lg" aria-hidden="true"></i>
                                    <span>Add Another Item</span>
                                </button>
                                <button type="submit" class="action-btn action-btn--primary bkd-addons-submit-btn" id="adminAddonSubmitBtn">
                                    <i class="bi bi-check2-circle" aria-hidden="true"></i>
                                    <span>Add to Booking</span>
                                </button>
                            </div>
                        </form>

                        <p class="bkd-addons-feedback" id="bookingAddonsFeedback" aria-live="polite" hidden></p>
                    </section>

                    <div class="bkd-auto-strip" id="bookingDetailsAutoStrip" hidden>
                        <div class="bkd-auto-item">
                            <i class="bi bi-chat-dots" aria-hidden="true"></i>
                            <span><strong>Final Reminder SMS:</strong> <span id="bookingDetailsReminderStatus">Auto-sends 1 day before event</span></span>
                        </div>
                        <div class="bkd-auto-item">
                            <i class="bi bi-check2-all" aria-hidden="true"></i>
                            <span><strong>Event Completion:</strong> Auto-completes after the event date</span>
                        </div>
                    </div>
                </div>

                <div class="modal-footer booking-modal__footer bkd-footer" id="bookingDetailsFooter">
                    <button type="button" class="action-btn action-btn--ghost" data-bs-dismiss="modal">Close</button>
                    <div class="bkd-footer__actions" id="bookingDetailsModalActions" hidden>
                        <button type="button" class="action-btn action-btn--danger" id="bookingDetailsRejectBtn" data-booking-admin-action="rejected" hidden>
                            <i class="bi bi-x-circle" aria-hidden="true"></i>
                            <span>Reject</span>
                        </button>
                        <button type="button" class="action-btn action-btn--primary" id="bookingDetailsApproveBtn" data-booking-admin-action="approved" hidden>
                            <i class="bi bi-check2-circle" aria-hidden="true"></i>
                            <span>Approve</span>
                        </button>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <div class="modal fade booking-modal booking-action-modal" id="bookingActionConfirmModal" tabindex="-1" aria-labelledby="bookingActionConfirmModalLabel" aria-hidden="true" data-bs-backdrop="false">
        <div class="modal-dialog modal-dialog-centered booking-action-modal__dialog">
            <div class="modal-content booking-modal__content booking-action-modal__content">
                <div class="modal-header booking-modal__header booking-action-modal__header">
                    <div class="booking-action-modal__heading">
                        <h2 class="booking-modal__title booking-action-modal__title" id="bookingActionConfirmModalLabel">Confirm Booking Update</h2>
                    </div>
                </div>
                <div class="modal-body booking-modal__body booking-action-modal__body">
                    <p class="booking-action-modal__text" id="bookingActionConfirmModalText">Confirm this booking action?</p>
                </div>
                <div class="modal-footer booking-modal__footer booking-action-modal__footer">
                    <button type="button" class="action-btn action-btn--ghost" data-bs-dismiss="modal">Cancel</button>
                    <button type="button" class="action-btn action-btn--primary" id="bookingActionConfirmButton">Confirm</button>
                </div>
            </div>
        </div>
    </div>

    <div class="modal fade booking-modal booking-action-modal bkd-addon-delete-modal" id="addonDeleteConfirmModal" tabindex="-1" aria-labelledby="addonDeleteConfirmModalLabel" aria-hidden="true" data-bs-backdrop="false">
        <div class="modal-dialog modal-dialog-centered bkd-addon-delete-modal__dialog">
            <div class="modal-content booking-modal__content booking-action-modal__content">
                <div class="modal-header booking-modal__header booking-action-modal__header">
                    <div class="booking-action-modal__heading">
                        <p class="panel-heading__eyebrow mb-1">Confirm Removal</p>
                        <h2 class="booking-modal__title booking-action-modal__title bkd-addon-delete-modal__title" id="addonDeleteConfirmModalLabel">Remove Add-on?</h2>
                    </div>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body booking-modal__body booking-action-modal__body">
                    <p class="booking-action-modal__text bkd-addon-delete-modal__text" id="addonDeleteConfirmModalText">
                        Are you sure you want to remove this add-on from the booking?
                    </p>
                </div>
                <div class="modal-footer booking-modal__footer booking-action-modal__footer">
                    <button type="button" class="action-btn action-btn--ghost" data-bs-dismiss="modal">Cancel</button>
                    <button type="button" class="action-btn action-btn--danger" id="addonDeleteConfirmButton">
                        <i class="bi bi-trash3 me-1" aria-hidden="true"></i>
                        <span>Remove Add-on</span>
                    </button>
                </div>
            </div>
        </div>
    </div>

    <?= emarioh_render_vendor_runtime_assets(true); ?>
    <script src="assets/js/auth-api.js"></script>
    <script src="assets/js/logout-confirmation.js"></script>
    <script src="assets/js/pages/index.js?v=20261206b"></script>
    <script src="assets/js/pages/admin-bookings.js?v=20261206f"></script>
</body>
</html>
