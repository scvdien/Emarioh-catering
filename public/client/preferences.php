<?php
declare(strict_types=1);

require dirname(__DIR__, 2) . '/app/bootstrap.php';

$db = emarioh_db();
$currentUser = emarioh_require_page_role('client');
$clientProfile = emarioh_find_client_profile($db, (int) $currentUser['id']);

$escape = static fn (string $value): string => htmlspecialchars($value, ENT_QUOTES, 'UTF-8');
$clientFullName = (string) ($currentUser['full_name'] ?? '');
$clientMobileRaw = (string) ($currentUser['mobile'] ?? '');
$clientMobile = emarioh_format_mobile($clientMobileRaw);
$clientEmail = trim((string) ($clientProfile['email'] ?? ''));
$clientAlternateContact = trim((string) ($clientProfile['alternate_contact'] ?? ''));

$clientNameParts = preg_split('/\s+/u', trim($clientFullName), -1, PREG_SPLIT_NO_EMPTY) ?: [];
$extractInitial = static function (string $word): string {
    $letters = preg_replace('/[^\p{L}]/u', '', $word) ?? '';
    if ($letters === '') {
        return '';
    }
    return function_exists('mb_strtoupper') && function_exists('mb_substr')
        ? mb_strtoupper(mb_substr($letters, 0, 1, 'UTF-8'), 'UTF-8')
        : strtoupper(substr($letters, 0, 1));
};
$clientInitials = count($clientNameParts) >= 2
    ? ($extractInitial($clientNameParts[0]) . $extractInitial($clientNameParts[count($clientNameParts) - 1]))
    : ($extractInitial($clientNameParts[0] ?? '') ?: 'CL');
if ($clientInitials === '') {
    $clientInitials = 'CL';
}

$createdAtTs = (int) ($currentUser['created_at'] ?? 0);
$lastLoginTs = (int) ($currentUser['last_login_at'] ?? 0);
$memberSinceLabel = $createdAtTs > 0 ? date('M j, Y', $createdAtTs) : 'Active Client';
$lastLoginLabel = $lastLoginTs > 0 ? date('M j, Y · g:i A', $lastLoginTs) : 'Current session';

