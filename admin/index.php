<?php
require_once __DIR__ . '/../app/config.php';
require_once __DIR__ . '/../app/helpers.php';
require_once __DIR__ . '/../app/auth.php';
require_once __DIR__ . '/../app/csrf.php';
require_once __DIR__ . '/../app/middleware.php';
require_once __DIR__ . '/../app/uploads.php';
require_once __DIR__ . '/../app/audit.php';
require_once __DIR__ . '/../app/notifications.php';

$config = require __DIR__ . '/../app/config.php';

session_name($config['session']['name']);
session_set_cookie_params([
    'httponly' => $config['session']['httponly'],
    'secure' => $config['session']['secure'],
    'samesite' => $config['session']['samesite'],
    'path' => '/',
]);
session_start();

require_login();

// Recarrega a sessão antes de qualquer autorização/admin POST para garantir dados atualizados
// (must_change_password, managed_chapter_id, cargo, permissões, etc.) e falhar fechado
// quando o usuário foi excluído, inativado ou ainda não está ativo.
if (!auth_reload_session()) {
    redirect('login');
}

require_password_changed();
require_admin();

// Ensure logo_path column exists (safe to run on every load, very fast)
try {
    db()->exec("ALTER TABLE chapters ADD COLUMN IF NOT EXISTS logo_path VARCHAR(255) DEFAULT NULL");
} catch (PDOException $e) { /* already exists or DB variant doesn't need it */ }

$currentUser = auth_user();
$section = $_GET['section'] ?? 'dashboard';
$message = null;
$error = null;
$tempPassword = null;

// Flash messages from PRG redirects
if (!empty($_SESSION['admin_flash_message'])) {
    $message = $_SESSION['admin_flash_message'];
    unset($_SESSION['admin_flash_message']);
}
if (!empty($_SESSION['admin_flash_error'])) {
    $error = $_SESSION['admin_flash_error'];
    unset($_SESSION['admin_flash_error']);
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && !verify_csrf()) {
    http_response_code(400);
    echo 'Token inválido.';
    exit;
}

// ── Cover photo handlers (scope-only, no gerenciar_capitulos required) ─────
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $coverAction = $_POST['action'] ?? '';

    if ($coverAction === 'upload_chapter_cover') {
        $coverId = (int)($_POST['chapter_id'] ?? 0);
        if (!$coverId || !user_scope_includes($coverId)) {
            $_SESSION['admin_flash_error'] = 'Sem permissão para editar esta instituição.';
            header('Location: ' . url('admin/index.php?section=covers'));
            exit;
        } elseif (empty($_FILES['cover']['name'])) {
            $_SESSION['admin_flash_error'] = 'Selecione uma imagem para enviar.';
            header('Location: ' . url('admin/index.php?section=covers'));
            exit;
        } else {
            $coversPath = $config['uploads']['covers_path'] ?? (__DIR__ . '/../public/uploads/covers');
            $upload = handle_upload(
                $_FILES['cover'],
                $coversPath,
                ['jpg', 'jpeg', 'png', 'webp'],
                ['image/jpeg', 'image/png', 'image/webp'],
                $config['uploads']['max_size']
            );
            if (!empty($upload['error'])) {
                $_SESSION['admin_flash_error'] = $upload['error'];
                header('Location: ' . url('admin/index.php?section=covers'));
                exit;
            } else {
                try {
                    // Remove old cover file if present
                    $oldRow = db()->prepare('SELECT logo_path FROM chapters WHERE id = ?');
                    $oldRow->execute([$coverId]);
                    $oldLogo = $oldRow->fetchColumn();
                    if ($oldLogo) {
                        $fullOld = __DIR__ . '/../public/' . ltrim($oldLogo, '/');
                        if (file_exists($fullOld)) @unlink($fullOld);
                    }
                    $relPath = 'uploads/covers/' . basename($upload['path']);
                    db()->prepare('UPDATE chapters SET logo_path = ? WHERE id = ?')->execute([$relPath, $coverId]);
                    audit_log('update', 'chapter', $coverId, ['action' => 'upload_cover']);
                    $_SESSION['admin_flash_message'] = 'Logo da instituição atualizado com sucesso.';
                } catch (PDOException $e) {
                    $_SESSION['admin_flash_error'] = 'Erro ao salvar no banco de dados: ' . $e->getMessage();
                }
                header('Location: ' . url('admin/index.php?section=covers'));
                exit;
            }
        }
    }

    if ($coverAction === 'remove_chapter_cover') {
        $coverId = (int)($_POST['chapter_id'] ?? 0);
        if (!$coverId || !user_scope_includes($coverId)) {
            $_SESSION['admin_flash_error'] = 'Sem permissão.';
            header('Location: ' . url('admin/index.php?section=covers'));
            exit;
        } else {
            try {
                $oldRow = db()->prepare('SELECT logo_path FROM chapters WHERE id = ?');
                $oldRow->execute([$coverId]);
                $oldLogo = $oldRow->fetchColumn();
                if ($oldLogo) {
                    $fullOld = __DIR__ . '/../public/' . ltrim($oldLogo, '/');
                    if (file_exists($fullOld)) @unlink($fullOld);
                }
                db()->prepare('UPDATE chapters SET logo_path = NULL WHERE id = ?')->execute([$coverId]);
                audit_log('update', 'chapter', $coverId, ['action' => 'remove_cover']);
                $_SESSION['admin_flash_message'] = 'Logo da instituição removido.';
            } catch (PDOException $e) {
                $_SESSION['admin_flash_error'] = 'Erro ao remover do banco de dados: ' . $e->getMessage();
            }
            header('Location: ' . url('admin/index.php?section=covers'));
            exit;
        }
    }
}

// Scope-filtered chapters
$managedChapterIds = user_managed_chapter_ids();
$chapters = db()->query("SELECT id, name, type FROM chapters ORDER BY type, number ASC")->fetchAll();
$chaptersDetail = db()->query("SELECT * FROM chapters ORDER BY type, number ASC")->fetchAll();
$myRole = $currentUser['_role'] ?? null;
$myScope = $myRole['scope_type'] ?? 'nenhum';
if ($myScope !== 'global') {
    $chapters = array_values(array_filter($chapters, fn($ch) => in_array((int)$ch['id'], $managedChapterIds)));
    $chaptersDetail = array_values(array_filter($chaptersDetail, fn($ch) => in_array((int)$ch['id'], $managedChapterIds)));
}

// ── Leadership term handlers (scope-only, transactional) ────────────────
$leadershipAction = $_POST['action'] ?? '';
if ($_SERVER['REQUEST_METHOD'] === 'POST' && in_array($leadershipAction, ['save_leadership_term', 'delete_leadership_term'], true)) {
    $leadershipRedirect = function (?string $success, ?string $failure = null): void {
        if ($success !== null && $success !== '') {
            $_SESSION['admin_flash_message'] = $success;
        }
        if ($failure !== null && $failure !== '') {
            $_SESSION['admin_flash_error'] = $failure;
        }
        header('Location: ' . url('admin/index.php?section=leadership'));
        exit;
    };

    $leadershipCollapse = function (string $value): string {
        $collapsed = preg_replace('/[\p{Z}\s]+/u', ' ', $value);
        if ($collapsed === null) {
            $collapsed = preg_replace('/\s+/', ' ', $value) ?? $value;
        }
        return trim($collapsed);
    };

    $leadershipLength = function (string $value): int {
        return function_exists('mb_strlen') ? mb_strlen($value, 'UTF-8') : strlen($value);
    };

    $parseLeadershipInt = function ($value, string $fieldLabel, int $min, int $max, array &$errors, int $default = 0) {
        if (is_array($value)) {
            $errors[] = $fieldLabel . ' inválido.';
            return $default;
        }
        $raw = trim((string)$value);
        if ($raw === '') {
            return $default;
        }
        $parsed = filter_var($raw, FILTER_VALIDATE_INT);
        if ($parsed === false || $parsed < $min || $parsed > $max) {
            $errors[] = $fieldLabel . ' inválido.';
            return $default;
        }
        return (int)$parsed;
    };

    $parseLeadershipDate = function ($value, string $fieldLabel, array &$errors): ?string {
        if (is_array($value)) {
            $errors[] = $fieldLabel . ' inválida.';
            return null;
        }
        $raw = trim((string)$value);
        if ($raw === '') {
            return null;
        }
        $date = DateTime::createFromFormat('!Y-m-d', $raw);
        $dateErrors = DateTime::getLastErrors();
        $hasDateErrors = is_array($dateErrors) && ((int)$dateErrors['warning_count'] > 0 || (int)$dateErrors['error_count'] > 0);
        if (!$date || $hasDateErrors || $date->format('Y-m-d') !== $raw) {
            $errors[] = $fieldLabel . ' deve usar o formato AAAA-MM-DD.';
            return null;
        }
        return $date->format('Y-m-d');
    };

    if ($leadershipAction === 'save_leadership_term') {
        $errors = [];
        $termId = $parseLeadershipInt($_POST['term_id'] ?? 0, 'Gestão', 0, PHP_INT_MAX, $errors, 0);
        $chapterId = $parseLeadershipInt($_POST['chapter_id'] ?? 0, 'Instituição', 1, PHP_INT_MAX, $errors, 0);
        $label = $leadershipCollapse((string)($_POST['label'] ?? ''));
        $startDate = $parseLeadershipDate($_POST['start_date'] ?? '', 'Data inicial', $errors);
        $endDate = $parseLeadershipDate($_POST['end_date'] ?? '', 'Data final', $errors);
        $notes = trim((string)($_POST['notes'] ?? ''));
        $isVisible = !empty($_POST['is_visible']) ? 1 : 0;
        $sortOrder = $parseLeadershipInt($_POST['sort_order'] ?? 0, 'Ordem da gestão', -100000, 100000, $errors, 0);

        if ($label === '') {
            $errors[] = 'Informe o rótulo/mandato da gestão.';
        } elseif ($leadershipLength($label) > 50) {
            $errors[] = 'O rótulo/mandato deve ter no máximo 50 caracteres.';
        }
        if ($leadershipLength($notes) > 5000) {
            $errors[] = 'As observações devem ter no máximo 5000 caracteres.';
        }
        if ($startDate !== null && $endDate !== null && $endDate < $startDate) {
            $errors[] = 'A data final não pode ser anterior à data inicial.';
        }

        $officerRoleTitles = $_POST['officer_role_title'] ?? [];
        $officerPersonNames = $_POST['officer_person_name'] ?? [];
        $officerOrderIndexes = $_POST['officer_order_index'] ?? [];
        if (!is_array($officerRoleTitles) || !is_array($officerPersonNames) || !is_array($officerOrderIndexes)) {
            $errors[] = 'A lista de oficiais está malformada.';
            $officerRoleTitles = [];
            $officerPersonNames = [];
            $officerOrderIndexes = [];
        }
        if (count($officerRoleTitles) !== count($officerPersonNames) || count($officerRoleTitles) !== count($officerOrderIndexes)) {
            $errors[] = 'A lista de oficiais está desalinhada.';
            $officerRoleTitles = [];
            $officerPersonNames = [];
            $officerOrderIndexes = [];
        }

        $officers = [];
        foreach ($officerRoleTitles as $index => $rawRoleTitle) {
            $roleTitle = $leadershipCollapse((string)$rawRoleTitle);
            $personName = normalize_person_name((string)($officerPersonNames[$index] ?? ''));
            $orderRaw = $officerOrderIndexes[$index] ?? '';
            if ($roleTitle === '' && $personName === '') {
                continue;
            }
            if ($roleTitle === '' || $personName === '') {
                $errors[] = 'Cada oficial precisa ter cargo e nome preenchidos.';
                continue;
            }
            if ($leadershipLength($roleTitle) > 100) {
                $errors[] = 'O cargo do oficial deve ter no máximo 100 caracteres.';
                continue;
            }
            if ($leadershipLength($personName) > 120) {
                $errors[] = 'O nome do oficial deve ter no máximo 120 caracteres.';
                continue;
            }
            $orderIndex = $parseLeadershipInt($orderRaw, 'Ordem do oficial', 0, 10000, $errors, $index + 1);
            $officers[] = [
                'role_title' => $roleTitle,
                'person_name' => $personName,
                'order_index' => $orderIndex,
            ];
        }

        $existingLeadershipTerm = null;
        if (!$errors && $termId > 0) {
            $stmt = db()->prepare('SELECT * FROM leadership_terms WHERE id = ?');
            $stmt->execute([$termId]);
            $existingLeadershipTerm = $stmt->fetch();
            if (!$existingLeadershipTerm) {
                $errors[] = 'Gestão/diretoria não encontrada.';
            } elseif (!user_scope_includes((int)$existingLeadershipTerm['chapter_id'])) {
                $errors[] = 'Sem permissão para editar esta gestão/diretoria.';
            }
        }

        if (!$errors) {
            $stmt = db()->prepare("SELECT id, type FROM chapters WHERE id = ? AND type IN ('chapter', 'regional', 'priorado')");
            $stmt->execute([$chapterId]);
            $targetInstitution = $stmt->fetch();
            if (!$targetInstitution) {
                $errors[] = 'Instituição inválida para gestão/diretoria.';
            } elseif (!user_scope_includes((int)$targetInstitution['id'])) {
                $errors[] = 'Sem permissão para salvar gestão/diretoria nesta instituição.';
            }
        }

        if ($errors) {
            $leadershipRedirect(null, implode(' ', array_unique($errors)));
        }

        $pdo = db();
        $isUpdate = $termId > 0;
        try {
            $pdo->beginTransaction();
            if ($isUpdate) {
                $stmt = $pdo->prepare('UPDATE leadership_terms SET chapter_id = ?, label = ?, start_date = ?, end_date = ?, notes = ?, is_visible = ?, sort_order = ? WHERE id = ?');
                $stmt->execute([$chapterId, $label, $startDate, $endDate, $notes !== '' ? $notes : null, $isVisible, $sortOrder, $termId]);
            } else {
                $stmt = $pdo->prepare('INSERT INTO leadership_terms (chapter_id, label, start_date, end_date, notes, is_visible, sort_order) VALUES (?, ?, ?, ?, ?, ?, ?)');
                $stmt->execute([$chapterId, $label, $startDate, $endDate, $notes !== '' ? $notes : null, $isVisible, $sortOrder]);
                $termId = (int)$pdo->lastInsertId();
            }

            $stmt = $pdo->prepare('DELETE FROM term_officers WHERE term_id = ?');
            $stmt->execute([$termId]);

            $officerStmt = $pdo->prepare('INSERT INTO term_officers (term_id, role_title, person_name, order_index) VALUES (?, ?, ?, ?)');
            foreach ($officers as $officer) {
                $officerStmt->execute([$termId, $officer['role_title'], $officer['person_name'], $officer['order_index']]);
            }

            $auditDetails = [
                'chapter_id' => $chapterId,
                'label' => $label,
                'is_visible' => $isVisible,
                'sort_order' => $sortOrder,
                'officer_count' => count($officers),
            ];
            if ($isUpdate) {
                audit_log('update', 'leadership_term', $termId, $auditDetails);
            } else {
                audit_log('create', 'leadership_term', $termId, $auditDetails);
            }

            $pdo->commit();
            $leadershipRedirect($isUpdate ? 'Gestão/diretoria atualizada com sucesso.' : 'Gestão/diretoria criada com sucesso.');
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            $leadershipRedirect(null, 'Erro ao salvar gestão/diretoria. Nenhuma alteração foi aplicada.');
        }
    }

    if ($leadershipAction === 'delete_leadership_term') {
        $errors = [];
        $termId = $parseLeadershipInt($_POST['term_id'] ?? 0, 'Gestão', 1, PHP_INT_MAX, $errors, 0);
        $existingStmt = db()->prepare('SELECT * FROM leadership_terms WHERE id = ?');
        $existingStmt->execute([$termId]);
        $existingLeadershipTerm = $existingStmt->fetch();
        if (!$existingLeadershipTerm) {
            $errors[] = 'Gestão/diretoria não encontrada.';
        } elseif (!user_scope_includes((int)$existingLeadershipTerm['chapter_id'])) {
            $errors[] = 'Sem permissão para excluir esta gestão/diretoria.';
        }

        if ($errors) {
            $leadershipRedirect(null, implode(' ', array_unique($errors)));
        }

        $pdo = db();
        try {
            $pdo->beginTransaction();
            $countStmt = $pdo->prepare('SELECT COUNT(*) FROM term_officers WHERE term_id = ?');
            $countStmt->execute([$termId]);
            $officerCount = (int)$countStmt->fetchColumn();

            $deleteOfficersStmt = $pdo->prepare('DELETE FROM term_officers WHERE term_id = ?');
            $deleteOfficersStmt->execute([$termId]);

            $deleteTermStmt = $pdo->prepare('DELETE FROM leadership_terms WHERE id = ?');
            $deleteTermStmt->execute([$termId]);
            if ($deleteTermStmt->rowCount() !== 1) {
                throw new RuntimeException('Leadership term delete affected an unexpected number of rows.');
            }

            audit_log('delete', 'leadership_term', $termId, [
                'chapter_id' => (int)$existingLeadershipTerm['chapter_id'],
                'label' => (string)$existingLeadershipTerm['label'],
                'is_visible' => (int)$existingLeadershipTerm['is_visible'],
                'sort_order' => (int)$existingLeadershipTerm['sort_order'],
                'officer_count' => $officerCount,
            ]);

            $pdo->commit();
            $leadershipRedirect('Gestão/diretoria excluída com sucesso.');
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            $leadershipRedirect(null, 'Erro ao excluir gestão/diretoria. Nenhuma alteração foi aplicada.');
        }
    }
}
// ── End leadership term handlers ────────────────────────────────────────

