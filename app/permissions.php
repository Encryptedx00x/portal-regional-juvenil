<?php
/**
 * Centralized permissions module.
 * All permission checks go through this file.
 */
require_once __DIR__ . '/db.php';

/**
 * Load role, permissions, and chapters for a user into session.
 */
function load_user_session(int $userId): array {
    $pdo = db();

    // Load user
    $stmt = $pdo->prepare('SELECT * FROM users WHERE id = ?');
    $stmt->execute([$userId]);
    $user = $stmt->fetch();
    if (!$user) return [];

    unset($user['password_hash']);

    // Load role
    $role = null;
    if ($user['role_id']) {
        $stmt = $pdo->prepare('SELECT * FROM roles WHERE id = ?');
        $stmt->execute([$user['role_id']]);
        $role = $stmt->fetch();
    }
    $user['_role'] = $role;

    // Load permissions slugs
    $perms = [];
    if ($role) {
        $stmt = $pdo->prepare('
            SELECT p.slug FROM permissions p
            JOIN role_permissions rp ON rp.permission_id = p.id
            WHERE rp.role_id = ?
        ');
        $stmt->execute([$role['id']]);
        $perms = $stmt->fetchAll(PDO::FETCH_COLUMN);
    }
    $user['_permissions'] = $perms;

    // Load chapters
    $stmt = $pdo->prepare('
        SELECT c.* FROM chapters c
        JOIN user_chapters uc ON uc.chapter_id = c.id
        WHERE uc.user_id = ?
    ');
    $stmt->execute([$userId]);
    $user['_chapters'] = $stmt->fetchAll();
    $user['_chapter_ids'] = array_column($user['_chapters'], 'id');

    // Degree info
    if ($user['degree_id']) {
        $stmt = $pdo->prepare('SELECT * FROM degrees WHERE id = ?');
        $stmt->execute([$user['degree_id']]);
        $user['_degree'] = $stmt->fetch();
    } else {
        $user['_degree'] = null;
    }

    if ($user['knight_grade_id']) {
        $stmt = $pdo->prepare('SELECT * FROM knight_grades WHERE id = ?');
        $stmt->execute([$user['knight_grade_id']]);
        $user['_knight_grade'] = $stmt->fetch();
    } else {
        $user['_knight_grade'] = null;
    }

    return $user;
}

/**
 * Check if the current user has a specific permission.
 * Optionally scoped to a specific chapter/entity.
 */
function user_has_permission(string $permSlug, ?int $targetChapterId = null): bool {
    $user = $_SESSION['user'] ?? null;
    if (!$user) return false;

    $perms = $user['_permissions'] ?? [];
    if (!in_array($permSlug, $perms, true)) {
        return false;
    }

    // If no target chapter, permission is enough
    if ($targetChapterId === null) return true;

    // Check scope
    return user_scope_includes($targetChapterId);
}

/**
 * Resolve the chapter IDs that a user *manages* (not just is a member of).
 * Internal helper that returns array of int IDs.
 */
function _resolve_managed_ids(array $user): array {
    $role = $user['_role'] ?? null;
    if (!$role) return [];
    $scope = $role['scope_type'] ?? 'nenhum';

    if ($scope === 'global') {
        return array_column(db()->query('SELECT id FROM chapters')->fetchAll(), 'id');
    }

    if ($scope === 'regional') {
        // Prefer managed_chapter_id (explicit regional assignment)
        $managedId = (int)($user['managed_chapter_id'] ?? 0);
        if ($managedId > 0) {
            $regionIds = [$managedId];
        } else {
            // Fallback: find regional-type chapters in user_chapters
            $regionIds = [];
            foreach ($user['_chapters'] as $ch) {
                if ($ch['type'] === 'regional') $regionIds[] = (int)$ch['id'];
            }
        }
        if (empty($regionIds)) return [];
        $placeholders = implode(',', array_fill(0, count($regionIds), '?'));
        $stmt = db()->prepare("SELECT id FROM chapters WHERE region_id IN ($placeholders)");
        $stmt->execute($regionIds);
        $children = $stmt->fetchAll(PDO::FETCH_COLUMN);
        return array_merge(array_map('intval', $regionIds), array_map('intval', $children));
    }

    if ($scope === 'capitulo') {
        // managed_chapter_id = the ONE chapter this MC manages.
        // No fallback. If not set, the MC manages nothing until configured.
        $managedId = (int)($user['managed_chapter_id'] ?? 0);
        return $managedId > 0 ? [$managedId] : [];
    }

    if ($scope === 'priorado') {
        // priory_id = the priorado the ICC manages.
        // No fallback. Must be explicitly set.
        $prioryId = (int)($user['priory_id'] ?? 0);
        return $prioryId > 0 ? [$prioryId] : [];
    }

    return [];
}

/**
 * Check if the current user's scope includes a given chapter/entity.
 */
function user_scope_includes(?int $chapterId): bool {
    $user = $_SESSION['user'] ?? null;
    if (!$user) return false;

    $role = $user['_role'] ?? null;
    if (!$role) return false;

    $scope = $role['scope_type'] ?? 'nenhum';

    if ($scope === 'global') return true;
    if ($chapterId === null) return true;

    $managedIds = _resolve_managed_ids($user);
    return in_array($chapterId, $managedIds, false);
}

/**
 * Check if current user can manage another user (hierarchy + role_can_manage check).
 */
function user_can_manage_user(array $targetUser): bool {
    $currentUser = $_SESSION['user'] ?? null;
    if (!$currentUser) return false;

    $myRole = $currentUser['_role'] ?? null;
    if (!$myRole) return false;

    $myLevel = (int)($myRole['hierarchy_level'] ?? 100);
    $myRoleId = (int)$myRole['id'];

    // Get target's role level
    $targetRoleId = $targetUser['role_id'] ?? null;
    if (!$targetRoleId) return true; // No role = membro

    $stmt = db()->prepare('SELECT hierarchy_level FROM roles WHERE id = ?');
    $stmt->execute([$targetRoleId]);
    $targetLevel = (int)($stmt->fetchColumn() ?: 100);

    // Cannot manage users with higher authority (lower level number)
    if ($myLevel > $targetLevel) return false;

    // Check role_can_manage: if explicit entries exist for this role, use them
    $stmt = db()->prepare('SELECT COUNT(*) FROM role_can_manage WHERE role_id = ?');
    $stmt->execute([$myRoleId]);
    if ((int)$stmt->fetchColumn() > 0) {
        $stmt2 = db()->prepare('SELECT COUNT(*) FROM role_can_manage WHERE role_id = ? AND manageable_role_id = ?');
        $stmt2->execute([$myRoleId, $targetRoleId]);
        return (int)$stmt2->fetchColumn() > 0;
    }

    // Fall back to hierarchy level comparison
    return $myLevel <= $targetLevel;
}

/**
 * Get all chapter IDs the current user's scope covers (management, not membership).
 */
function user_managed_chapter_ids(): array {
    $user = $_SESSION['user'] ?? null;
    if (!$user) return [];
    return _resolve_managed_ids($user);
}

/**
 * Check if user has any admin-level permission (for admin panel access).
 */
function user_is_admin(): bool {
    $user = $_SESSION['user'] ?? null;
    if (!$user) return false;
    $role = $user['_role'] ?? null;
    if (!$role) return false;
    $scope = $role['scope_type'] ?? 'nenhum';
    return $scope !== 'nenhum';
}

/**
 * Get roles available for the current user to assign.
 * Uses role_can_manage table when configured; falls back to hierarchy_level.
 */
function assignable_roles(): array {
    $user = $_SESSION['user'] ?? null;
    if (!$user) return [];
    $myRole = $user['_role'] ?? null;
    if (!$myRole) return [];
    $myLevel = (int)($myRole['hierarchy_level'] ?? 100);
    $myRoleId = (int)$myRole['id'];

    // Check if explicit role_can_manage entries exist for this role
    $stmt = db()->prepare('SELECT manageable_role_id FROM role_can_manage WHERE role_id = ?');
    $stmt->execute([$myRoleId]);
    $manageableIds = $stmt->fetchAll(PDO::FETCH_COLUMN);

    if (!empty($manageableIds)) {
        $placeholders = implode(',', array_fill(0, count($manageableIds), '?'));
        $stmt = db()->prepare("SELECT * FROM roles WHERE id IN ($placeholders) ORDER BY hierarchy_level ASC");
        $stmt->execute($manageableIds);
        return $stmt->fetchAll();
    }

    // Fall back: any role with hierarchy_level >= mine
    $stmt = db()->prepare('SELECT * FROM roles WHERE hierarchy_level >= ? ORDER BY hierarchy_level ASC');
    $stmt->execute([$myLevel]);
    return $stmt->fetchAll();
}