$rememberCountStmt = $db->prepare('
    SELECT COUNT(*)
    FROM remember_tokens
    WHERE user_id = :user_id AND expires_at >= :now
');
$rememberCountStmt->execute([
    ':user_id' => (int) ($currentUser['id'] ?? 0),
    ':now' => time(),
]);
$activeRememberedCount = (int) $rememberCountStmt->fetchColumn();
$rememberedDevicesLabel = $activeRememberedCount === 0
    ? 'No saved devices'
    : ($activeRememberedCount === 1 ? '1 saved device' : $activeRememberedCount . ' saved devices');
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Emarioh Catering Services Client Account Settings</title>
    <?= emarioh_render_vendor_head_assets(); ?>
    <link rel="stylesheet" href="assets/css/index.css?v=20260410f">
    <link rel="stylesheet" href="assets/css/pages/admin-settings.css?v=20260418w">
    <link rel="stylesheet" href="assets/css/pages/client-preferences.css?v=20261217b">
    <link rel="stylesheet" href="assets/css/client-sidebar-parity.css?v=20261119b">
</head>
<body class="dashboard-page admin-settings-page client-dashboard-page client-settings-page" data-auth-guard="client">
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
                                <span class="sidebar-brand__frame">
                                    <img src="assets/images/logo.jpg" alt="Emarioh Catering Services" class="sidebar-brand__logo">
                                </span>
                                <span class="sidebar-brand__copy">
                                    <span class="sidebar-brand__name">Emarioh</span>
                                    <span class="sidebar-brand__sub">Client Portal</span>
                                </span>
                            </a>
                        </div>
                        <div class="sidebar-divider" aria-hidden="true"></div>
                        <nav class="dashboard-nav nav flex-column" aria-label="Client portal navigation">
                            <a class="nav-link" href="client-dashboard.php"><span class="nav-link__icon"><i class="bi bi-grid-1x2-fill"></i></span><span>Dashboard</span></a>
                            <a class="nav-link" href="client-bookings.php"><span class="nav-link__icon"><i class="bi bi-calendar2-plus"></i></span><span>Book Event</span></a>
                            <a class="nav-link" href="client-my-bookings.php"><span class="nav-link__icon"><i class="bi bi-calendar2-check"></i></span><span>My Bookings</span></a>
                            <?= emarioh_render_client_notification_nav_link($db, (int) $currentUser['id']) ?>
                            <a class="nav-link" href="client-billing.php"><span class="nav-link__icon"><i class="bi bi-receipt-cutoff"></i></span><span>Billing</span></a>
                            <a class="nav-link active" href="client-preferences.php" aria-current="page"><span class="nav-link__icon"><i class="bi bi-gear"></i></span><span>Account Settings</span></a>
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
                        <button class="btn mobile-menu-button d-xl-none" type="button" data-bs-toggle="offcanvas" data-bs-target="#dashboardSidebar" aria-controls="dashboardSidebar" aria-label="Open navigation">
                            <i class="bi bi-list"></i>
                        </button>
                        <div class="topbar-copy">
                            <h1 class="topbar-copy__title">Account Settings</h1>
                        </div>
                    </div>
                </header>

                <main class="dashboard-content settings-dashboard-content" data-mobile-state="collapsed">
                    <section class="surface-card settings-profile-hub d-xl-none" data-client-settings-hub aria-labelledby="clientSettingsHubTitle">
                        <div class="settings-profile-hub__header">
                            <span class="settings-profile-hub__icon" aria-hidden="true"><i class="bi bi-person-circle"></i></span>
                            <div class="settings-profile-hub__copy">
                                <p class="settings-profile-hub__eyebrow">Client Account</p>
                                <h2 id="clientSettingsHubTitle"><?= $escape($clientFullName !== '' ? $clientFullName : 'Client Profile') ?></h2>
                                <p class="settings-profile-hub__summary">Review your profile details, update your password, and manage your account from one place.</p>
                            </div>
                        </div>
                        <div class="settings-profile-hub__grid">
                            <a class="settings-profile-shortcut" href="#clientAccountOverview" data-client-settings-open data-target-section="profile-details">
                                <span class="settings-profile-shortcut__content">
                                    <span class="settings-profile-shortcut__icon" aria-hidden="true"><i class="bi bi-person-badge"></i></span>
                                    <span class="settings-profile-shortcut__copy">
                                        <strong>Profile Details</strong>
                                        <span>Update your name, email, mobile number, and alternate contact.</span>
                                    </span>
                                </span>
                                <span class="settings-profile-shortcut__chevron" aria-hidden="true"><i class="bi bi-chevron-right"></i></span>
                            </a>
                            <a class="settings-profile-shortcut" href="#clientSecurityPanel" data-client-settings-open data-target-section="password-security">
                                <span class="settings-profile-shortcut__content">
                                    <span class="settings-profile-shortcut__icon" aria-hidden="true"><i class="bi bi-shield-lock"></i></span>
                                    <span class="settings-profile-shortcut__copy">
                                        <strong>Password &amp; Security</strong>
                                        <span>Change your password without affecting bookings or billing.</span>
                                    </span>
                                </span>
                                <span class="settings-profile-shortcut__chevron" aria-hidden="true"><i class="bi bi-chevron-right"></i></span>
                            </a>
                        </div>
                        <a class="settings-profile-logout" href="logout.php" data-logout-link>
                            <span class="settings-profile-logout__content">
                                <span class="settings-profile-shortcut__icon" aria-hidden="true"><i class="bi bi-box-arrow-right"></i></span>
                                <span class="settings-profile-shortcut__copy">
                                    <strong>Log Out</strong>
                                    <span>Sign out of your client account.</span>
                                </span>
                            </span>
                            <span class="settings-profile-shortcut__chevron" aria-hidden="true"><i class="bi bi-chevron-right"></i></span>
                        </a>
                    </section>

                    <section class="surface-card settings-panel" data-client-settings-panel data-mobile-state="collapsed" aria-hidden="true">
                        <div class="settings-panel__mobile-actions d-xl-none">
                            <button class="settings-panel__back" type="button" data-client-settings-back>
                                <i class="bi bi-chevron-left" aria-hidden="true"></i>
                                <span>Back to account</span>
                            </button>
                        </div>
                        <nav class="settings-tabs settings-filter-bar settings-filter-bar--client" aria-label="Account quick filters">
                            <a class="settings-tab is-active" href="#clientAccountOverview" data-client-settings-tab data-target-section="profile-details" aria-current="page">Profile Details</a>
                            <a class="settings-tab" href="#clientSecurityPanel" data-client-settings-tab data-target-section="password-security">Password &amp; Security</a>
                        </nav>
                        <section class="settings-section" id="clientAccountOverview" data-settings-section="profile-details">
                            <div class="settings-section__intro">
                                <div class="settings-section__intro-copy">
                                    <p class="settings-section__eyebrow">Client Portal</p>
                                    <h2>Manage Your Account</h2>
                                    <p>Keep your main contact details updated for booking and billing coordination.</p>
                                </div>
                            </div>

                            <div class="settings-account-shell">
                                <div class="client-profile-banner" aria-label="Account overview">
                                    <div class="client-profile-banner__identity">
                                        <span class="client-profile-banner__avatar" id="clientProfileBannerInitials" aria-hidden="true"><?= $escape($clientInitials) ?></span>
                                        <div class="client-profile-banner__copy">
                                            <div class="client-profile-banner__name-row">
                                                <h3 id="clientProfileBannerName" data-auth-full-name><?= $escape($clientFullName !== '' ? $clientFullName : 'Client Account') ?></h3>
                                                <span class="client-profile-banner__verified">
                                                    <i class="bi bi-patch-check-fill" aria-hidden="true"></i>
                                                    <span>Verified Mobile</span>
                                                </span>
                                            </div>
                                            <div class="client-profile-banner__meta">
                                                <span><i class="bi bi-calendar3" aria-hidden="true"></i> Member since <?= $escape($memberSinceLabel) ?></span>
                                                <span class="client-profile-banner__dot" aria-hidden="true">•</span>
                                                <span><i class="bi bi-clock-history" aria-hidden="true"></i> Last sign-in <?= $escape($lastLoginLabel) ?></span>
                                            </div>
                                        </div>
                                    </div>
                                </div>

                                <article class="settings-block settings-block--account">
                                    <form class="settings-account-form" id="clientAccountForm" novalidate>
                                        <div class="settings-account-layout">
                                            <section class="settings-account-section" aria-labelledby="clientProfileTitle">
                                                <div class="settings-account-section__header">
                                                    <span class="settings-account-section__icon" aria-hidden="true"><i class="bi bi-person-vcard"></i></span>
                                                    <div class="settings-account-section__copy">
                                                        <h4 id="clientProfileTitle">Profile Details</h4>
                                                    </div>
                                                </div>
                                                <div class="settings-field-grid settings-field-grid--account">
                                                    <label class="settings-field">
                                                        <span class="settings-field__label">Client Name</span>
                                                        <input
                                                            class="settings-input"
                                                            type="text"
                                                            id="clientFullNameInput"
                                                            name="full_name"
                                                            value="<?= $escape($clientFullName) ?>"
                                                            data-original-value="<?= $escape($clientFullName) ?>"
                                                            maxlength="120"
                                                            autocomplete="name"
                                                            aria-describedby="clientFullNameHint"
                                                            data-auth-input="full_name"
                                                            required
                                                        >
                                                        <span class="settings-field__hint" id="clientFullNameHint">Enter your first and last name.</span>
                                                    </label>
                                                    <div class="settings-field">
                                                        <span class="settings-field__label">Mobile Number</span>
                                                        <input
                                                            class="settings-input is-readonly"
                                                            type="tel"
                                                            id="clientMobileInput"
                                                            name="mobile"
                                                            value="<?= $escape($clientMobile) ?>"
                                                            maxlength="20"
                                                            inputmode="numeric"
                                                            autocomplete="tel"
                                                            data-auth-input="mobile"
                                                            data-original-mobile="<?= $escape($clientMobileRaw) ?>"
                                                            readonly
                                                            required
                                                        >
                                                        <div class="settings-mobile-field-footer">
                                                            <span class="settings-field__hint">Used for sign-in OTP.</span>
                                                            <button class="settings-mobile-change-btn" type="button" id="clientMobileChangeButton">Change Mobile Number</button>
                                                        </div>
                                                        <p class="settings-mobile-status-note is-hidden" id="clientMobileStatusNote"></p>
                                                    </div>
                                                    <label class="settings-field">
                                                        <span class="settings-field__label">Email Address <span class="settings-field__optional">(Optional)</span></span>
                                                        <input
                                                            class="settings-input"
                                                            type="email"
                                                            id="clientEmailInput"
                                                            name="email"
                                                            value="<?= $escape($clientEmail) ?>"
                                                            data-original-value="<?= $escape($clientEmail) ?>"
                                                            maxlength="190"
                                                            autocomplete="email"
                                                            aria-describedby="clientEmailHint"
                                                            placeholder="you@example.com"
                                                        >
                                                        <span class="settings-field__hint" id="clientEmailHint">Optional — for receipts and booking coordination.</span>
                                                    </label>
                                                    <label class="settings-field">
                                                        <span class="settings-field__label">Alternate Contact <span class="settings-field__optional">(Optional)</span></span>
                                                        <input
                                                            class="settings-input"
                                                            id="alternateContactInput"
                                                            name="alternate_contact"
                                                            type="text"
                                                            value="<?= $escape($clientAlternateContact) ?>"
                                                            data-original-value="<?= $escape($clientAlternateContact) ?>"
                                                            maxlength="190"
                                                            placeholder="e.g. Maria Santos - 0917 555 2481"
                                                        >
                                                        <span class="settings-field__hint">Backup contact person we can reach on event day.</span>
                                                    </label>
                                                </div>
                                            </section>
                                        </div>

                                        <div class="settings-account-actions">
                                            <p class="settings-account-actions__note" id="clientAccountFeedback" hidden aria-live="polite"><i class="bi bi-info-circle"></i><span></span></p>
                                            <div class="settings-account-actions__buttons">
                                                <button class="action-btn action-btn--ghost" id="clientAccountDiscardButton" type="button" hidden>
                                                    <i class="bi bi-arrow-counterclockwise"></i><span>Discard</span>
                                                </button>
                                                <button class="action-btn action-btn--primary" id="clientAccountSaveButton" type="submit" disabled>
                                                    <i class="bi bi-check2-circle"></i><span>Save Account Changes</span>
                                                </button>
                                            </div>
                                        </div>
                                    </form>
                                </article>
                            </div>
                        </section>

                        <section class="settings-section" id="clientSecurityPanel" data-settings-section="password-security" hidden>
                            <div class="settings-section__intro settings-section__intro--security">
                                <div class="settings-section__intro-copy">
                                    <p class="settings-section__eyebrow">Client Portal</p>
                                    <h2>Password &amp; Security</h2>
                                    <p>Update your login password separately without affecting your bookings, billing history, or saved profile details.</p>
                                </div>
                            </div>

                            <div class="settings-account-shell settings-account-shell--security">
                                <article class="settings-block settings-block--account">
                                    <form class="settings-account-form" id="clientSecurityForm">
                                        <div class="settings-account-layout">
                                            <section class="settings-account-section" aria-labelledby="clientSecurityTitle">
                                                <div class="settings-account-section__header">
                                                    <span class="settings-account-section__icon" aria-hidden="true"><i class="bi bi-shield-lock"></i></span>
                                                    <div class="settings-account-section__copy">
                                                        <h4 id="clientSecurityTitle">Update Password</h4>
                                                    </div>
                                                </div>
                                                <div class="settings-field-grid settings-field-grid--account settings-field-grid--security">
                                                    <div class="settings-field settings-field--full">
                                                        <label class="settings-field__label" for="clientCurrentPasswordInput">Current Password</label>
                                                        <div class="settings-password-wrap">
                                                            <input
                                                                class="settings-input settings-input--password"
                                                                type="password"
                                                                id="clientCurrentPasswordInput"
                                                                name="current_password"
                                                                placeholder="Enter current password"
                                                                autocomplete="current-password"
                                                            >
                                                            <button class="settings-password-toggle" type="button" data-toggle-password="clientCurrentPasswordInput" aria-label="Show current password">
                                                                <i class="bi bi-eye" aria-hidden="true"></i>
                                                            </button>
                                                        </div>
                                                    </div>
                                                    <div class="settings-field">
                                                        <label class="settings-field__label" for="clientNewPasswordInput">New Password</label>
                                                        <div class="settings-password-wrap">
                                                            <input
                                                                class="settings-input settings-input--password"
                                                                type="password"
                                                                id="clientNewPasswordInput"
                                                                name="new_password"
                                                                placeholder="Enter new password"
                                                                autocomplete="new-password"
                                                            >
                                                            <button class="settings-password-toggle" type="button" data-toggle-password="clientNewPasswordInput" aria-label="Show new password">
                                                                <i class="bi bi-eye" aria-hidden="true"></i>
                                                            </button>
                                                        </div>
                                                    </div>
                                                    <div class="settings-field">
                                                        <label class="settings-field__label" for="clientConfirmPasswordInput">Confirm Password</label>
                                                        <div class="settings-password-wrap">
                                                            <input
                                                                class="settings-input settings-input--password"
                                                                type="password"
                                                                id="clientConfirmPasswordInput"
                                                                name="confirm_password"
                                                                placeholder="Confirm new password"
                                                                autocomplete="new-password"
                                                            >
                                                            <button class="settings-password-toggle" type="button" data-toggle-password="clientConfirmPasswordInput" aria-label="Show confirm password">
                                                                <i class="bi bi-eye" aria-hidden="true"></i>
                                                            </button>
                                                        </div>
                                                    </div>
                                                    <div class="settings-field settings-field--full" id="clientPasswordStrengthField" hidden>
                                                        <div class="settings-password-strength" id="clientPasswordStrengthBox" data-level="idle">
                                                            <div class="settings-password-strength__head">
                                                                <span>Password strength</span>
                                                                <strong id="clientPasswordStrengthLabel">Enter at least 8 characters</strong>
                                                            </div>
                                                            <div class="settings-password-strength__bars" aria-hidden="true">
                                                                <span class="settings-password-strength__bar"></span>
                                                                <span class="settings-password-strength__bar"></span>
                                                                <span class="settings-password-strength__bar"></span>
                                                                <span class="settings-password-strength__bar"></span>
                                                            </div>
                                                            <ul class="settings-password-checklist">
                                                                <li data-pw-rule="length"><i class="bi bi-circle" aria-hidden="true"></i><span>8+ characters</span></li>
                                                                <li data-pw-rule="case"><i class="bi bi-circle" aria-hidden="true"></i><span>Upper &amp; lowercase</span></li>
                                                                <li data-pw-rule="mix"><i class="bi bi-circle" aria-hidden="true"></i><span>Number or symbol</span></li>
                                                                <li data-pw-rule="match"><i class="bi bi-circle" aria-hidden="true"></i><span>Passwords match</span></li>
                                                            </ul>
                                                        </div>
                                                    </div>
                                                </div>
                                            </section>
                                        </div>

                                        <div class="settings-account-actions settings-account-actions--end">
                                            <p class="settings-account-actions__note" id="clientSecurityFeedback" aria-live="polite"><i class="bi bi-info-circle"></i><span>Review your changes before saving.</span></p>
                                            <button class="action-btn action-btn--primary" id="clientPasswordUpdateButton" type="submit"><i class="bi bi-shield-check"></i><span>Update Password</span></button>
                                        </div>
                                    </form>
                                </article>

                                <article class="settings-block settings-block--account settings-block--sessions">
                                    <div class="settings-account-section">
                                        <div class="settings-account-section__header">
                                            <span class="settings-account-section__icon" aria-hidden="true"><i class="bi bi-laptop"></i></span>
                                            <div class="settings-account-section__copy">
                                                <h4>Sign-In Activity &amp; Saved Devices</h4>
                                                <p>Clear saved &ldquo;Remember me&rdquo; sign-ins on other browsers or devices while staying signed in here.</p>
                                            </div>
                                        </div>
                                        <div class="settings-sessions-grid">
                                            <div class="settings-sessions-stat">
                                                <span>Last Sign-In</span>
                                                <strong><?= $escape($lastLoginLabel) ?></strong>
                                            </div>
                                            <div class="settings-sessions-stat">
                                                <span>Remembered Devices</span>
                                                <strong id="clientRememberedCountLabel"><?= $escape($rememberedDevicesLabel) ?></strong>
                                            </div>
                                        </div>
                                        <div class="settings-account-actions">
                                            <p class="settings-account-actions__note" id="clientSessionsFeedback" aria-live="polite"><i class="bi bi-info-circle"></i><span>Recommended if you signed in on a shared phone or computer.</span></p>
                                            <button class="action-btn action-btn--soft" id="clientRevokeSessionsButton" type="button">
                                                <i class="bi bi-box-arrow-right"></i><span>Sign Out Other Devices</span>
                                            </button>
                                        </div>
                                    </div>
                                </article>
                            </div>
                        </section>
                    </section>
                </main>

                <?= emarioh_render_client_mobile_nav(basename((string) ($_SERVER['SCRIPT_NAME'] ?? 'client-dashboard.php'))) ?>
            </div>
        </div>
    </div>

    <div class="modal fade booking-modal settings-mobile-modal" id="clientMobileChangeModal" tabindex="-1" aria-labelledby="clientMobileChangeModalLabel" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content booking-modal__content">
                <div class="modal-header booking-modal__header">
                    <div>
                        <h2 class="booking-modal__title" id="clientMobileChangeModalLabel">Change Mobile Number</h2>
                        <p class="settings-mobile-modal__subtitle">Enter a new number and verify the OTP.</p>
                    </div>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body booking-modal__body">
                    <div class="settings-mobile-modal__content">
                        <div class="settings-mobile-modal__intro">
                            <div class="settings-mobile-modal__current">
                                <span class="settings-mobile-modal__current-label">Current mobile number</span>
                                <strong id="clientMobileCurrentDisplay"><?= $escape($clientMobile) ?></strong>
                            </div>
                        </div>

                        <label class="settings-field settings-field--full">
                            <span class="settings-field__label">New Mobile Number</span>
                            <input
                                class="settings-input"
                                type="tel"
                                id="clientMobileDraftInput"
                                name="new_mobile"
                                maxlength="20"
                                inputmode="numeric"
                                autocomplete="tel"
                                placeholder="Enter new mobile number"
                            >
                            <span class="settings-field__hint" id="clientMobileDraftHelp">Example: 0917 123 4567</span>
                        </label>

                        <p class="settings-mobile-modal__status is-info" id="clientMobileDraftStatus">Enter a new number.</p>

                        <div class="settings-mobile-otp" id="clientMobileOtpPanel">
                            <div class="settings-mobile-otp__header">
                                <strong>OTP Verification</strong>
                                <span>Send OTP to continue.</span>
                            </div>
                            <div class="settings-mobile-otp__actions">
                                <button class="action-btn action-btn--soft" type="button" id="clientMobileOtpSendButton">Send OTP</button>
                                <button class="action-btn action-btn--ghost" type="button" id="clientMobileOtpResendButton" hidden>Resend</button>
                            </div>
                            <div class="settings-mobile-otp__entry" id="clientMobileOtpEntry" hidden>
                                <div class="settings-mobile-otp__row">
                                    <input
                                        class="settings-input settings-input--otp"
                                        type="text"
                                        id="clientMobileOtpInput"
                                        name="mobile_otp"
                                        inputmode="numeric"
                                        maxlength="6"
                                        placeholder="Enter 6-digit OTP"
                                        autocomplete="one-time-code"
                                    >
                                    <button class="action-btn action-btn--primary" type="button" id="clientMobileOtpVerifyButton">Verify</button>
                                </div>
                                <span class="settings-field__hint">Sent to <strong id="clientMobileOtpTarget">your new mobile number</strong>.</span>
                            </div>
                            <p class="settings-mobile-otp__feedback is-hidden" id="clientMobileOtpFeedback"></p>
                        </div>
                    </div>
                </div>
                <div class="modal-footer booking-modal__footer">
                    <button class="action-btn action-btn--ghost" type="button" data-bs-dismiss="modal">Cancel</button>
                    <button class="action-btn action-btn--primary" type="button" id="clientMobileApplyButton" disabled>Use &amp; Save</button>
                </div>
            </div>
        </div>
    </div>

    <div class="modal fade booking-modal gallery-delete-modal" id="clientPasswordConfirmModal" tabindex="-1" aria-labelledby="clientPasswordConfirmModalLabel" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content booking-modal__content">
                <div class="modal-header booking-modal__header">
                    <div>
                        <h2 class="booking-modal__title" id="clientPasswordConfirmModalLabel">Update Password</h2>
                        <p class="gallery-delete-modal__subtitle" id="clientPasswordConfirmModalText">Save your new password for this account?</p>
                    </div>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body booking-modal__body"></div>
                <div class="modal-footer booking-modal__footer">
                    <button class="action-btn action-btn--ghost" type="button" data-bs-dismiss="modal">Cancel</button>
                    <button class="action-btn action-btn--primary" type="button" id="clientPasswordConfirmButton">Yes, Update Password</button>
                </div>
            </div>
        </div>
    </div>

    <?= emarioh_render_vendor_runtime_assets(true); ?>
    <script src="assets/js/auth-api.js"></script>
    <script src="assets/js/logout-confirmation.js?v=20260706c"></script>
    <script src="assets/js/pages/client-dashboard.js"></script>
    <script>
        const settingsTabs = document.querySelectorAll("[data-client-settings-tab]");
        const settingsSections = document.querySelectorAll("[data-settings-section]");
        const clientAccountForm = document.getElementById("clientAccountForm");
        const clientAccountSaveButton = document.getElementById("clientAccountSaveButton");
        const clientAccountDiscardButton = document.getElementById("clientAccountDiscardButton");
        const fullNameInput = clientAccountForm?.querySelector('[data-auth-input="full_name"]');
        const fullNameHint = document.getElementById("clientFullNameHint");
        const clientEmailInput = document.getElementById("clientEmailInput");
        const clientEmailHint = document.getElementById("clientEmailHint");
        const clientMobileInput = document.getElementById("clientMobileInput");
        const alternateContactInput = document.getElementById("alternateContactInput");
        const clientProfileBannerInitials = document.getElementById("clientProfileBannerInitials");
        const clientProfileBannerName = document.getElementById("clientProfileBannerName");
        const clientSecurityForm = document.getElementById("clientSecurityForm");
        const clientCurrentPasswordInput = document.getElementById("clientCurrentPasswordInput");
        const clientNewPasswordInput = document.getElementById("clientNewPasswordInput");
        const clientConfirmPasswordInput = document.getElementById("clientConfirmPasswordInput");
        const clientSecurityFeedback = document.getElementById("clientSecurityFeedback");
        const clientPasswordUpdateButton = document.getElementById("clientPasswordUpdateButton");
        const clientPasswordStrengthField = document.getElementById("clientPasswordStrengthField");
        const clientPasswordStrengthBox = document.getElementById("clientPasswordStrengthBox");
        const clientPasswordStrengthLabel = document.getElementById("clientPasswordStrengthLabel");
        const clientRevokeSessionsButton = document.getElementById("clientRevokeSessionsButton");
        const clientRememberedCountLabel = document.getElementById("clientRememberedCountLabel");
        const clientSessionsFeedback = document.getElementById("clientSessionsFeedback");
        const clientPasswordConfirmModalElement = document.getElementById("clientPasswordConfirmModal");
        const clientPasswordConfirmText = document.getElementById("clientPasswordConfirmModalText");
        const clientPasswordConfirmButton = document.getElementById("clientPasswordConfirmButton");
        const accountNote = document.querySelector("#clientAccountForm .settings-account-actions__note");
        const accountNoteIcon = accountNote?.querySelector("i");
        const accountNoteText = accountNote?.querySelector("span");
        const clientMobileChangeButton = document.getElementById("clientMobileChangeButton");
        const clientMobileStatusNote = document.getElementById("clientMobileStatusNote");
        const clientMobileChangeModalElement = document.getElementById("clientMobileChangeModal");
        const clientMobileCurrentDisplay = document.getElementById("clientMobileCurrentDisplay");
        const clientMobileDraftInput = document.getElementById("clientMobileDraftInput");
        const clientMobileDraftHelp = document.getElementById("clientMobileDraftHelp");
        const clientMobileDraftStatus = document.getElementById("clientMobileDraftStatus");
        const clientMobileOtpPanel = document.getElementById("clientMobileOtpPanel");
        const clientMobileOtpEntry = document.getElementById("clientMobileOtpEntry");
        const clientMobileOtpInput = document.getElementById("clientMobileOtpInput");
        const clientMobileOtpSendButton = document.getElementById("clientMobileOtpSendButton");
        const clientMobileOtpResendButton = document.getElementById("clientMobileOtpResendButton");
        const clientMobileOtpVerifyButton = document.getElementById("clientMobileOtpVerifyButton");
        const clientMobileOtpTarget = document.getElementById("clientMobileOtpTarget");
        const clientMobileOtpFeedback = document.getElementById("clientMobileOtpFeedback");
        const clientMobileApplyButton = document.getElementById("clientMobileApplyButton");
        const clientMobileChangeModal = clientMobileChangeModalElement && window.bootstrap?.Modal
            ? window.bootstrap.Modal.getOrCreateInstance(clientMobileChangeModalElement)
            : null;
        const clientPasswordConfirmModal = clientPasswordConfirmModalElement && window.bootstrap?.Modal
            ? window.bootstrap.Modal.getOrCreateInstance(clientPasswordConfirmModalElement)
            : null;
        const settingsPanel = document.querySelector(".settings-panel");
        const settingsDashboardContent = document.querySelector(".settings-dashboard-content");
        const clientSettingsPanel = document.querySelector("[data-client-settings-panel]");
        const clientSettingsHub = document.querySelector("[data-client-settings-hub]");
        const clientSettingsOpenLinks = Array.from(document.querySelectorAll("[data-client-settings-open]"));
        const clientSettingsBackButtons = Array.from(document.querySelectorAll("[data-client-settings-back]"));
        const mobileSettingsMedia = window.matchMedia("(max-width: 1199.98px)");
        let clientMobileOtpCountdown = 0;
        let clientMobileOtpTimerId = null;
        let clientMobileOtpRequestedMobile = "";
        let clientMobileOtpVerifiedMobile = "";
        let clientMobileOtpMaskedTarget = "";
        let isClientPasswordSubmitting = false;

        const getDigits = (value) => String(value || "").replace(/\D/g, "");
        const normalizeMobileValue = (value) => {
            const digits = getDigits(value);

            if (digits.length === 10 && digits.startsWith("9")) {
                return `63${digits}`;
            }

            if (digits.length === 11 && digits.startsWith("0")) {
                return `63${digits.slice(1)}`;
            }

            return digits;
        };
        const isValidNormalizedMobile = (value) => /^639\d{9}$/.test(String(value || ""));
        const formatMobileInputValue = (value) => {
            const digits = getDigits(value);

            if (!digits) {
                return "";
            }

            if (digits.startsWith("63")) {
                const trimmed = digits.slice(0, 12);
                return [
                    trimmed.slice(0, 2),
                    trimmed.slice(2, 5),
                    trimmed.slice(5, 8),
                    trimmed.slice(8, 12)
                ].filter(Boolean).join(" ");
            }

            if (digits.startsWith("9")) {
                const trimmed = digits.slice(0, 10);
                return [
                    trimmed.slice(0, 3),
                    trimmed.slice(3, 6),
                    trimmed.slice(6, 10)
                ].filter(Boolean).join(" ");
            }

            const trimmed = digits.slice(0, 11);
            return [
                trimmed.slice(0, 4),
                trimmed.slice(4, 7),
                trimmed.slice(7, 11)
            ].filter(Boolean).join(" ");
        };
        const formatMobileForDisplay = (value) => {
            const normalized = normalizeMobileValue(value);

            if (isValidNormalizedMobile(normalized)) {
                const localMobile = `0${normalized.slice(2)}`;
                return `${localMobile.slice(0, 4)} ${localMobile.slice(4, 7)} ${localMobile.slice(7)}`;
            }

            return formatMobileInputValue(value);
        };
        const maskMobileValue = (value) => {
            const normalized = normalizeMobileValue(value);

            if (isValidNormalizedMobile(normalized)) {
                const localMobile = `0${normalized.slice(2)}`;
                return `${localMobile.slice(0, 4)} *** ${localMobile.slice(-4)}`;
            }

            const digits = getDigits(value);

            if (!digits) {
                return "your new mobile number";
            }

            if (digits.length <= 4) {
                return digits;
            }

            return `${digits.slice(0, 4)} *** ${digits.slice(-4)}`;
        };
        const getClientOriginalMobile = () => normalizeMobileValue(clientMobileInput?.dataset.originalMobile || "");
        const getClientCurrentMobile = () => normalizeMobileValue(clientMobileInput?.value || "");
        const getClientDraftMobile = () => normalizeMobileValue(clientMobileDraftInput?.value || "");
        const isClientMobileChanged = () => {
            const currentMobile = getClientCurrentMobile();
            return currentMobile !== "" && currentMobile !== getClientOriginalMobile();
        };
        const setButtonsBusy = (buttons, isBusy, busyLabel) => {
            buttons.forEach((button) => {
                if (!button) {
                    return;
                }

                if (!button.dataset.defaultLabel) {
                    button.dataset.defaultLabel = button.textContent;
                }

                button.disabled = isBusy;
                button.textContent = isBusy ? busyLabel : button.dataset.defaultLabel;
            });
        };
        const setIconButtonBusy = (button, isBusy, busyLabel) => {
            if (!button) {
                return;
            }

            const label = button.querySelector("span");

            if (label && !button.dataset.defaultLabel) {
                button.dataset.defaultLabel = label.textContent;
            }

            button.disabled = isBusy;

            if (label) {
                label.textContent = isBusy ? busyLabel : (button.dataset.defaultLabel || label.textContent);
            }
        };

        const setAccountFeedback = (message, state) => {
            if (!accountNote || !accountNoteText || !accountNoteIcon) {
                return;
            }

            accountNote.hidden = !message;
            accountNote.classList.remove("is-success", "is-danger");
            accountNoteIcon.className = "bi";

            if (state === "success") {
                accountNote.classList.add("is-success");
                accountNoteIcon.classList.add("bi-check-circle");
            } else if (state === "danger") {
                accountNote.classList.add("is-danger");
                accountNoteIcon.classList.add("bi-exclamation-circle");
            } else {
                accountNoteIcon.classList.add("bi-info-circle");
            }

            accountNoteText.textContent = message;
        };

        const setSecurityFeedback = (message, state) => {
            const feedbackIcon = clientSecurityFeedback?.querySelector("i");
            const feedbackText = clientSecurityFeedback?.querySelector("span");
            const defaultMessage = "Review your changes before saving.";

            if (!clientSecurityFeedback || !feedbackIcon || !feedbackText) {
                return;
            }

            clientSecurityFeedback.classList.remove("is-success", "is-danger");
            feedbackIcon.className = "bi";

            if (!message) {
                feedbackIcon.classList.add("bi-info-circle");
                feedbackText.textContent = defaultMessage;
                return;
            }

            if (state === "success") {
                clientSecurityFeedback.classList.add("is-success");
                feedbackIcon.classList.add("bi-check-circle");
            } else if (state === "danger") {
                clientSecurityFeedback.classList.add("is-danger");
                feedbackIcon.classList.add("bi-exclamation-circle");
            } else {
                feedbackIcon.classList.add("bi-info-circle");
            }

            feedbackText.textContent = message;
        };

        const clearClientPasswordFieldValidity = () => {
            return;
        };

        const getClientPasswordPayload = () => ({
            current_password: clientCurrentPasswordInput?.value || "",
            new_password: clientNewPasswordInput?.value || "",
            confirm_password: clientConfirmPasswordInput?.value || ""
        });

        const validateClientPasswordForm = (showFeedback = true) => {
            clearClientPasswordFieldValidity();

            const payload = getClientPasswordPayload();
            let invalidField = null;
            let message = "";

            if (payload.current_password === "") {
                invalidField = clientCurrentPasswordInput;
                message = "Enter your current password.";
            } else if (payload.new_password === "") {
                invalidField = clientNewPasswordInput;
                message = "Enter a new password.";
            } else if (payload.new_password.length < 8) {
                invalidField = clientNewPasswordInput;
                message = "Use at least 8 characters for the new password.";
            } else if (payload.new_password === payload.current_password) {
                invalidField = clientNewPasswordInput;
                message = "New password must be different from your current password.";
            } else if (payload.confirm_password === "") {
                invalidField = clientConfirmPasswordInput;
                message = "Confirm your new password.";
            } else if (payload.new_password !== payload.confirm_password) {
                invalidField = clientConfirmPasswordInput;
                message = "New password and confirmation do not match.";
            }

            if (!invalidField || !message) {
                return payload;
            }

            if (showFeedback) {
                setSecurityFeedback(message, "danger");
            }

            invalidField.focus();
            return null;
        };

        const syncClientPasswordConfirmContent = () => {
            const payload = validateClientPasswordForm(false);
            const isReady = payload !== null;

            if (clientPasswordConfirmText) {
                clientPasswordConfirmText.textContent = isReady
                    ? "Save your new password for this account?"
                    : "Complete the password fields first before continuing.";
            }

            if (clientPasswordConfirmButton && !isClientPasswordSubmitting) {
                clientPasswordConfirmButton.disabled = !isReady;
                clientPasswordConfirmButton.textContent = "Yes, Update Password";
            }

            return payload;
        };

        const focusClientPasswordFieldForError = (message) => {
            const text = String(message || "").toLowerCase();

            if (text.includes("current password")) {
                clientCurrentPasswordInput?.focus();
                return;
            }

            if (text.includes("confirm")) {
                clientConfirmPasswordInput?.focus();
                return;
            }

            clientNewPasswordInput?.focus();
        };

        const submitClientPasswordUpdate = async () => {
            if (!window.EmariohAuth?.post || isClientPasswordSubmitting) {
                return;
            }

            const payload = validateClientPasswordForm(true);

            if (!payload) {
                return;
            }

            isClientPasswordSubmitting = true;
            setIconButtonBusy(clientPasswordUpdateButton, true, "Saving...");
            setButtonsBusy([clientPasswordConfirmButton], true, "Saving...");

            try {
                const response = await window.EmariohAuth.post("update-client-password.php", payload);

                clientPasswordConfirmModal?.hide();
                clientSecurityForm?.reset();
                clearClientPasswordFieldValidity();
                syncPasswordStrengthUI();
                if (clientRememberedCountLabel) {
                    clientRememberedCountLabel.textContent = "No saved devices";
                }
                setSecurityFeedback(response?.message || "Password updated successfully.", "success");
            } catch (error) {
                clientPasswordConfirmModal?.hide();
                setSecurityFeedback(error?.message || "We could not update your password right now. Please try again.", "danger");
                focusClientPasswordFieldForError(error?.message || "");
            } finally {
                isClientPasswordSubmitting = false;
                setIconButtonBusy(clientPasswordUpdateButton, false, "Update Password");
                setButtonsBusy([clientPasswordConfirmButton], false);
                syncClientPasswordConfirmContent();
            }
        };

        const openClientPasswordConfirm = () => {
            const payload = validateClientPasswordForm(true);

            if (!payload) {
                return;
            }

            setSecurityFeedback("", "");
            syncClientPasswordConfirmContent();

            if (!clientPasswordConfirmModal) {
                submitClientPasswordUpdate();
                return;
            }

            clientPasswordConfirmModal.show();
        };

        const routePanelAlert = (message, state = "danger") => {
            const text = String(message || "").trim();

            if (!text) {
                return;
            }

            if (/password/i.test(text) || !document.getElementById("clientSecurityPanel")?.hidden) {
                setSecurityFeedback(text, state);
                return;
            }

            setAccountFeedback(text, state);
        };

        const consumeSettingsPanelAlerts = () => {
            if (!settingsPanel) {
                return;
            }

            settingsPanel.querySelectorAll(".alert").forEach((alertElement) => {
                const message = alertElement.textContent?.trim() || "";
                const state = alertElement.classList.contains("alert-success")
                    ? "success"
                    : alertElement.classList.contains("alert-warning")
                        ? "default"
                        : "danger";

                routePanelAlert(message, state);
                alertElement.remove();
            });
        };

        const syncClientMobileCurrentDisplay = () => {
            if (!clientMobileCurrentDisplay) {
                return;
            }

            const currentLabel = formatMobileForDisplay(clientMobileInput?.value || getClientOriginalMobile());
            clientMobileCurrentDisplay.textContent = currentLabel || "No mobile number on file";
        };

        const setClientMobileStatus = (type = "", message = "") => {
            if (!clientMobileStatusNote) {
                return;
            }

            clientMobileStatusNote.className = "settings-mobile-status-note is-hidden";
            clientMobileStatusNote.textContent = "";

            if (!message) {
                return;
            }

            clientMobileStatusNote.classList.remove("is-hidden");
            clientMobileStatusNote.classList.add(`is-${type || "info"}`);
            clientMobileStatusNote.textContent = message;
        };

        const syncClientMobileFieldState = () => {
            if (!clientMobileInput) {
                return;
            }

            clientMobileInput.readOnly = true;
            clientMobileInput.classList.add("is-readonly");
            clientMobileInput.value = formatMobileForDisplay(clientMobileInput.value || getClientOriginalMobile());
            syncClientMobileCurrentDisplay();

            if (!isClientMobileChanged()) {
                setClientMobileStatus("", "");
                return;
            }

            if (getClientCurrentMobile() === clientMobileOtpVerifiedMobile) {
                setClientMobileStatus("success", "New mobile number verified. Save changes to apply it.");
                return;
            }

            setClientMobileStatus("warning", "This mobile number still needs OTP verification.");
        };

        const setClientMobileOtpFeedback = (type = "", message = "") => {
            if (!clientMobileOtpFeedback) {
                return;
            }

            clientMobileOtpFeedback.className = "settings-mobile-otp__feedback is-hidden";
            clientMobileOtpFeedback.textContent = "";

            if (!message) {
                return;
            }

            clientMobileOtpFeedback.classList.remove("is-hidden");
            clientMobileOtpFeedback.classList.add(`is-${type || "info"}`);
            clientMobileOtpFeedback.textContent = message;
        };

        const setClientMobileDraftStatus = (type = "info", message = "") => {
            if (!clientMobileDraftStatus) {
                return;
            }

            clientMobileDraftStatus.className = "settings-mobile-modal__status";
            clientMobileDraftStatus.classList.add(`is-${type || "info"}`);
            clientMobileDraftStatus.textContent = message || "Enter a new number.";
        };

        const getClientMobileDraftState = () => {
            const rawValue = clientMobileDraftInput?.value?.trim() || "";
            const currentMobile = getClientDraftMobile();
            const originalMobile = getClientOriginalMobile();
            const hasRequestedCurrentMobile = currentMobile !== "" && currentMobile === clientMobileOtpRequestedMobile;
            const isVerifiedCurrentMobile = currentMobile !== "" && currentMobile === clientMobileOtpVerifiedMobile;
            const maskedTarget = clientMobileOtpMaskedTarget || maskMobileValue(clientMobileDraftInput?.value || "");

            if (!rawValue) {
                return {
                    key: "empty",
                    type: "info",
                    message: "Enter a new number."
                };
            }

            if (currentMobile === originalMobile) {
                return {
                    key: "same",
                    type: "warning",
                    message: "Use a different number."
                };
            }

            if (!isValidNormalizedMobile(currentMobile)) {
                return {
                    key: "invalid",
                    type: "warning",
                    message: "Use a valid PH number."
                };
            }

            if (isVerifiedCurrentMobile) {
                return {
                    key: "verified",
                    type: "success",
                    message: `${maskedTarget} verified.`
                };
            }

            if (hasRequestedCurrentMobile) {
                return {
                    key: "otp_sent",
                    type: "info",
                    message: `Enter OTP sent to ${maskedTarget}.`
                };
            }

            return {
                key: "ready",
                type: "ready",
                message: `OTP will be sent to ${maskedTarget}.`
            };
        };

        const clearClientMobileOtpTimer = () => {
            if (clientMobileOtpTimerId) {
                window.clearInterval(clientMobileOtpTimerId);
                clientMobileOtpTimerId = null;
            }
        };

        const updateClientMobileOtpResendState = () => {
            if (!clientMobileOtpResendButton) {
                return;
            }

            const currentMobile = getClientDraftMobile();
            const hasRequestedCurrentMobile = currentMobile !== "" && currentMobile === clientMobileOtpRequestedMobile;
            const isVerifiedCurrentMobile = currentMobile !== "" && currentMobile === clientMobileOtpVerifiedMobile;

            clientMobileOtpResendButton.hidden = !hasRequestedCurrentMobile || isVerifiedCurrentMobile;

            if (!hasRequestedCurrentMobile || isVerifiedCurrentMobile) {
                clientMobileOtpResendButton.disabled = false;
                clientMobileOtpResendButton.textContent = "Resend";
                return;
            }

            if (clientMobileOtpCountdown > 0) {
                clientMobileOtpResendButton.disabled = true;
                clientMobileOtpResendButton.textContent = `Resend in ${clientMobileOtpCountdown}s`;
                return;
            }

            clientMobileOtpResendButton.disabled = false;
            clientMobileOtpResendButton.textContent = "Resend";
        };

        const startClientMobileOtpTimer = () => {
            clearClientMobileOtpTimer();
            clientMobileOtpCountdown = 45;
            updateClientMobileOtpResendState();

            clientMobileOtpTimerId = window.setInterval(() => {
                clientMobileOtpCountdown -= 1;

                if (clientMobileOtpCountdown <= 0) {
                    clientMobileOtpCountdown = 0;
                    clearClientMobileOtpTimer();
                }

                updateClientMobileOtpResendState();
            }, 1000);
        };

        const syncClientMobileOtpPanel = () => {
            if (!clientMobileOtpPanel || !clientMobileOtpSendButton || !clientMobileOtpEntry || !clientMobileOtpVerifyButton) {
                return;
            }

            const currentMobile = getClientDraftMobile();
            const hasRequestedCurrentMobile = currentMobile !== "" && currentMobile === clientMobileOtpRequestedMobile;
            const isVerifiedCurrentMobile = currentMobile !== "" && currentMobile === clientMobileOtpVerifiedMobile;
            const maskedTarget = clientMobileOtpMaskedTarget || maskMobileValue(clientMobileDraftInput?.value || "");
            const draftState = getClientMobileDraftState();

            clientMobileOtpPanel.hidden = false;
            syncClientMobileCurrentDisplay();
            setClientMobileDraftStatus(draftState.type, draftState.message);

            if (clientMobileDraftHelp) {
                clientMobileDraftHelp.textContent = isVerifiedCurrentMobile
                    ? "You can use this number now."
                    : "Example: 0917 123 4567";
            }

            if (clientMobileOtpTarget) {
                clientMobileOtpTarget.textContent = maskedTarget;
            }

            clientMobileOtpSendButton.hidden = false;
            clientMobileOtpSendButton.disabled = draftState.key !== "ready";
            clientMobileOtpSendButton.textContent = "Send OTP";
            clientMobileOtpSendButton.hidden = hasRequestedCurrentMobile || isVerifiedCurrentMobile;
            clientMobileOtpEntry.hidden = !hasRequestedCurrentMobile && !isVerifiedCurrentMobile;

            if (clientMobileOtpInput) {
                clientMobileOtpInput.disabled = isVerifiedCurrentMobile;
            }

            clientMobileOtpVerifyButton.disabled = isVerifiedCurrentMobile;
            clientMobileOtpVerifyButton.textContent = isVerifiedCurrentMobile ? "Verified" : "Verify";

            if (clientMobileApplyButton) {
                clientMobileApplyButton.disabled = !isVerifiedCurrentMobile;
            }

            if (!isVerifiedCurrentMobile && !hasRequestedCurrentMobile && clientMobileOtpInput) {
                clientMobileOtpInput.value = "";
            }

            updateClientMobileOtpResendState();
        };

        const requestClientMobileOtp = async (isResend = false) => {
            if (!clientMobileDraftInput || !window.EmariohAuth?.post) {
                return;
            }

            clientMobileDraftInput.setCustomValidity("");

            if (!clientMobileDraftInput.value.trim()) {
                clientMobileDraftInput.setCustomValidity("Enter the new mobile number first.");
                clientMobileDraftInput.reportValidity();
                return;
            }

            if (getClientDraftMobile() === getClientOriginalMobile()) {
                clientMobileDraftInput.setCustomValidity("Enter a different mobile number first.");
                clientMobileDraftInput.reportValidity();
                return;
            }

            if (!isValidNormalizedMobile(getClientDraftMobile())) {
                clientMobileDraftInput.setCustomValidity("Enter a valid mobile number.");
                clientMobileDraftInput.reportValidity();
                return;
            }

            setButtonsBusy(
                [isResend ? clientMobileOtpResendButton : clientMobileOtpSendButton],
                true,
                "Sending..."
            );

            try {
                clientMobileDraftInput.value = formatMobileForDisplay(clientMobileDraftInput.value);

                const response = await window.EmariohAuth.post("request-client-mobile-otp.php", {
                    full_name: fullNameInput?.value?.trim() || "",
                    mobile: clientMobileDraftInput.value.trim()
                });

                clientMobileOtpRequestedMobile = getClientDraftMobile();
                clientMobileOtpMaskedTarget = response.masked_mobile || maskMobileValue(clientMobileDraftInput.value);
                if (clientMobileOtpInput) {
                    clientMobileOtpInput.value = "";
                }
                startClientMobileOtpTimer();
                syncClientMobileOtpPanel();

                if (clientMobileOtpInput) {
                    clientMobileOtpInput.focus();
                }

                if (response.demo_otp) {
                    setClientMobileOtpFeedback("info", `Development OTP: ${response.demo_otp}. Use this while SMS delivery is not connected yet.`);
                } else {
                    setClientMobileOtpFeedback("info", response.message || "OTP sent. Enter it to continue.");
                }
            } catch (error) {
                setClientMobileOtpFeedback("error", error.message || "OTP request failed. Please try again.");
                clientMobileDraftInput.focus();
            } finally {
                setButtonsBusy([clientMobileOtpSendButton, clientMobileOtpResendButton], false);
                syncClientMobileOtpPanel();
            }
        };

        const verifyClientMobileOtp = async () => {
            if (!clientMobileOtpInput || !clientMobileDraftInput || !window.EmariohAuth?.post) {
                return;
            }

            const currentMobile = getClientDraftMobile();
            const enteredOtp = getDigits(clientMobileOtpInput.value).slice(0, 6);

            if (!currentMobile || currentMobile !== clientMobileOtpRequestedMobile) {
                setClientMobileOtpFeedback("error", "Send an OTP to this mobile number first.");
                clientMobileOtpSendButton?.focus();
                return;
            }

            if (enteredOtp.length !== 6) {
                setClientMobileOtpFeedback("error", "Enter the 6-digit OTP.");
                clientMobileOtpInput.focus();
                return;
            }

            setButtonsBusy([clientMobileOtpVerifyButton], true, "Verifying...");

            try {
                await window.EmariohAuth.post("verify-client-mobile-otp.php", {
                    mobile: clientMobileDraftInput?.value?.trim() || "",
                    otp: enteredOtp
                });

                clientMobileOtpVerifiedMobile = currentMobile;
                clientMobileOtpMaskedTarget = clientMobileOtpMaskedTarget || maskMobileValue(clientMobileDraftInput.value);
                clearClientMobileOtpTimer();
                clientMobileOtpCountdown = 0;
                setClientMobileOtpFeedback("success", "Verified. Click Use & Save.");
            } catch (error) {
                setClientMobileOtpFeedback("error", error.message || "OTP verification failed.");
            } finally {
                syncClientMobileOtpPanel();
            }
        };

        const handleClientMobileDraftInputChange = () => {
            const currentMobile = getClientDraftMobile();
            const matchesRequestedMobile = currentMobile !== "" && currentMobile === clientMobileOtpRequestedMobile;
            const matchesVerifiedMobile = currentMobile !== "" && currentMobile === clientMobileOtpVerifiedMobile;

            if (!matchesRequestedMobile && !matchesVerifiedMobile) {
                clearClientMobileOtpTimer();
                clientMobileOtpCountdown = 0;
                clientMobileOtpRequestedMobile = "";
                clientMobileOtpMaskedTarget = "";
                if (clientMobileOtpInput) {
                    clientMobileOtpInput.value = "";
                }
                setClientMobileOtpFeedback("", "");
            }

            syncClientMobileOtpPanel();
        };

        const openClientMobileChangeModal = () => {
            if (!clientMobileDraftInput) {
                return;
            }

            const currentMobile = getClientCurrentMobile();
            const hasPendingFormMobile = currentMobile !== "" && currentMobile !== getClientOriginalMobile();

            if (hasPendingFormMobile) {
                clientMobileDraftInput.value = formatMobileForDisplay(clientMobileInput?.value || currentMobile);
            } else if (clientMobileOtpVerifiedMobile) {
                clientMobileDraftInput.value = formatMobileForDisplay(clientMobileOtpVerifiedMobile);
            } else if (clientMobileOtpRequestedMobile) {
                clientMobileDraftInput.value = formatMobileForDisplay(clientMobileOtpRequestedMobile);
            } else {
                clientMobileDraftInput.value = "";
            }

            handleClientMobileDraftInputChange();

            if (clientMobileChangeModal) {
                clientMobileChangeModal.show();
                return;
            }

            clientMobileDraftInput.focus();

            if (clientMobileDraftInput.value) {
                clientMobileDraftInput.select();
            }
        };

        const applyVerifiedClientMobile = () => {
            if (!clientMobileInput || !clientMobileDraftInput || !clientAccountForm) {
                return;
            }

            const currentDraftMobile = getClientDraftMobile();

            if (!currentDraftMobile || currentDraftMobile !== clientMobileOtpVerifiedMobile) {
                setClientMobileOtpFeedback("error", "Verify the OTP for this mobile number first.");
                clientMobileOtpInput?.focus();
                return;
            }

            clientMobileInput.value = formatMobileForDisplay(clientMobileDraftInput.value.trim());
            syncClientMobileFieldState();
            syncProfileDirtyState();

            if (clientMobileChangeModal) {
                clientMobileChangeModal.hide();
            }

            clientAccountForm.requestSubmit();
        };

        const showClientSettingsSection = (targetSection, targetHash = "", options = {}) => {
            if (!targetSection) {
                return;
            }

            const shouldUpdateHash = options.updateHash !== false;

            settingsTabs.forEach((item) => {
                const isActive = item.dataset.targetSection === targetSection;
                item.classList.toggle("is-active", isActive);

                if (isActive) {
                    item.setAttribute("aria-current", "page");
                } else {
                    item.removeAttribute("aria-current");
                }
            });

            settingsSections.forEach((section) => {
                section.hidden = section.dataset.settingsSection !== targetSection;
            });

            const nextHash = targetHash || settingsTabs[0]?.getAttribute("href") || "";

            if (shouldUpdateHash && nextHash && window.location.hash !== nextHash) {
                window.history.replaceState(null, "", nextHash);
            }
        };

        const resolveClientSettingsTarget = (hash) => {
            const normalizedHash = String(hash || "").trim();

            if (normalizedHash === "") {
                return null;
            }

            const matchedTab = Array.from(settingsTabs).find((tab) => tab.getAttribute("href") === normalizedHash);

            if (matchedTab?.dataset.targetSection) {
                return {
                    section: matchedTab.dataset.targetSection,
                    hash: normalizedHash
                };
            }

            const normalizedId = normalizedHash.replace(/^#/, "");
            const matchedSection = Array.from(settingsSections).find((section) =>
                section.id === normalizedId || section.dataset.settingsSection === normalizedId
            );

            if (!matchedSection) {
                return null;
            }

            return {
                section: matchedSection.dataset.settingsSection,
                hash: `#${matchedSection.id}`
            };
        };

        const clearClientSettingsHash = () => {
            if (!window.location.hash) {
                return;
            }

            window.history.replaceState(null, "", `${window.location.pathname}${window.location.search}`);
        };

        const setClientSettingsMobileState = (state) => {
            if (!clientSettingsPanel) {
                return;
            }

            const isMobile = mobileSettingsMedia.matches;
            const isExpanded = !isMobile || state === "expanded";

            clientSettingsPanel.dataset.mobileState = isExpanded ? "expanded" : "collapsed";
            clientSettingsPanel.setAttribute("aria-hidden", isExpanded ? "false" : "true");

            if (settingsDashboardContent) {
                settingsDashboardContent.dataset.mobileState = isExpanded ? "expanded" : "collapsed";
            }

            if (clientSettingsHub) {
                clientSettingsHub.hidden = isMobile && isExpanded;
            }
        };

        const syncClientSettingsMobileLayout = () => {
            const activeTarget = resolveClientSettingsTarget(window.location.hash);
            const shouldExpand = !mobileSettingsMedia.matches
                || Boolean(activeTarget)
                || clientSettingsPanel?.dataset.mobileState === "expanded";

            setClientSettingsMobileState(shouldExpand ? "expanded" : "collapsed");
        };

        settingsTabs.forEach((tab) => {
            tab.addEventListener("click", (event) => {
                event.preventDefault();
                showClientSettingsSection(tab.dataset.targetSection, tab.getAttribute("href") || "");
                setClientSettingsMobileState("expanded");
            });
        });

        clientSettingsOpenLinks.forEach((link) => {
            link.addEventListener("click", (event) => {
                event.preventDefault();
                showClientSettingsSection(link.dataset.targetSection || "", link.getAttribute("href") || "");
                setClientSettingsMobileState("expanded");
            });
        });

        clientSettingsBackButtons.forEach((button) => {
            button.addEventListener("click", () => {
                clearClientSettingsHash();
                setClientSettingsMobileState("collapsed");
            });
        });

        const initialClientHashTarget = resolveClientSettingsTarget(window.location.hash);
        const initialClientSettingsTarget = initialClientHashTarget
            || (settingsTabs[0]
                ? {
                    section: settingsTabs[0].dataset.targetSection,
                    hash: settingsTabs[0].getAttribute("href") || ""
                }
                : null);

        if (initialClientSettingsTarget) {
            showClientSettingsSection(initialClientSettingsTarget.section, initialClientSettingsTarget.hash, {
                updateHash: Boolean(initialClientHashTarget)
            });
        }

        syncClientSettingsMobileLayout();

        window.addEventListener("hashchange", () => {
            const target = resolveClientSettingsTarget(window.location.hash);

            if (!target) {
                syncClientSettingsMobileLayout();
                return;
            }

            showClientSettingsSection(target.section, target.hash);
            setClientSettingsMobileState("expanded");
        });

        if (typeof mobileSettingsMedia.addEventListener === "function") {
            mobileSettingsMedia.addEventListener("change", syncClientSettingsMobileLayout);
        } else if (typeof mobileSettingsMedia.addListener === "function") {
            mobileSettingsMedia.addListener(syncClientSettingsMobileLayout);
        }

        clientMobileChangeButton?.addEventListener("click", () => {
            openClientMobileChangeModal();
        });

        clientMobileChangeModalElement?.addEventListener("shown.bs.modal", () => {
            clientMobileDraftInput?.focus();

            if (clientMobileDraftInput?.value) {
                clientMobileDraftInput.select();
            }
        });

        clientMobileDraftInput?.addEventListener("input", () => {
            clientMobileDraftInput.value = formatMobileInputValue(clientMobileDraftInput.value);
            clientMobileDraftInput.setCustomValidity("");
            handleClientMobileDraftInputChange();
        });

        clientMobileDraftInput?.addEventListener("change", () => {
            clientMobileDraftInput.value = formatMobileForDisplay(clientMobileDraftInput.value);
            clientMobileDraftInput.setCustomValidity("");
            handleClientMobileDraftInputChange();
        });

        clientMobileOtpInput?.addEventListener("input", () => {
            clientMobileOtpInput.value = getDigits(clientMobileOtpInput.value).slice(0, 6);
        });

        clientMobileOtpInput?.addEventListener("keydown", (event) => {
            if (event.key !== "Enter") {
                return;
            }

            event.preventDefault();
            verifyClientMobileOtp();
        });

        clientMobileOtpSendButton?.addEventListener("click", () => {
            requestClientMobileOtp(false);
        });

        clientMobileOtpResendButton?.addEventListener("click", () => {
            requestClientMobileOtp(true);
        });

        clientMobileOtpVerifyButton?.addEventListener("click", () => {
            verifyClientMobileOtp();
        });

        clientMobileApplyButton?.addEventListener("click", () => {
            applyVerifiedClientMobile();
        });

        const syncPasswordStrengthUI = () => {
            if (!clientPasswordStrengthBox || !clientPasswordStrengthLabel) {
                return;
            }

            const currentVal = clientCurrentPasswordInput?.value || "";
            const newVal = clientNewPasswordInput?.value || "";
            const confirmVal = clientConfirmPasswordInput?.value || "";
            const shouldShow = newVal.length > 0 || confirmVal.length > 0;

            if (clientPasswordStrengthField) {
                clientPasswordStrengthField.hidden = !shouldShow;
            }
            const hasLength = newVal.length >= 8;
            const hasCase = /[a-z]/.test(newVal) && /[A-Z]/.test(newVal);
            const hasMix = /\d/.test(newVal) || /[^A-Za-z0-9]/.test(newVal);
            const hasMatch = newVal !== "" && confirmVal !== "" && newVal === confirmVal;
            const isSameAsCurrent = currentVal !== "" && newVal !== "" && newVal === currentVal;

            const ruleStates = {
                length: hasLength,
                case: hasCase,
                mix: hasMix,
                match: hasMatch
            };

            Object.entries(ruleStates).forEach(([ruleKey, passed]) => {
                const item = clientPasswordStrengthBox.querySelector(`[data-pw-rule="${ruleKey}"]`);
                const icon = item?.querySelector("i");
                if (!item || !icon) {
                    return;
                }
                item.classList.toggle("is-met", passed);
                icon.className = passed ? "bi bi-check-circle-fill" : "bi bi-circle";
            });

            if (!newVal) {
                clientPasswordStrengthBox.dataset.level = "idle";
                clientPasswordStrengthLabel.textContent = "Enter at least 8 characters";
                return;
            }

            if (isSameAsCurrent) {
                clientPasswordStrengthBox.dataset.level = "weak";
                clientPasswordStrengthLabel.textContent = "Must differ from current password";
                return;
            }

            if (!hasLength) {
                clientPasswordStrengthBox.dataset.level = "weak";
                clientPasswordStrengthLabel.textContent = "Too short (min. 8 characters)";
                return;
            }

            let score = 1;
            if (hasCase) score += 1;
            if (hasMix) score += 1;
            if (newVal.length >= 12) score += 1;

            if (score <= 1) {
                clientPasswordStrengthBox.dataset.level = "weak";
                clientPasswordStrengthLabel.textContent = "Weak";
            } else if (score === 2) {
                clientPasswordStrengthBox.dataset.level = "fair";
                clientPasswordStrengthLabel.textContent = "Fair";
            } else if (score === 3) {
                clientPasswordStrengthBox.dataset.level = "good";
                clientPasswordStrengthLabel.textContent = "Good";
            } else {
                clientPasswordStrengthBox.dataset.level = "strong";
                clientPasswordStrengthLabel.textContent = "Strong";
            }
        };

        document.querySelectorAll("[data-toggle-password]").forEach((button) => {
            button.addEventListener("click", () => {
                const targetId = button.getAttribute("data-toggle-password");
                const targetInput = targetId ? document.getElementById(targetId) : null;
                const icon = button.querySelector("i");
                if (!targetInput) {
                    return;
                }
                const showing = targetInput.type === "text";
                targetInput.type = showing ? "password" : "text";
                if (icon) {
                    icon.className = showing ? "bi bi-eye" : "bi bi-eye-slash";
                }
                button.setAttribute("aria-label", showing ? "Show password" : "Hide password");
            });
        });

        [clientCurrentPasswordInput, clientNewPasswordInput, clientConfirmPasswordInput].forEach((input) => {
            input?.addEventListener("input", () => {
                input.setCustomValidity("");
                setSecurityFeedback("", "");
                syncPasswordStrengthUI();
            });
        });

        const setSessionsFeedback = (message, state = "default") => {
            const icon = clientSessionsFeedback?.querySelector("i");
            const text = clientSessionsFeedback?.querySelector("span");
            if (!clientSessionsFeedback || !icon || !text) {
                return;
            }
            clientSessionsFeedback.classList.remove("is-success", "is-danger");
            icon.className = "bi";
            if (state === "success") {
                clientSessionsFeedback.classList.add("is-success");
                icon.classList.add("bi-check-circle");
            } else if (state === "danger") {
                clientSessionsFeedback.classList.add("is-danger");
                icon.classList.add("bi-exclamation-circle");
            } else {
                icon.classList.add("bi-info-circle");
            }
            text.textContent = message;
        };

        clientRevokeSessionsButton?.addEventListener("click", async () => {
            if (!window.EmariohAuth?.post || clientRevokeSessionsButton.disabled) {
                return;
            }
            setIconButtonBusy(clientRevokeSessionsButton, true, "Clearing...");
            try {
                const response = await window.EmariohAuth.post("revoke-client-sessions.php", {});
                if (clientRememberedCountLabel) {
                    clientRememberedCountLabel.textContent = "No saved devices";
                }
                setSessionsFeedback(response?.message || "All saved sign-ins on other devices have been cleared.", "success");
            } catch (error) {
                setSessionsFeedback(error?.message || "Could not clear saved device sign-ins right now.", "danger");
            } finally {
                setIconButtonBusy(clientRevokeSessionsButton, false, "Sign Out Other Devices");
            }
        });

        clientSecurityForm?.addEventListener("submit", (event) => {
            event.preventDefault();
            openClientPasswordConfirm();
        });

        clientPasswordConfirmButton?.addEventListener("click", () => {
            submitClientPasswordUpdate();
        });

        clientPasswordConfirmModalElement?.addEventListener("show.bs.modal", () => {
            syncClientPasswordConfirmContent();
        });

        if (settingsPanel && window.MutationObserver) {
            const settingsPanelAlertObserver = new MutationObserver(() => {
                consumeSettingsPanelAlerts();
            });

            settingsPanelAlertObserver.observe(settingsPanel, {
                childList: true,
                subtree: true
            });
        }

        const formatPersonName = (value) => {
            const normalized = String(value || "").trim().replace(/\s+/g, " ");
            if (!normalized) {
                return "";
            }

            const words = normalized.split(" ");
            const lastIndex = words.length - 1;

            return words.map((word, index) => {
                if (index > 0 && index === lastIndex && /^(II|III|IV)$/i.test(word)) {
                    return word.toUpperCase();
                }

                return word.split(/([-'\u2019])/).map((segment) => {
                    if (!segment || segment === "-" || segment === "'" || segment === "\u2019") {
                        return segment;
                    }
                    return segment.toLocaleLowerCase().replace(/\p{L}/u, (ch) => ch.toLocaleUpperCase());
                }).join("");
            }).join(" ");
        };

        const extractInitials = (fullName) => {
            const parts = String(fullName || "").trim().split(/\s+/).filter(Boolean);
            const firstLetter = (word) => {
                const letters = String(word || "").replace(/[^\p{L}]/gu, "");
                return letters ? letters.slice(0, 1).toLocaleUpperCase() : "";
            };
            if (parts.length >= 2) {
                return (firstLetter(parts[0]) + firstLetter(parts[parts.length - 1])) || "CL";
            }
            return firstLetter(parts[0] || "") || "CL";
        };

        const setProfileFieldHint = (inputEl, hintEl, message, defaultMessage, isError) => {
            if (hintEl) {
                hintEl.textContent = message || defaultMessage;
                hintEl.classList.toggle("is-error", Boolean(isError));
            }
            if (inputEl) {
                inputEl.classList.toggle("is-invalid", Boolean(isError));
            }
        };

        const validateProfileFullName = (rawValue) => {
            const normalized = String(rawValue || "").trim().replace(/\s+/g, " ");
            const originalName = String(fullNameInput?.dataset.originalValue || "").trim().replace(/\s+/g, " ");

            if (!normalized) {
                return "Enter your full name.";
            }

            if (normalized.length > 120) {
                return "Full name must be 120 characters or fewer.";
            }

            if (normalized.toLowerCase() === originalName.toLowerCase()) {
                return "";
            }

            if (!/^\p{L}[\p{L}\s.'’-]*$/u.test(normalized)) {
                return "Full name should only contain letters, spaces, hyphens, apostrophes, or periods.";
            }

            const parts = normalized.split(" ").filter(Boolean);
            if (parts.length < 2) {
                return "Please enter your first and last name (e.g. Maria Santos).";
            }

            const counts = parts.map((part) => part.replace(/[^\p{L}]/gu, "").length);
            if (counts.some((count) => count === 0)) {
                return "Please enter a valid first and last name.";
            }

            if (counts.filter((count) => count >= 2).length < 2) {
                return "Please enter both your full first name and last name.";
            }

            return "";
        };

        const validateProfileEmail = (rawValue) => {
            const trimmed = String(rawValue || "").trim();
            if (!trimmed) {
                return "";
            }
            if (trimmed.length > 190 || !/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(trimmed)) {
                return "Enter a valid email address (e.g. name@example.com).";
            }
            return "";
        };

        const hasProfileChanges = () => {
            const currentName = String(fullNameInput?.value || "").trim().replace(/\s+/g, " ");
            const originalName = String(fullNameInput?.dataset.originalValue || "").trim().replace(/\s+/g, " ");
            const currentEmail = String(clientEmailInput?.value || "").trim().toLowerCase();
            const originalEmail = String(clientEmailInput?.dataset.originalValue || "").trim().toLowerCase();
            const currentAlt = String(alternateContactInput?.value || "").trim();
            const originalAlt = String(alternateContactInput?.dataset.originalValue || "").trim();

            return currentName !== originalName
                || currentEmail !== originalEmail
                || currentAlt !== originalAlt
                || isClientMobileChanged();
        };

        const syncProfileDirtyState = (preserveFeedback = false) => {
            const dirty = hasProfileChanges();
            if (clientAccountSaveButton && !clientAccountSaveButton.dataset.isSubmitting) {
                clientAccountSaveButton.disabled = !dirty;
            }
            if (clientAccountDiscardButton) {
                clientAccountDiscardButton.hidden = !dirty;
            }
            if (!preserveFeedback) {
                if (dirty) {
                    setAccountFeedback("You have unsaved changes.", "default");
                } else {
                    setAccountFeedback("", "default");
                }
            }
        };

        fullNameInput?.addEventListener("blur", () => {
            const formatted = formatPersonName(fullNameInput.value);
            if (formatted && fullNameInput.value !== formatted) {
                fullNameInput.value = formatted;
            }
            syncProfileDirtyState();
        });

        fullNameInput?.addEventListener("input", () => {
            setProfileFieldHint(fullNameInput, fullNameHint, "", "Enter your first and last name.", false);
            syncProfileDirtyState();
        });

        clientEmailInput?.addEventListener("input", () => {
            setProfileFieldHint(clientEmailInput, clientEmailHint, "", "Optional — for receipts and booking coordination.", false);
            syncProfileDirtyState();
        });

        alternateContactInput?.addEventListener("input", () => {
            syncProfileDirtyState();
        });

        clientAccountDiscardButton?.addEventListener("click", () => {
            if (fullNameInput) {
                fullNameInput.value = fullNameInput.dataset.originalValue || "";
                setProfileFieldHint(fullNameInput, fullNameHint, "", "Enter your first and last name.", false);
            }
            if (clientEmailInput) {
                clientEmailInput.value = clientEmailInput.dataset.originalValue || "";
                setProfileFieldHint(clientEmailInput, clientEmailHint, "", "Optional — for receipts and booking coordination.", false);
            }
            if (alternateContactInput) {
                alternateContactInput.value = alternateContactInput.dataset.originalValue || "";
            }
            if (clientMobileInput) {
                clientMobileInput.value = formatMobileForDisplay(getClientOriginalMobile());
                syncClientMobileFieldState();
            }
            syncProfileDirtyState();
        });

        clientAccountForm?.addEventListener("submit", async (event) => {
            event.preventDefault();

            setProfileFieldHint(fullNameInput, fullNameHint, "", "Enter your first and last name.", false);
            setProfileFieldHint(clientEmailInput, clientEmailHint, "", "Optional — for receipts and booking coordination.", false);

            const nameError = validateProfileFullName(fullNameInput?.value || "");
            if (nameError) {
                setProfileFieldHint(fullNameInput, fullNameHint, nameError, "Enter your first and last name.", true);
                setAccountFeedback(nameError, "danger");
                fullNameInput?.focus();
                return;
            }

            const emailError = validateProfileEmail(clientEmailInput?.value || "");
            if (emailError) {
                setProfileFieldHint(clientEmailInput, clientEmailHint, emailError, "Optional — for receipts and booking coordination.", true);
                setAccountFeedback(emailError, "danger");
                clientEmailInput?.focus();
                return;
            }

            const buttonLabel = clientAccountSaveButton?.querySelector("span");
            const formattedFullName = formatPersonName(fullNameInput?.value || "");
            if (fullNameInput && formattedFullName) {
                fullNameInput.value = formattedFullName;
            }
            const formattedEmail = String(clientEmailInput?.value || "").trim().toLowerCase();
            if (clientEmailInput) {
                clientEmailInput.value = formattedEmail;
            }
            const payload = {
                full_name: formattedFullName,
                mobile: clientMobileInput?.value.trim() || "",
                email: formattedEmail,
                alternate_contact: alternateContactInput?.value.trim() || ""
            };

            if (!payload.full_name || !payload.mobile) {
                setAccountFeedback("Full name and mobile number are required before saving.", "danger");
                return;
            }

            if (isClientMobileChanged() && getClientCurrentMobile() !== clientMobileOtpVerifiedMobile) {
                syncClientMobileFieldState();
                openClientMobileChangeModal();
                setClientMobileOtpFeedback("error", "Verify the OTP sent to the new mobile number before saving.");

                if (getClientDraftMobile() === clientMobileOtpRequestedMobile) {
                    clientMobileOtpInput?.focus();
                } else {
                    clientMobileDraftInput?.focus();
                }

                return;
            }

            if (clientAccountSaveButton) {
                clientAccountSaveButton.dataset.isSubmitting = "1";
                clientAccountSaveButton.disabled = true;
            }

            if (buttonLabel) {
                buttonLabel.textContent = "Saving...";
            }

            setAccountFeedback("Saving your updated contact details...", "default");

            try {
                const response = await window.EmariohAuth.post("update-client-profile.php", payload);
                const user = response?.user || null;
                const profile = response?.profile || null;

                if (user) {
                    if (fullNameInput && user.full_name) {
                        fullNameInput.value = user.full_name;
                        fullNameInput.dataset.originalValue = user.full_name;
                    }
                    if (clientMobileInput) {
                        clientMobileInput.dataset.originalMobile = normalizeMobileValue(user.mobile || clientMobileInput.value);
                    }

                    window.EmariohAuth.state = Object.assign({}, window.EmariohAuth.state || {}, {
                        user
                    });
                    window.EmariohAuth.applyUserContext(user);
                    const hubTitle = document.getElementById("clientSettingsHubTitle");
                    if (hubTitle && user.full_name) {
                        hubTitle.textContent = user.full_name;
                    }
                    if (clientProfileBannerName && user.full_name) {
                        clientProfileBannerName.textContent = user.full_name;
                    }
                    if (clientProfileBannerInitials && user.full_name) {
                        clientProfileBannerInitials.textContent = extractInitials(user.full_name);
                    }
                }

                if (clientEmailInput && profile) {
                    clientEmailInput.value = profile.email || "";
                    clientEmailInput.dataset.originalValue = profile.email || "";
                }

                if (alternateContactInput && profile) {
                    alternateContactInput.value = profile.alternate_contact || "";
                    alternateContactInput.dataset.originalValue = profile.alternate_contact || "";
                }

                clearClientMobileOtpTimer();
                clientMobileOtpCountdown = 0;
                clientMobileOtpRequestedMobile = "";
                clientMobileOtpVerifiedMobile = "";
                clientMobileOtpMaskedTarget = "";
                if (clientMobileOtpInput) {
                    clientMobileOtpInput.value = "";
                }
                setClientMobileOtpFeedback("", "");
                syncClientMobileFieldState();
                syncClientMobileOtpPanel();
                syncProfileDirtyState(true);
                setAccountFeedback(response?.message || "Account details updated successfully.", "success");
            } catch (error) {
                const msg = error?.message || "We could not save your account details right now. Please try again.";
                if (/name/i.test(msg)) {
                    setProfileFieldHint(fullNameInput, fullNameHint, msg, "Enter your first and last name.", true);
                } else if (/email/i.test(msg)) {
                    setProfileFieldHint(clientEmailInput, clientEmailHint, msg, "Optional — for receipts and booking coordination.", true);
                }
                setAccountFeedback(msg, "danger");
            } finally {
                if (clientAccountSaveButton) {
                    delete clientAccountSaveButton.dataset.isSubmitting;
                }

                if (buttonLabel) {
                    buttonLabel.textContent = "Save Account Changes";
                }

                syncProfileDirtyState(true);
            }
        });

        syncClientMobileFieldState();
        syncClientMobileOtpPanel();
        syncClientPasswordConfirmContent();
        syncPasswordStrengthUI();
        syncProfileDirtyState();
        consumeSettingsPanelAlerts();
    </script>
</body>
</html>
