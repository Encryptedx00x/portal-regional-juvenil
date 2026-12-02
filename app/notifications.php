<?php
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/config.php';

function notify_users(string $title, string $body, ?string $link = null): void {
    $users = db()->query('SELECT id, email, notify_email FROM users WHERE active = 1')->fetchAll();
    $stmt = db()->prepare('INSERT INTO notifications (user_id, title, body, link, created_at) VALUES (?, ?, ?, ?, NOW())');

    foreach ($users as $user) {
        $stmt->execute([$user['id'], $title, $body, $link]);
        $config = require __DIR__ . '/config.php';
        if (!empty($config['mail']['enabled']) && $user['notify_email']) {
            @mail($user['email'], $title, $body);
        }
    }
}
