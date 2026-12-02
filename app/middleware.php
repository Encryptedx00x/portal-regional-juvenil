<?php
require_once __DIR__ . '/helpers.php';
require_once __DIR__ . '/permissions.php';

function require_login(): void {
    if (!auth_check()) {
        redirect('login');
    }
}

function require_password_changed(): void {
    if (auth_must_change_password()) {
        redirect('trocar-senha');
    }
}

/**
 * Require a specific permission. Optionally scoped to a chapter.
 */
function require_permission(string $permSlug, ?int $chapterId = null): void {
    if (!user_has_permission($permSlug, $chapterId)) {
        http_response_code(403);
        echo 'Acesso negado.';
        exit;
    }
}

/**
 * Require admin-level access (any scope != nenhum).
 */
function require_admin(): void {
    if (!user_is_admin()) {
        $user = auth_user();
        $roleInfo = isset($user['_role'])
            ? htmlspecialchars($user['_role']['slug'] . ' (scope: ' . $user['_role']['scope_type'] . ')')
            : 'nenhum cargo atribuído';
        http_response_code(403);
        echo '<!DOCTYPE html><html lang="pt-BR"><head><meta charset="UTF-8"><title>Acesso negado</title>'
            . '<style>body{font-family:sans-serif;display:flex;align-items:center;justify-content:center;min-height:100vh;margin:0;background:#f5f5fa;}'
            . '.box{background:#fff;padding:2rem 2.5rem;border-radius:16px;box-shadow:0 4px 20px rgba(0,0,0,.08);max-width:480px;text-align:center;}'
            . 'h2{color:#c0392b;margin-bottom:.5rem;}p{color:#555;margin:.4rem 0;}a{color:#9D00FF;}</style></head><body>'
            . '<div class="box"><h2>⛔ Acesso negado</h2>'
            . '<p>Você não tem permissão para acessar o painel administrativo.</p>'
            . '<p style="font-size:.85rem;color:#888;">Cargo detectado: <strong>' . $roleInfo . '</strong></p>'
            . '<p style="margin-top:1.5rem;"><a href="/">← Voltar ao site</a></p></div></body></html>';
        exit;
    }
}
