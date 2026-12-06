<?php
declare(strict_types=1);

require __DIR__ . '/../../app/bootstrap.php';

emarioh_require_method('POST');

$db = emarioh_db();
emarioh_require_role('admin');
$data = emarioh_request_data();

if (!empty($data['mark_all'])) {
    $updatedCount = emarioh_mark_all_admin_notifications_read($db);

    emarioh_success([
        'message' => 'All notifications marked as read.',
        'updated_count' => $updatedCount,
        'unread_total' => emarioh_count_unread_admin_notifications($db),
    ]);
}

$notificationId = (int) ($data['notification_id'] ?? $data['id'] ?? 0);

if ($notificationId < 1) {
    emarioh_fail('Choose a valid notification first.');
}

$notification = emarioh_mark_admin_notification_read($db, $notificationId);

if ($notification === null) {
    emarioh_fail('The selected notification could not be found.', 404);
}

emarioh_success([
    'message' => 'Notification marked as read.',
    'notification' => $notification,
    'unread_total' => emarioh_count_unread_admin_notifications($db),
]);