if ($section === 'users') {
    require_permission('aprovar_usuarios');

    $pendingManagedChapterIds = user_managed_chapter_ids();

    $parseUserAdminPositiveInt = function ($value, string $fieldLabel, array &$errors, bool $required = false): ?int {
        if (is_array($value)) {
            $errors[] = $fieldLabel . ' inválido.';
            return null;
        }
        $raw = trim((string)$value);
        if ($raw === '') {
            if ($required) {
                $errors[] = $fieldLabel . ' obrigatório.';
            }
            return null;
        }
        $parsed = filter_var($raw, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        if ($parsed === false) {
            $errors[] = $fieldLabel . ' inválido.';
            return null;
        }
        return (int)$parsed;
    };

    $parseUserAdminPositiveIntList = function ($value, string $fieldLabel, array &$errors): array {
        if ($value === null || $value === '') {
            return [];
        }
        if (!is_array($value)) {
            $errors[] = $fieldLabel . ' inválida.';
            return [];
        }
        $ids = [];
        foreach ($value as $rawValue) {
            if (is_array($rawValue)) {
                $errors[] = $fieldLabel . ' inválida.';
                continue;
            }
            $raw = trim((string)$rawValue);
            if ($raw === '') {
                continue;
            }
            $parsed = filter_var($raw, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
            if ($parsed === false) {
                $errors[] = $fieldLabel . ' inválida.';
                continue;
            }
            $ids[] = (int)$parsed;
        }
        $ids = array_values(array_unique($ids));
        sort($ids);
        return $ids;
    };

    $loadUserAdminTarget = function (int $userId, bool $forUpdate = false): ?array {
        $sql = 'SELECT u.*, r.slug AS target_role_slug, r.name AS target_role_name, r.hierarchy_level AS target_role_hierarchy_level FROM users u LEFT JOIN roles r ON r.id = u.role_id WHERE u.id = ?';
        if ($forUpdate) {
            $sql .= ' FOR UPDATE';
        }
        $stmt = db()->prepare($sql);
        $stmt->execute([$userId]);
        $target = $stmt->fetch();
        return $target ?: null;
    };

    $collectUserAdminTargetInstitutionIds = function (array $targetData): array {
        $institutionIds = [];
        foreach (['managed_chapter_id', 'priory_id'] as $field) {
            $fieldId = (int)($targetData[$field] ?? 0);
            if ($fieldId > 0) {
                $institutionIds[] = $fieldId;
            }
        }
        $targetUserId = (int)($targetData['id'] ?? 0);
        if ($targetUserId > 0) {
            $stmt = db()->prepare('SELECT chapter_id FROM user_chapters WHERE user_id = ?');
            $stmt->execute([$targetUserId]);
            foreach ($stmt->fetchAll(PDO::FETCH_COLUMN) as $chapterId) {
                $chapterId = (int)$chapterId;
                if ($chapterId > 0) {
                    $institutionIds[] = $chapterId;
                }
            }
        }
        $institutionIds = array_values(array_unique(array_filter(array_map('intval', $institutionIds), fn($id) => $id > 0)));
        sort($institutionIds);
        return $institutionIds;
    };

    $userAdminSensitiveTargetAllowed = function (array $targetData, array $targetInstitutionIds, string $operationLabel, array &$errors) use ($myScope, $managedChapterIds): bool {
        if (!user_can_manage_user($targetData)) {
            $errors[] = 'Sem permissão para ' . $operationLabel . ' este usuário (hierarquia insuficiente).';
            return false;
        }
        if ($myScope === 'global') {
            return true;
        }
        if (empty($targetInstitutionIds)) {
            $errors[] = 'Usuários sem instituição vinculada só podem ter ' . $operationLabel . ' por administradores globais.';
            return false;
        }
        $managedIds = array_values(array_unique(array_map('intval', $managedChapterIds)));
        $outOfScope = array_values(array_diff(array_map('intval', $targetInstitutionIds), $managedIds));
        if (!empty($outOfScope)) {
            $errors[] = 'Sem permissão para ' . $operationLabel . ' usuário fora do seu escopo de instituições.';
            return false;
        }
        return true;
    };

    $userAdminCanRenderResetPassword = function (array $targetData, ?array $targetInstitutionIds = null) use ($collectUserAdminTargetInstitutionIds, $userAdminSensitiveTargetAllowed, $currentUser): bool {
        if (!user_has_permission('resetar_senhas')) {
            return false;
        }
        if ((int)($targetData['id'] ?? 0) === (int)($currentUser['id'] ?? 0)) {
            return false;
        }
        if (($targetData['status'] ?? 'active') === 'pending') {
            return false;
        }
        $resetRenderErrors = [];
        $institutionIds = $targetInstitutionIds ?? $collectUserAdminTargetInstitutionIds($targetData);
        return $userAdminSensitiveTargetAllowed($targetData, $institutionIds, 'resetar senha de', $resetRenderErrors);
    };

    $userAdminCanRenderDeleteUser = function (array $targetData, ?array $targetInstitutionIds = null) use ($collectUserAdminTargetInstitutionIds, $userAdminSensitiveTargetAllowed, $currentUser): bool {
        if (!user_has_permission('editar_usuarios')) {
            return false;
        }
        if ((int)($targetData['id'] ?? 0) === (int)($currentUser['id'] ?? 0)) {
            return false;
        }
        if (($targetData['status'] ?? 'active') === 'pending') {
            return false;
        }
        $deleteRenderErrors = [];
        $institutionIds = $targetInstitutionIds ?? $collectUserAdminTargetInstitutionIds($targetData);
        return $userAdminSensitiveTargetAllowed($targetData, $institutionIds, 'excluir', $deleteRenderErrors);
    };

    $userAdminSelectedInstitutionsAllowed = function (array $selectedInstitutionIds, string $operationLabel, array &$errors) use ($myScope, $managedChapterIds): bool {
        $selectedInstitutionIds = array_values(array_unique(array_filter(array_map('intval', $selectedInstitutionIds), fn($id) => $id > 0)));
        sort($selectedInstitutionIds);
        if ($myScope === 'global' || empty($selectedInstitutionIds)) {
            return true;
        }
        $managedIds = array_values(array_unique(array_map('intval', $managedChapterIds)));
        $outOfScope = array_values(array_diff($selectedInstitutionIds, $managedIds));
        if (!empty($outOfScope)) {
            $errors[] = 'Só é permitido ' . $operationLabel . ' instituições dentro do seu escopo administrativo.';
            return false;
        }
        return true;
    };

    $userAdminCanRenderActiveUserMutation = function (array $targetData, ?array $targetInstitutionIds = null) use ($collectUserAdminTargetInstitutionIds, $userAdminSensitiveTargetAllowed, $currentUser): bool {
        if (!user_has_permission('editar_usuarios')) {
            return false;
        }
        if ((int)($targetData['id'] ?? 0) === (int)($currentUser['id'] ?? 0)) {
            return false;
        }
        if (($targetData['status'] ?? 'active') === 'pending') {
            return false;
        }
        $mutationRenderErrors = [];
        $institutionIds = $targetInstitutionIds ?? $collectUserAdminTargetInstitutionIds($targetData);
        return $userAdminSensitiveTargetAllowed($targetData, $institutionIds, 'editar', $mutationRenderErrors);
    };

    $loadAuthorizedActiveUserAdminMutation = function ($rawUserId, string $operationLabel, array &$errors, bool $forUpdate = false) use ($parseUserAdminPositiveInt, $loadUserAdminTarget, $collectUserAdminTargetInstitutionIds, $userAdminSensitiveTargetAllowed, $currentUser): ?array {
        if (!user_has_permission('editar_usuarios')) {
            $errors[] = 'Sem permissão para editar usuários.';
        }
        $userId = $parseUserAdminPositiveInt($rawUserId, 'Usuário', $errors, true);
        if ($userId === null) {
            return null;
        }

        $targetData = $forUpdate ? $loadUserAdminTarget($userId, true) : $loadUserAdminTarget($userId, false);
        if (!$targetData) {
            $errors[] = 'Usuário não encontrado.';
            return null;
        }
        if (($targetData['status'] ?? 'active') === 'pending') {
            $errors[] = 'Cadastros pendentes devem ser revisados somente pelo fluxo de aprovação pendente.';
        }
        if ((int)($targetData['id'] ?? 0) === (int)($currentUser['id'] ?? 0)) {
            $errors[] = 'Não é permitido alterar o próprio usuário logado por este fluxo.';
        }
        $targetInstitutionIds = $collectUserAdminTargetInstitutionIds($targetData);
        $userAdminSensitiveTargetAllowed($targetData, $targetInstitutionIds, $operationLabel, $errors);

        if (!empty($errors)) {
            return null;
        }
        return [
            'user_id' => $userId,
            'target' => $targetData,
            'institution_ids' => $targetInstitutionIds,
        ];
    };

    $loadUserAdminDeleteDependencyCounts = function (array $userIds): array {
        $userIds = array_values(array_unique(array_filter(array_map('intval', $userIds), fn($id) => $id > 0)));
        if (empty($userIds)) {
            return [];
        }

        $emptyDeleteDependencyCounts = [
            'event_rsvp_count' => 0,
            'notifications_count' => 0,
            'user_chapters_count' => 0,
            'content_author_count' => 0,
            'audit_reference_count' => 0,
            'counts_available' => true,
        ];
        $countsByUser = [];
        foreach ($userIds as $userId) {
            $countsByUser[$userId] = $emptyDeleteDependencyCounts;
        }

        $placeholders = implode(',', array_fill(0, count($userIds), '?'));
        try {
            $groupedCountQueries = [
                'event_rsvp_count' => "SELECT user_id, COUNT(*) AS total FROM event_rsvp WHERE user_id IN ($placeholders) GROUP BY user_id",
                'notifications_count' => "SELECT user_id, COUNT(*) AS total FROM notifications WHERE user_id IN ($placeholders) GROUP BY user_id",
                'user_chapters_count' => "SELECT user_id, COUNT(*) AS total FROM user_chapters WHERE user_id IN ($placeholders) GROUP BY user_id",
                'audit_reference_count' => "SELECT user_id, COUNT(*) AS total FROM audit_log WHERE user_id IN ($placeholders) GROUP BY user_id",
            ];
            foreach ($groupedCountQueries as $countKey => $sql) {
                $stmt = db()->prepare($sql);
                $stmt->execute($userIds);
                foreach ($stmt->fetchAll() as $row) {
                    $rowUserId = (int)($row['user_id'] ?? 0);
                    if (isset($countsByUser[$rowUserId])) {
                        $countsByUser[$rowUserId][$countKey] = (int)($row['total'] ?? 0);
                    }
                }
            }

            $contentAuthorCountSql = "
                SELECT user_id, SUM(total) AS total
                FROM (
                    SELECT author_id AS user_id, COUNT(*) AS total FROM news_posts WHERE author_id IN ($placeholders) GROUP BY author_id
                    UNION ALL
                    SELECT created_by AS user_id, COUNT(*) AS total FROM albums WHERE created_by IN ($placeholders) GROUP BY created_by
                    UNION ALL
                    SELECT uploaded_by AS user_id, COUNT(*) AS total FROM photos WHERE uploaded_by IN ($placeholders) GROUP BY uploaded_by
                    UNION ALL
                    SELECT created_by AS user_id, COUNT(*) AS total FROM events WHERE created_by IN ($placeholders) GROUP BY created_by
                    UNION ALL
                    SELECT uploaded_by AS user_id, COUNT(*) AS total FROM documents WHERE uploaded_by IN ($placeholders) GROUP BY uploaded_by
                ) AS content_author_counts
                GROUP BY user_id
            ";
            $contentStmt = db()->prepare($contentAuthorCountSql);
            $contentStmt->execute(array_merge($userIds, $userIds, $userIds, $userIds, $userIds));
            foreach ($contentStmt->fetchAll() as $row) {
                $rowUserId = (int)($row['user_id'] ?? 0);
                if (isset($countsByUser[$rowUserId])) {
                    $countsByUser[$rowUserId]['content_author_count'] = (int)($row['total'] ?? 0);
                }
            }
        } catch (Throwable $e) {
            error_log('admin_user_delete_dependency_counts_failed');
            foreach ($countsByUser as &$counts) {
                $counts = $emptyDeleteDependencyCounts;
                $counts['counts_available'] = false;
            }
            unset($counts);
        }

        return $countsByUser;
    };

    $pendingValueLength = function (string $value): int {
        return function_exists('mb_strlen') ? mb_strlen($value, 'UTF-8') : strlen($value);
    };

    $parsePendingPositiveInt = function ($value, string $fieldLabel, array &$errors, bool $required = false): ?int {
        if (is_array($value)) {
            $errors[] = $fieldLabel . ' inválido.';
            return null;
        }
        $raw = trim((string)$value);
        if ($raw === '') {
            if ($required) {
                $errors[] = $fieldLabel . ' obrigatório.';
            }
            return null;
        }
        $parsed = filter_var($raw, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        if ($parsed === false) {
            $errors[] = $fieldLabel . ' inválido.';
            return null;
        }
        return (int)$parsed;
    };

    $parsePendingChapterIds = function ($value, array &$errors): array {
        if ($value === null || $value === '') {
            return [];
        }
        if (!is_array($value)) {
            $errors[] = 'Lista de capítulos inválida.';
            return [];
        }
        $chapterIds = [];
        foreach ($value as $rawChapterId) {
            if (is_array($rawChapterId)) {
                $errors[] = 'Lista de capítulos inválida.';
                continue;
            }
            $raw = trim((string)$rawChapterId);
            if ($raw === '') {
                continue;
            }
            $parsed = filter_var($raw, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
            if ($parsed === false) {
                $errors[] = 'Capítulo inválido.';
                continue;
            }
            $chapterIds[] = (int)$parsed;
        }
        return array_values(array_unique($chapterIds));
    };

    $loadPendingUser = function (int $userId, bool $forUpdate = false): ?array {
        $sql = "SELECT * FROM users WHERE id = ? AND status = 'pending'";
        if ($forUpdate) {
            $sql .= ' FOR UPDATE';
        }
        $stmt = db()->prepare($sql);
        $stmt->execute([$userId]);
        $user = $stmt->fetch();
        return $user ?: null;
    };

    $loadPendingChapterIds = function (int $userId): array {
        $stmt = db()->prepare('SELECT chapter_id FROM user_chapters WHERE user_id = ?');
        $stmt->execute([$userId]);
        return array_map('intval', $stmt->fetchAll(PDO::FETCH_COLUMN));
    };

    $pendingScopeAllowsChapters = function (array $chapterIds, string $operationLabel, array &$errors) use ($myScope, $pendingManagedChapterIds): bool {
        if ($myScope === 'global') {
            return true;
        }
        if (empty($chapterIds)) {
            $errors[] = 'Cadastros pendentes sem capítulo só podem ser ' . $operationLabel . ' por administradores globais ou após selecionar um capítulo gerenciado.';
            return false;
        }
        $managedIds = array_map('intval', $pendingManagedChapterIds);
        $outOfScope = array_values(array_diff(array_map('intval', $chapterIds), $managedIds));
        if (!empty($outOfScope)) {
            $errors[] = 'Sem permissão para ' . $operationLabel . ' cadastro com capítulo fora do seu escopo.';
            return false;
        }
        return true;
    };

    $validatePendingUserPayload = function (array $targetData, bool $approve) use ($parsePendingPositiveInt, $parsePendingChapterIds, $pendingValueLength, $loadPendingChapterIds, $pendingScopeAllowsChapters, $myScope): array {
        $errors = [];
        $userId = (int)$targetData['id'];

        $rawName = $_POST['name'] ?? '';
        if (is_array($rawName)) {
            $errors[] = 'Nome inválido.';
            $rawName = '';
        }
        $name = normalize_person_name((string)$rawName);
        if ($name === '') {
            $errors[] = 'Preencha o nome do cadastro pendente.';
        } elseif ($pendingValueLength($name) > 120) {
            $errors[] = 'O nome deve ter no máximo 120 caracteres.';
        }

        $rawEmail = $_POST['email'] ?? '';
        if (is_array($rawEmail)) {
            $errors[] = 'Email inválido.';
            $rawEmail = '';
        }
        $rawEmail = trim((string)$rawEmail);
        $email = filter_var($rawEmail, FILTER_VALIDATE_EMAIL);
        if ($email === false) {
            $errors[] = 'Informe um email válido.';
            $email = '';
        } elseif ($pendingValueLength($email) > 190) {
            $errors[] = 'O email deve ter no máximo 190 caracteres.';
        }

        $rawMemberId = $_POST['member_id'] ?? '';
        if (is_array($rawMemberId)) {
            $errors[] = 'ID de membro inválido.';
            $rawMemberId = '';
        }
        $memberId = trim((string)$rawMemberId);
        if ($memberId === '') {
            $errors[] = 'Informe o ID de membro.';
        } elseif ($pendingValueLength($memberId) > 50) {
            $errors[] = 'O ID de membro deve ter no máximo 50 caracteres.';
        }

        $degreeId = $parsePendingPositiveInt($_POST['degree_id'] ?? null, 'Grau', $errors, true);
        $rawIsKnight = $_POST['is_knight'] ?? null;
        if (is_array($rawIsKnight)) {
            $errors[] = 'Campo cavaleiro inválido.';
            $rawIsKnight = null;
        }
        $isKnight = !empty($rawIsKnight) ? 1 : 0;
        $knightGradeId = $parsePendingPositiveInt($_POST['knight_grade_id'] ?? null, 'Grau de cavaleiro', $errors, false);
        $prioryId = $parsePendingPositiveInt($_POST['priory_id'] ?? null, 'Priorado', $errors, false);
        $chapterIds = $parsePendingChapterIds($_POST['user_chapters'] ?? [], $errors);

        if ($email !== '') {
            $duplicateStmt = db()->prepare('SELECT id FROM users WHERE email = ? AND id <> ? LIMIT 1');
            $duplicateStmt->execute([$email, $userId]);
            if ($duplicateStmt->fetchColumn()) {
                $errors[] = 'Já existe outro usuário com este email.';
            }
        }

        $degreeAllowsKnight = false;
        if ($degreeId !== null) {
            $degreeStmt = db()->prepare('SELECT id, has_knight_option FROM degrees WHERE id = ?');
            $degreeStmt->execute([$degreeId]);
            $degree = $degreeStmt->fetch();
            if (!$degree) {
                $errors[] = 'Grau inválido.';
            } else {
                $degreeAllowsKnight = (int)$degree['has_knight_option'] === 1;
            }
        }

        if ($isKnight && !$degreeAllowsKnight) {
            $errors[] = 'O grau selecionado não permite cadastro como cavaleiro.';
        }
        if (!$isKnight) {
            $knightGradeId = null;
            $prioryId = null;
        }
        if ($isKnight && $knightGradeId !== null) {
            $knightStmt = db()->prepare('SELECT id FROM knight_grades WHERE id = ?');
            $knightStmt->execute([$knightGradeId]);
            if (!$knightStmt->fetchColumn()) {
                $errors[] = 'Grau de cavaleiro inválido.';
            }
        }
        if ($isKnight && $prioryId !== null) {
            $prioryStmt = db()->prepare("SELECT id FROM chapters WHERE id = ? AND type = 'priorado'");
            $prioryStmt->execute([$prioryId]);
            if (!$prioryStmt->fetchColumn()) {
                $errors[] = 'Priorado inválido.';
            }
        }

        if (!empty($chapterIds)) {
            $placeholders = implode(',', array_fill(0, count($chapterIds), '?'));
            $chapterStmt = db()->prepare("SELECT id FROM chapters WHERE id IN ($placeholders) AND type = 'chapter'");
            $chapterStmt->execute($chapterIds);
            $validChapterIds = array_map('intval', $chapterStmt->fetchAll(PDO::FETCH_COLUMN));
            $missingChapterIds = array_values(array_diff($chapterIds, $validChapterIds));
            if (!empty($missingChapterIds)) {
                $errors[] = 'Selecione apenas capítulos válidos.';
            }
        }

        if (!user_can_manage_user($targetData)) {
            $errors[] = 'Sem permissão para revisar este cadastro (hierarquia insuficiente).';
        }

        $existingChapterIds = $loadPendingChapterIds($userId);
        if ($myScope !== 'global' && !empty($existingChapterIds)) {
            $pendingScopeAllowsChapters($existingChapterIds, 'acessar', $errors);
        }
        if ($myScope !== 'global') {
            $pendingScopeAllowsChapters($chapterIds, $approve ? 'aprovar' : 'salvar', $errors);
        }

        return [
            'errors' => array_values(array_unique($errors)),
            'name' => $name,
            'email' => $email,
            'member_id' => $memberId,
            'degree_id' => $degreeId,
            'is_knight' => $isKnight,
            'knight_grade_id' => $knightGradeId,
            'priory_id' => $prioryId,
            'chapter_ids' => $chapterIds,
        ];
    };

    $pendingAuditDetails = function (string $pendingAction, array $payload, string $status): array {
        return [
            'pending_action' => $pendingAction,
            'status' => $status,
            'degree_id' => $payload['degree_id'],
            'is_knight' => $payload['is_knight'],
            'chapter_count' => count($payload['chapter_ids']),
            'has_priory' => $payload['priory_id'] !== null ? 1 : 0,
            'has_knight_grade' => $payload['knight_grade_id'] !== null ? 1 : 0,
        ];
    };

    $handlePendingUserReview = function (bool $approve) use (&$message, &$error, $parsePendingPositiveInt, $loadPendingUser, $validatePendingUserPayload, $pendingAuditDetails): void {
        $errors = [];
        $userId = $parsePendingPositiveInt($_POST['user_id'] ?? null, 'Cadastro', $errors, true);
        $targetData = null;
        if ($userId !== null) {
            $targetData = $loadPendingUser($userId, false);
            if (!$targetData) {
                $errors[] = 'Cadastro pendente não encontrado ou já processado.';
            }
        }
        $payload = null;
        if (empty($errors) && $targetData) {
            $payload = $validatePendingUserPayload($targetData, $approve);
            $errors = array_merge($errors, $payload['errors']);
        }
        if (!empty($errors)) {
            $error = implode(' ', array_values(array_unique($errors)));
            return;
        }

        $pdo = db();
        $status = $approve ? 'active' : 'pending';
        $active = $approve ? 1 : 0;
        try {
            $pdo->beginTransaction();
            $lockedTarget = $loadPendingUser($userId, true);
            if (!$lockedTarget) {
                throw new RuntimeException('Pending user changed status before write.');
            }

            $stmt = $pdo->prepare('UPDATE users SET name = ?, email = ?, member_id = ?, degree_id = ?, is_knight = ?, knight_grade_id = ?, priory_id = ?, active = ?, status = ? WHERE id = ?');
            $stmt->execute([
                $payload['name'],
                $payload['email'],
                $payload['member_id'],
                $payload['degree_id'],
                $payload['is_knight'],
                $payload['knight_grade_id'],
                $payload['priory_id'],
                $active,
                $status,
                $userId,
            ]);

            $deleteChapters = $pdo->prepare('DELETE FROM user_chapters WHERE user_id = ?');
            $deleteChapters->execute([$userId]);
            $chapterStmt = $pdo->prepare('INSERT IGNORE INTO user_chapters (user_id, chapter_id) VALUES (?, ?)');
            foreach ($payload['chapter_ids'] as $chapterId) {
                $chapterStmt->execute([$userId, $chapterId]);
            }

            if ($approve) {
                audit_log('approve', 'user', $userId, $pendingAuditDetails('approve_pending_user', $payload, $status));
            } else {
                audit_log('update', 'user', $userId, $pendingAuditDetails('save_pending_user', $payload, $status));
            }
            $pdo->commit();
            $message = $approve ? 'Cadastro pendente aprovado com sucesso.' : 'Cadastro pendente salvo e mantido pendente.';
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            $error = $approve
                ? 'Erro ao aprovar cadastro pendente. Nenhuma alteração foi aplicada.'
                : 'Erro ao salvar cadastro pendente. Nenhuma alteração foi aplicada.';
        }
    };

    $handlePendingUserReject = function () use (&$message, &$error, $parsePendingPositiveInt, $loadPendingUser, $loadPendingChapterIds, $pendingScopeAllowsChapters, $myScope): void {
        $errors = [];
        $userId = $parsePendingPositiveInt($_POST['user_id'] ?? null, 'Cadastro', $errors, true);
        $targetData = null;
        $chapterIds = [];
        if ($userId !== null) {
            $targetData = $loadPendingUser($userId, false);
            if (!$targetData) {
                $errors[] = 'Cadastro pendente não encontrado ou já processado.';
            } else {
                if (!user_can_manage_user($targetData)) {
                    $errors[] = 'Sem permissão para rejeitar este cadastro (hierarquia insuficiente).';
                }
                $chapterIds = $loadPendingChapterIds($userId);
                if ($myScope !== 'global') {
                    $pendingScopeAllowsChapters($chapterIds, 'rejeitar', $errors);
                }
            }
        }
        if (!empty($errors)) {
            $error = implode(' ', array_values(array_unique($errors)));
            return;
        }

        $pdo = db();
        try {
            $pdo->beginTransaction();
            $lockedTarget = $loadPendingUser($userId, true);
            if (!$lockedTarget) {
                throw new RuntimeException('Pending user changed status before rejection.');
            }
            $stmt = $pdo->prepare("UPDATE users SET active = 0, status = 'rejected' WHERE id = ?");
            $stmt->execute([$userId]);
            audit_log('reject', 'user', $userId, [
                'pending_action' => 'reject_user',
                'previous_status' => 'pending',
                'chapter_count' => count($chapterIds),
            ]);
            $pdo->commit();
            $message = 'Cadastro pendente rejeitado.';
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            $error = 'Erro ao rejeitar cadastro pendente. Nenhuma alteração foi aplicada.';
        }
    };

    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $action = $_POST['action'] ?? '';
        if ($action === 'create_user') {
            $name = normalize_person_name($_POST['name'] ?? '');
            $email = filter_input(INPUT_POST, 'email', FILTER_VALIDATE_EMAIL);
            $roleId = (int)($_POST['role_id'] ?? 0);
            $managedChapterId = (int)($_POST['managed_chapter_id'] ?? 0) ?: null;
            if (!$roleId) { $roleId = db()->query("SELECT id FROM roles WHERE slug='membro'")->fetchColumn() ?: null; }
            if ($name && $email) {
                $tempPassword = bin2hex(random_bytes(4));
                $hash = password_hash($tempPassword, PASSWORD_DEFAULT);
                $stmt = db()->prepare("INSERT INTO users (name, email, password_hash, role_id, managed_chapter_id, active, status, must_change_password, notify_email, created_at) VALUES (?, ?, ?, ?, ?, 1, 'active', 1, 1, NOW())");
                $stmt->execute([$name, $email, $hash, $roleId, $managedChapterId]);
                $newUserId = (int)db()->lastInsertId();
                // Save member chapters
                $userChapters = $_POST['user_chapters'] ?? [];
                $chStmt = db()->prepare('INSERT IGNORE INTO user_chapters (user_id, chapter_id) VALUES (?, ?)');
                foreach ($userChapters as $chId) { if ((int)$chId > 0) $chStmt->execute([$newUserId, (int)$chId]); }
                audit_log('create', 'user', $newUserId, ['email' => $email]);
                $message = 'Usuário criado com sucesso.';
            } else {
                $error = 'Preencha nome e email válidos.';
            }
        }
        if ($action === 'approve_user') {
            $error = 'A aprovação direta foi desativada. Use o formulário editável de cadastro pendente.';
        }
        if ($action === 'save_pending_user') {
            $handlePendingUserReview(false);
        }
        if ($action === 'approve_pending_user') {
            $handlePendingUserReview(true);
        }
        if ($action === 'reject_user') {
            $handlePendingUserReject();
        }
        if ($action === 'toggle_user') {
            $toggleErrors = [];
            $rawActive = $_POST['active'] ?? null;
            if (is_array($rawActive)) {
                $toggleErrors[] = 'Status inválido.';
                $active = null;
            } else {
                $rawActive = trim((string)$rawActive);
                if (!in_array($rawActive, ['0', '1'], true)) {
                    $toggleErrors[] = 'Status inválido.';
                    $active = null;
                } else {
                    $active = (int)$rawActive;
                }
            }

            if (!empty($toggleErrors)) {
                $error = implode(' ', array_values(array_unique($toggleErrors)));
            } else {
                $pdo = db();
                try {
                    $pdo->beginTransaction();
                    $authorizedMutation = $loadAuthorizedActiveUserAdminMutation($_POST['user_id'] ?? null, 'alterar status de', $toggleErrors, true);
                    if (!$authorizedMutation || !empty($toggleErrors)) {
                        throw new RuntimeException('toggle_user_validation_failed');
                    }
                    $userId = $authorizedMutation['user_id'];
                    $targetData = $authorizedMutation['target'];
                    $targetInstitutionIds = $authorizedMutation['institution_ids'];
                    $newStatus = $active ? 'active' : 'rejected';

                    $stmt = $pdo->prepare('UPDATE users SET active = ?, status = ? WHERE id = ?');
                    $stmt->execute([$active, $newStatus, $userId]);
                    $updatedRows = $stmt->rowCount();
                    audit_log('update', 'user', $userId, [
                        'admin_user_action' => 'toggle_user',
                        'previous_status' => (string)($targetData['status'] ?? 'active'),
                        'new_status' => $newStatus,
                        'active' => $active,
                        'target_role_id' => isset($targetData['role_id']) ? (int)$targetData['role_id'] : null,
                        'target_role_slug' => $targetData['target_role_slug'] ?? null,
                        'target_institution_count' => count($targetInstitutionIds),
                        'target_institution_ids' => $targetInstitutionIds,
                        'updated_rows' => $updatedRows,
                    ]);
                    $pdo->commit();
                    $message = 'Status atualizado.';
                } catch (Throwable $e) {
                    if ($pdo->inTransaction()) {
                        $pdo->rollBack();
                    }
                    $error = !empty($toggleErrors)
                        ? implode(' ', array_values(array_unique($toggleErrors)))
                        : 'Erro ao atualizar status. Nenhuma alteração foi aplicada.';
                }
            }
        }
        if ($action === 'reset_password') {
            $resetErrors = [];
            if (!user_has_permission('resetar_senhas')) {
                $resetErrors[] = 'Sem permissão para resetar senhas.';
            }
            $userId = $parseUserAdminPositiveInt($_POST['user_id'] ?? null, 'Usuário', $resetErrors, true);

            if (!empty($resetErrors)) {
                $error = implode(' ', array_values(array_unique($resetErrors)));
            } else {
                $pdo = db();
                $targetData = null;
                $targetInstitutionIds = [];
                try {
                    $pdo->beginTransaction();
                    $targetData = $loadUserAdminTarget($userId, true);
                    if (!$targetData) {
                        $resetErrors[] = 'Usuário não encontrado para reset de senha.';
                    } elseif (($targetData['status'] ?? 'active') === 'pending') {
                        $resetErrors[] = 'Cadastros pendentes não podem ter senha resetada antes da aprovação.';
                    } else {
                        if ((int)($targetData['id'] ?? 0) === (int)($currentUser['id'] ?? 0)) {
                            $resetErrors[] = 'Não é permitido resetar a própria senha pelo painel administrativo.';
                        }
                        $targetInstitutionIds = $collectUserAdminTargetInstitutionIds($targetData);
                        $userAdminSensitiveTargetAllowed($targetData, $targetInstitutionIds, 'resetar senha de', $resetErrors);
                    }

                    if (!empty($resetErrors)) {
                        throw new RuntimeException('reset_password_validation_failed');
                    }

                    $generatedTempPassword = bin2hex(random_bytes(12));
                    $hash = password_hash($generatedTempPassword, PASSWORD_DEFAULT);
                    $stmt = $pdo->prepare('UPDATE users SET password_hash = ?, must_change_password = 1 WHERE id = ?');
                    $stmt->execute([$hash, $userId]);
                    $updatedRows = $stmt->rowCount();
                    if ($updatedRows !== 1) {
                        $resetErrors[] = 'Não foi possível confirmar a atualização da senha. Nenhuma alteração foi aplicada.';
                        throw new RuntimeException('reset_password_row_count_mismatch');
                    }

                    audit_log('reset_password', 'user', $userId, [
                        'target_status' => (string)($targetData['status'] ?? 'active'),
                        'target_role_id' => isset($targetData['role_id']) ? (int)$targetData['role_id'] : null,
                        'target_role_slug' => $targetData['target_role_slug'] ?? null,
                        'target_role_name' => $targetData['target_role_name'] ?? null,
                        'target_institution_count' => count($targetInstitutionIds),
                        'target_institution_ids' => $targetInstitutionIds,
                        'must_change_password' => true,
                        'temporary_password_delivery' => 'manual',
                        'updated_rows' => $updatedRows,
                    ]);
                    $pdo->commit();
                    $tempPassword = $generatedTempPassword;
                    $message = 'Senha resetada. Entregue a senha temporária manualmente e oriente a troca no próximo acesso.';
                } catch (Throwable $e) {
                    if ($pdo->inTransaction()) {
                        $pdo->rollBack();
                    }
                    $tempPassword = null;
                    $error = !empty($resetErrors)
                        ? implode(' ', array_values(array_unique($resetErrors)))
                        : 'Erro ao resetar senha. Nenhuma alteração foi aplicada.';
                }
            }
        }
        if ($action === 'delete_user') {
            $deleteErrors = [];
            $allowedDeleteModes = [
                'apagar_vinculos' => 'Exclusão real com limpeza segura: remover vínculos privados e anonimizar histórico possível',
                'preservar_historico' => 'Exclusão real com a mesma limpeza segura, registrando intenção de preservar histórico possível',
            ];

            if (!user_has_permission('editar_usuarios')) {
                $deleteErrors[] = 'Sem permissão para excluir usuários.';
            }
            $userId = $parseUserAdminPositiveInt($_POST['user_id'] ?? null, 'Usuário', $deleteErrors, true);

            $deleteMode = '';
            $rawDeleteMode = $_POST['delete_mode'] ?? '';
            if (is_array($rawDeleteMode)) {
                $deleteErrors[] = 'Modo de exclusão inválido.';
            } else {
                $deleteMode = trim((string)$rawDeleteMode);
                if ($deleteMode === '' || !array_key_exists($deleteMode, $allowedDeleteModes)) {
                    $deleteErrors[] = 'Selecione um modo de exclusão válido.';
                }
            }

            $confirmEmail = '';
            $rawConfirmEmail = $_POST['confirm_user_email'] ?? '';
            if (is_array($rawConfirmEmail)) {
                $deleteErrors[] = 'Confirmação de email inválida.';
            } else {
                $confirmEmail = trim((string)$rawConfirmEmail);
            }

            $rawDeleteAck = $_POST['confirm_user_delete_ack'] ?? null;
            if (is_array($rawDeleteAck) || (string)$rawDeleteAck !== '1') {
                $deleteErrors[] = 'Confirme que entende que a exclusão é permanente.';
            }

            if (!empty($deleteErrors)) {
                $error = implode(' ', array_values(array_unique($deleteErrors)));
            } else {
                $pdo = db();
                $targetData = null;
                $targetInstitutionIds = [];
                $cleanupCounts = [
                    'event_rsvp_deleted' => 0,
                    'notifications_deleted' => 0,
                    'user_chapters_deleted' => 0,
                    'news_posts_author_nullified' => 0,
                    'albums_creator_nullified' => 0,
                    'photos_uploader_nullified' => 0,
                    'events_creator_nullified' => 0,
                    'documents_uploader_nullified' => 0,
                    'audit_actor_nullified' => 0,
                ];
                try {
                    $pdo->beginTransaction();
                    $targetData = $loadUserAdminTarget($userId, true);
                    if (!$targetData) {
                        $deleteErrors[] = 'Usuário não encontrado ou já excluído.';
                    } elseif (($targetData['status'] ?? 'active') === 'pending') {
                        $deleteErrors[] = 'Cadastros pendentes não podem ser excluídos por este fluxo antes da aprovação/rejeição.';
                    } else {
                        if ((int)($targetData['id'] ?? 0) === (int)($currentUser['id'] ?? 0)) {
                            $deleteErrors[] = 'Não é permitido excluir o próprio usuário logado.';
                        }
                        if ($confirmEmail === '' || !hash_equals((string)($targetData['email'] ?? ''), $confirmEmail)) {
                            $deleteErrors[] = 'Digite exatamente o email do usuário para confirmar a exclusão.';
                        }
                        $targetInstitutionIds = $collectUserAdminTargetInstitutionIds($targetData);
                        $userAdminSensitiveTargetAllowed($targetData, $targetInstitutionIds, 'excluir', $deleteErrors);
                    }

                    if (!empty($deleteErrors)) {
                        throw new RuntimeException('delete_user_validation_failed');
                    }

                    $stmt = $pdo->prepare('DELETE FROM event_rsvp WHERE user_id = ?');
                    $stmt->execute([$userId]);
                    $cleanupCounts['event_rsvp_deleted'] = $stmt->rowCount();

                    $stmt = $pdo->prepare('DELETE FROM notifications WHERE user_id = ?');
                    $stmt->execute([$userId]);
                    $cleanupCounts['notifications_deleted'] = $stmt->rowCount();

                    $stmt = $pdo->prepare('DELETE FROM user_chapters WHERE user_id = ?');
                    $stmt->execute([$userId]);
                    $cleanupCounts['user_chapters_deleted'] = $stmt->rowCount();

                    $stmt = $pdo->prepare('UPDATE news_posts SET author_id = NULL WHERE author_id = ?');
                    $stmt->execute([$userId]);
                    $cleanupCounts['news_posts_author_nullified'] = $stmt->rowCount();

                    $stmt = $pdo->prepare('UPDATE albums SET created_by = NULL WHERE created_by = ?');
                    $stmt->execute([$userId]);
                    $cleanupCounts['albums_creator_nullified'] = $stmt->rowCount();

                    $stmt = $pdo->prepare('UPDATE photos SET uploaded_by = NULL WHERE uploaded_by = ?');
                    $stmt->execute([$userId]);
                    $cleanupCounts['photos_uploader_nullified'] = $stmt->rowCount();

                    $stmt = $pdo->prepare('UPDATE events SET created_by = NULL WHERE created_by = ?');
                    $stmt->execute([$userId]);
                    $cleanupCounts['events_creator_nullified'] = $stmt->rowCount();

                    $stmt = $pdo->prepare('UPDATE documents SET uploaded_by = NULL WHERE uploaded_by = ?');
                    $stmt->execute([$userId]);
                    $cleanupCounts['documents_uploader_nullified'] = $stmt->rowCount();

                    $stmt = $pdo->prepare('UPDATE audit_log SET user_id = NULL WHERE user_id = ?');
                    $stmt->execute([$userId]);
                    $cleanupCounts['audit_actor_nullified'] = $stmt->rowCount();

                    $stmt = $pdo->prepare('DELETE FROM users WHERE id = ?');
                    $stmt->execute([$userId]);
                    $deletedUserRows = $stmt->rowCount();
                    if ($deletedUserRows !== 1) {
                        $deleteErrors[] = 'Não foi possível confirmar a exclusão do usuário. Nenhuma alteração foi aplicada.';
                        throw new RuntimeException('delete_user_row_count_mismatch');
                    }

                    audit_log('delete', 'user', $userId, [
                        'delete_mode' => $deleteMode,
                        'delete_mode_label' => $allowedDeleteModes[$deleteMode],
                        'target_status' => (string)($targetData['status'] ?? 'active'),
                        'target_role_id' => isset($targetData['role_id']) ? (int)$targetData['role_id'] : null,
                        'target_role_slug' => $targetData['target_role_slug'] ?? null,
                        'target_role_name' => $targetData['target_role_name'] ?? null,
                        'target_institution_count' => count($targetInstitutionIds),
                        'target_institution_ids' => $targetInstitutionIds,
                        'cleanup_counts' => $cleanupCounts,
                        'deleted_user_rows' => $deletedUserRows,
                        'private_rows_policy' => 'event_rsvp_notifications_user_chapters_deleted_for_true_deletion',
                        'history_preservation' => 'content_author_and_existing_audit_rows_nullified',
                    ]);
                    $pdo->commit();
                    $message = 'Usuário excluído com sucesso. Vínculos privados foram removidos e histórico público foi preservado sem referência ao usuário.';
                } catch (Throwable $e) {
                    if ($pdo->inTransaction()) {
                        $pdo->rollBack();
                    }
                    $error = !empty($deleteErrors)
                        ? implode(' ', array_values(array_unique($deleteErrors)))
                        : 'Erro ao excluir usuário. Nenhuma alteração foi aplicada.';
                }
            }
        }
        if ($action === 'update_user') {
            $updateErrors = [];

            $rawName = $_POST['name'] ?? '';
            if (is_array($rawName)) {
                $updateErrors[] = 'Nome inválido.';
                $rawName = '';
            }
            $name = normalize_person_name((string)$rawName);
            if ($name === '') {
                $updateErrors[] = 'Preencha o nome do usuário.';
            }

            $roleId = $parseUserAdminPositiveInt($_POST['role_id'] ?? null, 'Cargo', $updateErrors, true);
            $degreeId = $parseUserAdminPositiveInt($_POST['degree_id'] ?? null, 'Grau', $updateErrors, false);
            $rawIsKnight = $_POST['is_knight'] ?? null;
            if (is_array($rawIsKnight)) {
                $updateErrors[] = 'Campo cavaleiro inválido.';
                $rawIsKnight = null;
            }
            $isKnight = !empty($rawIsKnight) ? 1 : 0;
            $knightGradeId = $parseUserAdminPositiveInt($_POST['knight_grade_id'] ?? null, 'Grau de cavaleiro', $updateErrors, false);
            $prioryId = $parseUserAdminPositiveInt($_POST['priory_id'] ?? null, 'Priorado', $updateErrors, false);
            $managedChapterId = $parseUserAdminPositiveInt($_POST['managed_chapter_id'] ?? null, 'Instituição gerenciada', $updateErrors, false);
            $userChapters = $parseUserAdminPositiveIntList($_POST['user_chapters'] ?? [], 'Lista de instituições', $updateErrors);

            if (!empty($updateErrors)) {
                $error = implode(' ', array_values(array_unique($updateErrors)));
            } else {
                $pdo = db();
                try {
                    $pdo->beginTransaction();
                    $authorizedMutation = $loadAuthorizedActiveUserAdminMutation($_POST['user_id'] ?? null, 'editar', $updateErrors, true);
                    if (!$authorizedMutation || !empty($updateErrors)) {
                        throw new RuntimeException('update_user_validation_failed');
                    }
                    $userId = $authorizedMutation['user_id'];
                    $targetData = $authorizedMutation['target'];
                    $targetInstitutionIds = $authorizedMutation['institution_ids'];

                    if ($roleId !== null) {
                        $assignable = assignable_roles();
                        $assignableIds = array_map(fn($r) => (int)$r['id'], $assignable);
                        if (!in_array($roleId, $assignableIds, true)) {
                            $updateErrors[] = 'Sem permissão para atribuir este cargo (nível hierárquico ou restrição de cargo).';
                        }
                    }

                    $selectedRole = null;
                    if ($roleId !== null) {
                        $roleStmt = $pdo->prepare('SELECT * FROM roles WHERE id = ?');
                        $roleStmt->execute([$roleId]);
                        $selectedRole = $roleStmt->fetch();
                        if (!$selectedRole) {
                            $updateErrors[] = 'Cargo inválido.';
                        }
                    }
                    $scopeType = $selectedRole['scope_type'] ?? 'nenhum';

                    $selectedInstitutionIds = array_values(array_unique(array_filter(array_merge(
                        $userChapters,
                        $managedChapterId !== null ? [$managedChapterId] : [],
                        $prioryId !== null ? [$prioryId] : []
                    ), fn($id) => (int)$id > 0)));
                    sort($selectedInstitutionIds);
                    $userAdminSelectedInstitutionsAllowed($selectedInstitutionIds, 'atribuir', $updateErrors);

                    $chaptersById = [];
                    if (!empty($selectedInstitutionIds)) {
                        $placeholders = implode(',', array_fill(0, count($selectedInstitutionIds), '?'));
                        $chapterStmt = $pdo->prepare("SELECT id, type FROM chapters WHERE id IN ($placeholders)");
                        $chapterStmt->execute($selectedInstitutionIds);
                        foreach ($chapterStmt->fetchAll() as $chapterRow) {
                            $chaptersById[(int)$chapterRow['id']] = $chapterRow['type'];
                        }
                        $missingInstitutionIds = array_values(array_diff($selectedInstitutionIds, array_keys($chaptersById)));
                        if (!empty($missingInstitutionIds)) {
                            $updateErrors[] = 'Selecione apenas instituições válidas.';
                        }
                    }

                    $chapterTypes = [];
                    foreach ($userChapters as $chapterId) {
                        if (isset($chaptersById[$chapterId])) {
                            $chapterTypes[] = $chaptersById[$chapterId];
                        }
                    }
                    $managedChapterType = $managedChapterId !== null ? ($chaptersById[$managedChapterId] ?? null) : null;
                    $prioryType = $prioryId !== null ? ($chaptersById[$prioryId] ?? null) : null;

                    if ($managedChapterId !== null && $managedChapterType !== null && !in_array($managedChapterType, ['chapter', 'regional'], true)) {
                        $updateErrors[] = 'A instituição gerenciada deve ser um Capítulo ou uma Regional.';
                    }
                    if ($prioryId !== null && $prioryType !== null && $prioryType !== 'priorado') {
                        $updateErrors[] = 'Priorado inválido.';
                    }

                    $hasChapter = in_array('chapter', $chapterTypes, true) || $managedChapterType === 'chapter';
                    $hasRegional = in_array('regional', $chapterTypes, true) || $managedChapterType === 'regional';
                    $hasPriory = in_array('priorado', $chapterTypes, true) || $prioryType === 'priorado';

                    if ($scopeType === 'capitulo' && !$hasChapter) {
                        $updateErrors[] = 'O cargo ' . ($selectedRole['name'] ?? '') . ' exige vínculo com pelo menos um Capítulo.';
                    } elseif ($scopeType === 'regional' && !$hasRegional) {
                        $updateErrors[] = 'O cargo ' . ($selectedRole['name'] ?? '') . ' exige vínculo com uma Regional.';
                    } elseif ($scopeType === 'priorado' && !$hasPriory) {
                        $updateErrors[] = 'O cargo ' . ($selectedRole['name'] ?? '') . ' exige vínculo com um Priorado.';
                    }

                    if (!empty($updateErrors)) {
                        throw new RuntimeException('update_user_validation_failed');
                    }

                    $stmt = $pdo->prepare('UPDATE users SET name = ?, role_id = ?, degree_id = ?, is_knight = ?, knight_grade_id = ?, priory_id = ?, managed_chapter_id = ? WHERE id = ?');
                    $stmt->execute([$name, $roleId, $degreeId, $isKnight, $knightGradeId, $prioryId, $managedChapterId, $userId]);
                    $updatedRows = $stmt->rowCount();

                    $deleteChapters = $pdo->prepare('DELETE FROM user_chapters WHERE user_id = ?');
                    $deleteChapters->execute([$userId]);
                    $deletedChapterRows = $deleteChapters->rowCount();
                    $chStmt = $pdo->prepare('INSERT IGNORE INTO user_chapters (user_id, chapter_id) VALUES (?, ?)');
                    $insertedChapterRows = 0;
                    foreach ($userChapters as $chId) {
                        $chStmt->execute([$userId, $chId]);
                        $insertedChapterRows += $chStmt->rowCount();
                    }
                    audit_log('update', 'user', $userId, [
                        'admin_user_action' => 'update_user',
                        'role_id' => $roleId,
                        'target_status' => (string)($targetData['status'] ?? 'active'),
                        'target_role_id' => isset($targetData['role_id']) ? (int)$targetData['role_id'] : null,
                        'target_role_slug' => $targetData['target_role_slug'] ?? null,
                        'target_institution_count' => count($targetInstitutionIds),
                        'target_institution_ids' => $targetInstitutionIds,
                        'selected_institution_count' => count($selectedInstitutionIds),
                        'selected_institution_ids' => $selectedInstitutionIds,
                        'user_chapters_count' => count($userChapters),
                        'managed_chapter_id_set' => $managedChapterId !== null ? 1 : 0,
                        'priory_id_set' => $prioryId !== null ? 1 : 0,
                        'updated_rows' => $updatedRows,
                        'deleted_chapter_rows' => $deletedChapterRows,
                        'inserted_chapter_rows' => $insertedChapterRows,
                    ]);
                    $pdo->commit();
                    $message = 'Usuário atualizado.';
                } catch (Throwable $e) {
                    if ($pdo->inTransaction()) {
                        $pdo->rollBack();
                    }
                    $error = !empty($updateErrors)
                        ? implode(' ', array_values(array_unique($updateErrors)))
                        : 'Erro ao atualizar usuário. Nenhuma alteração foi aplicada.';
                }
            }
        }
    }
}

if ($section === 'roles') {
    require_permission('gerenciar_cargos');
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $action = $_POST['action'] ?? '';
        if ($action === 'save_role') {
            $roleId = (int)($_POST['role_id'] ?? 0);
            $name = trim($_POST['name'] ?? '');
            $slug = trim($_POST['slug'] ?? '');
            $scopeType = $_POST['scope_type'] ?? 'nenhum';
            $level = (int)($_POST['hierarchy_level'] ?? 100);
            $permIds = $_POST['permissions'] ?? [];
            if ($name && $slug) {
                if ($roleId) {
                    $stmt = db()->prepare('UPDATE roles SET name=?, slug=?, scope_type=?, hierarchy_level=? WHERE id=?');
                    $stmt->execute([$name, $slug, $scopeType, $level, $roleId]);
                } else {
                    $stmt = db()->prepare('INSERT INTO roles (name, slug, scope_type, hierarchy_level, is_system) VALUES (?,?,?,?,0)');
                    $stmt->execute([$name, $slug, $scopeType, $level]);
                    $roleId = (int)db()->lastInsertId();
                }
                db()->prepare('DELETE FROM role_permissions WHERE role_id = ?')->execute([$roleId]);
                $pStmt = db()->prepare('INSERT INTO role_permissions (role_id, permission_id) VALUES (?, ?)');
                foreach ($permIds as $pid) { $pStmt->execute([$roleId, (int)$pid]); }
                // Sync role_can_manage
                $manageableRoles = $_POST['manageable_roles'] ?? [];
                db()->prepare('DELETE FROM role_can_manage WHERE role_id = ?')->execute([$roleId]);
                $mrStmt = db()->prepare('INSERT IGNORE INTO role_can_manage (role_id, manageable_role_id) VALUES (?, ?)');
                foreach ($manageableRoles as $mrId) {
                    if ((int)$mrId > 0 && (int)$mrId !== $roleId) { $mrStmt->execute([$roleId, (int)$mrId]); }
                }
                audit_log('save', 'role', $roleId, ['name' => $name]);
                $message = 'Cargo salvo com sucesso.';
            }
        }
        if ($action === 'delete_role') {
            $roleId = (int)($_POST['role_id'] ?? 0);
            $usersWithRole = (int)db()->prepare('SELECT COUNT(*) FROM users WHERE role_id = ?')->execute([$roleId]) ? db()->query("SELECT COUNT(*) FROM users WHERE role_id = $roleId")->fetchColumn() : 0;
            if ($usersWithRole > 0) {
                $error = 'Não é possível excluir: existem ' . $usersWithRole . ' usuários com este cargo.';
            } else {
                $check = db()->prepare('SELECT is_system FROM roles WHERE id = ?');
                $check->execute([$roleId]);
                $r = $check->fetch();
                if ($r && $r['is_system']) {
                    $error = 'Cargos padrão do sistema não podem ser excluídos.';
                } else {
                    db()->prepare('DELETE FROM role_permissions WHERE role_id = ?')->execute([$roleId]);
                    db()->prepare('DELETE FROM roles WHERE id = ? AND is_system = 0')->execute([$roleId]);
                    audit_log('delete', 'role', $roleId, []);
                    $message = 'Cargo excluído.';
                }
            }
        }
    }
}

if ($section === 'degrees') {
    require_permission('gerenciar_graus');
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $action = $_POST['action'] ?? '';
        if ($action === 'save_degree') {
            $id = (int)($_POST['degree_id'] ?? 0);
            $name = trim($_POST['name'] ?? '');
            $slug = trim($_POST['slug'] ?? '');
            $hasKnight = !empty($_POST['has_knight_option']) ? 1 : 0;
            $sort = (int)($_POST['sort_order'] ?? 0);
            if ($name && $slug) {
                if ($id) {
                    $stmt = db()->prepare('UPDATE degrees SET name=?, slug=?, has_knight_option=?, sort_order=? WHERE id=?');
                    $stmt->execute([$name, $slug, $hasKnight, $sort, $id]);
                } else {
                    $stmt = db()->prepare('INSERT INTO degrees (name, slug, has_knight_option, sort_order) VALUES (?,?,?,?)');
                    $stmt->execute([$name, $slug, $hasKnight, $sort]);
                }
                $message = 'Grau salvo.';
            }
        }
        if ($action === 'delete_degree') {
            $id = (int)($_POST['degree_id'] ?? 0);
            db()->prepare('DELETE FROM degrees WHERE id = ?')->execute([$id]);
            $message = 'Grau excluído.';
        }
        if ($action === 'save_knight_grade') {
            $id = (int)($_POST['grade_id'] ?? 0);
            $name = trim($_POST['name'] ?? '');
            $sort = (int)($_POST['sort_order'] ?? 0);
            if ($name) {
                if ($id) {
                    $stmt = db()->prepare('UPDATE knight_grades SET name=?, sort_order=? WHERE id=?');
                    $stmt->execute([$name, $sort, $id]);
                } else {
                    $stmt = db()->prepare('INSERT INTO knight_grades (name, sort_order) VALUES (?,?)');
                    $stmt->execute([$name, $sort]);
                }
                $message = 'Grau de cavaleiro salvo.';
            }
        }
        if ($action === 'delete_knight_grade') {
            $id = (int)($_POST['grade_id'] ?? 0);
            db()->prepare('DELETE FROM knight_grades WHERE id = ?')->execute([$id]);
            $message = 'Grau de cavaleiro excluído.';
        }
    }
}

if ($section === 'chapters') {
    require_permission('gerenciar_capitulos');
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $action = $_POST['action'] ?? 'update_chapter';

        if ($action === 'create_chapter') {
            $name       = trim($_POST['name'] ?? '');
            $number     = trim($_POST['number'] ?? '');
            $type       = $_POST['type'] ?? 'chapter';
            $regionId   = (int)($_POST['region_id'] ?? 0) ?: null;
            $state      = trim($_POST['state'] ?? '');
            $leaderName = trim($_POST['leader_name'] ?? '');
            $term       = trim($_POST['term'] ?? '');
            if ($name && $number) {
                $stmt = db()->prepare('INSERT INTO chapters (name, number, type, region_id, state, leader_name, term) VALUES (?, ?, ?, ?, ?, ?, ?)');
                $stmt->execute([$name, $number, $type, $regionId, $state, $leaderName, $term]);
                $newId = (int)db()->lastInsertId();
                audit_log('create', 'chapter', $newId, ['name' => $name, 'type' => $type]);
                $message = 'Capítulo/Regional criado com sucesso.';
            } else {
                $error = 'Preencha ao menos o Nome e o Número.';
            }
        }

        if ($action === 'update_chapter') {
            $chapterId  = (int)($_POST['chapter_id'] ?? 0);
            $name       = trim($_POST['name'] ?? '');
            $number     = trim($_POST['number'] ?? '');
            $type       = $_POST['type'] ?? 'chapter';
            $regionId   = (int)($_POST['region_id'] ?? 0) ?: null;
            $state      = trim($_POST['state'] ?? '');
            $leaderName = trim($_POST['leader_name'] ?? '');
            $term       = trim($_POST['term'] ?? '');
            $history    = trim($_POST['history'] ?? '');
            if ($chapterId && $name) {
                $stmt = db()->prepare('UPDATE chapters SET name=?, number=?, type=?, region_id=?, state=?, leader_name=?, term=?, history=? WHERE id=?');
                $stmt->execute([$name, $number, $type, $regionId, $state, $leaderName, $term, $history, $chapterId]);
                audit_log('update', 'chapter', $chapterId, ['name' => $name]);
                $message = 'Dados atualizados.';
            }
        }

        if ($action === 'delete_chapter') {
            $chapterId = (int)($_POST['chapter_id'] ?? 0);
            if ($chapterId) {
                $usersCount = (int)db()->query("SELECT COUNT(*) FROM user_chapters WHERE chapter_id = $chapterId")->fetchColumn();
                $childCount = (int)db()->query("SELECT COUNT(*) FROM chapters WHERE region_id = $chapterId")->fetchColumn();
                if ($usersCount > 0) {
                    $error = "Não é possível excluir: $usersCount usuário(s) vinculado(s) a esta instituição.";
                } elseif ($childCount > 0) {
                    $error = "Não é possível excluir: existem $childCount capítulo(s) filhos vinculados a esta regional.";
                } else {
                    db()->prepare('DELETE FROM chapters WHERE id = ?')->execute([$chapterId]);
                    audit_log('delete', 'chapter', $chapterId, []);
                    $message = 'Instituição excluída.';
                }
            }
        }
    }
}

