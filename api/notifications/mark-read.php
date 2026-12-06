<?php
declare(strict_types=1);

require __DIR__ . '/../../app/bootstrap.php';

emarioh_require_method('POST');

$db = emarioh_db();
$currentUser = emarioh_require_role('client');
$data = emarioh_request_data();

if (!empty($data['mark_all'])) {
    $updatedCount = emarioh_mark_all_client_notifications_read($db, (int) $currentUser['id']);

    emarioh_success([
        'message' => 'All notifications marked as read.',
        'updated_count' => $updatedCount,
        'unread_total' => emarioh_count_unread_client_notifications($db, (int) $currentUser['id']),
    ]);
}

$notificationId = (int) ($data['notification_id'] ?? $data['id'] ?? 0);

if ($notificationId < 1) {
    emarioh_fail('Choose a valid notification first.');
}

$notification = emarioh_mark_client_notification_read($db, (int) $currentUser['id'], $notificationId);

if ($notification === null) {
    emarioh_fail('The selected notification could not be found.', 404);
}

emarioh_success([
    'message' => 'Notification marked as read.',
    'notification' => $notification,
    'unread_total' => emarioh_count_unread_client_notifications($db, (int) $currentUser['id']),
]);
