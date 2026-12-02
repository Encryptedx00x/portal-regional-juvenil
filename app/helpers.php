<?php
function e(string $value): string {
    return htmlspecialchars($value, ENT_QUOTES, 'UTF-8');
}

function normalize_person_name(string $value): string {
    $collapsed = preg_replace('/[\p{Z}\s]+/u', ' ', $value);
    if ($collapsed === null) {
        $collapsed = preg_replace('/\s+/', ' ', $value) ?? $value;
    }
    $value = trim($collapsed);
    if ($value === '') {
        return '';
    }

    $particles = [
        'de' => true,
        'da' => true,
        'das' => true,
        'do' => true,
        'dos' => true,
        'e' => true,
    ];
    $words = explode(' ', $value);
    $lastIndex = count($words) - 1;

    foreach ($words as $index => $word) {
        $lower = function_exists('mb_strtolower')
            ? mb_strtolower($word, 'UTF-8')
            : strtolower($word);

        if ($index > 0 && $index < $lastIndex && isset($particles[$lower])) {
            $words[$index] = $lower;
            continue;
        }

        $words[$index] = function_exists('mb_convert_case')
            ? mb_convert_case($lower, MB_CASE_TITLE, 'UTF-8')
            : ucwords(strtolower($word));
    }

    return implode(' ', $words);
}

function normalize_event_text(string $value): string {
    $collapsed = preg_replace('/[\p{Z}\s]+/u', ' ', $value);
    if ($collapsed === null) {
        $collapsed = preg_replace('/\s+/', ' ', $value) ?? $value;
    }
    $value = trim($collapsed);

    return rtrim($value, '.');
}

function app_prefix(): string {
    $config = require __DIR__ . '/config.php';

    if (array_key_exists('app_path', $config)) {
        $path = trim($config['app_path'], '/');
        return $path !== '' ? '/' . $path : '';
    }

    $scriptName = str_replace('\\', '/', $_SERVER['SCRIPT_NAME'] ?? '');

    if (str_starts_with($scriptName, '/public/')) {
        return '/public';
    }

    if ($scriptName === '/public/index.php') {
        return '/public';
    }

    return '';
}

function base_url(): string {
    $config = require __DIR__ . '/config.php';
    if (!empty($config['base_url'])) {
        return rtrim($config['base_url'], '/');
    }
    $scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
    $host = $_SERVER['HTTP_HOST'] ?? 'localhost';
    return $scheme . '://' . $host;
}

function url(string $path): string {
    $path = ltrim($path, '/');
    $prefix = app_prefix();
    $urlPath = $prefix . ($path !== '' ? '/' . $path : '');
    return base_url() . ($urlPath ?: '/');
}

function asset_url(string $path): string {
    $clean = ltrim($path, '/');
    $publicFile = __DIR__ . '/../public/' . $clean;
    $version = file_exists($publicFile) ? (string)filemtime($publicFile) : '0';
    return url($clean) . '?v=' . $version;
}

function is_mobile_request(): bool {
    $ua = $_SERVER['HTTP_USER_AGENT'] ?? '';
    return $ua !== '' && (bool)preg_match('/Mobile|Android|iPhone|iPad|iPod|Opera Mini|IEMobile/i', $ua);
}

function redirect(string $path): void {
    header('Location: ' . url($path));
    exit;
}

function render(string $view, array $data = []): void {
    extract($data);
    $viewPath = __DIR__ . '/../views/' . $view . '.php';
    if (!file_exists($viewPath)) {
        http_response_code(404);
        echo 'Página não encontrada.';
        return;
    }
    require __DIR__ . '/../views/partials/header.php';
    require $viewPath;
    require __DIR__ . '/../views/partials/footer.php';
}
