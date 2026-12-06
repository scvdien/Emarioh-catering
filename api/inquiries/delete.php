<?php
declare(strict_types=1);

require __DIR__ . '/../../app/bootstrap.php';

emarioh_require_method('POST');

$db = emarioh_db();
emarioh_require_role('admin');

$data = emarioh_request_data();
$rawIds = is_array($data['ids'] ?? null) ? $data['ids'] : [];
$ids = array_values(array_unique(array_filter(array_map('intval', $rawIds), static fn (int $id): bool => $id > 0)));

if ($ids !== []) {
    $placeholders = implode(', ', array_fill(0, count($ids), '?'));
    $stmt = $db->prepare("DELETE FROM website_inquiries WHERE id IN ($placeholders)");
    $stmt->execute($ids);
    $deletedCount = $stmt->rowCount();

    emarioh_success([
        'message' => $deletedCount === 1
            ? '1 inquiry deleted successfully.'
            : $deletedCount . ' inquiries deleted successfully.',
        'deleted_ids' => $ids,
        'deleted_count' => $deletedCount,
    ]);
}

$inquiryId = (int) ($data['inquiry_id'] ?? $data['id'] ?? 0);

if ($inquiryId < 1) {
    emarioh_fail('Choose a valid inquiry first.');
}

$inquiry = emarioh_find_website_inquiry_by_id($db, $inquiryId);

if ($inquiry === null) {
    emarioh_fail('The selected inquiry could not be found.', 404);
}

if (!emarioh_delete_website_inquiry($db, $inquiryId)) {
    emarioh_fail('The inquiry could not be deleted right now. Please try again.', 500);
}

emarioh_success([
    'message' => 'Inquiry deleted successfully.',
    'deleted_id' => $inquiryId,
    'deleted_ids' => [$inquiryId],
    'deleted_count' => 1,
]);