if ($section === 'events') {
    require_permission('gerenciar_eventos');

    $eventManagedChapterIds = array_map('intval', $managedChapterIds);
    $eventScopeAllows = function (?int $chapterId) use ($myScope, $eventManagedChapterIds): bool {
        if ($myScope === 'global') {
            return true;
        }
        if ($chapterId === null) return $myScope === 'global';

        return in_array($chapterId, $eventManagedChapterIds, true);
    };

    $loadAuthorizedEvent = function (int $eventId) use ($eventScopeAllows, &$error): ?array {
        if ($eventId <= 0) {
            $error = 'Evento inválido.';
            return null;
        }

        $stmt = db()->prepare('SELECT * FROM events WHERE id = ? LIMIT 1');
        $stmt->execute([$eventId]);
        $event = $stmt->fetch();
        if (!$event) {
            $error = 'Evento não encontrado.';
            return null;
        }

        $eventChapterId = $event['chapter_id'] !== null ? (int)$event['chapter_id'] : null;
        if (!$eventScopeAllows($eventChapterId)) {
            $error = 'Sem permissão para editar este evento.';
            return null;
        }

        return $event;
    };

    $authorizeSubmittedEventChapter = function (?int $chapterId) use ($eventScopeAllows, &$error): bool {
        if ($eventScopeAllows($chapterId)) {
            return true;
        }

        $error = $chapterId === null
            ? 'Sem permissão para criar ou mover evento global.'
            : 'Sem permissão para criar ou mover evento neste capítulo.';
        return false;
    };

    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $action = $_POST['action'] ?? '';
        if ($action === 'save_event') {
            $eventId = (int)($_POST['event_id'] ?? 0);
            $title = normalize_event_text($_POST['title'] ?? '');
            $description = trim($_POST['description'] ?? '');
            $location = trim($_POST['location'] ?? '');
            $start = $_POST['start_datetime'] ?? '';
            $end = $_POST['end_datetime'] ?? null;
            $category = normalize_event_text($_POST['category'] ?? '');
            $visibility = $_POST['visibility'] ?? 'public';
            $chapterId = !empty($_POST['chapter_id']) ? (int)$_POST['chapter_id'] : null;
            $allowRsvp = !empty($_POST['allow_rsvp']) ? 1 : 0;

            if ($eventId !== 0) {
                $existingEvent = $loadAuthorizedEvent($eventId);
            }
            if (!$error) {
                $authorizeSubmittedEventChapter($chapterId);
            }

            if (!$error && $title && $description && $location && $start && $category) {
                if ($eventId) {
                    $stmt = db()->prepare('UPDATE events SET chapter_id = ?, title = ?, description = ?, location = ?, start_datetime = ?, end_datetime = ?, category = ?, visibility = ?, allow_rsvp = ? WHERE id = ?');
                    $stmt->execute([$chapterId, $title, $description, $location, $start, $end, $category, $visibility, $allowRsvp, $eventId]);
                    $updatedRows = $stmt->rowCount();
                    if ($updatedRows === 0) {
                        $stillExists = db()->prepare('SELECT COUNT(*) FROM events WHERE id = ?');
                        $stillExists->execute([$eventId]);
                        if ((int)$stillExists->fetchColumn() !== 1) {
                            $error = 'Evento não foi atualizado.';
                        }
                    } elseif ($updatedRows !== 1) {
                        $error = 'Evento não foi atualizado.';
                    }

                    if (!$error) {
                        audit_log('update', 'event', $eventId, ['title' => $title]);
                        notify_users('Evento atualizado', $title, url('evento/' . $eventId));
                        $message = 'Evento atualizado.';
                    }
                } else {
                    $stmt = db()->prepare('INSERT INTO events (chapter_id, title, description, location, start_datetime, end_datetime, category, visibility, allow_rsvp, created_by, created_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW())');
                    $stmt->execute([$chapterId, $title, $description, $location, $start, $end, $category, $visibility, $allowRsvp, $_SESSION['user']['id'] ?? null]);
                    $eventId = (int)db()->lastInsertId();
                    audit_log('create', 'event', $eventId, ['title' => $title]);
                    notify_users('Novo evento', $title, url('evento/' . $eventId));
                    $message = 'Evento criado.';
                }
            } elseif (!$error) {
                $error = 'Preencha todos os campos obrigatórios do evento.';
            }
        }
        if ($action === 'delete_event') {
            $eventId = (int)($_POST['event_id'] ?? 0);
            $event = $loadAuthorizedEvent($eventId);
            if (!$error && $event) {
                $stmt = db()->prepare('DELETE FROM events WHERE id = ?');
                $stmt->execute([$eventId]);
                if ($stmt->rowCount() !== 1) {
                    $error = 'Evento não foi removido.';
                } else {
                    audit_log('delete', 'event', $eventId, []);
                    $message = 'Evento removido.';
                }
            }
        }
    }
}

if ($section === 'documents') {
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $action = $_POST['action'] ?? 'upload';
        $title = trim($_POST['title'] ?? '');
        $description = trim($_POST['description'] ?? '');
        $category = trim($_POST['category'] ?? '');
        $tags = trim($_POST['tags'] ?? '');
        $visibility = $_POST['visibility'] ?? 'members';
        $chapterId = !empty($_POST['chapter_id']) ? (int)$_POST['chapter_id'] : null;

        // Scope helper: check chapter_id is allowed
        $docScopeOk = function(?int $cid) use ($myScope, $managedChapterIds): bool {
            if ($myScope === 'global') return true;
            if ($cid === null) return in_array($myScope, ['regional']);
            return in_array($cid, $managedChapterIds, false);
        };

        if ($action === 'upload' && !empty($_FILES['file'])) {
            if (!$docScopeOk($chapterId)) {
                $error = 'Sem permissão para enviar documentos para este capítulo.';
            } else {
                $upload = handle_upload(
                    $_FILES['file'],
                    $config['uploads']['documents_path'],
                    ['pdf', 'docx', 'doc', 'xlsx', 'xls', 'pptx', 'png', 'jpg', 'jpeg', 'zip'],
                    ['application/pdf', 'application/vnd.openxmlformats-officedocument.wordprocessingml.document', 'application/msword', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', 'application/vnd.ms-excel', 'application/vnd.openxmlformats-officedocument.presentationml.presentation', 'image/png', 'image/jpeg', 'application/zip'],
                    $config['uploads']['max_size']
                );
                if (!empty($upload['error'])) {
                    $error = $upload['error'];
                } else {
                    $relativePath = 'uploads/documents/' . basename($upload['path']);
                    $stmt = db()->prepare('INSERT INTO documents (chapter_id, title, description, category, tags, visibility, file_path, uploaded_by, created_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, NOW())');
                    $stmt->execute([$chapterId, $title, $description, $category, $tags, $visibility, $relativePath, $_SESSION['user']['id'] ?? null]);
                    $docId = (int)db()->lastInsertId();
                    audit_log('upload', 'document', $docId, ['title' => $title]);
                    $message = 'Documento enviado.';
                }
            }
        }

        if ($action === 'edit_document') {
            $docId = (int)($_POST['doc_id'] ?? 0);
            if ($docId > 0 && $title) {
                // Check scope against existing doc
                $existDoc = db()->prepare('SELECT chapter_id FROM documents WHERE id = ?');
                $existDoc->execute([$docId]);
                $existDocChId = $existDoc->fetchColumn() ?: null;
                if (!$docScopeOk($existDocChId !== null ? (int)$existDocChId : null)) {
                    $error = 'Sem permissão para editar este documento.';
                } elseif (!$docScopeOk($chapterId)) {
                    $error = 'Sem permissão para mover documento para este capítulo.';
                } else {
                    $stmt = db()->prepare('UPDATE documents SET title=?, description=?, category=?, tags=?, visibility=?, chapter_id=? WHERE id=?');
                    $stmt->execute([$title, $description, $category, $tags, $visibility, $chapterId, $docId]);
                    audit_log('update', 'document', $docId, ['title' => $title]);
                    $message = 'Documento atualizado.';
                }
            }
        }

        if ($action === 'delete_document') {
            $docId = (int)($_POST['doc_id'] ?? 0);
            if ($docId > 0) {
                $stmt = db()->prepare('SELECT file_path, chapter_id FROM documents WHERE id = ?');
                $stmt->execute([$docId]);
                $docRow = $stmt->fetch();
                if ($docRow) {
                    $existDocChId = $docRow['chapter_id'] !== null ? (int)$docRow['chapter_id'] : null;
                    if (!$docScopeOk($existDocChId)) {
                        $error = 'Sem permissão para excluir este documento.';
                    } else {
                        $fullPath = __DIR__ . '/../' . $docRow['file_path'];
                        if (file_exists($fullPath)) @unlink($fullPath);
                        $stmt = db()->prepare('DELETE FROM documents WHERE id = ?');
                        $stmt->execute([$docId]);
                        audit_log('delete', 'document', $docId, []);
                        $message = 'Documento excluído.';
                    }
                }
            }
        }
    }
}

