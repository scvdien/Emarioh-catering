<?php
declare(strict_types=1);

require __DIR__ . '/../../app/bootstrap.php';

emarioh_require_method('POST');

$db = emarioh_db();
$currentUser = emarioh_require_role('client');
$currentUserId = (int) ($currentUser['id'] ?? 0);

emarioh_revoke_all_remember_tokens($db, $currentUserId);
emarioh_clear_remember_cookie();
session_regenerate_id(true);

emarioh_success([
    'message' => 'All saved sign-ins on other devices have been cleared.',
    'active_remembered_count' => 0,
]);
