<section class="section">
    <div class="container">
        <div class="section-title" style="align-items:flex-start; gap:1.5rem;">
            <div style="display:flex; align-items:center; gap:1.25rem; flex:1;">
                <div class="chapter-crest chapter-crest-lg" aria-hidden="true">
                    <?php if (!empty($priorado['logo_path'])): ?>
                        <img src="<?= url($priorado['logo_path']) ?>" alt="<?= e($priorado['name'] ?? 'Priorado') ?>">
                    <?php else: ?>
                        <?= e(mb_substr($priorado['name'] ?? 'P', 0, 1)) ?>
                    <?php endif; ?>
                </div>
                <div>
                    <h2 style="margin-bottom:.2rem;"><?= e($priorado['name'] ?? 'Priorado') ?></h2>
                    <p style="color:var(--gray-600); font-size:.9rem;"><strong><?= e($priorado['leader_name'] ?? '') ?></strong> &nbsp;·&nbsp; Gestão <?= e($priorado['term'] ?? '') ?></p>
                </div>
            </div>
            <span class="badge">Priorado</span>
        </div>
        <div class="card fade-up">
            <p><?= e($priorado['history'] ?? 'História e informações do priorado disponíveis no painel administrativo.') ?></p>
        </div>
    </div>
</section>

<?php
$leadershipHistoryTitle = 'Gestões e diretorias do priorado';
$leadershipHistoryEmptyMessage = 'Nenhuma gestão pública foi cadastrada para o priorado.';
require __DIR__ . '/../partials/leadership-history.php';
?>