if ($section === 'gallery') {
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $action = $_POST['action'] ?? '';

        // Scope helper for gallery
        $galleryScopeOk = function(?int $cid) use ($myScope, $managedChapterIds): bool {
            if ($myScope === 'global') return true;
            if ($cid === null) return in_array($myScope, ['regional']);
            return in_array($cid, $managedChapterIds, false);
        };

        if ($action === 'create_album') {
            $title = trim($_POST['title'] ?? '');
            $description = trim($_POST['description'] ?? '');
            $visibility = $_POST['visibility'] ?? 'public';
            $chapterId = !empty($_POST['chapter_id']) ? (int)$_POST['chapter_id'] : null;
            if (!$galleryScopeOk($chapterId)) {
                $error = 'Sem permissão para criar álbum neste capítulo.';
            } elseif ($title) {
                $stmt = db()->prepare('INSERT INTO albums (chapter_id, title, description, visibility, created_by, created_at) VALUES (?, ?, ?, ?, ?, NOW())');
                $stmt->execute([$chapterId, $title, $description, $visibility, $_SESSION['user']['id'] ?? null]);
                $albumId = (int)db()->lastInsertId();
                audit_log('create', 'album', $albumId, ['title' => $title]);
                $message = 'Álbum criado.';
            }
        }
        if ($action === 'upload_photo') {
            $title = trim($_POST['title'] ?? '');
            $tags = trim($_POST['tags'] ?? '');
            $visibility = $_POST['visibility'] ?? 'public';
            $albumId = !empty($_POST['album_id']) ? (int)$_POST['album_id'] : null;
            $chapterId = !empty($_POST['chapter_id']) ? (int)$_POST['chapter_id'] : null;
            if (!$galleryScopeOk($chapterId)) {
                $error = 'Sem permissão para enviar mídia para este capítulo.';
            } elseif (!empty($_FILES['photo'])) {
                $upload = handle_upload(
                    $_FILES['photo'],
                    $config['uploads']['photos_path'],
                    ['png', 'jpg', 'jpeg', 'gif', 'webp', 'mp4', 'webm'],
                    ['image/png', 'image/jpeg', 'image/gif', 'image/webp', 'video/mp4', 'video/webm'],
                    $config['uploads']['max_size']
                );
                if (!empty($upload['error'])) {
                    $error = $upload['error'];
                } else {
                    $relativePath = 'uploads/photos/' . basename($upload['path']);
                    $stmt = db()->prepare('INSERT INTO photos (chapter_id, album_id, title, tags, visibility, file_path, uploaded_by, created_at) VALUES (?, ?, ?, ?, ?, ?, ?, NOW())');
                    $stmt->execute([$chapterId, $albumId, $title, $tags, $visibility, $relativePath, $_SESSION['user']['id'] ?? null]);
                    $photoId = (int)db()->lastInsertId();
                    audit_log('upload', 'photo', $photoId, ['title' => $title]);
                    $message = 'Mídia enviada.';
                }
            }
        }
        if ($action === 'edit_photo') {
            $photoId = (int)($_POST['photo_id'] ?? 0);
            $title = trim($_POST['title'] ?? '');
            $tags = trim($_POST['tags'] ?? '');
            $visibility = $_POST['visibility'] ?? 'public';
            if ($photoId > 0 && $title) {
                $existPhoto = db()->prepare('SELECT chapter_id FROM photos WHERE id = ?');
                $existPhoto->execute([$photoId]);
                $existPhChId = $existPhoto->fetchColumn() ?: null;
                if (!$galleryScopeOk($existPhChId !== null ? (int)$existPhChId : null)) {
                    $error = 'Sem permissão para editar esta mídia.';
                } else {
                    $stmt = db()->prepare('UPDATE photos SET title=?, tags=?, visibility=? WHERE id=?');
                    $stmt->execute([$title, $tags, $visibility, $photoId]);
                    audit_log('update', 'photo', $photoId, ['title' => $title]);
                    $message = 'Mídia atualizada.';
                }
            }
        }
        if ($action === 'delete_album') {
            $albumId = (int)($_POST['album_id'] ?? 0);
            if ($albumId > 0) {
                $albumRow = db()->prepare('SELECT chapter_id FROM albums WHERE id = ?');
                $albumRow->execute([$albumId]);
                $albumChId = $albumRow->fetchColumn();
                if (!$galleryScopeOk($albumChId !== false ? (int)$albumChId : null)) {
                    $error = 'Sem permissão para excluir este álbum.';
                } else {
                    $photosInAlbum = db()->prepare('SELECT id, file_path FROM photos WHERE album_id = ?');
                    $photosInAlbum->execute([$albumId]);
                    foreach ($photosInAlbum as $p) {
                        $fp = __DIR__ . '/../public/' . ltrim($p['file_path'], '/');
                        if (file_exists($fp)) @unlink($fp);
                    }
                    db()->prepare('DELETE FROM photos WHERE album_id = ?')->execute([$albumId]);
                    db()->prepare('DELETE FROM albums WHERE id = ?')->execute([$albumId]);
                    audit_log('delete', 'album', $albumId, []);
                    $message = 'Álbum e suas mídias foram excluídos.';
                }
            }
        }

        if ($action === 'delete_photo') {
            $photoId = (int)($_POST['photo_id'] ?? 0);
            if ($photoId > 0) {
                $stmt = db()->prepare('SELECT file_path, chapter_id FROM photos WHERE id = ?');
                $stmt->execute([$photoId]);
                $photoRow = $stmt->fetch();
                if ($photoRow) {
                    $existPhChId = $photoRow['chapter_id'] !== null ? (int)$photoRow['chapter_id'] : null;
                    if (!$galleryScopeOk($existPhChId)) {
                        $error = 'Sem permissão para excluir esta mídia.';
                    } else {
                        $fullPath = __DIR__ . '/../' . $photoRow['file_path'];
                        if (file_exists($fullPath)) @unlink($fullPath);
                        $stmt = db()->prepare('DELETE FROM photos WHERE id = ?');
                        $stmt->execute([$photoId]);
                        audit_log('delete', 'photo', $photoId, []);
                        $message = 'Mídia excluída.';
                    }
                }
            }
        }
    }
}

// Data queries (scope-filtered)
if ($myScope !== 'global' && !empty($managedChapterIds)) {
    // Mostrar apenas usuários do escopo do admin logado
    $managed = implode(',', array_map('intval', $managedChapterIds));
    $usersInScope = db()->query("SELECT DISTINCT u.* FROM users u LEFT JOIN user_chapters uc ON uc.user_id = u.id WHERE uc.chapter_id IN ($managed) OR uc.chapter_id IS NULL ORDER BY u.created_at DESC")->fetchAll();
    // Incluir também usuários sem capítulo vinculado (membros sem escopo)
    $usersNoChapter = db()->query("SELECT u.* FROM users u WHERE NOT EXISTS (SELECT 1 FROM user_chapters uc WHERE uc.user_id = u.id) ORDER BY u.created_at DESC")->fetchAll();
    $usersById = [];
    foreach (array_merge($usersInScope, $usersNoChapter) as $u) { $usersById[$u['id']] = $u; }
    $users = array_values($usersById);
    // Sort by created_at desc
    usort($users, fn($a, $b) => strcmp($b['created_at'], $a['created_at']));
} else {
    $users = db()->query('SELECT * FROM users ORDER BY created_at DESC')->fetchAll();
}
if ($myScope === 'global') {
    $events = db()->query('SELECT * FROM events ORDER BY start_datetime ASC')->fetchAll();
    $documents = db()->query('SELECT * FROM documents ORDER BY created_at DESC')->fetchAll();
} elseif ($myScope === 'regional' && !empty($managedChapterIds)) {
    // Regional admins see their chapters' events + events with no chapter (regional events)
    $managed = implode(',', array_map('intval', $managedChapterIds));
    $events = db()->query("SELECT * FROM events WHERE chapter_id IS NULL OR chapter_id IN ($managed) ORDER BY start_datetime ASC")->fetchAll();
    $documents = db()->query("SELECT * FROM documents WHERE chapter_id IS NULL OR chapter_id IN ($managed) ORDER BY created_at DESC")->fetchAll();
} elseif (!empty($managedChapterIds)) {
    // Chapter/priory admins see ONLY their managed chapter's events (not NULL/regional ones)
    $managed = implode(',', array_map('intval', $managedChapterIds));
    $events = db()->query("SELECT * FROM events WHERE chapter_id IN ($managed) ORDER BY start_datetime ASC")->fetchAll();
    $documents = db()->query("SELECT * FROM documents WHERE chapter_id IN ($managed) ORDER BY created_at DESC")->fetchAll();
} else {
    $events = [];
    $documents = [];
}
$albums = db()->query('SELECT * FROM albums ORDER BY created_at DESC')->fetchAll();
$photos = db()->query('SELECT * FROM photos ORDER BY created_at DESC')->fetchAll();
$logs = db()->query('SELECT * FROM audit_log ORDER BY created_at DESC LIMIT 50')->fetchAll();
$allRoles = db()->query('SELECT * FROM roles ORDER BY hierarchy_level ASC')->fetchAll();
$allPermissions = db()->query('SELECT * FROM permissions ORDER BY category, slug')->fetchAll();
$allDegrees = db()->query('SELECT * FROM degrees ORDER BY sort_order')->fetchAll();
$allKnightGrades = db()->query('SELECT * FROM knight_grades ORDER BY sort_order')->fetchAll();
$allPriories = db()->query("SELECT * FROM chapters WHERE type = 'priorado' ORDER BY name")->fetchAll();
$allChaptersList = db()->query("SELECT * FROM chapters ORDER BY type, name")->fetchAll();

$pendingUsersForReview = [];
$pendingChapterIdsByUser = [];
$pendingReviewChapters = [];
$pendingReviewPriories = [];
$pendingReviewDegrees = $allDegrees;
$pendingReviewKnightGrades = $allKnightGrades;

if ($section === 'users') {
    $pendingUsersForReview = array_values(array_filter($users, fn($u) => ($u['status'] ?? 'active') === 'pending'));
    $pendingUserIds = array_map(fn($u) => (int)$u['id'], $pendingUsersForReview);

    if (!empty($pendingUserIds)) {
        $pendingUserPlaceholders = implode(',', array_fill(0, count($pendingUserIds), '?'));
        $stmt = db()->prepare("SELECT user_id, chapter_id FROM user_chapters WHERE user_id IN ($pendingUserPlaceholders) ORDER BY user_id ASC, chapter_id ASC");
        $stmt->execute($pendingUserIds);
        foreach ($stmt->fetchAll() as $pendingChapterLink) {
            $pendingChapterIdsByUser[(int)$pendingChapterLink['user_id']][] = (int)$pendingChapterLink['chapter_id'];
        }
    }

    if ($myScope === 'global') {
        $pendingReviewChapters = db()->query("SELECT * FROM chapters WHERE type = 'chapter' ORDER BY name")->fetchAll();
        $pendingReviewPriories = db()->query("SELECT * FROM chapters WHERE type = 'priorado' ORDER BY name")->fetchAll();
    } elseif (!empty($managedChapterIds)) {
        $pendingScopeIds = array_values(array_unique(array_map('intval', $managedChapterIds)));
        $pendingScopePlaceholders = implode(',', array_fill(0, count($pendingScopeIds), '?'));

        $stmt = db()->prepare("SELECT * FROM chapters WHERE id IN ($pendingScopePlaceholders) AND type = 'chapter' ORDER BY name");
        $stmt->execute($pendingScopeIds);
        $pendingReviewChapters = $stmt->fetchAll();

        $stmt = db()->prepare("SELECT * FROM chapters WHERE id IN ($pendingScopePlaceholders) AND type = 'priorado' ORDER BY name");
        $stmt->execute($pendingScopeIds);
        $pendingReviewPriories = $stmt->fetchAll();
    }
}

$pendingReviewDegreeIds = array_map('intval', array_column($pendingReviewDegrees, 'id'));
$pendingReviewKnightGradeIds = array_map('intval', array_column($pendingReviewKnightGrades, 'id'));
$pendingReviewChapterOptionIds = array_map('intval', array_column($pendingReviewChapters, 'id'));
$pendingReviewPrioryOptionIds = array_map('intval', array_column($pendingReviewPriories, 'id'));
$pendingReviewDegreesById = [];
foreach ($pendingReviewDegrees as $pendingReviewDegree) {
    $pendingReviewDegreesById[(int)$pendingReviewDegree['id']] = $pendingReviewDegree;
}

$leadershipInstitutions = [];
$leadershipTerms = [];
$leadershipTermsByInstitution = [];
$leadershipOfficersByTerm = [];
$leadershipEditTerm = null;
$leadershipEditOfficers = [];
$leadershipEditMissing = false;
$leadershipOfficerFormRowCount = 6;

