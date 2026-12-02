<?php
/**
 * Redacted legacy-format configuration example.
 *
 * The application expects app/config.php to return this array shape. In hosted
 * environments, keep real values only in the server-local configuration or in
 * hosting environment variables. Do not commit real DB users, passwords, DSNs,
 * tokens, cookies, session IDs, hashes, or production-only values.
 */
return [
    'app_name' => 'Região Norte Horizonte',
    'base_url' => 'https://example.invalid',
    'app_path' => 'public',
    'env' => 'production',
    'db' => [
        'host' => 'CHANGE_ME_DB_HOST',
        'name' => 'CHANGE_ME_DB_NAME',
        'user' => 'CHANGE_ME_DB_USER',
        'pass' => 'CHANGE_ME_DB_PASSWORD',
        'charset' => 'utf8mb4',
    ],
    'session' => [
        'name' => 'app_session',
        'secure' => true,
        'httponly' => true,
        'samesite' => 'Lax',
    ],
    'mail' => [
        'from' => 'no-reply@example.invalid',
        'enabled' => false,
    ],
    'uploads' => [
        'max_size' => 5 * 1024 * 1024,
        'documents_path' => __DIR__ . '/../public/uploads/documents',
        'photos_path' => __DIR__ . '/../public/uploads/photos',
        'covers_path' => __DIR__ . '/../public/uploads/covers',
    ],
];
