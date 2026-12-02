<section class="section">
    <div class="container">
        <div class="section-title" style="align-items:flex-start; gap:1.5rem;">
            <div style="display:flex; align-items:center; gap:1.25rem; flex:1;">
                <div class="chapter-crest chapter-crest-lg" aria-hidden="true">
                    <?php if (!empty($region['logo_path'])): ?>
                        <img src="<?= url($region['logo_path']) ?>" alt="<?= e($region['name'] ?? 'Região') ?>">
                    <?php else: ?>
                        <?= e(mb_substr($region['name'] ?? 'R', 0, 1)) ?>
                    <?php endif; ?>
                </div>
                <div>
                    <h2 style="margin-bottom:.2rem;"><?= e($region['name'] ?? 'Região Norte') ?></h2>
                    <p style="color:var(--gray-600); font-size:.9rem;"><strong><?= e($region['leader_name'] ?? '') ?></strong> &nbsp;·&nbsp; Gestão <?= e($region['term'] ?? '') ?></p>
                </div>
            </div>
            <span class="badge">Institucional</span>
        </div>
        <div class="card fade-up">
            <p><?= e($region['history'] ?? 'Nossa região é responsável por apoiar capítulos, desenvolver lideranças e manter viva a tradição da Ordem na região.') ?></p>
        </div>
    </div>
</section>

<?php
$leadershipHistoryTitle = 'Histórico de gestões regionais';
$leadershipHistoryEmptyMessage = 'Nenhuma gestão pública foi cadastrada para a região.';
require __DIR__ . '/../partials/leadership-history.php';
?>