if ($section === 'leadership') {
    if ($myScope === 'global') {
        $leadershipInstitutions = db()->query("SELECT * FROM chapters WHERE type IN ('chapter','regional','priorado') ORDER BY type ASC, name ASC")->fetchAll();
    } elseif (!empty($managedChapterIds)) {
        $leadershipScopePlaceholders = implode(',', array_fill(0, count($managedChapterIds), '?'));
        $stmt = db()->prepare("SELECT * FROM chapters WHERE id IN ($leadershipScopePlaceholders) AND type IN ('chapter','regional','priorado') ORDER BY type ASC, name ASC");
        $stmt->execute(array_map('intval', $managedChapterIds));
        $leadershipInstitutions = $stmt->fetchAll();
    }

    $leadershipInstitutions = array_values(array_filter(
        $leadershipInstitutions,
        fn($institution) => user_scope_includes((int)$institution['id'])
    ));
    $leadershipInstitutionIds = array_map(fn($institution) => (int)$institution['id'], $leadershipInstitutions);

    if (!empty($leadershipInstitutionIds)) {
        $leadershipPlaceholders = implode(',', array_fill(0, count($leadershipInstitutionIds), '?'));
        $stmt = db()->prepare(
            "SELECT lt.*, c.name AS institution_name, c.type AS institution_type, c.number AS institution_number
             FROM leadership_terms lt
             JOIN chapters c ON c.id = lt.chapter_id
             WHERE lt.chapter_id IN ($leadershipPlaceholders)
             ORDER BY c.type ASC, c.name ASC, lt.sort_order ASC, lt.start_date DESC, lt.id DESC"
        );
        $stmt->execute($leadershipInstitutionIds);
        $leadershipTerms = $stmt->fetchAll();

        foreach ($leadershipTerms as $term) {
            $leadershipTermsByInstitution[(int)$term['chapter_id']][] = $term;
        }

        $leadershipTermIds = array_map(fn($term) => (int)$term['id'], $leadershipTerms);
        if (!empty($leadershipTermIds)) {
            $termPlaceholders = implode(',', array_fill(0, count($leadershipTermIds), '?'));
            $stmt = db()->prepare("SELECT * FROM term_officers WHERE term_id IN ($termPlaceholders) ORDER BY term_id ASC, order_index ASC, id ASC");
            $stmt->execute($leadershipTermIds);
            foreach ($stmt->fetchAll() as $officer) {
                $leadershipOfficersByTerm[(int)$officer['term_id']][] = $officer;
            }
        }
    }

    $rawLeadershipEditTermId = $_GET['edit_leadership_term'] ?? 0;
    if (!is_array($rawLeadershipEditTermId) && ctype_digit((string)$rawLeadershipEditTermId)) {
        $leadershipEditTermId = (int)$rawLeadershipEditTermId;
        if ($leadershipEditTermId > 0) {
            foreach ($leadershipTerms as $term) {
                if ((int)$term['id'] === $leadershipEditTermId) {
                    $leadershipEditTerm = $term;
                    break;
                }
            }
            if ($leadershipEditTerm !== null) {
                $leadershipEditOfficers = $leadershipOfficersByTerm[$leadershipEditTermId] ?? [];
            } else {
                $leadershipEditMissing = true;
            }
        }
    } elseif ($rawLeadershipEditTermId !== 0 && $rawLeadershipEditTermId !== '') {
        $leadershipEditMissing = true;
    }

    $leadershipOfficerFormRowCount = max($leadershipOfficerFormRowCount, count($leadershipEditOfficers) + 1);
}
?>
<?php
$sectionTitles = [
    'dashboard' => 'Dashboard',
    'users' => 'Usuários',
    'roles' => 'Cargos e Permissões',
    'degrees' => 'Graus e Cavaleiros',
    'chapters' => 'Capítulos e Priorado',
    'leadership' => 'Gestões e Diretorias',
    'events' => 'Eventos',
    'gallery' => 'Galeria',
    'documents' => 'Documentos',
    'logs' => 'Auditoria',
];
$currentTitle = $sectionTitles[$section] ?? 'Painel';
$userInitials = mb_strtoupper(mb_substr($currentUser['name'] ?? 'A', 0, 1));
$roleLabel = $currentUser['_role']['name'] ?? 'Membro';
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= e($currentTitle) ?> · Painel Admin</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&family=Poppins:wght@600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="<?= asset_url('assets/css/styles.css') ?>">
    <style>
        :root { --accent: #9D00FF; }
        body { background: #0d0d14; margin: 0; }
        .admin-layout { min-height: 100vh; }
        .admin-content { min-height: calc(100vh - 64px); }
    </style>
</head>
<body>
<div class="admin-layout">
    <!-- Mobile overlay -->
    <div class="admin-overlay" id="adminOverlay" onclick="toggleSidebar()"></div>

    <!-- Sidebar -->
    <aside class="admin-sidebar" id="adminSidebar">
        <div class="sidebar-brand">
            <h2><span class="brand-icon">⚜</span> Região Norte</h2>
            <small>Painel Administrativo</small>
        </div>
        <nav class="sidebar-nav">
            <div class="nav-section-label">Principal</div>
            <a href="<?= url('admin/index.php?section=dashboard') ?>" class="<?= $section === 'dashboard' ? 'active' : '' ?>">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="3" width="7" height="7"/><rect x="14" y="3" width="7" height="7"/><rect x="3" y="14" width="7" height="7"/><rect x="14" y="14" width="7" height="7"/></svg>
                Dashboard
            </a>
            <a href="<?= url('admin/index.php?section=users') ?>" class="<?= $section === 'users' ? 'active' : '' ?>">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M23 21v-2a4 4 0 0 0-3-3.87"/><path d="M16 3.13a4 4 0 0 1 0 7.75"/></svg>
                Usuários
            </a>
            <a href="<?= url('admin/index.php?section=chapters') ?>" class="<?= $section === 'chapters' ? 'active' : '' ?>">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 2L2 7l10 5 10-5-10-5z"/><path d="M2 17l10 5 10-5"/><path d="M2 12l10 5 10-5"/></svg>
                Capítulos
            </a>
            <a href="<?= url('admin/index.php?section=leadership') ?>" class="<?= $section === 'leadership' ? 'active' : '' ?>">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M4 19.5A2.5 2.5 0 0 1 6.5 17H20"/><path d="M4 4.5A2.5 2.5 0 0 1 6.5 2H20v20H6.5A2.5 2.5 0 0 1 4 19.5z"/><path d="M8 7h8"/><path d="M8 11h8"/></svg>
                Gestões
            </a>
            <div class="nav-section-label">Conteúdo</div>
            <a href="<?= url('admin/index.php?section=events') ?>" class="<?= $section === 'events' ? 'active' : '' ?>">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="4" width="18" height="18" rx="2" ry="2"/><line x1="16" y1="2" x2="16" y2="6"/><line x1="8" y1="2" x2="8" y2="6"/><line x1="3" y1="10" x2="21" y2="10"/></svg>
                Eventos
            </a>
            <a href="<?= url('admin/index.php?section=gallery') ?>" class="<?= $section === 'gallery' ? 'active' : '' ?>">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="3" width="18" height="18" rx="2" ry="2"/><circle cx="8.5" cy="8.5" r="1.5"/><polyline points="21 15 16 10 5 21"/></svg>
                Galeria
            </a>
            <a href="<?= url('admin/index.php?section=documents') ?>" class="<?= $section === 'documents' ? 'active' : '' ?>">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><polyline points="14 2 14 8 20 8"/></svg>
                Documentos
            </a>
            <div class="nav-section-label">Sistema</div>
            <?php if (user_has_permission('gerenciar_cargos')): ?>
            <a href="<?= url('admin/index.php?section=roles') ?>" class="<?= $section === 'roles' ? 'active' : '' ?>">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 15a7 7 0 1 0 0-14 7 7 0 0 0 0 14z"/><path d="M8 21l1.5-3m5 3L13 18"/></svg>
                Cargos
            </a>
            <?php endif; ?>
            <?php if (user_has_permission('gerenciar_graus')): ?>
            <a href="<?= url('admin/index.php?section=degrees') ?>" class="<?= $section === 'degrees' ? 'active' : '' ?>">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><polygon points="12 2 15.09 8.26 22 9.27 17 14.14 18.18 21.02 12 17.77 5.82 21.02 7 14.14 2 9.27 8.91 8.26 12 2"/></svg>
                Graus
            </a>
            <?php endif; ?>
            <a href="<?= url('admin/index.php?section=covers') ?>" class="<?= $section === 'covers' ? 'active' : '' ?>">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="3" width="18" height="18" rx="2"/><circle cx="8.5" cy="8.5" r="1.5"/><polyline points="21 15 16 10 5 21"/></svg>
                Logos
            </a>
            <a href="<?= url('admin/index.php?section=logs') ?>" class="<?= $section === 'logs' ? 'active' : '' ?>">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><polyline points="22 12 18 12 15 21 9 3 6 12 2 12"/></svg>
                Auditoria
            </a>
            <a href="<?= url('logout') ?>" class="nav-logout">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4"/><polyline points="16 17 21 12 16 7"/><line x1="21" y1="12" x2="9" y2="12"/></svg>
                Sair
            </a>
        </nav>
        <div class="sidebar-footer">
            <div class="sidebar-user">
                <div class="sidebar-user-avatar"><?= e($userInitials) ?></div>
                <div class="sidebar-user-info">
                    <strong><?= e($currentUser['name'] ?? 'Admin') ?></strong>
                    <span><?= e($roleLabel) ?></span>
                </div>
            </div>
        </div>
    </aside>

    <!-- Top Bar -->
    <header class="admin-topbar">
        <div class="admin-topbar-left">
            <h1><?= e($currentTitle) ?></h1>
            <span class="topbar-badge"><?= e($roleLabel) ?></span>
        </div>
        <div class="admin-topbar-right">
            <span class="topbar-date"><?= date('d/m/Y') ?></span>
        </div>
    </header>

    <!-- Content -->
    <section class="admin-content">
        <?php if ($message): ?>
            <div class="notice notice-success" role="alert">✓ <?= e($message) ?></div>
        <?php endif; ?>
        <?php if ($error): ?>
            <div class="notice notice-error" role="alert">✕ <?= e($error) ?></div>
        <?php endif; ?>
        <?php if ($tempPassword): ?>
            <div class="notice notice-info" role="alert">🔑 Senha temporária: <strong><?= e($tempPassword) ?></strong></div>
        <?php endif; ?>

        <?php if ($section === 'dashboard'): ?>
            <!-- KPI Cards -->
            <?php $pendingCount = count(array_filter($users, fn($u) => ($u['status'] ?? 'active') === 'pending')); ?>
            <div class="kpi-grid">
                <div class="kpi-card">
                    <div class="kpi-icon kpi-purple">👥</div>
                    <div class="kpi-info">
                        <h3><?= count($users) ?></h3>
                        <span>Usuários cadastrados</span>
                    </div>
                </div>
                <div class="kpi-card">
                    <div class="kpi-icon kpi-orange">⏳</div>
                    <div class="kpi-info">
                        <h3><?= $pendingCount ?></h3>
                        <span>Cadastros pendentes</span>
                    </div>
                </div>
                <div class="kpi-card">
                    <div class="kpi-icon kpi-blue">📅</div>
                    <div class="kpi-info">
                        <h3><?= count($events) ?></h3>
                        <span>Eventos</span>
                    </div>
                </div>
                <div class="kpi-card">
                    <div class="kpi-icon kpi-green">📄</div>
                    <div class="kpi-info">
                        <h3><?= count($documents) ?></h3>
                        <span>Documentos</span>
                    </div>
                </div>
            </div>

            <!-- Activity Feed -->
            <div class="admin-section-title">Atividade recente</div>
            <div class="activity-grid">
                <div class="activity-card">
                    <div class="activity-card-header">
                        <h3>Novos usuários</h3>
                        <span class="activity-count"><?= min(count($users), 5) ?></span>
                    </div>
                    <ul class="activity-list">
                        <?php foreach (array_slice($users, 0, 5) as $user): ?>
                            <li>
                                <span class="activity-dot"></span>
                                <?= e($user['name']) ?> · <em><?php
                                    $rName = 'Membro';
                                    foreach ($allRoles as $r) { if ((int)($user['role_id'] ?? 0) === (int)$r['id']) { $rName = $r['name']; break; } }
                                    echo e($rName);
                                ?></em>
                                <span class="activity-meta"><?= date('d/m', strtotime($user['created_at'])) ?></span>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                </div>
                <div class="activity-card">
                    <div class="activity-card-header">
                        <h3>Próximos eventos</h3>
                        <span class="activity-count"><?= min(count($events), 5) ?></span>
                    </div>
                    <ul class="activity-list">
                        <?php foreach (array_slice($events, 0, 5) as $event): ?>
                            <li>
                                <span class="activity-dot dot-blue"></span>
                                <?= e($event['title']) ?>
                                <span class="activity-meta"><?= date('d/m', strtotime($event['start_datetime'])) ?></span>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                </div>
                <div class="activity-card">
                    <div class="activity-card-header">
                        <h3>Últimos uploads</h3>
                        <span class="activity-count"><?= min(count($documents), 5) ?></span>
                    </div>
                    <ul class="activity-list">
                        <?php foreach (array_slice($documents, 0, 5) as $upload): ?>
                            <li>
                                <span class="activity-dot dot-green"></span>
                                <?= e($upload['title']) ?>
                                <span class="activity-meta"><?= date('d/m', strtotime($upload['created_at'])) ?></span>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                </div>
                <div class="activity-card">
                    <div class="activity-card-header">
                        <h3>Últimos comunicados</h3>
                    </div>
                    <ul class="activity-list">
                        <?php foreach (db()->query('SELECT title, created_at FROM news_posts ORDER BY created_at DESC LIMIT 5')->fetchAll() as $post): ?>
                            <li>
                                <span class="activity-dot dot-orange"></span>
                                <?= e($post['title']) ?>
                                <span class="activity-meta"><?= date('d/m', strtotime($post['created_at'])) ?></span>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                </div>
            </div>
        <?php elseif ($section === 'users'): ?>
            <?php
                $pendingUsers = $pendingUsersForReview;
                $activeUsers = array_values(array_filter($users, fn($u) => ($u['status'] ?? 'active') !== 'pending'));
                $userDeleteDependencyCountsByUser = $loadUserAdminDeleteDependencyCounts(array_map(fn($u) => (int)$u['id'], $activeUsers));
            ?>
            <?php if (count($pendingUsers) > 0): ?>
            <div class="admin-card" style="border-left: 4px solid var(--purple-500);">
                <div class="admin-card-header">⏳ Cadastros pendentes de aprovação (<?= count($pendingUsers) ?>)</div>
                <p style="color:var(--gray-600);margin:.25rem 0 1rem;">
                    Revise os dados enviados no cadastro público, corrija quando necessário e salve ou aprove sem perder vínculos de capítulo, grau, cavaleiro ou priorado.
                </p>
                <div class="pending-review-list" style="display:grid;gap:1rem;">
                    <?php foreach ($pendingUsers as $pUser): ?>
                        <?php
                            $pendingUserId = (int)$pUser['id'];
                            $pendingFieldPrefix = 'pending-' . $pendingUserId;
                            $pendingSelectedChapterIds = array_values(array_unique(array_map('intval', $pendingChapterIdsByUser[$pendingUserId] ?? [])));
                            $pendingCurrentDegreeId = (int)($pUser['degree_id'] ?? 0);
                            $pendingCurrentKnightGradeId = (int)($pUser['knight_grade_id'] ?? 0);
                            $pendingCurrentPrioryId = (int)($pUser['priory_id'] ?? 0);
                            $pendingCurrentDegree = $pendingReviewDegreesById[$pendingCurrentDegreeId] ?? null;
                            $pendingDegreeAllowsKnight = $pendingCurrentDegree && (int)$pendingCurrentDegree['has_knight_option'] === 1;
                            $pendingShowKnightDetails = !empty($pUser['is_knight']) && $pendingDegreeAllowsKnight;
                        ?>
                        <section class="pending-review-panel" data-pending-review-panel data-pending-user-id="<?= $pendingUserId ?>" aria-labelledby="<?= e($pendingFieldPrefix) ?>-heading" style="border:1px solid var(--gray-200);border-radius:12px;padding:1rem;background:#fff;">
                            <details open>
                                <summary style="cursor:pointer;font-weight:700;color:var(--purple-700);" id="<?= e($pendingFieldPrefix) ?>-heading">
                                    <?= e($pUser['name'] ?: 'Cadastro sem nome') ?> · <?= e($pUser['email'] ?: 'sem email') ?> · <?= date('d/m/Y', strtotime($pUser['created_at'])) ?>
                                </summary>
                                <form method="post" class="admin-form-grid pending-review-form" data-pending-review-form data-pending-user-id="<?= $pendingUserId ?>" style="margin-top:1rem;">
                                    <?= csrf_field() ?>
                                    <input type="hidden" name="user_id" value="<?= $pendingUserId ?>">

                                    <div class="form-control">
                                        <label for="<?= e($pendingFieldPrefix) ?>-name">Nome completo</label>
                                        <input type="text" id="<?= e($pendingFieldPrefix) ?>-name" name="name" required maxlength="120" value="<?= e($pUser['name'] ?? '') ?>">
                                    </div>

                                    <div class="form-control">
                                        <label for="<?= e($pendingFieldPrefix) ?>-email">Email</label>
                                        <input type="email" id="<?= e($pendingFieldPrefix) ?>-email" name="email" required maxlength="190" value="<?= e($pUser['email'] ?? '') ?>">
                                    </div>

                                    <div class="form-control">
                                        <label for="<?= e($pendingFieldPrefix) ?>-member-id">ID de membro</label>
                                        <input type="text" id="<?= e($pendingFieldPrefix) ?>-member-id" name="member_id" required maxlength="50" value="<?= e($pUser['member_id'] ?? '') ?>">
                                    </div>

                                    <div class="form-control">
                                        <label for="<?= e($pendingFieldPrefix) ?>-degree">Grau</label>
                                        <select id="<?= e($pendingFieldPrefix) ?>-degree" name="degree_id" required data-pending-degree>
                                            <option value="">Selecione...</option>
                                            <?php foreach ($pendingReviewDegrees as $degree): ?>
                                                <option value="<?= e($degree['id']) ?>" data-knight="<?= (int)$degree['has_knight_option'] ?>" <?= $pendingCurrentDegreeId === (int)$degree['id'] ? 'selected' : '' ?>><?= e($degree['name']) ?></option>
                                            <?php endforeach; ?>
                                            <?php if ($pendingCurrentDegreeId > 0 && !in_array($pendingCurrentDegreeId, $pendingReviewDegreeIds, true)): ?>
                                                <option value="<?= $pendingCurrentDegreeId ?>" data-knight="0" selected>Grau atual #<?= $pendingCurrentDegreeId ?> (indisponível)</option>
                                            <?php endif; ?>
                                        </select>
                                    </div>

                                    <div class="form-control" data-pending-knight-section style="<?= $pendingDegreeAllowsKnight ? '' : 'display:none;' ?>">
                                        <label class="checkbox-label" for="<?= e($pendingFieldPrefix) ?>-is-knight">
                                            <input type="checkbox" id="<?= e($pendingFieldPrefix) ?>-is-knight" name="is_knight" value="1" data-pending-knight-toggle <?= !empty($pUser['is_knight']) ? 'checked' : '' ?>>
                                            <span>É cavaleiro?</span>
                                        </label>
                                    </div>

                                    <div data-pending-knight-details style="<?= $pendingShowKnightDetails ? 'display:contents;' : 'display:none;' ?>">
                                        <div class="form-control">
                                            <label for="<?= e($pendingFieldPrefix) ?>-priory">Priorado</label>
                                            <select id="<?= e($pendingFieldPrefix) ?>-priory" name="priory_id">
                                                <option value="">Nenhum priorado</option>
                                                <?php foreach ($pendingReviewPriories as $priory): ?>
                                                    <option value="<?= e($priory['id']) ?>" <?= $pendingCurrentPrioryId === (int)$priory['id'] ? 'selected' : '' ?>><?= e($priory['name']) ?></option>
                                                <?php endforeach; ?>
                                                <?php if ($pendingCurrentPrioryId > 0 && !in_array($pendingCurrentPrioryId, $pendingReviewPrioryOptionIds, true)): ?>
                                                    <option value="<?= $pendingCurrentPrioryId ?>" selected>Priorado atual #<?= $pendingCurrentPrioryId ?> (fora do escopo ou indisponível)</option>
                                                <?php endif; ?>
                                            </select>
                                        </div>

                                        <div class="form-control">
                                            <label for="<?= e($pendingFieldPrefix) ?>-knight-grade">Grau de cavaleiro</label>
                                            <select id="<?= e($pendingFieldPrefix) ?>-knight-grade" name="knight_grade_id">
                                                <option value="">Selecione...</option>
                                                <?php foreach ($pendingReviewKnightGrades as $knightGrade): ?>
                                                    <option value="<?= e($knightGrade['id']) ?>" <?= $pendingCurrentKnightGradeId === (int)$knightGrade['id'] ? 'selected' : '' ?>><?= e($knightGrade['name']) ?></option>
                                                <?php endforeach; ?>
                                                <?php if ($pendingCurrentKnightGradeId > 0 && !in_array($pendingCurrentKnightGradeId, $pendingReviewKnightGradeIds, true)): ?>
                                                    <option value="<?= $pendingCurrentKnightGradeId ?>" selected>Grau de cavaleiro atual #<?= $pendingCurrentKnightGradeId ?> (indisponível)</option>
                                                <?php endif; ?>
                                            </select>
                                        </div>
                                    </div>

                                    <div class="form-control" style="grid-column:1/-1;">
                                        <label for="<?= e($pendingFieldPrefix) ?>-chapters">Capítulo(s) a que pertence</label>
                                        <small style="color:var(--gray-600);display:block;margin-bottom:.4rem;">
                                            Segure <strong>Ctrl</strong> (ou <strong>Cmd</strong> no Mac) para selecionar mais de um. Administradores com escopo limitado só podem salvar/aprovar capítulos gerenciados.
                                        </small>
                                        <select id="<?= e($pendingFieldPrefix) ?>-chapters" name="user_chapters[]" multiple style="min-height:120px;" data-pending-chapters>
                                            <?php foreach ($pendingReviewChapters as $chapter): ?>
                                                <option value="<?= e($chapter['id']) ?>" <?= in_array((int)$chapter['id'], $pendingSelectedChapterIds, true) ? 'selected' : '' ?>><?= e($chapter['name']) ?></option>
                                            <?php endforeach; ?>
                                            <?php foreach ($pendingSelectedChapterIds as $selectedChapterId): ?>
                                                <?php if (!in_array($selectedChapterId, $pendingReviewChapterOptionIds, true)): ?>
                                                    <option value="<?= $selectedChapterId ?>" selected>Capítulo atual #<?= $selectedChapterId ?> (fora do escopo ou indisponível)</option>
                                                <?php endif; ?>
                                            <?php endforeach; ?>
                                        </select>
                                        <?php if (empty($pendingReviewChapters)): ?>
                                            <small style="color:#b45309;display:block;margin-top:.4rem;">Nenhum capítulo disponível no seu escopo; salvar/aprovar sem capítulo exibirá erro de autorização para administradores não globais.</small>
                                        <?php endif; ?>
                                    </div>

                                    <div style="grid-column:1/-1;display:flex;flex-wrap:wrap;gap:.75rem;align-items:center;margin-top:.25rem;">
                                        <button class="btn btn-outline btn-sm" type="submit" name="action" value="save_pending_user">Salvar revisão</button>
                                        <button class="btn btn-sm" type="submit" name="action" value="approve_pending_user" style="background:#16a34a;color:#fff;">✓ Aprovar com dados revisados</button>
                                    </div>
                                </form>
                                <form method="post" style="margin-top:.75rem;" onsubmit="return confirm('Rejeitar este cadastro?')">
                                    <?= csrf_field() ?>
                                    <input type="hidden" name="action" value="reject_user">
                                    <input type="hidden" name="user_id" value="<?= $pendingUserId ?>">
                                    <button class="btn btn-danger btn-sm" type="submit">✕ Rejeitar cadastro</button>
                                </form>
                            </details>
                        </section>
                    <?php endforeach; ?>
                </div>
            </div>
            <script>
            (function() {
                document.querySelectorAll('[data-pending-review-form]').forEach(function(form) {
                    const degreeSelect = form.querySelector('[data-pending-degree]');
                    const knightSection = form.querySelector('[data-pending-knight-section]');
                    const knightToggle = form.querySelector('[data-pending-knight-toggle]');
                    const knightDetails = form.querySelector('[data-pending-knight-details]');
                    if (!degreeSelect || !knightSection || !knightToggle || !knightDetails) return;

                    function syncPendingKnightFields() {
                        const selectedOption = degreeSelect.options[degreeSelect.selectedIndex];
                        const hasKnightOption = selectedOption && selectedOption.dataset.knight === '1';
                        knightSection.style.display = hasKnightOption ? '' : 'none';
                        if (!hasKnightOption) {
                            knightToggle.checked = false;
                        }
                        knightDetails.style.display = knightToggle.checked ? 'contents' : 'none';
                    }

                    degreeSelect.addEventListener('change', syncPendingKnightFields);
                    knightToggle.addEventListener('change', syncPendingKnightFields);
                    syncPendingKnightFields();
                });
            })();
            </script>
            <?php endif; ?>
            <div class="admin-card">
                <div class="admin-card-header">➕ Criar novo usuário</div>
                <form method="post" class="admin-form-grid">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="create_user">
                    <div class="form-control">
                        <label>Nome</label>
                        <input type="text" name="name" placeholder="Nome completo" required>
                    </div>
                    <div class="form-control">
                        <label>Email</label>
                        <input type="email" name="email" placeholder="Email" required>
                    </div>
                    <div class="form-control">
                        <label>Cargo</label>
                        <select name="role_id">
                            <?php foreach ($allRoles as $r): ?>
                                <option value="<?= e($r['id']) ?>"><?= e($r['name']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="form-control">
                        <label>Instituição gerenciada</label>
                        <small style="color:var(--gray-600);display:block;margin-bottom:.4rem;">Capítulo/Regional que este usuário administra (MC, MCR). Deixe em branco para membros sem cargo gestor.</small>
                        <select name="managed_chapter_id">
                            <option value="">Nenhuma</option>
                            <?php foreach ($allChaptersList as $ch):
                                $typeLabel = match($ch['type']) {
                                    'chapter'  => 'Capítulo',
                                    'priorado' => 'Priorado',
                                    'regional' => 'Regional',
                                    default    => $ch['type']
                                };
                            ?>
                                <option value="<?= e($ch['id']) ?>"><?= e($ch['name']) ?> (<?= $typeLabel ?>)</option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="form-control" style="grid-column:1/-1;">
                        <label>Instituições vinculadas (membro)</label>
                        <small style="color:var(--gray-600);display:block;margin-bottom:.4rem;">Segure <strong>Ctrl</strong> (ou <strong>Cmd</strong> no Mac) para selecionar mais de uma.</small>
                        <select name="user_chapters[]" multiple style="min-height:120px;">
                            <?php foreach ($allChaptersList as $ch):
                                $typeLabel = match($ch['type']) {
                                    'chapter'  => 'Capítulo',
                                    'priorado' => 'Priorado',
                                    'regional' => 'Regional',
                                    default    => $ch['type']
                                };
                            ?>
                                <option value="<?= e($ch['id']) ?>"><?= e($ch['name']) ?> (<?= $typeLabel ?>)</option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="form-control">
                        <button class="btn btn-sm" type="submit">Criar usuário</button>
                    </div>
                </form>
            </div>
            <div class="admin-table-wrapper">
            <table class="table">
                <thead>
                    <tr>
                        <th>Nome</th>
                        <th>Email</th>
                        <th>Cargo</th>
                        <th>Gerencia</th>
                        <th>Membro de</th>
                        <th>Grau</th>
                        <th>Status</th>
                        <th>Ações</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($activeUsers as $user): ?>
                        <?php
                            $userStatus = $user['status'] ?? ($user['active'] ? 'active' : 'rejected');
                            $statusLabel = match($userStatus) {
                                'pending' => '⏳ Pendente',
                                'active' => '● Ativo',
                                'rejected' => '○ Rejeitado',
                                default => '? ' . $userStatus
                            };
                            $statusClass = match($userStatus) {
                                'active' => 'status-active',
                                'pending' => 'status-pending',
                                default => 'status-inactive'
                            };
                            $uRoleName = 'Membro';
                            foreach ($allRoles as $r) { if ((int)($user['role_id'] ?? 0) === (int)$r['id']) { $uRoleName = $r['name']; break; } }
                            $uChapters = db()->prepare('SELECT c.id, c.name FROM chapters c JOIN user_chapters uc ON uc.chapter_id = c.id WHERE uc.user_id = ?');
                            $uChapters->execute([$user['id']]);
                            $uChapterRows = $uChapters->fetchAll();
                            $uChapterNames = array_column($uChapterRows, 'name');
                            $uChapterIds = array_map('intval', array_column($uChapterRows, 'id'));
                            // Managed chapter name
                            $uManagedName = '-';
                            if (!empty($user['managed_chapter_id'])) {
                                $mcStmt = db()->prepare('SELECT name FROM chapters WHERE id = ?');
                                $mcStmt->execute([$user['managed_chapter_id']]);
                                $uManagedName = $mcStmt->fetchColumn() ?: '-';
                            } elseif (!empty($user['priory_id'])) {
                                $mcStmt = db()->prepare('SELECT name FROM chapters WHERE id = ?');
                                $mcStmt->execute([$user['priory_id']]);
                                $uManagedName = $mcStmt->fetchColumn() ?: '-';
                            }
                            $uDegreeName = '-';
                            if ($user['degree_id']) { foreach ($allDegrees as $d) { if ((int)$d['id'] === (int)$user['degree_id']) { $uDegreeName = $d['name']; break; } } }
                            if ($user['is_knight']) {
                                $kgName = '';
                                foreach ($allKnightGrades as $kg) { if ((int)($user['knight_grade_id'] ?? 0) === (int)$kg['id']) { $kgName = $kg['name']; break; } }
                                $uDegreeName .= ' · ⚔' . ($kgName ?: 'Cavaleiro');
                            }
                            $resetTargetInstitutionIds = $uChapterIds;
                            foreach (['managed_chapter_id', 'priory_id'] as $resetInstitutionField) {
                                $resetInstitutionId = (int)($user[$resetInstitutionField] ?? 0);
                                if ($resetInstitutionId > 0) {
                                    $resetTargetInstitutionIds[] = $resetInstitutionId;
                                }
                            }
                            $resetTargetInstitutionIds = array_values(array_unique($resetTargetInstitutionIds));
                            sort($resetTargetInstitutionIds);
                            $canRenderActiveUserMutation = $userAdminCanRenderActiveUserMutation($user, $resetTargetInstitutionIds);
                            $canRenderResetPassword = $userAdminCanRenderResetPassword($user, $resetTargetInstitutionIds);
                            $canRenderDeleteUser = $userAdminCanRenderDeleteUser($user, $resetTargetInstitutionIds);
                            $deleteDependencyCounts = $userDeleteDependencyCountsByUser[(int)$user['id']] ?? [
                                'event_rsvp_count' => 0,
                                'notifications_count' => 0,
                                'user_chapters_count' => 0,
                                'content_author_count' => 0,
                                'audit_reference_count' => 0,
                                'counts_available' => false,
                            ];
                            $deleteCountsAvailable = !empty($deleteDependencyCounts['counts_available']);
                        ?>
                        <tr<?= (isset($_GET['edit_user']) && (int)$_GET['edit_user'] === (int)$user['id']) ? ' style="background:rgba(157,0,255,0.06);"' : '' ?>>
                            <td><?= e($user['name']) ?></td>
                            <td style="font-size:.82rem;"><?= e($user['email']) ?></td>
                            <td><span class="status-badge status-active"><?= e($uRoleName) ?></span></td>
                            <td style="font-size:.82rem;color:var(--purple-600);"><?= e($uManagedName) ?></td>
                            <td style="font-size:.82rem;"><?= $uChapterNames ? e(implode(', ', $uChapterNames)) : '-' ?></td>
                            <td style="font-size:.82rem;"><?= e($uDegreeName) ?></td>
                            <td><span class="status-badge <?= $statusClass ?>"><?= $statusLabel ?></span></td>
                            <td>
                                <div class="btn-group">
                                <?php if ($canRenderActiveUserMutation): ?>
                                <a class="btn btn-outline btn-sm" href="?section=users&edit_user=<?= $user['id'] ?>">✏ Editar</a>
                                <form method="post" style="display:inline-block">
                                    <?= csrf_field() ?>
                                    <input type="hidden" name="action" value="toggle_user">
                                    <input type="hidden" name="user_id" value="<?= e($user['id']) ?>">
                                    <input type="hidden" name="active" value="<?= $user['active'] ? 0 : 1 ?>">
                                    <button class="btn btn-outline btn-sm" type="submit"><?= $user['active'] ? 'Desativar' : 'Ativar' ?></button>
                                </form>
                                <?php endif; ?>
                                <?php if ($canRenderResetPassword): ?>
                                <form method="post" style="display:inline-block">
                                    <?= csrf_field() ?>
                                    <input type="hidden" name="action" value="reset_password">
                                    <input type="hidden" name="user_id" value="<?= e($user['id']) ?>">
                                    <button class="btn btn-sm" type="submit">Reset senha</button>
                                </form>
                                <?php endif; ?>
                                <?php if ($canRenderDeleteUser): ?>
                                <button
                                    class="btn btn-danger btn-sm"
                                    type="button"
                                    data-delete-user-trigger
                                    data-user-id="<?= e($user['id']) ?>"
                                    data-user-name="<?= e($user['name']) ?>"
                                    data-user-email="<?= e($user['email']) ?>"
                                    data-counts-available="<?= $deleteCountsAvailable ? '1' : '0' ?>"
                                    data-event-rsvp-count="<?= (int)$deleteDependencyCounts['event_rsvp_count'] ?>"
                                    data-notifications-count="<?= (int)$deleteDependencyCounts['notifications_count'] ?>"
                                    data-user-chapters-count="<?= (int)$deleteDependencyCounts['user_chapters_count'] ?>"
                                    data-content-author-count="<?= (int)$deleteDependencyCounts['content_author_count'] ?>"
                                    data-audit-reference-count="<?= (int)$deleteDependencyCounts['audit_reference_count'] ?>"
                                    aria-haspopup="dialog"
                                    aria-controls="user-delete-modal"
                                >Excluir</button>
                                <?php endif; ?>
                                </div>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
            </div>

            <?php if (user_has_permission('editar_usuarios')): ?>
            <div class="modal" id="user-delete-modal" aria-hidden="true" role="dialog" aria-modal="true" aria-labelledby="user-delete-modal-title" aria-describedby="user-delete-modal-description">
                <div class="modal-content" style="max-width:680px;max-height:90vh;overflow:auto;">
                    <button class="modal-close" type="button" data-delete-modal-close aria-label="Fechar confirmação de exclusão">×</button>
                    <h3 id="user-delete-modal-title" style="font-family:'Poppins',sans-serif;margin:0 2rem .75rem 0;color:#991b1b;">Excluir usuário</h3>
                    <p id="user-delete-modal-description" style="color:var(--gray-700);margin:0 0 1rem;">
                        Esta ação é irreversível. RSVP, notificações e vínculos de capítulo serão removidos; autoria de conteúdos e registros de auditoria existentes serão anonimizados quando possível.
                    </p>

                    <div style="border:1px solid #fecaca;background:#fff7f7;border-radius:12px;padding:1rem;margin-bottom:1rem;">
                        <p style="margin:0 0 .35rem;font-weight:700;color:#7f1d1d;">Usuário selecionado</p>
                        <p style="margin:0;color:#111827;"><strong id="delete-modal-user-name">-</strong></p>
                        <p style="margin:.15rem 0 0;color:#4b5563;font-size:.9rem;" id="delete-modal-user-email">-</p>
                    </div>

                    <div id="delete-modal-dependency-summary" aria-live="polite" style="border:1px solid var(--gray-200);border-radius:12px;padding:1rem;margin-bottom:1rem;">
                        <p style="margin:0 0 .5rem;font-weight:700;">Impactos estimados antes da exclusão</p>
                        <ul style="margin:.25rem 0 .75rem 1.1rem;padding:0;color:var(--gray-700);font-size:.9rem;">
                            <li><strong id="delete-dependency-count-event-rsvp">0</strong> RSVP(s) serão removidos.</li>
                            <li><strong id="delete-dependency-count-notifications">0</strong> notificação(ões) serão removidas.</li>
                            <li><strong id="delete-dependency-count-user-chapters">0</strong> vínculo(s) de capítulo/priorado serão removidos.</li>
                            <li><strong id="delete-dependency-count-content-author">0</strong> referência(s) de autoria/envio em conteúdos serão anonimizadas.</li>
                            <li><strong id="delete-dependency-count-audit-reference">0</strong> referência(s) antigas de auditoria serão anonimizadas.</li>
                        </ul>
                        <p id="delete-dependency-count-warning" hidden style="margin:0;color:#b45309;font-weight:600;font-size:.86rem;">
                            As contagens não puderam ser carregadas com segurança; trate os impactos como desconhecidos. A validação e a transação do servidor continuam obrigatórias.
                        </p>
                    </div>

                    <form method="post" id="user-delete-modal-form" style="display:grid;gap:1rem;">
                        <?= csrf_field() ?>
                        <input type="hidden" name="action" value="delete_user">
                        <input type="hidden" name="user_id" id="delete-modal-user-id" value="">

                        <fieldset style="border:1px solid var(--gray-200);border-radius:12px;padding:1rem;">
                            <legend style="font-weight:700;color:var(--gray-900);padding:0 .35rem;">Modo de exclusão</legend>
                            <p style="margin:.25rem 0 .75rem;color:var(--gray-700);font-size:.9rem;">No schema atual, ambos os modos executam a mesma limpeza segura de exclusão real: RSVP, notificações e vínculos privados são removidos, e conteúdo/auditoria ficam anônimos quando a tabela permite. A escolha registra a intenção administrativa no log.</p>
                            <label class="checkbox-label" for="delete-mode-apagar-vinculos" style="align-items:flex-start;margin:.35rem 0;">
                                <input type="radio" id="delete-mode-apagar-vinculos" name="delete_mode" value="apagar_vinculos" required>
                                <span><strong>Priorizar remoção de vínculos privados</strong><br><small>Executa a limpeza segura e registra que a intenção principal foi remover vínculos privados do usuário.</small></span>
                            </label>
                            <label class="checkbox-label" for="delete-mode-preservar-historico" style="align-items:flex-start;margin:.35rem 0 0;">
                                <input type="radio" id="delete-mode-preservar-historico" name="delete_mode" value="preservar_historico" required>
                                <span><strong>Priorizar preservação de histórico possível</strong><br><small>Executa a mesma limpeza segura e registra que a intenção principal foi preservar conteúdo/auditoria com autor anônimo quando possível.</small></span>
                            </label>
                        </fieldset>

                        <div class="form-control">
                            <label for="confirm-user-delete-email">Digite exatamente o email exibido acima para confirmar</label>
                            <input type="email" id="confirm-user-delete-email" name="confirm_user_email" required autocomplete="off" inputmode="email" aria-describedby="confirm-user-delete-email-help">
                            <small id="confirm-user-delete-email-help" style="color:var(--gray-600);">O servidor compara este valor com o email atual do usuário antes da exclusão.</small>
                        </div>

                        <label class="checkbox-label" for="confirm-user-delete-ack" style="align-items:flex-start;color:#7f1d1d;">
                            <input type="checkbox" id="confirm-user-delete-ack" name="confirm_user_delete_ack" value="1" required>
                            <span>Entendo que a exclusão é permanente, que RSVP/notificações/vínculos privados serão removidos e que histórico de conteúdo/auditoria será anonimizado onde possível.</span>
                        </label>

                        <div style="display:flex;flex-wrap:wrap;gap:.75rem;justify-content:flex-end;">
                            <button type="button" class="btn btn-outline btn-sm" data-delete-modal-close>Cancelar</button>
                            <button type="submit" class="btn btn-danger btn-sm">Confirmar exclusão permanente</button>
                        </div>
                    </form>
                </div>
            </div>
            <?php endif; ?>

            <?php
                // ── Edit User Panel ──
                $editUser = null;
                $editUserChapterIds = [];
                if (!empty($_GET['edit_user'])) {
                    $editErrors = [];
                    $euId = $parseUserAdminPositiveInt($_GET['edit_user'] ?? null, 'Usuário', $editErrors, true);
                    if ($euId !== null) {
                        $editUser = $loadUserAdminTarget($euId, false);
                        if ($editUser) {
                            $stmt2 = db()->prepare('SELECT chapter_id FROM user_chapters WHERE user_id = ?');
                            $stmt2->execute([$euId]);
                            $editUserChapterIds = array_map('intval', $stmt2->fetchAll(PDO::FETCH_COLUMN));
                            $editInstitutionIds = $editUserChapterIds;
                            foreach (['managed_chapter_id', 'priory_id'] as $editInstitutionField) {
                                $editInstitutionId = (int)($editUser[$editInstitutionField] ?? 0);
                                if ($editInstitutionId > 0) {
                                    $editInstitutionIds[] = $editInstitutionId;
                                }
                            }
                            $editInstitutionIds = array_values(array_unique($editInstitutionIds));
                            sort($editInstitutionIds);
                            if (!$userAdminCanRenderActiveUserMutation($editUser, $editInstitutionIds)) {
                                $editUser = null;
                                $editUserChapterIds = [];
                                $editErrors[] = 'Sem permissão para editar este usuário pelo fluxo de usuários ativos.';
                            }
                        } else {
                            $editErrors[] = 'Usuário não encontrado para edição.';
                        }
                    }
                    if (!empty($editErrors) && $_SERVER['REQUEST_METHOD'] !== 'POST' && $error === null) {
                        $error = implode(' ', array_values(array_unique($editErrors)));
                    }
                }
            ?>
            <?php if ($editUser): ?>
            <div class="admin-card" style="border-left:4px solid var(--purple-500);" id="editUserForm">
                <div class="admin-card-header">✏ Editar: <?= e($editUser['name']) ?> (<?= e($editUser['email']) ?>)</div>
                <form method="post">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="update_user">
                    <input type="hidden" name="user_id" value="<?= $editUser['id'] ?>">
                    <div class="admin-form-grid">
                        <div class="form-control">
                            <label>Nome</label>
                            <input type="text" name="name" value="<?= e($editUser['name']) ?>" required>
                        </div>
                        <div class="form-control">
                            <label>Cargo</label>
                            <select name="role_id" id="editRoleSelect">
                                <?php
                                    $assignableForEdit = assignable_roles();
                                    $assignableForEditIds = array_column($assignableForEdit, 'id');
                                    // Always include the user's current role even if not in assignable list (for display)
                                    $rolesForEdit = $assignableForEdit;
                                    $currentRoleId = (int)($editUser['role_id'] ?? 0);
                                    if ($currentRoleId && !in_array($currentRoleId, $assignableForEditIds)) {
                                        foreach ($allRoles as $r) {
                                            if ((int)$r['id'] === $currentRoleId) { $rolesForEdit[] = $r; break; }
                                        }
                                    }
                                    usort($rolesForEdit, fn($a,$b) => (int)$a['hierarchy_level'] - (int)$b['hierarchy_level']);
                                    foreach ($rolesForEdit as $r):
                                        $isAssignable = in_array((int)$r['id'], $assignableForEditIds);
                                ?>
                                    <option value="<?= e($r['id']) ?>"
                                        data-scope="<?= e($r['scope_type']) ?>"
                                        data-slug="<?= e($r['slug']) ?>"
                                        <?= $currentRoleId === (int)$r['id'] ? 'selected' : '' ?>
                                        <?= !$isAssignable ? 'disabled' : '' ?>
                                        <?= !$isAssignable ? 'style="color:var(--gray-400);"' : '' ?>
                                    ><?= e($r['name']) ?><?= !$isAssignable ? ' (sem permissão para atribuir)' : '' ?></option>
                                <?php endforeach; ?>
                            </select>
                            <small id="roleScopeHint" style="color:var(--gray-600);margin-top:.25rem;display:block;"></small>
                        </div>
                        <div class="form-control">
                            <label>Grau</label>
                            <select name="degree_id" id="editDegreeSelect">
                                <option value="">Sem grau</option>
                                <?php foreach ($allDegrees as $d): ?>
                                    <option value="<?= e($d['id']) ?>"
                                        data-knight="<?= $d['has_knight_option'] ?>"
                                        <?= (int)($editUser['degree_id'] ?? 0) === (int)$d['id'] ? 'selected' : '' ?>
                                    ><?= e($d['name']) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="form-control" id="editKnightSection">
                            <label class="checkbox-label">
                                <input type="checkbox" name="is_knight" value="1" id="editIsKnight" <?= $editUser['is_knight'] ? 'checked' : '' ?>>
                                <span>É cavaleiro?</span>
                            </label>
                        </div>
                        <div class="form-control" id="editKnightGradeSection">
                            <label>Grau de cavaleiro</label>
                            <select name="knight_grade_id">
                                <option value="">Selecione...</option>
                                <?php foreach ($allKnightGrades as $kg): ?>
                                    <option value="<?= e($kg['id']) ?>" <?= (int)($editUser['knight_grade_id'] ?? 0) === (int)$kg['id'] ? 'selected' : '' ?>><?= e($kg['name']) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="form-control" id="editPriorySection">
                            <label>Priorado (ICC gerencia)</label>
                            <select name="priory_id">
                                <option value="">Nenhum</option>
                                <?php
                                    $editPrioriesForScope = $myScope === 'global'
                                        ? $allPriories
                                        : array_values(array_filter($allPriories, fn($pri) => in_array((int)$pri['id'], $managedChapterIds, true)));
                                    foreach ($editPrioriesForScope as $pri):
                                ?>
                                    <option value="<?= e($pri['id']) ?>" <?= (int)($editUser['priory_id'] ?? 0) === (int)$pri['id'] ? 'selected' : '' ?>><?= e($pri['name']) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="form-control" id="editManagedChapterSection">
                            <label id="editManagedChapterLabel">Capítulo/Regional gerenciado(a)</label>
                            <small style="color:var(--gray-600);display:block;margin-bottom:.4rem;" id="editManagedChapterHint">
                                Selecione a instituição que este usuário administra (diferente das que é apenas membro).
                            </small>
                            <select name="managed_chapter_id" id="editManagedChapterSelect">
                                <option value="">Nenhum (usa capítulos vinculados)</option>
                                <?php
                                    $allChaptersForManaged = $myScope === 'global'
                                        ? db()->query("SELECT * FROM chapters ORDER BY type DESC, name ASC")->fetchAll()
                                        : array_values(array_filter($chaptersDetail, fn($mch) => in_array((int)$mch['id'], $managedChapterIds, true)));
                                    foreach ($allChaptersForManaged as $mch):
                                        $mTypeLabel = match($mch['type']) {
                                            'chapter'  => 'Capítulo',
                                            'priorado' => 'Priorado',
                                            'regional' => 'Regional',
                                            default    => $mch['type']
                                        };
                                ?>
                                    <option value="<?= e($mch['id']) ?>"
                                        data-type="<?= e($mch['type']) ?>"
                                        <?= (int)($editUser['managed_chapter_id'] ?? 0) === (int)$mch['id'] ? 'selected' : '' ?>
                                    ><?= e($mch['name']) ?> (<?= $mTypeLabel ?>)</option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                    </div>
                    <div class="form-control" style="margin-top:1rem;">
                        <label>Capítulos / Instituições (membro)</label>
                        <small style="color:var(--gray-600);display:block;margin-bottom:.25rem;" id="chapterTypeHint"></small>
                        <small style="color:var(--gray-500);display:block;margin-bottom:.5rem;">Segure <strong>Ctrl</strong> (ou <strong>Cmd</strong> no Mac) para selecionar mais de uma.</small>
                        <select name="user_chapters[]" multiple style="min-height:120px;" id="editChaptersSelect">
                            <?php
                                $allInstitutions = $myScope === 'global'
                                    ? db()->query("SELECT * FROM chapters ORDER BY type, name")->fetchAll()
                                    : array_values(array_filter($chaptersDetail, fn($ch) => in_array((int)$ch['id'], $managedChapterIds, true)));
                                foreach ($allInstitutions as $ch):
                                    $typeLabel = match($ch['type']) {
                                        'chapter' => 'Capítulo',
                                        'priorado' => 'Priorado',
                                        'regional' => 'Regional',
                                        default => $ch['type']
                                    };
                            ?>
                                <option value="<?= e($ch['id']) ?>"
                                    data-type="<?= e($ch['type']) ?>"
                                    <?= in_array((int)$ch['id'], $editUserChapterIds) ? 'selected' : '' ?>
                                ><?= e($ch['name']) ?> (<?= $typeLabel ?>)</option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div style="display:flex;gap:.75rem;margin-top:1.5rem;">
                        <button class="btn" type="submit">Salvar alterações</button>
                        <a class="btn btn-outline" href="?section=users">Cancelar</a>
                    </div>
                </form>
            </div>
            <script>
            (function() {
                const roleSelect = document.getElementById('editRoleSelect');
                const degreeSelect = document.getElementById('editDegreeSelect');
                const knightSection = document.getElementById('editKnightSection');
                const knightGradeSection = document.getElementById('editKnightGradeSection');
                const priorySection = document.getElementById('editPriorySection');
                const managedChapterSection = document.getElementById('editManagedChapterSection');
                const managedChapterSelect = document.getElementById('editManagedChapterSelect');
                const managedChapterLabel = document.getElementById('editManagedChapterLabel');
                const managedChapterHint = document.getElementById('editManagedChapterHint');
                const isKnightCb = document.getElementById('editIsKnight');
                const hint = document.getElementById('roleScopeHint');
                const chapterHint = document.getElementById('chapterTypeHint');

                const scopeHints = {
                    'global': '🌐 Acesso global, pode gerenciar tudo',
                    'regional': '🏛 Cargo regional. Define qual regional este usuário administra',
                    'capitulo': '⚜ Cargo de capítulo. Define qual capítulo este usuário administra',
                    'priorado': '⚔ Cargo de priorado. Define qual priorado este usuário administra (campo abaixo)',
                    'nenhum': '👤 Sem escopo administrativo'
                };

                // All chapter options for filtering
                const managedOpts = Array.from(managedChapterSelect.options);

                function updateRoleHints() {
                    const opt = roleSelect.options[roleSelect.selectedIndex];
                    const scope = opt ? opt.dataset.scope : 'nenhum';
                    hint.textContent = scopeHints[scope] || '';

                    // Membership hint
                    if (scope === 'nenhum' || scope === 'global') {
                        chapterHint.textContent = 'Capítulos dos quais o usuário é membro.';
                    } else {
                        chapterHint.textContent = 'Capítulos dos quais o usuário é membro (pode ser vários, independente do cargo).';
                    }

                    // Show/hide managed chapter selector
                    if (scope === 'capitulo' || scope === 'regional') {
                        managedChapterSection.style.display = '';
                        priorySection.style.display = 'none';
                        // Filter options by type
                        const allowedType = scope === 'capitulo' ? 'chapter' : 'regional';
                        managedChapterLabel.textContent = scope === 'capitulo'
                            ? 'Capítulo que este usuário administra (MC)'
                            : 'Regional que este usuário administra (MCR)';
                        managedChapterHint.textContent = scope === 'capitulo'
                            ? 'Selecione o Capítulo do qual este usuário é Mestre Conselheiro. Os demais capítulos no campo acima são apenas vínculos de membro.'
                            : 'Selecione a Regional que este MCR administra. Os capítulos da região serão gerenciados automaticamente.';
                        // Filter the select options
                        managedOpts.forEach(o => {
                            if (o.value === '') { o.style.display = ''; return; }
                            o.style.display = (o.dataset.type === allowedType) ? '' : 'none';
                        });
                    } else if (scope === 'priorado') {
                        managedChapterSection.style.display = 'none';
                        priorySection.style.display = '';
                    } else {
                        managedChapterSection.style.display = 'none';
                        priorySection.style.display = 'none';
                    }
                }

                function toggleKnight() {
                    const opt = degreeSelect.options[degreeSelect.selectedIndex];
                    const hasKnight = opt && opt.dataset.knight === '1';
                    knightSection.style.display = hasKnight ? '' : 'none';
                    if (!hasKnight) { isKnightCb.checked = false; }
                    toggleKnightDetails();
                }

                function toggleKnightDetails() {
                    const show = isKnightCb.checked;
                    knightGradeSection.style.display = show ? '' : 'none';
                    priorySection.style.display = show ? '' : 'none';
                }

                roleSelect.addEventListener('change', updateRoleHints);
                degreeSelect.addEventListener('change', toggleKnight);
                isKnightCb.addEventListener('change', toggleKnightDetails);
                updateRoleHints();
                toggleKnight();

                document.getElementById('editUserForm').scrollIntoView({ behavior: 'smooth', block: 'start' });
            })();
            </script>
            <?php endif; ?>
        <?php elseif ($section === 'roles'): ?>
            <div class="admin-card">
                <div class="admin-card-header">🏷 Cargos existentes</div>
                <div class="admin-table-wrapper">
                <table class="table">
                    <thead>
                        <tr><th>Nome</th><th>Slug</th><th>Escopo</th><th>Nível</th><th>Gerencia cargos</th><th>Sistema</th><th>Ações</th></tr>
                    </thead>
                    <tbody>
                        <?php
                            // Preload role_can_manage for display
                            $rcmMap = [];
                            foreach (db()->query('SELECT rcm.role_id, r.name FROM role_can_manage rcm JOIN roles r ON r.id = rcm.manageable_role_id ORDER BY r.hierarchy_level')->fetchAll() as $rcmRow) {
                                $rcmMap[$rcmRow['role_id']][] = $rcmRow['name'];
                            }
                        ?>
                        <?php foreach ($allRoles as $role): ?>
                        <tr>
                            <td><strong><?= e($role['name']) ?></strong></td>
                            <td><code><?= e($role['slug']) ?></code></td>
                            <td><span class="status-badge status-active"><?= e($role['scope_type']) ?></span></td>
                            <td><?= e($role['hierarchy_level']) ?></td>
                            <td style="font-size:.82rem;color:var(--gray-600);">
                                <?php if (!empty($rcmMap[$role['id']])): ?>
                                    <?= e(implode(', ', $rcmMap[$role['id']])) ?>
                                <?php else: ?>
                                    <span style="color:var(--gray-400);">Por nível hierárquico</span>
                                <?php endif; ?>
                            </td>
                            <td><?= $role['is_system'] ? '🔒 Sim' : 'Não' ?></td>
                            <td>
                                <div class="btn-group">
                                <a class="btn btn-outline btn-sm" href="?section=roles&edit=<?= $role['id'] ?>">Editar</a>
                                <?php if (!$role['is_system']): ?>
                                <form method="post" style="display:inline" onsubmit="return confirm('Excluir este cargo?')">
                                    <?= csrf_field() ?>
                                    <input type="hidden" name="action" value="delete_role">
                                    <input type="hidden" name="role_id" value="<?= $role['id'] ?>">
                                    <button class="btn btn-danger btn-sm" type="submit">Excluir</button>
                                </form>
                                <?php endif; ?>
                                </div>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
                </div>
            </div>
            <?php
                $editRole = null;
                $editRolePermIds = [];
                $editRoleManageableIds = [];
                if (!empty($_GET['edit'])) {
                    $editId = (int)$_GET['edit'];
                    foreach ($allRoles as $r) { if ((int)$r['id'] === $editId) { $editRole = $r; break; } }
                    if ($editRole) {
                        $stmt = db()->prepare('SELECT permission_id FROM role_permissions WHERE role_id = ?');
                        $stmt->execute([$editRole['id']]);
                        $editRolePermIds = $stmt->fetchAll(PDO::FETCH_COLUMN);
                        $stmt2 = db()->prepare('SELECT manageable_role_id FROM role_can_manage WHERE role_id = ?');
                        $stmt2->execute([$editRole['id']]);
                        $editRoleManageableIds = $stmt2->fetchAll(PDO::FETCH_COLUMN);
                    }
                }
            ?>
            <div class="admin-card">
                <div class="admin-card-header"><?= $editRole ? '✏ Editar cargo: ' . e($editRole['name']) : '➕ Novo cargo' ?></div>
                <form method="post">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="save_role">
                    <input type="hidden" name="role_id" value="<?= $editRole['id'] ?? 0 ?>">
                    <div class="admin-form-grid">
                        <div class="form-control">
                            <label>Nome</label>
                            <input type="text" name="name" value="<?= e($editRole['name'] ?? '') ?>" required>
                        </div>
                        <div class="form-control">
                            <label>Slug</label>
                            <input type="text" name="slug" value="<?= e($editRole['slug'] ?? '') ?>" required pattern="[a-z0-9_]+">
                        </div>
                        <div class="form-control">
                            <label>Escopo</label>
                            <select name="scope_type">
                                <?php foreach (['global','regional','capitulo','priorado','nenhum'] as $s): ?>
                                    <option value="<?= $s ?>" <?= ($editRole['scope_type'] ?? 'nenhum') === $s ? 'selected' : '' ?>><?= $s ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="form-control">
                            <label>Nível hierárquico</label>
                            <input type="number" name="hierarchy_level" value="<?= e($editRole['hierarchy_level'] ?? 100) ?>" min="1" max="999">
                        </div>
                    </div>
                    <div class="admin-section-title" style="margin-top:1.5rem;">Permissões</div>
                    <?php
                        $permsByCategory = [];
                        foreach ($allPermissions as $p) { $permsByCategory[$p['category']][] = $p; }
                    ?>
                    <?php foreach ($permsByCategory as $cat => $perms): ?>
                        <div class="perm-category"><?= e($cat) ?></div>
                        <div class="perm-grid">
                            <?php foreach ($perms as $p): ?>
                                <label class="perm-item">
                                    <input type="checkbox" name="permissions[]" value="<?= $p['id'] ?>" <?= in_array($p['id'], $editRolePermIds) ? 'checked' : '' ?>>
                                    <span><?= e($p['label']) ?></span>
                                </label>
                            <?php endforeach; ?>
                        </div>
                    <?php endforeach; ?>

                    <div class="admin-section-title" style="margin-top:1.5rem;">Cargos que este cargo pode gerenciar</div>
                    <small style="color:var(--gray-600);display:block;margin-bottom:.75rem;">
                        Se nenhum for selecionado, o sistema usa o <strong>nível hierárquico</strong> como critério (pode gerenciar qualquer cargo de nível igual ou inferior).
                        Ao selecionar cargos específicos, somente esses poderão ser atribuídos/editados por este cargo.
                    </small>
                    <div class="perm-grid">
                        <?php foreach ($allRoles as $r):
                            if ((int)$r['id'] === ($editRole['id'] ?? 0)) continue; // não incluir a si mesmo
                        ?>
                            <label class="perm-item">
                                <input type="checkbox" name="manageable_roles[]" value="<?= $r['id'] ?>"
                                    <?= in_array($r['id'], $editRoleManageableIds) ? 'checked' : '' ?>>
                                <span><?= e($r['name']) ?> <small style="color:var(--gray-500);">(nível <?= $r['hierarchy_level'] ?>)</small></span>
                            </label>
                        <?php endforeach; ?>
                    </div>

                    <button class="btn" type="submit" style="margin-top:1.5rem;">Salvar cargo</button>
                </form>
            </div>
        <?php elseif ($section === 'degrees'): ?>
            <div class="admin-card">
                <div class="admin-card-header">🎓 Graus</div>
                <div class="admin-table-wrapper">
                <table class="table">
                    <thead><tr><th>Nome</th><th>Slug</th><th>Permite cavaleiro</th><th>Ordem</th><th>Ações</th></tr></thead>
                    <tbody>
                        <?php foreach ($allDegrees as $deg): ?>
                        <tr>
                            <td><?= e($deg['name']) ?></td>
                            <td><code><?= e($deg['slug']) ?></code></td>
                            <td><?= $deg['has_knight_option'] ? '✓ Sim' : 'Não' ?></td>
                            <td><?= $deg['sort_order'] ?></td>
                            <td>
                                <form method="post" style="display:inline" onsubmit="return confirm('Excluir?')">
                                    <?= csrf_field() ?>
                                    <input type="hidden" name="action" value="delete_degree">
                                    <input type="hidden" name="degree_id" value="<?= $deg['id'] ?>">
                                    <button class="btn btn-danger btn-sm" type="submit">Excluir</button>
                                </form>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
                </div>
                <form method="post" class="admin-form-grid" style="margin-top:1rem;">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="save_degree">
                    <input type="hidden" name="degree_id" value="0">
                    <div class="form-control"><label>Nome</label><input type="text" name="name" required></div>
                    <div class="form-control"><label>Slug</label><input type="text" name="slug" required pattern="[a-z0-9_]+"></div>
                    <div class="form-control"><label>Ordem</label><input type="number" name="sort_order" value="0"></div>
                    <div class="form-control"><label class="checkbox-label"><input type="checkbox" name="has_knight_option" value="1"><span>Permite cavaleiro</span></label></div>
                    <div class="form-control"><button class="btn btn-sm" type="submit">Adicionar grau</button></div>
                </form>
            </div>
            <div class="admin-card">
                <div class="admin-card-header">⚔ Graus de cavaleiro</div>
                <div class="admin-table-wrapper">
                <table class="table">
                    <thead><tr><th>Nome</th><th>Ordem</th><th>Ações</th></tr></thead>
                    <tbody>
                        <?php foreach ($allKnightGrades as $kg): ?>
                        <tr>
                            <td><?= e($kg['name']) ?></td>
                            <td><?= $kg['sort_order'] ?></td>
                            <td>
                                <form method="post" style="display:inline" onsubmit="return confirm('Excluir?')">
                                    <?= csrf_field() ?>
                                    <input type="hidden" name="action" value="delete_knight_grade">
                                    <input type="hidden" name="grade_id" value="<?= $kg['id'] ?>">
                                    <button class="btn btn-danger btn-sm" type="submit">Excluir</button>
                                </form>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
                </div>
                <form method="post" class="admin-form-grid" style="margin-top:1rem;">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="save_knight_grade">
                    <input type="hidden" name="grade_id" value="0">
                    <div class="form-control"><label>Nome</label><input type="text" name="name" required></div>
                    <div class="form-control"><label>Ordem</label><input type="number" name="sort_order" value="0"></div>
                    <div class="form-control"><button class="btn btn-sm" type="submit">Adicionar grau</button></div>
                </form>
            </div>
        <?php elseif ($section === 'chapters'): ?>
            <?php
                // Dados para a seção de capítulos (sem filtro de escopo para gestão completa)
                $allChaptersForMgmt = db()->query("SELECT * FROM chapters ORDER BY type DESC, name ASC")->fetchAll();
                $allRegionals = array_values(array_filter($allChaptersForMgmt, fn($c) => $c['type'] === 'regional'));
                $regionalMap = array_column($allRegionals, null, 'id');
                // Capítulo em edição
                $editChapter = null;
                if (!empty($_GET['edit_chapter'])) {
                    $ecId = (int)$_GET['edit_chapter'];
                    foreach ($allChaptersForMgmt as $c) { if ((int)$c['id'] === $ecId) { $editChapter = $c; break; } }
                }
            ?>

            <?php if ($editChapter): ?>
            <div class="admin-card" style="border-left:4px solid var(--purple-500);" id="editChapterForm">
                <div class="admin-card-header">✏ Editar: <?= e($editChapter['name']) ?></div>
                <form method="post">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="update_chapter">
                    <input type="hidden" name="chapter_id" value="<?= $editChapter['id'] ?>">
                    <div class="admin-form-grid">
                        <div class="form-control">
                            <label>Nome</label>
                            <input type="text" name="name" value="<?= e($editChapter['name']) ?>" required>
                        </div>
                        <div class="form-control">
                            <label>Número</label>
                            <input type="text" name="number" value="<?= e($editChapter['number']) ?>" required>
                        </div>
                        <div class="form-control">
                            <label>Tipo</label>
                            <select name="type">
                                <?php foreach (['regional' => 'Regional', 'chapter' => 'Capítulo', 'priorado' => 'Priorado'] as $val => $lbl): ?>
                                    <option value="<?= $val ?>" <?= $editChapter['type'] === $val ? 'selected' : '' ?>><?= $lbl ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="form-control">
                            <label>Estado</label>
                            <input type="text" name="state" value="<?= e($editChapter['state'] ?? '') ?>" placeholder="Ex: SC">
                        </div>
                        <div class="form-control">
                            <label>Regional pai</label>
                            <select name="region_id">
                                <option value="">Nenhuma (é independente)</option>
                                <?php foreach ($allRegionals as $reg): ?>
                                    <option value="<?= $reg['id'] ?>" <?= (int)($editChapter['region_id'] ?? 0) === (int)$reg['id'] ? 'selected' : '' ?>><?= e($reg['name']) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="form-control">
                            <label>Líder / Mestre Conselheiro</label>
                            <input type="text" name="leader_name" value="<?= e($editChapter['leader_name']) ?>">
                        </div>
                        <div class="form-control">
                            <label>Mandato</label>
                            <input type="text" name="term" value="<?= e($editChapter['term']) ?>" placeholder="Ex: 2026/A">
                        </div>
                    </div>
                    <div class="form-control" style="margin-top:.75rem;">
                        <label>História</label>
                        <textarea name="history" rows="4"><?= e($editChapter['history'] ?? '') ?></textarea>
                    </div>
                    <div style="display:flex;gap:.75rem;margin-top:1.25rem;">
                        <button class="btn" type="submit">Salvar alterações</button>
                        <a class="btn btn-outline" href="?section=chapters">Cancelar</a>
                    </div>
                </form>

                <!-- Logo da instituição (formulário multipart separado) -->
                <div style="margin-top:1.5rem; padding-top:1.25rem; border-top:1px solid rgba(0,0,0,.06);">
                    <p style="font-family:'Poppins',sans-serif; font-size:.82rem; font-weight:700; margin-bottom:.85rem; text-transform:uppercase; letter-spacing:.06em; color:var(--gray-600);">📷 Logo da instituição</p>
                    <?php if (!empty($editChapter['logo_path'])): ?>
                        <div style="display:flex; align-items:center; gap:1rem; margin-bottom:.85rem; flex-wrap:wrap;">
                            <img src="<?= url($editChapter['logo_path']) ?>" alt="Capa atual"
                                 style="width:120px; height:72px; object-fit:cover; border-radius:10px; border:1px solid rgba(0,0,0,.06);">
                            <div>
                                <p style="font-size:.82rem; color:var(--gray-600); margin-bottom:.35rem;">Logo atual</p>
                                <form method="post" style="display:inline" onsubmit="return confirm('Remover foto de capa?')">
                                    <?= csrf_field() ?>
                                    <input type="hidden" name="action" value="remove_chapter_cover">
                                    <input type="hidden" name="chapter_id" value="<?= $editChapter['id'] ?>">
                                    <button class="btn btn-danger btn-sm" type="submit">Remover foto</button>
                                </form>
                            </div>
                        </div>
                    <?php endif; ?>
                    <form method="post" enctype="multipart/form-data" style="display:flex; gap:.75rem; align-items:center; flex-wrap:wrap;">
                        <?= csrf_field() ?>
                        <input type="hidden" name="action" value="upload_chapter_cover">
                        <input type="hidden" name="chapter_id" value="<?= $editChapter['id'] ?>">
                        <input type="file" name="cover" accept="image/jpeg,image/png,image/webp" required
                               style="flex:1; min-width:160px; font-size:.82rem; background:#f7f7fb; border:1px solid rgba(0,0,0,.1); border-radius:10px; padding:.45rem .75rem;">
                        <button class="btn btn-sm" type="submit">
                            <?= !empty($editChapter['logo_path']) ? '🔄 Substituir logo' : '📷 Enviar logo' ?>
                        </button>
                    </form>
                </div>
            </div>
            <script>document.getElementById('editChapterForm').scrollIntoView({behavior:'smooth',block:'start'});</script>
            <?php endif; ?>

            <!-- Novo capítulo/regional -->
            <div class="admin-card">
                <div class="admin-card-header">➕ Nova instituição</div>
                <form method="post">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="create_chapter">
                    <div class="admin-form-grid">
                        <div class="form-control">
                            <label>Nome</label>
                            <input type="text" name="name" placeholder="Nome completo" required>
                        </div>
                        <div class="form-control">
                            <label>Número</label>
                            <input type="text" name="number" placeholder="Ex: 42" required>
                        </div>
                        <div class="form-control">
                            <label>Tipo</label>
                            <select name="type">
                                <option value="chapter">Capítulo</option>
                                <option value="priorado">Priorado</option>
                                <option value="regional">Regional</option>
                            </select>
                        </div>
                        <div class="form-control">
                            <label>Estado</label>
                            <input type="text" name="state" placeholder="Ex: SC">
                        </div>
                        <div class="form-control">
                            <label>Regional pai</label>
                            <select name="region_id">
                                <option value="">Nenhuma</option>
                                <?php foreach ($allRegionals as $reg): ?>
                                    <option value="<?= $reg['id'] ?>"><?= e($reg['name']) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="form-control">
                            <label>Líder / Mestre Conselheiro</label>
                            <input type="text" name="leader_name" placeholder="Nome do líder">
                        </div>
                        <div class="form-control">
                            <label>Mandato</label>
                            <input type="text" name="term" placeholder="Ex: 2026/A">
                        </div>
                        <div class="form-control" style="align-self:flex-end;">
                            <button class="btn btn-sm" type="submit">Criar instituição</button>
                        </div>
                    </div>
                </form>
            </div>

            <!-- Hierarquia: Regionais e seus capítulos -->
            <?php
                $chaptersUnderRegional = [];
                $orphans = [];
                foreach ($allChaptersForMgmt as $c) {
                    if ($c['type'] === 'regional') continue;
                    if ($c['region_id'] && isset($regionalMap[$c['region_id']])) {
                        $chaptersUnderRegional[$c['region_id']][] = $c;
                    } else {
                        $orphans[] = $c;
                    }
                }
            ?>

            <?php foreach ($allRegionals as $reg): ?>
            <div class="admin-card">
                <div class="admin-card-header">
                    🏛 Regional: <?= e($reg['name']) ?>
                    <span class="status-badge status-active" style="margin-left:.5rem;"><?= e($reg['state'] ?? '') ?></span>
                    <div class="btn-group" style="float:right;">
                        <a class="btn btn-outline btn-sm" href="?section=chapters&edit_chapter=<?= $reg['id'] ?>">✏ Editar</a>
                        <form method="post" style="display:inline" onsubmit="return confirm('Excluir esta regional e todos os dados vinculados?')">
                            <?= csrf_field() ?>
                            <input type="hidden" name="action" value="delete_chapter">
                            <input type="hidden" name="chapter_id" value="<?= $reg['id'] ?>">
                            <button class="btn btn-danger btn-sm" type="submit">Excluir</button>
                        </form>
                    </div>
                </div>
                <div class="admin-table-wrapper">
                <table class="table">
                    <thead><tr><th>Capa</th><th>Nome</th><th>Número</th><th>Tipo</th><th>Líder</th><th>Mandato</th><th>Ações</th></tr></thead>
                    <tbody>
                    <?php foreach ($chaptersUnderRegional[$reg['id']] ?? [] as $ch): ?>
                        <tr>
                            <td style="width:56px; padding:.5rem .75rem;">
                                <?php if (!empty($ch['logo_path'])): ?>
                                    <img src="<?= url($ch['logo_path']) ?>" alt=""
                                         style="width:44px; height:28px; object-fit:cover; border-radius:6px; border:1px solid rgba(0,0,0,.06);">
                                <?php else: ?>
                                    <span style="width:44px; height:28px; display:inline-flex; align-items:center; justify-content:center; background:#f0eaff; border-radius:6px; font-size:.85rem;">🏛</span>
                                <?php endif; ?>
                            </td>
                            <td><?= e($ch['name']) ?></td>
                            <td><?= e($ch['number']) ?></td>
                            <td><span class="status-badge status-active"><?= $ch['type'] === 'priorado' ? 'Priorado' : 'Capítulo' ?></span></td>
                            <td><?= e($ch['leader_name']) ?></td>
                            <td><?= e($ch['term']) ?></td>
                            <td>
                                <div class="btn-group">
                                <a class="btn btn-outline btn-sm" href="?section=chapters&edit_chapter=<?= $ch['id'] ?>">✏ Editar</a>
                                <form method="post" style="display:inline" onsubmit="return confirm('Excluir esta instituição?')">
                                    <?= csrf_field() ?>
                                    <input type="hidden" name="action" value="delete_chapter">
                                    <input type="hidden" name="chapter_id" value="<?= $ch['id'] ?>">
                                    <button class="btn btn-danger btn-sm" type="submit">Excluir</button>
                                </form>
                                </div>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    <?php if (empty($chaptersUnderRegional[$reg['id']])): ?>
                        <tr><td colspan="7" style="color:var(--gray-500);text-align:center;">Nenhum capítulo vinculado a esta regional.</td></tr>
                    <?php endif; ?>
                    </tbody>
                </table>
                </div>
            </div>
            <?php endforeach; ?>

            <?php if (!empty($orphans)): ?>
            <div class="admin-card">
                <div class="admin-card-header">⚠ Instituições sem regional vinculada</div>
                <div class="admin-table-wrapper">
                <table class="table">
                    <thead><tr><th>Nome</th><th>Número</th><th>Tipo</th><th>Estado</th><th>Líder</th><th>Ações</th></tr></thead>
                    <tbody>
                    <?php foreach ($orphans as $ch): ?>
                        <tr>
                            <td><?= e($ch['name']) ?></td>
                            <td><?= e($ch['number']) ?></td>
                            <td><?= $ch['type'] === 'priorado' ? 'Priorado' : 'Capítulo' ?></td>
                            <td><?= e($ch['state'] ?? '-') ?></td>
                            <td><?= e($ch['leader_name']) ?></td>
                            <td>
                                <div class="btn-group">
                                <a class="btn btn-outline btn-sm" href="?section=chapters&edit_chapter=<?= $ch['id'] ?>">✏ Editar</a>
                                <form method="post" style="display:inline" onsubmit="return confirm('Excluir?')">
                                    <?= csrf_field() ?>
                                    <input type="hidden" name="action" value="delete_chapter">
                                    <input type="hidden" name="chapter_id" value="<?= $ch['id'] ?>">
                                    <button class="btn btn-danger btn-sm" type="submit">Excluir</button>
                                </form>
                                </div>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
                </div>
            </div>
            <?php endif; ?>
        <?php elseif ($section === 'covers'): ?>
            <?php
                // Load managed entities with their current logo_path
                $coversData = [];
                if ($myScope === 'global') {
                    $coversData = db()->query("SELECT * FROM chapters ORDER BY type DESC, name ASC")->fetchAll();
                } elseif (!empty($managedChapterIds)) {
                    $placeholders = implode(',', array_fill(0, count($managedChapterIds), '?'));
                    $stmt = db()->prepare("SELECT * FROM chapters WHERE id IN ($placeholders) ORDER BY type DESC, name ASC");
                    $stmt->execute($managedChapterIds);
                    $coversData = $stmt->fetchAll();
                }
                $typeLabel = ['regional' => 'Regional', 'chapter' => 'Capítulo', 'priorado' => 'Priorado'];
            ?>
            <div class="admin-section-title">Logos das instituições</div>
            <?php if (empty($coversData)): ?>
                <div class="admin-card" style="text-align:center; padding:3rem;">
                    <p style="color:var(--gray-600);">Nenhuma instituição no seu escopo de gestão.</p>
                </div>
            <?php else: ?>
            <div style="display:grid; gap:1.25rem; grid-template-columns:repeat(auto-fill, minmax(320px, 1fr));">
                <?php foreach ($coversData as $cov): ?>
                <div class="admin-card" style="padding:0; overflow:hidden;">
                    <!-- Cover preview -->
                    <?php if (!empty($cov['logo_path'])): ?>
                        <div class="chapter-cover-preview" style="position:relative;">
                            <img src="<?= url($cov['logo_path']) ?>"
                                 alt="Capa de <?= e($cov['name']) ?>"
                                 style="width:100%; height:180px; object-fit:cover; display:block;">
                            <div style="position:absolute; top:.6rem; right:.6rem;">
                                <form method="post" onsubmit="return confirm('Remover foto de capa?')">
                                    <?= csrf_field() ?>
                                    <input type="hidden" name="action" value="remove_chapter_cover">
                                    <input type="hidden" name="chapter_id" value="<?= $cov['id'] ?>">
                                    <button class="btn btn-danger btn-sm" type="submit"
                                            style="padding:.3rem .65rem; border-radius:8px;">✕</button>
                                </form>
                            </div>
                        </div>
                    <?php else: ?>
                        <div style="width:100%; height:140px; background:linear-gradient(135deg,#f0eaff,#e8d5ff); display:flex; align-items:center; justify-content:center;">
                            <span style="font-size:2.5rem; opacity:.35;">🏛</span>
                        </div>
                    <?php endif; ?>

                    <!-- Info + upload form -->
                    <div style="padding:1.25rem;">
                        <div style="display:flex; align-items:center; gap:.6rem; margin-bottom:.85rem;">
                            <h3 style="font-family:'Poppins',sans-serif; font-size:.95rem; font-weight:700; flex:1; min-width:0; white-space:nowrap; overflow:hidden; text-overflow:ellipsis;">
                                <?= e($cov['name']) ?>
                            </h3>
                            <span class="status-badge <?= $cov['type'] === 'regional' ? 'status-public' : ($cov['type'] === 'priorado' ? 'status-admins' : 'status-active') ?>">
                                <?= $typeLabel[$cov['type']] ?? $cov['type'] ?>
                            </span>
                        </div>

                        <?php if (!empty($cov['logo_path'])): ?>
                            <p style="font-size:.78rem; color:var(--gray-600); margin-bottom:.85rem;">✓ Logo atual: substituir por um novo abaixo.</p>
                        <?php else: ?>
                            <p style="font-size:.78rem; color:var(--gray-600); margin-bottom:.85rem;">Nenhum logo. Envie o logo (JPG, PNG ou WEBP, máx. 5 MB).</p>
                        <?php endif; ?>

                        <form method="post" enctype="multipart/form-data" style="display:flex; gap:.6rem; align-items:center; flex-wrap:wrap;">
                            <?= csrf_field() ?>
                            <input type="hidden" name="action" value="upload_chapter_cover">
                            <input type="hidden" name="chapter_id" value="<?= $cov['id'] ?>">
                            <input type="file" name="cover" accept="image/jpeg,image/png,image/webp"
                                   required
                                   style="flex:1; min-width:0; font-size:.82rem; background:#f7f7fb; border:1px solid rgba(0,0,0,.1); border-radius:10px; padding:.45rem .75rem; cursor:pointer;">
                            <button class="btn btn-sm" type="submit" style="white-space:nowrap; flex-shrink:0;">
                                📷 <?= !empty($cov['logo_path']) ? 'Substituir' : 'Enviar' ?>
                            </button>
                        </form>
                    </div>
                </div>
                <?php endforeach; ?>
            </div>
            <?php endif; ?>

        <?php elseif ($section === 'leadership'): ?>
            <?php
                $leadershipTypeLabels = ['regional' => 'Regional', 'chapter' => 'Capítulo', 'priorado' => 'Priorado'];
                $leadershipDefaultInstitutionId = $leadershipInstitutions[0]['id'] ?? '';
                $leadershipFormTerm = $leadershipEditTerm ?? [
                    'id' => '',
                    'chapter_id' => $leadershipDefaultInstitutionId,
                    'label' => '',
                    'start_date' => '',
                    'end_date' => '',
                    'notes' => '',
                    'is_visible' => 1,
                    'sort_order' => 0,
                ];
                $leadershipFormTitle = $leadershipEditTerm ? 'Editar gestão/diretoria' : 'Criar gestão/diretoria';
                $leadershipFormActionUrl = url('admin/index.php?section=leadership#leadership-term-form');
                if ($leadershipEditTerm) {
                    $leadershipFormActionUrl = url('admin/index.php?section=leadership&edit_leadership_term=' . (int)$leadershipEditTerm['id'] . '#leadership-term-form');
                }
            ?>
            <div class="admin-section-title">Gestões e Diretorias</div>
            <?php if ($leadershipEditMissing): ?>
                <div class="notice notice-error" role="alert">
                    ✕ A gestão solicitada não existe ou está fora do seu escopo. Nenhum dado fora do escopo foi carregado.
                </div>
            <?php endif; ?>

            <div class="admin-card" id="leadership-term-form">
                <div class="admin-card-header">📜 <?= e($leadershipFormTitle) ?></div>
                <p style="color:var(--gray-600);font-size:.9rem;margin-bottom:1rem;">
                    Cadastre mandatos, datas, visibilidade, ordem de exibição e oficiais vinculados às instituições que você gerencia. A validação de escopo é repetida no envio; IDs ocultos e parâmetros da URL não são confiados pelo servidor.
                </p>
                <?php if (empty($leadershipInstitutions)): ?>
                    <div style="text-align:center;padding:2rem;color:var(--gray-600);">
                        Nenhuma instituição no seu escopo de gestão.
                    </div>
                <?php else: ?>
                    <form method="post" action="<?= e($leadershipFormActionUrl) ?>">
                        <?= csrf_field() ?>
                        <input type="hidden" name="action" value="save_leadership_term">
                        <input type="hidden" name="term_id" value="<?= e((string)($leadershipFormTerm['id'] ?? '')) ?>">

                        <div class="admin-form-grid">
                            <div class="form-control">
                                <label for="leadership-chapter-id">Instituição</label>
                                <select id="leadership-chapter-id" name="chapter_id" required>
                                    <?php foreach ($leadershipInstitutions as $institution): ?>
                                        <?php $selectedInstitution = (int)($leadershipFormTerm['chapter_id'] ?? 0) === (int)$institution['id']; ?>
                                        <option value="<?= e((string)$institution['id']) ?>" <?= $selectedInstitution ? 'selected' : '' ?>>
                                            <?= e($leadershipTypeLabels[$institution['type']] ?? $institution['type']) ?> · <?= e($institution['name']) ?><?= !empty($institution['number']) ? ' · Nº ' . e((string)$institution['number']) : '' ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                                <small style="color:var(--gray-500);">A lista mostra somente instituições dentro do seu escopo atual.</small>
                            </div>
                            <div class="form-control">
                                <label for="leadership-label">Rótulo / mandato</label>
                                <input id="leadership-label" type="text" name="label" maxlength="50" required value="<?= e((string)($leadershipFormTerm['label'] ?? '')) ?>" placeholder="Ex.: Gestão 2024">
                            </div>
                            <div class="form-control">
                                <label for="leadership-start-date">Data inicial</label>
                                <input id="leadership-start-date" type="date" name="start_date" value="<?= e((string)($leadershipFormTerm['start_date'] ?? '')) ?>">
                            </div>
                            <div class="form-control">
                                <label for="leadership-end-date">Data final</label>
                                <input id="leadership-end-date" type="date" name="end_date" value="<?= e((string)($leadershipFormTerm['end_date'] ?? '')) ?>">
                            </div>
                            <div class="form-control">
                                <label for="leadership-sort-order">Ordem da gestão</label>
                                <input id="leadership-sort-order" type="number" name="sort_order" min="-100000" max="100000" step="1" value="<?= e((string)($leadershipFormTerm['sort_order'] ?? 0)) ?>">
                            </div>
                            <div class="form-control">
                                <label for="leadership-is-visible">Visibilidade</label>
                                <label style="display:inline-flex;align-items:center;gap:.45rem;font-weight:500;">
                                    <input id="leadership-is-visible" type="checkbox" name="is_visible" value="1" <?= !empty($leadershipFormTerm['is_visible']) ? 'checked' : '' ?>>
                                    Exibir no histórico público
                                </label>
                                <small style="color:var(--gray-500);">Desmarcar salva a gestão como oculta sem excluir o histórico.</small>
                            </div>
                        </div>

                        <div class="form-control">
                            <label for="leadership-notes">Observações internas</label>
                            <textarea id="leadership-notes" name="notes" maxlength="5000" placeholder="Notas internas opcionais; não entram nos registros de auditoria."><?= e((string)($leadershipFormTerm['notes'] ?? '')) ?></textarea>
                        </div>

                        <fieldset style="border:1px solid rgba(0,0,0,.08);border-radius:14px;padding:1rem;margin:1rem 0;">
                            <legend style="font-weight:700;padding:0 .35rem;">Oficiais ordenados</legend>
                            <p id="leadership-officers-help" style="color:var(--gray-600);font-size:.86rem;margin-top:0;">
                                Informe cargo, nome e ordem de exibição. Linhas vazias são ignoradas no envio.
                            </p>
                            <div data-leadership-officer-rows aria-describedby="leadership-officers-help">
                                <?php for ($rowIndex = 0; $rowIndex < $leadershipOfficerFormRowCount; $rowIndex++): ?>
                                    <?php
                                        $officer = $leadershipEditOfficers[$rowIndex] ?? [
                                            'role_title' => '',
                                            'person_name' => '',
                                            'order_index' => $rowIndex + 1,
                                        ];
                                        $rowNumber = $rowIndex + 1;
                                    ?>
                                    <div data-officer-row style="display:grid;grid-template-columns:minmax(150px,1fr) minmax(180px,1.2fr) 110px auto;gap:.75rem;align-items:end;margin-bottom:.75rem;">
                                        <div class="form-control" style="margin-bottom:0;">
                                            <label for="leadership-officer-role-<?= $rowIndex ?>">Cargo <?= $rowNumber ?></label>
                                            <input id="leadership-officer-role-<?= $rowIndex ?>" type="text" name="officer_role_title[]" maxlength="100" value="<?= e((string)($officer['role_title'] ?? '')) ?>" placeholder="Mestre Conselheiro">
                                        </div>
                                        <div class="form-control" style="margin-bottom:0;">
                                            <label for="leadership-officer-name-<?= $rowIndex ?>">Nome <?= $rowNumber ?></label>
                                            <input id="leadership-officer-name-<?= $rowIndex ?>" type="text" name="officer_person_name[]" maxlength="120" value="<?= e((string)($officer['person_name'] ?? '')) ?>" placeholder="Nome do oficial">
                                        </div>
                                        <div class="form-control" style="margin-bottom:0;">
                                            <label for="leadership-officer-order-<?= $rowIndex ?>">Ordem</label>
                                            <input id="leadership-officer-order-<?= $rowIndex ?>" type="number" name="officer_order_index[]" min="0" max="10000" step="1" value="<?= e((string)($officer['order_index'] ?? $rowNumber)) ?>">
                                        </div>
                                        <button type="button" class="btn btn-outline btn-sm" data-remove-officer-row aria-label="Remover linha do oficial <?= $rowNumber ?>">Remover</button>
                                    </div>
                                <?php endfor; ?>
                            </div>
                            <div style="display:flex;gap:.75rem;align-items:center;flex-wrap:wrap;">
                                <button type="button" class="btn btn-outline btn-sm" data-add-officer-row>Adicionar oficial</button>
                                <small style="color:var(--gray-500);">Sem JavaScript: use as linhas disponíveis; deixe linhas extras vazias para removê-las no salvamento.</small>
                            </div>
                        </fieldset>

                        <div class="btn-group" style="margin-top:1rem;">
                            <button class="btn btn-sm" type="submit"><?= $leadershipEditTerm ? 'Salvar alterações' : 'Criar gestão/diretoria' ?></button>
                            <?php if ($leadershipEditTerm): ?>
                                <a class="btn btn-outline btn-sm" href="<?= url('admin/index.php?section=leadership#leadership-term-form') ?>">Cancelar edição</a>
                            <?php endif; ?>
                        </div>
                    </form>
                <?php endif; ?>
            </div>

            <div class="admin-card">
                <div class="admin-card-header">📋 Gestões cadastradas</div>
                <?php if (empty($leadershipInstitutions)): ?>
                    <div style="text-align:center;padding:2rem;color:var(--gray-600);">
                        Nenhuma instituição no seu escopo de gestão.
                    </div>
                <?php elseif (empty($leadershipTerms)): ?>
                    <div style="text-align:center;padding:2rem;color:var(--gray-600);">
                        Nenhuma gestão/diretoria cadastrada para as instituições no seu escopo.
                    </div>
                <?php else: ?>
                    <?php foreach ($leadershipInstitutions as $institution): ?>
                        <?php
                            $institutionId = (int)$institution['id'];
                            $institutionTerms = $leadershipTermsByInstitution[$institutionId] ?? [];
                        ?>
                        <div style="margin-top:1.25rem;">
                            <div style="display:flex;align-items:center;gap:.65rem;margin-bottom:.65rem;flex-wrap:wrap;">
                                <h3 style="font-family:'Poppins',sans-serif;font-size:1rem;font-weight:700;margin:0;">
                                    <?= e($institution['name']) ?>
                                </h3>
                                <span class="status-badge status-active"><?= e($leadershipTypeLabels[$institution['type']] ?? $institution['type']) ?></span>
                                <?php if (!empty($institution['number'])): ?>
                                    <span style="font-size:.78rem;color:var(--gray-500);">Nº <?= e($institution['number']) ?></span>
                                <?php endif; ?>
                            </div>
                            <?php if (empty($institutionTerms)): ?>
                                <div style="padding:.85rem 1rem;border:1px dashed rgba(0,0,0,.12);border-radius:12px;color:var(--gray-500);font-size:.86rem;">
                                    Nenhuma gestão/diretoria cadastrada para esta instituição.
                                </div>
                            <?php else: ?>
                                <div class="admin-table-wrapper" style="margin-bottom:1rem;">
                                    <table class="table">
                                        <thead>
                                            <tr>
                                                <th>Gestão</th>
                                                <th>Período</th>
                                                <th>Visibilidade</th>
                                                <th>Ordem</th>
                                                <th>Oficiais</th>
                                                <th>Ações</th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            <?php foreach ($institutionTerms as $term): ?>
                                                <?php
                                                    $termId = (int)$term['id'];
                                                    $officers = $leadershipOfficersByTerm[$termId] ?? [];
                                                    $officerCount = count($officers);
                                                    $startDate = !empty($term['start_date']) ? date('d/m/Y', strtotime($term['start_date'])) : '—';
                                                    $endDate = !empty($term['end_date']) ? date('d/m/Y', strtotime($term['end_date'])) : 'Atual';
                                                ?>
                                                <tr>
                                                    <td><strong><?= e($term['label']) ?></strong></td>
                                                    <td style="font-size:.82rem;"><?= e($startDate) ?> → <?= e($endDate) ?></td>
                                                    <td>
                                                        <span class="status-badge <?= !empty($term['is_visible']) ? 'status-active' : 'status-inactive' ?>">
                                                            <?= !empty($term['is_visible']) ? 'Visível' : 'Oculta' ?>
                                                        </span>
                                                    </td>
                                                    <td><?= e((string)$term['sort_order']) ?></td>
                                                    <td style="font-size:.82rem;">
                                                        <strong><?= $officerCount ?></strong>
                                                        <?php if ($officerCount === 0): ?>
                                                            <span style="color:var(--gray-500);">oficiais</span>
                                                        <?php else: ?>
                                                            <ul style="margin:.35rem 0 0;padding-left:1rem;">
                                                                <?php foreach ($officers as $officer): ?>
                                                                    <li><strong><?= e($officer['role_title']) ?>:</strong> <?= e($officer['person_name']) ?></li>
                                                                <?php endforeach; ?>
                                                            </ul>
                                                        <?php endif; ?>
                                                    </td>
                                                    <td>
                                                        <div class="btn-group">
                                                            <a class="btn btn-outline btn-sm" href="<?= url('admin/index.php?section=leadership&edit_leadership_term=' . $termId . '#leadership-term-form') ?>">✏️ Editar</a>
                                                            <form method="post" style="display:inline-block" onsubmit="return confirm('Excluir esta gestão/diretoria? Esta ação removerá os oficiais vinculados antes do mandato.')">
                                                                <?= csrf_field() ?>
                                                                <input type="hidden" name="action" value="delete_leadership_term">
                                                                <input type="hidden" name="term_id" value="<?= e((string)$termId) ?>">
                                                                <button class="btn btn-danger btn-sm" type="submit">🗑 Excluir</button>
                                                            </form>
                                                        </div>
                                                    </td>
                                                </tr>
                                            <?php endforeach; ?>
                                        </tbody>
                                    </table>
                                </div>
                            <?php endif; ?>
                        </div>
                    <?php endforeach; ?>
                <?php endif; ?>
            </div>

            <script>
            (function () {
                const rowsContainer = document.querySelector('[data-leadership-officer-rows]');
                const addButton = document.querySelector('[data-add-officer-row]');
                if (!rowsContainer || !addButton) {
                    return;
                }

                function renumberOfficerRows() {
                    rowsContainer.querySelectorAll('[data-officer-row]').forEach(function (row, index) {
                        const rowNumber = index + 1;
                        const roleInput = row.querySelector('input[name="officer_role_title[]"]');
                        const nameInput = row.querySelector('input[name="officer_person_name[]"]');
                        const orderInput = row.querySelector('input[name="officer_order_index[]"]');
                        const removeButton = row.querySelector('[data-remove-officer-row]');
                        if (roleInput) {
                            roleInput.id = 'leadership-officer-role-' + index;
                            const roleLabel = row.querySelector('label[for^="leadership-officer-role-"]');
                            if (roleLabel) {
                                roleLabel.setAttribute('for', roleInput.id);
                                roleLabel.textContent = 'Cargo ' + rowNumber;
                            }
                        }
                        if (nameInput) {
                            nameInput.id = 'leadership-officer-name-' + index;
                            const nameLabel = row.querySelector('label[for^="leadership-officer-name-"]');
                            if (nameLabel) {
                                nameLabel.setAttribute('for', nameInput.id);
                                nameLabel.textContent = 'Nome ' + rowNumber;
                            }
                        }
                        if (orderInput) {
                            orderInput.id = 'leadership-officer-order-' + index;
                            const orderLabel = row.querySelector('label[for^="leadership-officer-order-"]');
                            if (orderLabel) {
                                orderLabel.setAttribute('for', orderInput.id);
                            }
                        }
                        if (removeButton) {
                            removeButton.setAttribute('aria-label', 'Remover linha do oficial ' + rowNumber);
                        }
                    });
                }

                addButton.addEventListener('click', function () {
                    const rows = rowsContainer.querySelectorAll('[data-officer-row]');
                    const sourceRow = rows[rows.length - 1];
                    if (!sourceRow) {
                        return;
                    }
                    const clone = sourceRow.cloneNode(true);
                    clone.querySelectorAll('input').forEach(function (input) {
                        input.value = input.name === 'officer_order_index[]' ? String(rows.length + 1) : '';
                    });
                    rowsContainer.appendChild(clone);
                    renumberOfficerRows();
                });

                rowsContainer.addEventListener('click', function (event) {
                    const removeButton = event.target.closest('[data-remove-officer-row]');
                    if (!removeButton) {
                        return;
                    }
                    const rows = rowsContainer.querySelectorAll('[data-officer-row]');
                    const row = removeButton.closest('[data-officer-row]');
                    if (!row) {
                        return;
                    }
                    if (rows.length <= 1) {
                        row.querySelectorAll('input').forEach(function (input) {
                            input.value = input.name === 'officer_order_index[]' ? '1' : '';
                        });
                    } else {
                        row.remove();
                    }
                    renumberOfficerRows();
                });

                renumberOfficerRows();
            })();
            </script>

        <?php elseif ($section === 'events'): ?>
            <div class="admin-card">
                <div class="admin-card-header">📅 Criar / editar evento</div>
                <form method="post">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="save_event">
                    <input type="hidden" name="event_id" value="">
                    <div class="admin-form-grid">
                        <div class="form-control">
                            <label>Título</label>
                            <input type="text" name="title" required>
                        </div>
                        <div class="form-control">
                            <label>Local</label>
                            <input type="text" name="location" required>
                        </div>
                        <div class="form-control">
                            <label>Início</label>
                            <input type="datetime-local" name="start_datetime" required>
                        </div>
                        <div class="form-control">
                            <label>Fim</label>
                            <input type="datetime-local" name="end_datetime">
                        </div>
                        <div class="form-control">
                            <label>Categoria</label>
                            <input type="text" name="category" required>
                        </div>
                        <div class="form-control">
                            <label>Visibilidade</label>
                            <select name="visibility">
                                <option value="public">Público</option>
                                <option value="members">Membros</option>
                            </select>
                        </div>
                        <div class="form-control">
                            <label>Capítulo/Priorado</label>
                            <?php if (in_array($myScope, ['capitulo', 'priorado']) && !empty($managedChapterIds)): ?>
                                <?php
                                    $fixedChId = $managedChapterIds[0];
                                    $fixedChStmt = db()->prepare('SELECT name FROM chapters WHERE id = ?');
                                    $fixedChStmt->execute([$fixedChId]);
                                    $fixedChName = $fixedChStmt->fetchColumn() ?: '-';
                                ?>
                                <input type="hidden" name="chapter_id" value="<?= $fixedChId ?>">
                                <input type="text" value="<?= e($fixedChName) ?>" disabled style="background:var(--gray-100);color:var(--gray-600);">
                                <small style="color:var(--gray-500);">Você gerencia apenas este capítulo.</small>
                            <?php elseif (in_array($myScope, ['capitulo', 'priorado'])): ?>
                                <input type="hidden" name="chapter_id" value="">
                                <input type="text" value="Nenhum capítulo gerenciado configurado" disabled style="background:var(--gray-100);color:#dc2626;">
                                <small style="color:#dc2626;">Configure o capítulo gerenciado no seu perfil antes de criar eventos.</small>
                            <?php else: ?>
                                <select name="chapter_id">
                                    <option value="">Regional (sem capítulo específico)</option>
                                    <?php foreach ($chapters as $chapter): ?>
                                        <option value="<?= e($chapter['id']) ?>"><?= e($chapter['name']) ?></option>
                                    <?php endforeach; ?>
                                </select>
                            <?php endif; ?>
                        </div>
                    </div>
                    <div class="form-control">
                        <label>Descrição</label>
                        <textarea name="description" required></textarea>
                    </div>
                    <label style="display:inline-flex;align-items:center;gap:.4rem;margin-bottom:1rem;"><input type="checkbox" name="allow_rsvp" value="1"> Permitir RSVP</label>
                    <br>
                    <button class="btn btn-sm" type="submit">Salvar evento</button>
                </form>
            </div>
            <div class="admin-table-wrapper">
            <table class="table">
                <thead>
                    <tr>
                        <th>Título</th>
                        <th>Data</th>
                        <th>Visibilidade</th>
                        <th>Ações</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($events as $event): ?>
                        <tr>
                            <td><?= e($event['title']) ?></td>
                            <td><?= date('d/m/Y H:i', strtotime($event['start_datetime'])) ?></td>
                            <td><span class="status-badge status-<?= e($event['visibility']) ?>"><?= e($event['visibility']) ?></span></td>
                            <td>
                                <div class="btn-group">
                                <button type="button" class="btn btn-sm" onclick='fillEventForm(<?= json_encode([
                                    "id" => $event["id"],
                                    "title" => $event["title"],
                                    "description" => $event["description"],
                                    "location" => $event["location"],
                                    "start_datetime" => date("Y-m-d\TH:i", strtotime($event["start_datetime"])),
                                    "end_datetime" => $event["end_datetime"] ? date("Y-m-d\TH:i", strtotime($event["end_datetime"])) : "",
                                    "category" => $event["category"],
                                    "visibility" => $event["visibility"],
                                    "chapter_id" => $event["chapter_id"] ?? "",
                                    "allow_rsvp" => (int)$event["allow_rsvp"]
                                ], JSON_HEX_APOS | JSON_HEX_QUOT) ?>)'>✏️ Editar</button>
                                <form method="post" style="display:inline-block" onsubmit="return confirm('Excluir este evento?')">
                                    <?= csrf_field() ?>
                                    <input type="hidden" name="action" value="delete_event">
                                    <input type="hidden" name="event_id" value="<?= e($event['id']) ?>">
                                    <button class="btn btn-danger btn-sm" type="submit">🗑 Excluir</button>
                                </form>
                                <a class="btn btn-outline btn-sm" href="<?= url('evento/' . $event['id']) ?>" target="_blank" rel="noopener">Ver</a>
                                </div>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
            </div>
        <?php elseif ($section === 'gallery'): ?>
            <div class="admin-card">
                <div class="admin-card-header">📁 Criar álbum</div>
                <form method="post" class="filter-bar">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="create_album">
                    <input type="text" name="title" placeholder="Nome do álbum" required>
                    <input type="text" name="description" placeholder="Descrição">
                    <select name="visibility">
                        <option value="public">Público</option>
                        <option value="members">Membros</option>
                    </select>
                    <?php if (in_array($myScope, ['capitulo', 'priorado']) && !empty($managedChapterIds)): ?>
                        <?php
                            $fixedChId2 = $managedChapterIds[0];
                            $fixedChStmt2 = db()->prepare('SELECT name FROM chapters WHERE id = ?');
                            $fixedChStmt2->execute([$fixedChId2]);
                            $fixedChName2 = $fixedChStmt2->fetchColumn() ?: '-';
                        ?>
                        <input type="hidden" name="chapter_id" value="<?= $fixedChId2 ?>">
                    <?php elseif (in_array($myScope, ['capitulo', 'priorado'])): ?>
                        <input type="hidden" name="chapter_id" value="">
                    <?php else: ?>
                        <select name="chapter_id">
                            <option value="">Regional</option>
                            <?php foreach ($chapters as $chapter): ?>
                                <option value="<?= e($chapter['id']) ?>"><?= e($chapter['name']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    <?php endif; ?>
                    <button class="btn btn-sm" type="submit">Criar álbum</button>
                </form>
            </div>
            <div class="admin-card">
                <div class="admin-card-header">📷 Enviar logo</div>
                <form method="post" enctype="multipart/form-data">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="upload_photo">
                    <div class="admin-form-grid">
                        <div class="form-control">
                            <label>Título</label>
                            <input type="text" name="title" required>
                        </div>
                        <div class="form-control">
                            <label>Tags</label>
                            <input type="text" name="tags">
                        </div>
                        <div class="form-control">
                            <label>Álbum</label>
                            <select name="album_id">
                                <option value="">Sem álbum</option>
                                <?php foreach ($albums as $album): ?>
                                    <option value="<?= e($album['id']) ?>"><?= e($album['title']) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="form-control">
                            <label>Capítulo</label>
                            <?php if (in_array($myScope, ['capitulo', 'priorado']) && !empty($managedChapterIds)): ?>
                                <input type="hidden" name="chapter_id" value="<?= $managedChapterIds[0] ?>">
                            <?php elseif (in_array($myScope, ['capitulo', 'priorado'])): ?>
                                <input type="hidden" name="chapter_id" value="">
                            <?php else: ?>
                                <select name="chapter_id">
                                    <option value="">Regional</option>
                                    <?php foreach ($chapters as $chapter): ?>
                                        <option value="<?= e($chapter['id']) ?>"><?= e($chapter['name']) ?></option>
                                    <?php endforeach; ?>
                                </select>
                            <?php endif; ?>
                        </div>
                        <div class="form-control">
                            <label>Visibilidade</label>
                            <select name="visibility">
                                <option value="public">Público</option>
                                <option value="members">Membros</option>
                            </select>
                        </div>
                        <div class="form-control">
                            <label>Foto / Vídeo</label>
                            <input type="file" name="photo" accept="image/*,video/mp4,video/webm" required>
                        </div>
                    </div>
                    <button class="btn btn-sm" type="submit" style="margin-top:1rem;">Enviar mídia</button>
                </form>
            </div>
            <?php if (!empty($albums)): ?>
            <div class="admin-section-title">Álbuns</div>
            <div style="display:grid; gap:.75rem; grid-template-columns:repeat(auto-fill, minmax(260px, 1fr)); margin-bottom:2rem;">
                <?php foreach ($albums as $album):
                    $photoCount = 0;
                    foreach ($photos as $p) { if (($p['album_id'] ?? null) == $album['id']) $photoCount++; }
                ?>
                <div style="background:#fff; border-radius:12px; padding:1rem 1.25rem; border:1px solid rgba(0,0,0,0.06); display:flex; align-items:center; gap:.75rem;">
                    <div style="flex:1; min-width:0;">
                        <p style="font-weight:700; font-size:.88rem; margin-bottom:.15rem; white-space:nowrap; overflow:hidden; text-overflow:ellipsis;"><?= e($album['title']) ?></p>
                        <span style="font-size:.72rem; color:#888;"><?= $photoCount ?> mídia(s) · <?= e($album['visibility']) ?></span>
                    </div>
                    <form method="post" style="flex-shrink:0;" onsubmit="return confirm('Excluir álbum «<?= e($album['title']) ?>» e todas as suas <?= $photoCount ?> mídia(s)?')">
                        <?= csrf_field() ?>
                        <input type="hidden" name="action" value="delete_album">
                        <input type="hidden" name="album_id" value="<?= $album['id'] ?>">
                        <button class="btn btn-danger btn-sm" type="submit" style="padding:.3rem .6rem; font-size:.72rem;">🗑</button>
                    </form>
                </div>
                <?php endforeach; ?>
            </div>
            <?php endif; ?>

            <div class="admin-section-title">Mídias recentes</div>
            <div style="display:grid; gap:1rem; grid-template-columns:repeat(auto-fill, minmax(200px, 1fr));">
                <?php foreach ($photos as $photo):
                    $ext = strtolower(pathinfo($photo['file_path'] ?? '', PATHINFO_EXTENSION));
                    $isVideo = in_array($ext, ['mp4','webm']);
                ?>
                    <div style="background:#fff; border-radius:12px; overflow:hidden; border:1px solid rgba(0,0,0,0.06); box-shadow:0 1px 6px rgba(0,0,0,0.04); transition:transform .2s, box-shadow .2s;"
                         onmouseenter="this.style.transform='translateY(-2px)';this.style.boxShadow='0 8px 24px rgba(0,0,0,0.08)'"
                         onmouseleave="this.style.transform='';this.style.boxShadow='0 1px 6px rgba(0,0,0,0.04)'">
                        <!-- Thumbnail (clickable → lightbox) -->
                        <div style="position:relative; cursor:pointer;" onclick="adminLightbox('<?= url($photo['file_path']) ?>', '<?= e($photo['title']) ?>', <?= $isVideo ? 'true' : 'false' ?>)">
                            <?php if ($isVideo): ?>
                                <video src="<?= url($photo['file_path']) ?>" style="width:100%;height:150px;object-fit:cover;display:block;" muted preload="metadata"></video>
                                <div style="position:absolute;inset:0;display:flex;align-items:center;justify-content:center;background:rgba(0,0,0,0.25);">
                                    <span style="font-size:2rem;filter:drop-shadow(0 2px 4px rgba(0,0,0,0.3));">▶️</span>
                                </div>
                            <?php else: ?>
                                <img src="<?= url($photo['file_path']) ?>" alt="<?= e($photo['title']) ?>" style="width:100%;height:150px;object-fit:cover;display:block;">
                            <?php endif; ?>
                        </div>
                        <!-- Info -->
                        <div style="padding:.6rem .75rem;">
                            <p style="font-weight:600; font-size:.82rem; white-space:nowrap; overflow:hidden; text-overflow:ellipsis; margin-bottom:.3rem;"><?= e($photo['title']) ?></p>
                            <span style="font-size:.6rem; font-weight:700; text-transform:uppercase; color:#aaa;"><?= $isVideo ? '🎬 vídeo' : '📷 foto' ?> · <?= e($photo['visibility']) ?></span>
                            <div style="display:flex; gap:.3rem; margin-top:.45rem; padding-top:.4rem; border-top:1px solid rgba(0,0,0,0.05);">
                                <button type="button" class="btn btn-sm" style="padding:.25rem .5rem; font-size:.72rem;" onclick="adminLightbox('<?= url($photo['file_path']) ?>', '<?= e($photo['title']) ?>', <?= $isVideo ? 'true' : 'false' ?>)">👁</button>
                                <button type="button" class="btn btn-sm" style="padding:.25rem .5rem; font-size:.72rem;" onclick='adminEditPhoto(<?= json_encode([
                                    "id" => $photo["id"],
                                    "title" => $photo["title"],
                                    "tags" => $photo["tags"] ?? "",
                                    "visibility" => $photo["visibility"]
                                ], JSON_HEX_APOS | JSON_HEX_QUOT) ?>)'>✏️</button>
                                <form method="post" style="display:inline" onsubmit="return confirm('Excluir esta mídia?')">
                                    <?= csrf_field() ?>
                                    <input type="hidden" name="action" value="delete_photo">
                                    <input type="hidden" name="photo_id" value="<?= e($photo['id']) ?>">
                                    <button class="btn btn-danger btn-sm" type="submit" style="padding:.25rem .5rem; font-size:.72rem;">🗑</button>
                                </form>
                            </div>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>

            <!-- Admin Gallery Lightbox -->
            <div id="admin-lb" style="position:fixed;inset:0;background:rgba(0,0,0,0.88);display:flex;align-items:center;justify-content:center;z-index:100;opacity:0;pointer-events:none;transition:opacity .3s;padding:1.5rem;">
                <button onclick="closeAdminLb()" style="position:absolute;top:1rem;right:1.5rem;border:none;background:transparent;color:#fff;font-size:2.5rem;cursor:pointer;">×</button>
                <div style="max-width:90vw;max-height:85vh;text-align:center;">
                    <img id="adm-lb-img" src="" alt="" style="max-width:100%;max-height:80vh;border-radius:10px;display:none;">
                    <video id="adm-lb-vid" src="" controls style="max-width:100%;max-height:80vh;border-radius:10px;display:none;"></video>
                    <p id="adm-lb-title" style="color:#fff;margin-top:.75rem;font-family:'Poppins',sans-serif;font-size:1rem;"></p>
                </div>
            </div>

            <!-- Admin Gallery Edit Modal -->
            <div class="modal" id="admin-photo-modal" aria-hidden="true">
                <div class="modal-content" style="max-width:440px;">
                    <button class="modal-close" type="button" onclick="closeAdminPhotoModal()">×</button>
                    <h3 style="font-family:'Poppins',sans-serif; margin-bottom:1.25rem;">✏️ Editar mídia</h3>
                    <form method="post">
                        <?= csrf_field() ?>
                        <input type="hidden" name="action" value="edit_photo">
                        <input type="hidden" name="photo_id" id="adm-photo-id" value="">
                        <div style="display:grid; gap:.85rem;">
                            <div class="form-control">
                                <label>Título *</label>
                                <input type="text" name="title" id="adm-photo-title" required>
                            </div>
                            <div class="form-control">
                                <label>Tags</label>
                                <input type="text" name="tags" id="adm-photo-tags">
                            </div>
                            <div class="form-control">
                                <label>Visibilidade</label>
                                <select name="visibility" id="adm-photo-vis">
                                    <option value="public">Público</option>
                                    <option value="members">Membros</option>
                                </select>
                            </div>
                        </div>
                        <div style="display:flex;gap:.5rem;margin-top:1.25rem;">
                            <button type="submit" class="btn btn-sm">💾 Salvar</button>
                            <button type="button" class="btn btn-outline btn-sm" onclick="closeAdminPhotoModal()" style="box-shadow:none;">Cancelar</button>
                        </div>
                    </form>
                </div>
            </div>
        <?php elseif ($section === 'documents'): ?>
            <div class="admin-card">
                <div class="admin-card-header">📄 Enviar documento</div>
                <form method="post" enctype="multipart/form-data">
                    <?= csrf_field() ?>
                    <div class="admin-form-grid">
                        <div class="form-control">
                            <label>Título</label>
                            <input type="text" name="title" required>
                        </div>
                        <div class="form-control">
                            <label>Categoria</label>
                            <input type="text" name="category" required>
                        </div>
                        <div class="form-control">
                            <label>Tags</label>
                            <input type="text" name="tags">
                        </div>
                        <div class="form-control">
                            <label>Capítulo</label>
                            <?php if (in_array($myScope, ['capitulo', 'priorado']) && !empty($managedChapterIds)): ?>
                                <?php
                                    $fixedChId3 = $managedChapterIds[0];
                                    $fixedChStmt3 = db()->prepare('SELECT name FROM chapters WHERE id = ?');
                                    $fixedChStmt3->execute([$fixedChId3]);
                                    $fixedChName3 = $fixedChStmt3->fetchColumn() ?: '-';
                                ?>
                                <input type="hidden" name="chapter_id" value="<?= $fixedChId3 ?>">
                                <input type="text" value="<?= e($fixedChName3) ?>" disabled style="background:var(--gray-100);color:var(--gray-600);">
                                <small style="color:var(--gray-500);">Você gerencia apenas este capítulo.</small>
                            <?php elseif (in_array($myScope, ['capitulo', 'priorado'])): ?>
                                <input type="hidden" name="chapter_id" value="">
                                <input type="text" value="Nenhum capítulo gerenciado configurado" disabled style="background:var(--gray-100);color:#dc2626;">
                            <?php else: ?>
                                <select name="chapter_id">
                                    <option value="">Regional</option>
                                    <?php foreach ($chapters as $chapter): ?>
                                        <option value="<?= e($chapter['id']) ?>"><?= e($chapter['name']) ?></option>
                                    <?php endforeach; ?>
                                </select>
                            <?php endif; ?>
                        </div>
                        <div class="form-control">
                            <label>Visibilidade</label>
                            <select name="visibility">
                                <option value="public">Público</option>
                                <option value="members">Membros</option>
                                <option value="admins">Admins</option>
                            </select>
                        </div>
                        <div class="form-control">
                            <label>Arquivo</label>
                            <input type="file" name="file" required>
                        </div>
                    </div>
                    <div class="form-control">
                        <label>Descrição</label>
                        <textarea name="description"></textarea>
                    </div>
                    <button class="btn btn-sm" type="submit">Enviar documento</button>
                </form>
            </div>
            <div class="admin-table-wrapper">
            <table class="table">
                <thead>
                    <tr>
                        <th>Título</th>
                        <th>Categoria</th>
                        <th>Visibilidade</th>
                        <th>Ações</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($documents as $doc): ?>
                        <tr>
                            <td><?= e($doc['title']) ?></td>
                            <td><?= e($doc['category']) ?></td>
                            <td><span class="status-badge status-<?= e($doc['visibility']) ?>"><?= e($doc['visibility']) ?></span></td>
                            <td>
                                <div class="btn-group">
                                <button type="button" class="btn btn-sm" onclick='fillDocForm(<?= json_encode([
                                    "id" => $doc["id"],
                                    "title" => $doc["title"],
                                    "description" => $doc["description"],
                                    "category" => $doc["category"],
                                    "tags" => $doc["tags"] ?? "",
                                    "visibility" => $doc["visibility"],
                                    "chapter_id" => $doc["chapter_id"] ?? ""
                                ], JSON_HEX_APOS | JSON_HEX_QUOT) ?>)'>✏️ Editar</button>
                                <form method="post" style="display:inline-block" onsubmit="return confirm('Excluir este documento?')">
                                    <?= csrf_field() ?>
                                    <input type="hidden" name="action" value="delete_document">
                                    <input type="hidden" name="doc_id" value="<?= e($doc['id']) ?>">
                                    <button class="btn btn-danger btn-sm" type="submit">🗑 Excluir</button>
                                </form>
                                <a class="btn btn-outline btn-sm" href="<?= url($doc['file_path']) ?>" download>⬇</a>
                                </div>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
            </div>
        <?php elseif ($section === 'logs'): ?>
            <div class="admin-table-wrapper">
            <table class="table">
                <thead>
                    <tr>
                        <th>Ação</th>
                        <th>Entidade</th>
                        <th>Usuário</th>
                        <th>Data</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($logs as $log): ?>
                        <tr>
                            <td><span class="status-badge status-admins"><?= e($log['action']) ?></span></td>
                            <td><?= e($log['entity_type']) ?> #<?= e($log['entity_id']) ?></td>
                            <td><?= e((string)$log['user_id']) ?></td>
                            <td><?= date('d/m/Y H:i', strtotime($log['created_at'])) ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
            </div>
        <?php endif; ?>
    </section>
