<?php
declare(strict_types=1);

require dirname(__DIR__, 2) . '/app/bootstrap.php';

$db = emarioh_db();
$currentUser = emarioh_require_page_role('admin');
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Emarioh Catering Services Website Inquiries</title>
    <?= emarioh_render_vendor_head_assets(); ?>
    <link rel="stylesheet" href="assets/css/index.css?v=20260903b">
    <link rel="stylesheet" href="assets/css/pages/admin-messages.css?v=20261206b">
    <link rel="stylesheet" href="assets/css/admin-mobile-notification.css?v=20260710d">
</head>
<body class="admin-dashboard-page admin-messages-page admin-inquiries-page" data-auth-guard="admin">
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
                            <a class="nav-link" href="admin-payments.php"><span class="nav-link__icon"><i class="bi bi-wallet2"></i></span><span>Payment</span></a>
                            <?= emarioh_render_admin_inquiry_nav_link($db, true) ?>
                            <a class="nav-link" href="admin-settings.php"><span class="nav-link__icon"><i class="bi bi-gear"></i></span><span>Settings</span></a>
                        </nav>

                        <div class="sidebar-footer mt-auto">
                            <a class="sidebar-logout" href="logout.php">
                                <span class="sidebar-logout__icon"><i class="bi bi-box-arrow-right"></i></span>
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
                            <div class="admin-inquiries-title-row">
                                <h1 class="topbar-copy__title">Website Inquiries</h1>
                                <span class="admin-message-count admin-message-count--topbar" id="adminMessagesInboxCount">0 inquiries</span>
                            </div>
                            <p class="admin-message-topbar-summary" id="adminMessagesTopbarStatus" hidden></p>
                        </div>
                    </div>
                    <?= emarioh_render_admin_mobile_notification_button($db) ?>
                </header>

                <main class="dashboard-content">
                    <section class="content-grid">
                        <div class="content-main">
                            <section class="surface-card surface-card--inbox inq-panel">
                                <div class="inq-toolbar">
                                    <div class="inq-filters" role="group" aria-label="Filter inquiries">
                                        <button class="inq-filter-chip is-active" type="button" data-inq-filter="all" aria-pressed="true">
                                            <span>All</span>
                                            <span class="inq-filter-chip__count" id="inqCountAll">0</span>
                                        </button>
                                        <button class="inq-filter-chip" type="button" data-inq-filter="unread" aria-pressed="false">
                                            <span>Unread</span>
                                            <span class="inq-filter-chip__count" id="inqCountUnread">0</span>
                                        </button>
                                        <button class="inq-filter-chip" type="button" data-inq-filter="read" aria-pressed="false">
                                            <span>Read</span>
                                            <span class="inq-filter-chip__count" id="inqCountRead">0</span>
                                        </button>
                                    </div>
                                    <div class="inq-toolbar__right">
                                        <label class="inq-search" for="adminInquirySearchInput">
                                            <i class="bi bi-search" aria-hidden="true"></i>
                                            <input type="search" id="adminInquirySearchInput" placeholder="Search sender, email, or message">
                                        </label>
                                        <button class="action-btn action-btn--ghost inq-mark-all-btn" type="button" id="adminInquiryMarkAllReadBtn" disabled>
                                            <i class="bi bi-check2-all" aria-hidden="true"></i>
                                            <span>Mark all read</span>
                                        </button>
                                    </div>
                                </div>

                                <div class="inq-bulk-bar" id="adminInquiryBulkBar" hidden>
                                    <label class="inq-select-all">
                                        <input type="checkbox" id="adminInquirySelectAll">
                                        <span id="adminInquirySelectedLabel">Select all</span>
                                    </label>
                                    <button class="action-btn action-btn--danger inq-bulk-delete-btn" type="button" id="adminInquiryBulkDeleteBtn" hidden>
                                        <i class="bi bi-trash3" aria-hidden="true"></i>
                                        <span id="adminInquiryBulkDeleteLabel">Delete Selected</span>
                                    </button>
                                </div>

                                <div class="admin-message-inbox-list inq-list" id="adminMessageInboxList"></div>

                                <div class="admin-message-empty inq-empty" id="adminMessagesEmpty" hidden>
                                    <span class="inq-empty__icon" aria-hidden="true"><i class="bi bi-envelope-check"></i></span>
                                    <h3>No website inquiries yet</h3>
                                    <p>Messages submitted from the public contact form will appear here.</p>
                                </div>
                            </section>
                        </div>
                    </section>
                </main>

                <?= emarioh_render_admin_mobile_nav(basename((string) ($_SERVER['SCRIPT_NAME'] ?? 'index.php'))) ?>
            </div>
        </div>
    </div>

    <div class="modal fade" id="adminInquiryModal" tabindex="-1" aria-labelledby="adminMessageDetailTitle" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable admin-inquiry-modal__dialog inq-modal__dialog">
            <div class="modal-content admin-inquiry-modal inq-modal">
                <div class="modal-header admin-inquiry-modal__header inq-modal__header">
                    <div class="inq-modal__sender">
                        <span class="inq-modal__avatar" id="adminMessageDetailAvatar" aria-hidden="true">IN</span>
                        <div class="inq-modal__identity">
                            <div class="inq-modal__title-row">
                                <h2 class="modal-title inq-modal__title" id="adminMessageDetailTitle">No inquiry selected</h2>
                                <span class="inq-modal__status-pill" id="adminMessageDetailStatusPill" hidden>Read</span>
                            </div>
                            <p class="admin-message-detail-contact inq-modal__contact" id="adminMessageDetailContact">Choose an inquiry from the inbox to view the customer email and full message.</p>
                        </div>
                    </div>
                    <button type="button" class="btn-close inq-modal__close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body admin-inquiry-modal__body inq-modal__body">
                    <div class="inq-modal__meta-strip" id="adminMessageDetailMeta"></div>
                    <div class="inq-modal__message-section">
                        <div class="inq-modal__section-label">Inquiry Message</div>
                        <div class="screen-message-list inq-modal__message-list" id="adminMessageDetailList"></div>
                    </div>
                </div>
                <div class="modal-footer admin-inquiry-modal__footer inq-modal__footer">
                    <button class="inq-modal__btn inq-modal__btn--danger-ghost" type="button" id="adminMessageDeleteButton">
                        <i class="bi bi-trash3" aria-hidden="true"></i>
                        <span>Delete</span>
                    </button>
                    <div class="inq-modal__footer-actions">
                        <button class="inq-modal__btn inq-modal__btn--secondary" type="button" id="adminMessageCopyEmailButton">
                            <i class="bi bi-clipboard" aria-hidden="true"></i>
                            <span>Copy Email</span>
                        </button>
                        <a class="inq-modal__btn inq-modal__btn--primary" href="#" id="adminMessageEmailLink">
                            <i class="bi bi-reply-fill" aria-hidden="true"></i>
                            <span>Reply by Email</span>
                        </a>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <div class="modal fade admin-delete-modal" id="adminInquiryDeleteModal" tabindex="-1" aria-labelledby="adminInquiryDeleteModalLabel" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered admin-delete-modal__dialog">
            <div class="modal-content admin-delete-modal__content">
                <div class="modal-header admin-delete-modal__header">
                    <div>
                        <h2 class="admin-delete-modal__title" id="adminInquiryDeleteModalLabel">Delete Inquiry?</h2>
                    </div>
                </div>
                <div class="modal-body admin-delete-modal__body">
                    <p class="admin-delete-modal__text" id="adminInquiryDeleteModalText">Delete this inquiry? This action cannot be undone.</p>
                </div>
                <div class="modal-footer admin-delete-modal__footer">
                    <button class="admin-message-action admin-message-action--ghost" type="button" data-bs-dismiss="modal">Cancel</button>
                    <button class="admin-message-action admin-message-action--danger" type="button" id="adminInquiryDeleteConfirmButton">Delete Inquiry</button>
                </div>
            </div>
        </div>
    </div>

    <?= emarioh_render_vendor_runtime_assets(true); ?>
    <script src="assets/js/auth-api.js"></script>
    <script src="assets/js/logout-confirmation.js"></script>
    <script src="assets/js/pages/admin-inquiries.js?v=20261206b"></script>
</body>
</html>
