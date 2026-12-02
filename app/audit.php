<?php
require_once __DIR__ . '/db.php';

function audit_log(string $action, string $entityType, ?int $entityId, array $details = []): void {
    $stmt = db()->prepare('INSERT INTO audit_log (user_id, action, entity_type, entity_id, details_json, ip_address, created_at) VALUES (?, ?, ?, ?, ?, ?, NOW())');
    $userId = $_SESSION['user']['id'] ?? null;
    $ip = $_SERVER['REMOTE_ADDR'] ?? null;
    $stmt->execute([
        $userId,
        $action,
        $entityType,
        $entityId,
        $details ? json_encode($details, JSON_UNESCAPED_UNICODE) : null,
        $ip,
    ]);
}