</div>

<!-- Mobile sidebar toggle -->
<button class="admin-menu-toggle" id="adminMenuToggle" onclick="toggleSidebar()" aria-label="Menu">☰</button>
<script>
function toggleSidebar() {
    document.getElementById('adminSidebar').classList.toggle('open');
    document.getElementById('adminOverlay').classList.toggle('open');
}

// Fill event form for editing
function fillEventForm(data) {
    const form = document.querySelector('input[name="action"][value="save_event"]')?.closest('form');
    if (!form) return;
    form.querySelector('[name="event_id"]').value = data.id;
    form.querySelector('[name="title"]').value = data.title;
    form.querySelector('[name="description"]').value = data.description;
    form.querySelector('[name="location"]').value = data.location;
    form.querySelector('[name="start_datetime"]').value = data.start_datetime;
    form.querySelector('[name="end_datetime"]').value = data.end_datetime || '';
    form.querySelector('[name="category"]').value = data.category;
    form.querySelector('[name="visibility"]').value = data.visibility;
    form.querySelector('[name="chapter_id"]').value = data.chapter_id || '';
    const rsvpCb = form.querySelector('[name="allow_rsvp"]');
    if (rsvpCb) rsvpCb.checked = data.allow_rsvp === 1;
    // Update header
    const header = form.closest('.admin-card')?.querySelector('.admin-card-header');
    if (header) header.textContent = '✏️ Editando evento: ' + data.title;
    // Scroll to form
    form.scrollIntoView({ behavior: 'smooth', block: 'start' });
}

