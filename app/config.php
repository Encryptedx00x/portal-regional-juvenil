<?php
/**
 * Versioned legacy-format configuration template.
 *
 * The live Hostinger environment uses its own real configuration values. Do not
 * commit real database credentials, tokens, cookies, session IDs, hashes, or
 * production-only values to this file. Environment variables may be used by
 * deployments that support them; otherwise copy this shape on the server and
 * fill the real values outside Git.
 */
$env = static function (string $key, $default = '') {
    $value = getenv($key);
    return ($value === false || $value === '') ? $default : $value;
};

$envBool = static function (string $key, bool $default): bool {
    $value = getenv($key);
    if ($value === false || $value === '') {
        return $default;
    }

    return filter_var($value, FILTER_VALIDATE_BOOLEAN);
};

$envInt = static function (string $key, int $default): int {
    $value = getenv($key);
    if ($value === false || $value === '') {
        return $default;
    }

    return (int)$value;
};

return [
    'app_name' => $env('APP_NAME', 'Região Norte Horizonte'),
    'base_url' => $env('APP_BASE_URL', ''),
    'app_path' => $env('APP_PATH', 'public'),
    'env' => $env('APP_ENV', 'production'),
    'db' => [
        'host' => $env('DB_HOST', 'CHANGE_ME_DB_HOST'),
        'name' => $env('DB_NAME', 'CHANGE_ME_DB_NAME'),
        'user' => $env('DB_USER', 'CHANGE_ME_DB_USER'),
        'pass' => $env('DB_PASS', ''),
        'charset' => $env('DB_CHARSET', 'utf8mb4'),
    ],
    'session' => [
        'name' => $env('SESSION_NAME', 'app_session'),
        'secure' => $envBool('SESSION_SECURE', true),
        'httponly' => $envBool('SESSION_HTTPONLY', true),
        'samesite' => $env('SESSION_SAMESITE', 'Lax'),
    ],
    'mail' => [
        'from' => $env('MAIL_FROM', 'no-reply@example.invalid'),
        'enabled' => $envBool('MAIL_ENABLED', false),
    ],
    'uploads' => [
        'max_size' => $envInt('UPLOAD_MAX_SIZE', 5 * 1024 * 1024),
        'documents_path' => $env('UPLOAD_DOCUMENTS_PATH', __DIR__ . '/../public/uploads/documents'),
        'photos_path' => $env('UPLOAD_PHOTOS_PATH', __DIR__ . '/../public/uploads/photos'),
        'covers_path' => $env('UPLOAD_COVERS_PATH', __DIR__ . '/../public/uploads/covers'),
    ],
];
