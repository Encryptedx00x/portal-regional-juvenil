<?php
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/helpers.php';
require_once __DIR__ . '/permissions.php';

function auth_user(): ?array {
    return $_SESSION['user'] ?? null;
}

function auth_session_user_id(): ?int {
    $user = auth_user();
    if (!is_array($user) || !array_key_exists('id', $user)) {
        return null;
    }

    $userId = filter_var($user['id'], FILTER_VALIDATE_INT, [
        'options' => ['min_range' => 1],
    ]);

    return $userId === false ? null : (int)$userId;
}

function auth_session_user_is_active(array $user): bool {
    return (int)($user['active'] ?? 0) === 1
        && (($user['status'] ?? '') === 'active');
}

function auth_check(): bool {
    $userId = auth_session_user_id();
    if ($userId === null) {
        if (isset($_SESSION['user'])) {
            auth_logout();
        }
        return false;
    }

    $freshUser = load_user_session($userId);
    if (empty($freshUser) || !auth_session_user_is_active($freshUser)) {
        auth_logout();
        return false;
    }

    $_SESSION['user'] = $freshUser;
    return true;
}

/**
 * Attempt login. Returns:
 *   'success'  : login ok
 *   'pending'  : account awaiting approval
 *   'rejected' : account was rejected
 *   'invalid'  : wrong credentials or user not found
 */
function auth_login(string $email, string $password): string {
    $stmt = db()->prepare('SELECT * FROM users WHERE email = ? LIMIT 1');
    $stmt->execute([$email]);
    $user = $stmt->fetch();
    if (!$user) {
        return 'invalid';
    }
    if (!password_verify($password, $user['password_hash'])) {
        return 'invalid';
    }
    $status = $user['status'] ?? 'active';
    if ($status === 'pending') {
        return 'pending';
    }
    if ($status === 'rejected' || !$user['active']) {
        return 'rejected';
    }
    session_regenerate_id(true);
    // Load full session with role, permissions, chapters
    $_SESSION['user'] = load_user_session($user['id']);
    return 'success';
}

/**
 * Register a new user with pending status.
 */
function auth_register(array $data): bool {
    $pdo = db();
    $name = normalize_person_name($data['name'] ?? '');
    $stmt = $pdo->prepare('SELECT id FROM users WHERE email = ?');
    $stmt->execute([$data['email']]);
    if ($stmt->fetch()) {
        return false;
    }

    $hash = password_hash($data['password'], PASSWORD_DEFAULT);
    // Se é cavaleiro e o cargo "cavaleiro" existe, usa ele; senão, usa "membro"
    $memberRole = $pdo->query("SELECT id FROM roles WHERE slug = 'membro' LIMIT 1")->fetchColumn();
    if (!empty($data['is_knight'])) {
        $knightRole = $pdo->query("SELECT id FROM roles WHERE slug = 'cavaleiro' LIMIT 1")->fetchColumn();
        if ($knightRole) {
            $memberRole = $knightRole;
        }
    }

    $stmt = $pdo->prepare("INSERT INTO users (name, email, password_hash, role_id, degree_id, is_knight, knight_grade_id, priory_id, member_id, active, status, must_change_password, notify_email, created_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, 0, 'pending', 0, 1, NOW())");
    $stmt->execute([
        $name,
        $data['email'],
        $hash,
        $memberRole ?: null,
        $data['degree_id'] ?: null,
        $data['is_knight'] ? 1 : 0,
        $data['knight_grade_id'] ?: null,
        $data['priory_id'] ?: null,
        $data['member_id'] ?: null,
    ]);
    $userId = (int)$pdo->lastInsertId();

    // Save chapter associations
    if (!empty($data['chapters']) && is_array($data['chapters'])) {
        $stmt = $pdo->prepare('INSERT IGNORE INTO user_chapters (user_id, chapter_id) VALUES (?, ?)');
        foreach ($data['chapters'] as $chapterId) {
            $chapterId = (int)$chapterId;
            if ($chapterId > 0) {
                $stmt->execute([$userId, $chapterId]);
            }
        }
    }

    return true;
}

function auth_must_change_password(): bool {
    $user = auth_user();
    return $user && !empty($user['must_change_password']);
}

function auth_logout(): void {
    $_SESSION = [];
    if (ini_get('session.use_cookies')) {
        $params = session_get_cookie_params();
        setcookie(session_name(), '', time() - 42000, $params['path'], $params['domain'], $params['secure'], $params['httponly']);
    }
    session_destroy();
}

/**
 * Reload the current session data from database (after updates).
 */
function auth_reload_session(): bool {
    $userId = auth_session_user_id();
    if ($userId === null) {
        if (isset($_SESSION['user'])) {
            auth_logout();
        }
        return false;
    }

    $freshUser = load_user_session($userId);
    if (empty($freshUser) || !auth_session_user_is_active($freshUser)) {
        auth_logout();
        return false;
    }

    $_SESSION['user'] = $freshUser;
    return true;
}