// Fill document form for editing
function fillDocForm(data) {
    // Create an edit card or replace the upload form header
    const form = document.querySelector('.admin-card form[enctype]');
    if (!form) return;
    // Add hidden fields for edit
    let actionInput = form.querySelector('[name="action"]');
    if (!actionInput) {
        actionInput = document.createElement('input');
        actionInput.type = 'hidden';
        actionInput.name = 'action';
        form.insertBefore(actionInput, form.firstChild);
    }
    actionInput.value = 'edit_document';
    let docIdInput = form.querySelector('[name="doc_id"]');
    if (!docIdInput) {
        docIdInput = document.createElement('input');
        docIdInput.type = 'hidden';
        docIdInput.name = 'doc_id';
        form.insertBefore(docIdInput, form.firstChild);
    }
    docIdInput.value = data.id;
    form.querySelector('[name="title"]').value = data.title;
    form.querySelector('[name="description"]').value = data.description || '';
    form.querySelector('[name="category"]').value = data.category || '';
    form.querySelector('[name="tags"]').value = data.tags || '';
    form.querySelector('[name="visibility"]').value = data.visibility || 'members';
    form.querySelector('[name="chapter_id"]').value = data.chapter_id || '';
    // Hide file input (not needed for edit) & remove required
    const fileInput = form.querySelector('[name="file"]');
    if (fileInput) { fileInput.closest('.form-control').style.display = 'none'; fileInput.removeAttribute('required'); }
    // Update header & button
    const header = form.closest('.admin-card')?.querySelector('.admin-card-header');
    if (header) header.textContent = '✏️ Editando documento: ' + data.title;
    const submitBtn = form.querySelector('[type="submit"]');
    if (submitBtn) submitBtn.textContent = 'Salvar alterações';
    form.scrollIntoView({ behavior: 'smooth', block: 'start' });
}

