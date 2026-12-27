<?php
declare(strict_types=1);

require dirname(__DIR__, 2) . '/app/bootstrap.php';

$db = emarioh_db();
$currentUser = emarioh_require_page_role('client');
$bookings = emarioh_fetch_booking_requests($db, [
    'user_id' => (int) $currentUser['id'],
    'order_by' => 'submitted_desc',
]);
$bookingAddonsMap = emarioh_fetch_booking_addons_map($db, array_column($bookings, 'id'));
$publicSiteSettings = emarioh_fetch_public_site_settings($db);
$officeArea = trim((string) ($publicSiteSettings['service_area'] ?? '')) ?: 'Emarioh Catering Services Office';
$officeHours = trim((string) ($publicSiteSettings['business_hours'] ?? '')) ?: 'Monday–Saturday, 9:00 AM–6:00 PM';
$officeMobile = trim((string) ($publicSiteSettings['primary_mobile'] ?? ''));
$officeMobileHref = $officeMobile !== '' ? (preg_replace('/[^\d+]/', '', $officeMobile) ?: $officeMobile) : '';

$pendingBookings = array_values(array_filter($bookings, static fn (array $booking): bool => (string) $booking['status'] === 'pending_review'));
$approvedBookings = array_values(array_filter($bookings, static fn (array $booking): bool => (string) $booking['status'] === 'approved'));
$completedBookings = array_values(array_filter($bookings, static fn (array $booking): bool => (string) $booking['status'] === 'completed'));
$cancelledBookings = array_values(array_filter($bookings, static fn (array $booking): bool => (string) $booking['status'] === 'cancelled'));
$rejectedBookings = array_values(array_filter($bookings, static fn (array $booking): bool => (string) $booking['status'] === 'rejected'));

$statusTabs = [
    'pending' => [
        'tab_id' => 'booking-pending-tab',
        'pane_id' => 'booking-pending-pane',
        'label' => 'Pending',
        'items' => $pendingBookings,
    ],
    'approved' => [
        'tab_id' => 'booking-approved-tab',
        'pane_id' => 'booking-approved-pane',
        'label' => 'Approved',
        'items' => $approvedBookings,
    ],
    'completed' => [
        'tab_id' => 'booking-completed-tab',
        'pane_id' => 'booking-completed-pane',
        'label' => 'Completed',
        'items' => $completedBookings,
    ],
    'cancelled' => [
        'tab_id' => 'booking-cancelled-tab',
        'pane_id' => 'booking-cancelled-pane',
        'label' => 'Cancelled',
        'items' => $cancelledBookings,
    ],
    'rejected' => [
        'tab_id' => 'booking-rejected-tab',
        'pane_id' => 'booking-rejected-pane',
        'label' => 'Rejected',
        'items' => $rejectedBookings,
    ],
];

$requestedStatus = strtolower(trim((string) ($_GET['status'] ?? '')));
if ($requestedStatus === 'pending_review') {
    $requestedStatus = 'pending';
}

$defaultStatusKey = 'pending';
if ($requestedStatus !== '' && isset($statusTabs[$requestedStatus])) {
    $defaultStatusKey = $requestedStatus;
} else {
    foreach (['approved', 'pending', 'completed', 'cancelled', 'rejected'] as $priorityKey) {
        if ($statusTabs[$priorityKey]['items'] !== []) {
            $defaultStatusKey = $priorityKey;
            break;
        }
    }
}

$escape = static fn (string $value): string => htmlspecialchars($value, ENT_QUOTES, 'UTF-8');

$noticeMessage = '';
$noticeClass = 'danger';

if (isset($_GET['error'])) {
    $noticeMessage = 'The booking update could not be completed right now. Please try again.';
}

function emarioh_client_booking_datetime_label(array $booking): string
{
    $eventDate = strtotime((string) ($booking['event_date'] ?? ''));
    $eventTime = strtotime((string) ($booking['event_time'] ?? ''));

    if ($eventDate === false || $eventTime === false) {
        return 'Schedule pending';
    }

    return date('M j, Y', $eventDate) . ' · ' . date('g:i A', $eventTime);
}