// Admin Gallery Lightbox
function adminLightbox(src, title, isVideo) {
    const lb = document.getElementById('admin-lb');
    if (!lb) return;
    const img = document.getElementById('adm-lb-img');
    const vid = document.getElementById('adm-lb-vid');
    document.getElementById('adm-lb-title').textContent = title;
    if (isVideo) {
        img.style.display = 'none'; vid.style.display = 'block';
        vid.src = src; vid.play();
    } else {
        vid.style.display = 'none'; vid.pause(); vid.src = '';
        img.style.display = 'block'; img.src = src; img.alt = title;
    }
    lb.style.opacity = '1'; lb.style.pointerEvents = 'auto';
}
function closeAdminLb() {
    const lb = document.getElementById('admin-lb');
    if (!lb) return;
    lb.style.opacity = '0'; lb.style.pointerEvents = 'none';
    const vid = document.getElementById('adm-lb-vid');
    if (vid) { vid.pause(); vid.src = ''; }
}
if (document.getElementById('admin-lb')) {
    document.getElementById('admin-lb').addEventListener('click', function(e) {
        if (e.target === this) closeAdminLb();
    });
}

// Admin Gallery Edit Modal
function adminEditPhoto(data) {
    document.getElementById('adm-photo-id').value = data.id;
    document.getElementById('adm-photo-title').value = data.title;
    document.getElementById('adm-photo-tags').value = data.tags || '';
    document.getElementById('adm-photo-vis').value = data.visibility || 'public';
    const m = document.getElementById('admin-photo-modal');
    m.classList.add('open'); m.setAttribute('aria-hidden','false');
}
function closeAdminPhotoModal() {
    const m = document.getElementById('admin-photo-modal');
    m.classList.remove('open'); m.setAttribute('aria-hidden','true');
}
if (document.getElementById('admin-photo-modal')) {
    document.getElementById('admin-photo-modal').addEventListener('click', function(e) {
        if (e.target === this) closeAdminPhotoModal();
    });
}

(function() {
    const modal = document.getElementById('user-delete-modal');
    const form = document.getElementById('user-delete-modal-form');
    if (!modal || !form) return;

    let previousFocus = null;
    const focusableSelector = 'button, [href], input, select, textarea, [tabindex]:not([tabindex="-1"])';
    const countTargets = {
        eventRsvpCount: document.getElementById('delete-dependency-count-event-rsvp'),
        notificationsCount: document.getElementById('delete-dependency-count-notifications'),
        userChaptersCount: document.getElementById('delete-dependency-count-user-chapters'),
        contentAuthorCount: document.getElementById('delete-dependency-count-content-author'),
        auditReferenceCount: document.getElementById('delete-dependency-count-audit-reference')
    };

    function safeCount(value) {
        const number = Number.parseInt(value || '0', 10);
        return Number.isFinite(number) && number >= 0 ? String(number) : '0';
    }

    function setCountText(trigger, key, countsAvailable) {
        const target = countTargets[key];
        if (!target) return;
        target.textContent = countsAvailable ? safeCount(trigger.dataset[key]) : 'desconhecido';
    }

    function openUserDeleteModal(trigger) {
        previousFocus = trigger;
        const countsAvailable = trigger.dataset.countsAvailable === '1';
        form.reset();
        document.getElementById('delete-modal-user-id').value = trigger.dataset.userId || '';
        document.getElementById('delete-modal-user-name').textContent = trigger.dataset.userName || '-';
        document.getElementById('delete-modal-user-email').textContent = trigger.dataset.userEmail || '-';
        setCountText(trigger, 'eventRsvpCount', countsAvailable);
        setCountText(trigger, 'notificationsCount', countsAvailable);
        setCountText(trigger, 'userChaptersCount', countsAvailable);
        setCountText(trigger, 'contentAuthorCount', countsAvailable);
        setCountText(trigger, 'auditReferenceCount', countsAvailable);
        const warning = document.getElementById('delete-dependency-count-warning');
        if (warning) warning.hidden = countsAvailable;
        modal.classList.add('open');
        modal.setAttribute('aria-hidden', 'false');
        const firstField = modal.querySelector('input[name="delete_mode"]');
        if (firstField) firstField.focus();
    }

    function closeUserDeleteModal() {
        modal.classList.remove('open');
        modal.setAttribute('aria-hidden', 'true');
        form.reset();
        document.getElementById('delete-modal-user-id').value = '';
        if (previousFocus && typeof previousFocus.focus === 'function') previousFocus.focus();
    }

    document.querySelectorAll('[data-delete-user-trigger]').forEach(function(trigger) {
        trigger.addEventListener('click', function() {
            openUserDeleteModal(trigger);
        });
    });

    document.querySelectorAll('[data-delete-modal-close]').forEach(function(closeButton) {
        closeButton.addEventListener('click', closeUserDeleteModal);
    });

    modal.addEventListener('click', function(event) {
        if (event.target === modal) closeUserDeleteModal();
    });

    modal.addEventListener('keydown', function(event) {
        if (event.key === 'Escape') {
            event.preventDefault();
            closeUserDeleteModal();
            return;
        }
        if (event.key !== 'Tab') return;
        const focusable = Array.from(modal.querySelectorAll(focusableSelector)).filter(function(element) {
            return !element.disabled && element.offsetParent !== null;
        });
        if (focusable.length === 0) return;
        const first = focusable[0];
        const last = focusable[focusable.length - 1];
        if (event.shiftKey && document.activeElement === first) {
            event.preventDefault();
            last.focus();
        } else if (!event.shiftKey && document.activeElement === last) {
            event.preventDefault();
            first.focus();
        }
    });
})();
</script>
</body>
</html>