function emarioh_client_compact_coord_label(string $coordDate, string $coordTime, string $fallbackLabel): string
{
    $dateTs = $coordDate !== '' ? strtotime($coordDate) : false;
    $timeTs = $coordTime !== '' ? strtotime($coordTime) : false;

    if ($dateTs !== false && $timeTs !== false) {
        return date('M j, Y', $dateTs) . ' · ' . date('g:i A', $timeTs);
    }

    if ($dateTs !== false) {
        return date('M j, Y', $dateTs);
    }

    return $fallbackLabel;
}

function emarioh_client_compact_package_label(string $label): string
{
    $trimmed = trim($label);
    if ($trimmed === '') {
        return 'Package to follow';
    }

    // Remove redundant " - PHP X/HEAD" suffix when the package title already states "X / Head"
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

function emarioh_render_client_booking_rows(array $bookings, string $emptyText, callable $escape, array $bookingAddonsMap = []): string
{
    if ($bookings === []) {
        return '<tr><td colspan="6">' . $escape($emptyText) . '</td></tr>';
    }

    $rows = [];

    foreach ($bookings as $booking) {
        $status = (string) ($booking['status'] ?? 'pending_review');
        $statusLabel = emarioh_booking_status_label($status);
        $statusClass = emarioh_booking_client_status_class($status);
        $reference = (string) ($booking['reference'] ?? 'BK-TBA');
        $eventType = (string) ($booking['event_type'] ?? 'Event');
        $guestCount = (int) ($booking['guest_count'] ?? 0);
        $venueName = (string) ($booking['venue_name'] ?? 'Venue to follow');
        $eventDateTime = emarioh_client_booking_datetime_label($booking);
        $amountPaid = (float) ($booking['invoice_amount_paid'] ?? 0);
        $invoiceStatus = strtolower(trim((string) ($booking['invoice_status'] ?? '')));
        $isPaid = $amountPaid > 0.0001 || in_array($invoiceStatus, ['paid', 'approved', 'partially_paid'], true);

        // A client can only cancel if still pending review, or if approved but NO payment has been made yet.
        $canCancel = ($status === 'pending_review') || ($status === 'approved' && !$isPaid);

        $eventDateRaw = trim((string) ($booking['event_date'] ?? ''));
        $coordDateRaw = trim((string) ($booking['coordination_date'] ?? ''));
        $coordTimeRaw = trim((string) ($booking['coordination_time'] ?? ''));
        $coordTimeShort = $coordTimeRaw !== '' ? substr($coordTimeRaw, 0, 5) : '';
        $coordLabel = emarioh_format_coordination_label($coordDateRaw, $coordTimeRaw);
        $expiresAtRaw = trim((string) ($booking['reservation_expires_at'] ?? ''));
        $expiresAtTs = $expiresAtRaw !== '' ? strtotime($expiresAtRaw) : false;
        $expiresLabel = (!$isPaid && $status === 'approved' && $expiresAtTs !== false)
            ? date('F j, Y', $expiresAtTs)
            : '';
        $eventNotes = trim((string) ($booking['event_notes'] ?? ''));

        $bookingIdInt = (int) ($booking['id'] ?? 0);
        $bookingAddons = $bookingAddonsMap[$bookingIdInt] ?? [];
        $addonsTotal = emarioh_calculate_booking_addons_total($bookingAddons);
        $addonsJson = json_encode($bookingAddons, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?: '[]';

        $viewButtonMarkup = sprintf(
            '<button class="booking-request-action booking-request-action--view" type="button" data-booking-view ' .
            'data-booking-id="%d" data-booking-status="%s" data-reference="%s" data-event-type="%s" data-event-date="%s" data-event-date-iso="%s" ' .
            'data-guests="%s" data-venue="%s" data-package="%s" data-tier-price="%s" data-amount-paid="%s" data-balance-due="%s" ' .
            'data-invoice-number="%s" data-status-label="%s" data-status-class="%s" data-notes="%s" data-coordination-date="%s" data-coordination-time="%s" data-coordination-label="%s" data-reservation-expires-label="%s" data-addons="%s" data-addons-total="%s">' .
            '<i class="bi bi-eye"></i> View Details</button>',
            $bookingIdInt,
            $escape($status),
            $escape($reference),
            $escape($eventType),
            $escape($eventDateTime),
            $escape($eventDateRaw),
            $escape($guestCount > 0 ? $guestCount . ' pax' : 'TBA'),
            $escape($venueName),
            $escape((string) ($booking['package_label'] ?? 'Package to follow')),
            $escape((string) ($booking['package_tier_price'] ?? '')),
            number_format((float) ($booking['invoice_amount_paid'] ?? 0), 2),
            number_format((float) ($booking['invoice_balance_due'] ?? 0), 2),
            $escape((string) ($booking['invoice_number'] ?? '')),
            $escape($statusLabel),
            $escape($statusClass),
            $escape($eventNotes),
            $escape($coordDateRaw),
            $escape($coordTimeShort),
            $escape($coordLabel),
            $escape($expiresLabel),
            $escape($addonsJson),
            $escape(number_format($addonsTotal, 2, '.', ''))
        );

        $coordRowBadge = '';
        if ($status === 'approved') {
            if ($coordLabel !== '') {
                $compactCoordLabel = emarioh_client_compact_coord_label($coordDateRaw, $coordTimeRaw, $coordLabel);
                $coordRowBadge = '<span class="coord-row-pill coord-row-pill--set"><i class="bi bi-building-check" aria-hidden="true"></i><span>Visit: ' . $escape($compactCoordLabel) . '</span></span>';
            } else {
                $coordRowBadge = '<span class="coord-row-pill coord-row-pill--pending"><i class="bi bi-calendar-plus" aria-hidden="true"></i><span>Schedule Office Visit</span></span>';
            }
        } elseif ($status === 'pending_review' && $coordLabel !== '') {
            $compactCoordLabel = emarioh_client_compact_coord_label($coordDateRaw, $coordTimeRaw, $coordLabel);
            $coordRowBadge = '<span class="coord-row-pill coord-row-pill--set"><i class="bi bi-building-check" aria-hidden="true"></i><span>Visit: ' . $escape($compactCoordLabel) . '</span></span>';
        }

        $actions = [$viewButtonMarkup];

        if ($canCancel) {
            $cancelLabel = $status === 'approved' ? 'Cancel Booking' : 'Cancel Request';
            $actions[] = sprintf(
                '<button class="booking-request-action booking-request-action--cancel" type="button" data-booking-cancel data-booking-id="%d" data-booking-reference="%s">%s</button>',
                (int) $booking['id'],
                $escape($reference),
                $escape($cancelLabel)
            );
        } elseif ($status === 'approved' && $isPaid) {
            $actions[] = '<span class="booking-request-action booking-request-action--confirmed text-success fw-semibold" title="Confirmed and paid. Contact admin for cancellation or date changes."><i class="bi bi-shield-check"></i> Confirmed</span>';
        }

        $actionMarkup = '<div class="booking-row-actions">' . implode('', $actions) . '</div>';
        $compactPackageLabel = emarioh_client_compact_package_label((string) ($booking['package_label'] ?? ''));

        $rows[] = '
            <tr>
                <td data-label="Event Date">
                    <div class="booking-cell-stack">
                        <span class="booking-cell-primary booking-cell-primary--nowrap">' . $escape($eventDateTime) . '</span>
                        <span class="booking-cell-meta">' . $escape($reference) . '</span>
                        ' . $coordRowBadge . '
                    </div>
                </td>
                <td data-label="Event Type">
                    <div class="booking-cell-stack">
                        <span class="booking-cell-primary">' . $escape($eventType) . '</span>
                        <span class="booking-cell-sub">' . $escape($compactPackageLabel) . '</span>
                    </div>
                </td>
                <td data-label="Guests"><span class="booking-cell-guests">' . $escape($guestCount > 0 ? $guestCount . ' pax' : 'TBA') . '</span></td>
                <td data-label="Venue"><span class="booking-cell-venue">' . $escape($venueName) . '</span></td>
                <td data-label="Status"><span class="status-pill status-pill--' . $escape($statusClass) . '">' . $escape($statusLabel) . '</span></td>
                <td data-label="Action">' . $actionMarkup . '</td>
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
    <title>Emarioh Catering Services Client My Bookings</title>
    <?= emarioh_render_vendor_head_assets(); ?>
    <link rel="stylesheet" href="assets/css/pages/client-bookings.css?v=20261205a">
    <link rel="stylesheet" href="assets/css/pages/client-coordination.css?v=20261227a">
    <link rel="stylesheet" href="assets/css/client-sidebar-parity.css?v=20261119a">
</head>
<body class="dashboard-page client-dashboard-page client-my-bookings-page client-page--sticky-topbar" data-auth-guard="client">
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
                            <span class="sidebar-brand__sub">Client Portal</span>
                        </div>
                    </div>
                    <button type="button" class="btn-close" data-bs-dismiss="offcanvas" aria-label="Close"></button>
                </div>
                <div class="offcanvas-body p-0">
                    <div class="sidebar-inner d-flex flex-column h-100">
                        <div class="sidebar-brand">
                            <a href="client-dashboard.php" class="sidebar-brand__link text-decoration-none" id="dashboardSidebarLabel" aria-label="Emarioh Catering Services Client Portal">
                                <span class="sidebar-brand__frame"><img src="assets/images/logo.jpg" alt="Emarioh Catering Services" class="sidebar-brand__logo"></span>
                                <span class="sidebar-brand__copy"><span class="sidebar-brand__name">Emarioh</span><span class="sidebar-brand__sub">Client Portal</span></span>
                            </a>
                        </div>
                        <div class="sidebar-divider" aria-hidden="true"></div>
                        <nav class="dashboard-nav nav flex-column" aria-label="Client portal navigation">
                            <a class="nav-link" href="client-dashboard.php"><span class="nav-link__icon"><i class="bi bi-grid-1x2-fill"></i></span><span>Dashboard</span></a>
                            <a class="nav-link" href="client-bookings.php"><span class="nav-link__icon"><i class="bi bi-calendar2-plus"></i></span><span>Book Event</span></a>
                            <a class="nav-link active" href="client-my-bookings.php" aria-current="page"><span class="nav-link__icon"><i class="bi bi-calendar2-check"></i></span><span>My Bookings</span></a>
                            <?= emarioh_render_client_notification_nav_link($db, (int) $currentUser['id']) ?>
                            <a class="nav-link" href="client-billing.php"><span class="nav-link__icon"><i class="bi bi-receipt-cutoff"></i></span><span>Billing</span></a>
                            <a class="nav-link" href="client-preferences.php"><span class="nav-link__icon"><i class="bi bi-gear"></i></span><span>Account Settings</span></a>
                        </nav>
                        <div class="sidebar-footer mt-auto">
                            <a class="sidebar-logout" href="logout.php" data-logout-link><span class="sidebar-logout__icon"><i class="bi bi-box-arrow-right"></i></span><span class="sidebar-logout__label">Log out</span></a>
                        </div>
                    </div>
                </div>
            </aside>

            <div class="dashboard-main">
                <header class="dashboard-topbar">
                    <div class="topbar-leading">
                        <button class="btn mobile-menu-button d-xl-none" type="button" data-bs-toggle="offcanvas" data-bs-target="#dashboardSidebar" aria-controls="dashboardSidebar" aria-label="Open navigation"><i class="bi bi-list"></i></button>
                        <div class="topbar-copy"><h1 class="topbar-copy__title">My Bookings</h1></div>
                    </div>
                    <div class="booking-topbar-controls">
                        <label class="booking-status-select-wrap booking-status-select-wrap--topbar" for="bookingStatusSelect">
                            <select class="booking-status-select" id="bookingStatusSelect" aria-label="Filter bookings by status">
                                <?php foreach ($statusTabs as $statusKey => $tabMeta): ?>
                                    <option value="<?= $escape($tabMeta['tab_id']) ?>"<?= $statusKey === $defaultStatusKey ? ' selected' : '' ?>><?= $escape($tabMeta['label']) ?> (<?= count($tabMeta['items']) ?>)</option>
                                <?php endforeach; ?>
                            </select>
                        </label>
                        <?= emarioh_render_client_mobile_notification_button($db, (int) $currentUser['id']) ?>
                    </div>
                </header>

                <main class="dashboard-content client-dashboard-content">
                    <section class="surface-card booking-requests-card" id="bookingRequestsSection">
                        <?php if ($noticeMessage !== ''): ?>
                            <div class="alert alert-<?= $escape($noticeClass) ?> mb-4" role="alert">
                                <?= $escape($noticeMessage) ?>
                            </div>
                        <?php endif; ?>

                        <ul class="nav nav-pills booking-requests-tabs booking-requests-tabs--hidden" id="bookingStatusTabs" role="tablist" aria-hidden="true">
                            <?php foreach ($statusTabs as $statusKey => $tabMeta): ?>
                                <?php $isActiveTab = $statusKey === $defaultStatusKey; ?>
                                <li class="nav-item" role="presentation">
                                    <button class="nav-link<?= $isActiveTab ? ' active' : '' ?>" id="<?= $escape($tabMeta['tab_id']) ?>" data-bs-toggle="pill" data-bs-target="#<?= $escape($tabMeta['pane_id']) ?>" type="button" role="tab" aria-controls="<?= $escape($tabMeta['pane_id']) ?>" aria-selected="<?= $isActiveTab ? 'true' : 'false' ?>"><?= $escape($tabMeta['label']) ?></button>
                                </li>
                            <?php endforeach; ?>
                        </ul>

                        <div class="tab-content">
                            <div class="tab-pane fade<?= $defaultStatusKey === 'pending' ? ' show active' : '' ?>" id="booking-pending-pane" role="tabpanel" aria-labelledby="booking-pending-tab" tabindex="0">
                                <div class="table-responsive dashboard-table-wrap booking-requests-table">
                                    <table class="admin-table admin-table--client-bookings">
                                        <thead>
                                            <tr>
                                                <th>Event Date</th>
                                                <th>Event Type</th>
                                                <th>Guests</th>
                                                <th>Venue</th>
                                                <th>Status</th>
                                                <th>Action</th>
                                            </tr>
                                        </thead>
                                        <tbody id="bookingPendingTableBody">
                                            <?= emarioh_render_client_booking_rows($pendingBookings, 'No pending booking request.', $escape, $bookingAddonsMap) ?>
                                        </tbody>
                                    </table>
                                </div>
                            </div>

                            <div class="tab-pane fade<?= $defaultStatusKey === 'approved' ? ' show active' : '' ?>" id="booking-approved-pane" role="tabpanel" aria-labelledby="booking-approved-tab" tabindex="0">
                                <div class="table-responsive dashboard-table-wrap booking-requests-table">
                                    <table class="admin-table admin-table--client-bookings">
                                        <thead>
                                            <tr>
                                                <th>Event Date</th>
                                                <th>Event Type</th>
                                                <th>Guests</th>
                                                <th>Venue</th>
                                                <th>Status</th>
                                                <th>Action</th>
                                            </tr>
                                        </thead>
                                        <tbody id="bookingApprovedTableBody">
                                            <?= emarioh_render_client_booking_rows($approvedBookings, 'No approved booking yet.', $escape, $bookingAddonsMap) ?>
                                        </tbody>
                                    </table>
                                </div>
                            </div>

                            <div class="tab-pane fade<?= $defaultStatusKey === 'completed' ? ' show active' : '' ?>" id="booking-completed-pane" role="tabpanel" aria-labelledby="booking-completed-tab" tabindex="0">
                                <div class="table-responsive dashboard-table-wrap booking-requests-table">
                                    <table class="admin-table admin-table--client-bookings">
                                        <thead>
                                            <tr>
                                                <th>Event Date</th>
                                                <th>Event Type</th>
                                                <th>Guests</th>
                                                <th>Venue</th>
                                                <th>Status</th>
                                                <th>Action</th>
                                            </tr>
                                        </thead>
                                        <tbody id="bookingCompletedTableBody">
                                            <?= emarioh_render_client_booking_rows($completedBookings, 'No completed booking yet.', $escape, $bookingAddonsMap) ?>
                                        </tbody>
                                    </table>
                                </div>
                            </div>

                            <div class="tab-pane fade<?= $defaultStatusKey === 'cancelled' ? ' show active' : '' ?>" id="booking-cancelled-pane" role="tabpanel" aria-labelledby="booking-cancelled-tab" tabindex="0">
                                <div class="table-responsive dashboard-table-wrap booking-requests-table">
                                    <table class="admin-table admin-table--client-bookings">
                                        <thead>
                                            <tr>
                                                <th>Event Date</th>
                                                <th>Event Type</th>
                                                <th>Guests</th>
                                                <th>Venue</th>
                                                <th>Status</th>
                                                <th>Action</th>
                                            </tr>
                                        </thead>
                                        <tbody id="bookingCancelledTableBody">
                                            <?= emarioh_render_client_booking_rows($cancelledBookings, 'No cancelled booking yet.', $escape, $bookingAddonsMap) ?>
                                        </tbody>
                                    </table>
                                </div>
                            </div>

                            <div class="tab-pane fade<?= $defaultStatusKey === 'rejected' ? ' show active' : '' ?>" id="booking-rejected-pane" role="tabpanel" aria-labelledby="booking-rejected-tab" tabindex="0">
                                <div class="table-responsive dashboard-table-wrap booking-requests-table">
                                    <table class="admin-table admin-table--client-bookings">
                                        <thead>
                                            <tr>
                                                <th>Event Date</th>
                                                <th>Event Type</th>
                                                <th>Guests</th>
                                                <th>Venue</th>
                                                <th>Status</th>
                                                <th>Action</th>
                                            </tr>
                                        </thead>
                                        <tbody id="bookingRejectedTableBody">
                                            <?= emarioh_render_client_booking_rows($rejectedBookings, 'No rejected booking yet.', $escape, $bookingAddonsMap) ?>
                                        </tbody>
                                    </table>
                                </div>
                            </div>
                        </div>
                    </section>
                </main>

                <?= emarioh_render_client_mobile_nav(basename((string) ($_SERVER['SCRIPT_NAME'] ?? 'client-dashboard.php'))) ?>
            </div>
        </div>
    </div>

    <div class="modal fade booking-modal" id="bookingCancelModal" tabindex="-1" aria-labelledby="bookingCancelModalLabel" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content booking-modal__content">
                <div class="modal-header booking-modal__header">
                    <div>
                        <p class="panel-heading__eyebrow">Confirmation</p>
                        <h2 class="booking-modal__title" id="bookingCancelModalLabel">Cancel Request</h2>
                    </div>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body booking-modal__body">
                    <p class="booking-cancel-modal__text" id="bookingCancelModalText">Cancel this request? You can submit a new booking again after this.</p>
                </div>
                <div class="modal-footer booking-modal__footer">
                    <button type="button" class="client-action-button" data-bs-dismiss="modal">Keep It</button>
                    <button type="button" class="client-action-button client-action-button--primary" id="bookingCancelConfirmButton">Yes, Cancel Request</button>
                </div>
            </div>
        </div>
    </div>

    <div class="modal fade booking-modal cbs-modal" id="bookingSummaryModal" tabindex="-1" aria-labelledby="summaryModalLabel" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable cbs-dialog">
            <div class="modal-content booking-modal__content cbs-content">
                <div class="modal-header booking-modal__header cbs-header">
                    <div class="cbs-header__info">
                        <div class="cbs-header__kicker-row">
                            <span class="panel-heading__eyebrow">Event Summary</span>
                            <span class="cbs-ref-badge" id="summaryModalRef">-</span>
                        </div>
                        <h2 class="booking-modal__title cbs-header__title" id="summaryModalLabel">Event Details</h2>
                    </div>
                    <div class="cbs-header__actions">
                        <span class="status-pill status-pill--pending" id="summaryModalStatus">Pending</span>
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                    </div>
                </div>
                <div class="modal-body booking-modal__body cbs-body">
                    <div class="cbs-highlights" aria-label="Booking highlights">
                        <div class="cbs-tile">
                            <span class="cbs-tile__icon" aria-hidden="true"><i class="bi bi-calendar-event"></i></span>
                            <div class="cbs-tile__copy">
                                <span class="cbs-tile__label">Schedule</span>
                                <strong class="cbs-tile__value" id="summaryModalSchedule">-</strong>
                            </div>
                        </div>
                        <div class="cbs-tile">
                            <span class="cbs-tile__icon" aria-hidden="true"><i class="bi bi-geo-alt"></i></span>
                            <div class="cbs-tile__copy">
                                <span class="cbs-tile__label">Venue</span>
                                <strong class="cbs-tile__value" id="summaryModalVenue">-</strong>
                            </div>
                        </div>
                        <div class="cbs-tile">
                            <span class="cbs-tile__icon" aria-hidden="true"><i class="bi bi-people"></i></span>
                            <div class="cbs-tile__copy">
                                <span class="cbs-tile__label">Guests</span>
                                <strong class="cbs-tile__value" id="summaryModalGuests">-</strong>
                            </div>
                        </div>
                        <div class="cbs-tile">
                            <span class="cbs-tile__icon" aria-hidden="true"><i class="bi bi-journal-richtext"></i></span>
                            <div class="cbs-tile__copy">
                                <span class="cbs-tile__label">Package</span>
                                <strong class="cbs-tile__value" id="summaryModalPackage">-</strong>
                                <span class="cbs-tile__sub" id="summaryModalTierPrice" hidden></span>
                            </div>
                        </div>
                    </div>

                    <section class="coord-card" id="summaryModalCoordinationCard" hidden>
                        <div class="coord-card__head">
                            <h3 class="coord-card__title"><i class="bi bi-building-check" aria-hidden="true"></i>Final Coordination (Office Visit)</h3>
                            <span class="coord-status-badge coord-status-badge--pending" id="coordinationStatusBadge">Not Scheduled Yet</span>
                        </div>

                        <div class="coord-deadline-banner" id="coordinationDeadlineBanner" hidden>
                            <i class="bi bi-hourglass-split" aria-hidden="true"></i>
                            <span id="coordinationDeadlineText">Settle your down payment on or before your visit deadline to lock your event date.</span>
                        </div>

                        <div class="coord-scheduled-box" id="coordinationScheduledView" hidden>
                            <div class="coord-scheduled-banner">
                                <div class="coord-scheduled-banner__copy">
                                    <span>Scheduled Office Visit</span>
                                    <strong id="coordinationScheduledLabel">-</strong>
                                </div>
                                <div class="coord-scheduled-banner__actions">
                                    <a href="#" class="client-action-button client-action-button--primary coord-download-slip-btn" id="coordinationDownloadSlipBtn">
                                        <i class="bi bi-file-earmark-arrow-down me-1"></i>Download Slip
                                    </a>
                                </div>
                            </div>
                            <p class="coord-instruction">
                                Please visit the <strong>Emarioh Catering Services</strong> office on your scheduled date and present your Booking Reference (<strong id="coordinationPassRef">-</strong>) for menu tasting, motif/styling, and final event coordination. Office visit dates are fixed once submitted — for urgent concerns, please contact our office directly.
                            </p>
                        </div>

                        <form class="coord-form" id="coordinationScheduleForm" novalidate hidden>
                            <input type="hidden" id="coordinationBookingId">
                            <p class="coord-instruction" id="coordinationFormPrompt">
                                Choose your preferred date and time to visit the Emarioh office for final event coordination (menu tasting, motif, and setup).
                            </p>
                            <div class="coord-form__slots-wrap">
                                <span class="coord-form__slots-label">Available Office Visit Dates</span>
                                <input type="hidden" id="coordinationDateInput" required>
                                <div class="coord-slots-grid" id="coordinationDateSlots" role="radiogroup" aria-label="Available office visit dates"></div>
                            </div>
                            <div class="coord-form__grid coord-form__grid--single">
                                <label class="coord-form__field" for="coordinationTimeInput">
                                    <span>Preferred Visit Time</span>
                                    <select id="coordinationTimeInput" required>
                                        <option value="09:00">9:00 AM</option>
                                        <option value="10:00" selected>10:00 AM</option>
                                        <option value="11:00">11:00 AM</option>
                                        <option value="13:00">1:00 PM</option>
                                        <option value="14:00">2:00 PM</option>
                                        <option value="15:00">3:00 PM</option>
                                        <option value="16:00">4:00 PM</option>
                                        <option value="17:00">5:00 PM</option>
                                    </select>
                                </label>
                            </div>
                            <p class="coord-form__hint" id="coordinationDateHint">Office visits must be scheduled at least 3 days before your event date.</p>
                            <div class="coord-form__actions">
                                <button type="submit" class="client-action-button client-action-button--primary" id="coordinationSaveBtn">
                                    <i class="bi bi-check2-circle me-1"></i>Confirm Office Visit
                                </button>
                            </div>
                        </form>

                        <p class="coord-form__feedback" id="coordinationFeedback" aria-live="polite" hidden></p>

                        <div class="coord-office-info">
                            <div class="coord-office-tile">
                                <span><i class="bi bi-geo-alt"></i> Office</span>
                                <strong><?= $escape($officeArea) ?></strong>
                            </div>
                            <div class="coord-office-tile">
                                <span><i class="bi bi-clock"></i> Hours</span>
                                <strong><?= $escape($officeHours) ?></strong>
                            </div>
                            <div class="coord-office-tile">
                                <span><i class="bi bi-telephone"></i> Contact</span>
                                <?php if ($officeMobile !== ''): ?>
                                    <a href="tel:<?= $escape($officeMobileHref) ?>"><?= $escape($officeMobile) ?></a>
                                <?php else: ?>
                                    <strong>Emarioh Desk</strong>
                                <?php endif; ?>
                            </div>
                        </div>
                    </section>

                    <div class="cbs-payment-bar">
                        <div class="cbs-payment-bar__left">
                            <span class="cbs-payment-bar__icon" aria-hidden="true"><i class="bi bi-receipt"></i></span>
                            <div>
                                <span class="cbs-payment-bar__label">Payment Record</span>
                                <span id="summaryModalInvoice" class="cbs-payment-bar__invoice">Invoice on file</span>
                            </div>
                        </div>
                        <div class="cbs-payment-bar__right">
                            <span class="cbs-payment-bar__settled-label">Amount Settled</span>
                            <strong id="summaryModalPaid" class="cbs-payment-bar__amount">PHP 0.00</strong>
                            <span id="summaryModalBalance" class="cbs-payment-bar__balance" hidden></span>
                        </div>
                    </div>

                    <section class="cbs-addons-card" id="summaryModalAddonsWrap" hidden>
                        <div class="cbs-addons-card__head">
                            <span class="cbs-addons-card__title"><i class="bi bi-stars" aria-hidden="true"></i>Event Add-ons</span>
                            <span class="cbs-addons-card__total" id="summaryModalAddonsTotal" hidden>PHP 0.00</span>
                        </div>
                        <div class="cbs-addons-list" id="summaryModalAddonsList"></div>
                    </section>

                    <section class="cbs-menu-card" id="summaryModalNotesWrap" hidden>
                        <div class="cbs-menu-card__head">
                            <span class="cbs-menu-card__title"><i class="bi bi-card-text" aria-hidden="true"></i>Selected Menu &amp; Notes</span>
                        </div>
                        <div class="cbs-menu-grid" id="summaryModalMenuGrid" hidden></div>
                        <p id="summaryModalNotes" class="client-summary-notes cbs-extra-notes" hidden></p>
                    </section>
                </div>
                <div class="modal-footer booking-modal__footer cbs-footer">
                    <button type="button" class="client-action-button cbs-footer__close" data-bs-dismiss="modal">Close</button>
                    <div class="cbs-footer__actions">
                        <a href="client-billing.php" class="client-action-button" id="summaryModalReceiptBtn">
                            <i class="bi bi-receipt-cutoff me-1"></i>Official Receipt
                        </a>
                        <a href="#" class="client-action-button client-action-button--primary" id="summaryModalDownloadPdfBtn">
                            <i class="bi bi-file-earmark-arrow-down me-1"></i>Download PDF Pass
                        </a>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <?= emarioh_render_vendor_runtime_assets(true); ?>
    <script src="assets/js/auth-api.js"></script>
    <script src="assets/js/logout-confirmation.js?v=20260706c"></script>
    <script src="assets/js/pages/client-dashboard.js"></script>
    <script src="assets/js/pages/client-my-bookings-page.js?v=20261227b"></script>
</body>
</html>
