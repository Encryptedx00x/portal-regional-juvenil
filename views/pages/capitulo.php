<section class="section">
    <div class="container">
        <div class="section-title" style="align-items:flex-start; gap:1.5rem;">
            <div style="display:flex; align-items:center; gap:1.25rem; flex:1;">
                <div class="chapter-crest chapter-crest-lg" aria-hidden="true">
                    <?php if (!empty($chapter['logo_path'])): ?>
                        <img src="<?= url($chapter['logo_path']) ?>" alt="<?= e($chapter['name']) ?>">
                    <?php else: ?>
                        <?= e(mb_substr($chapter['name'], 0, 1)) ?>
                    <?php endif; ?>
                </div>
                <div>
                    <h2 style="margin-bottom:.2rem;"><?= e($chapter['name']) ?> <small style="font-weight:500; color:var(--gray-600); font-size:.6em;">nº <?= e($chapter['number']) ?></small></h2>
                    <p style="color:var(--gray-600); font-size:.9rem;"><strong><?= e($chapter['leader_name']) ?></strong> &nbsp;·&nbsp; Gestão <?= e($chapter['term']) ?></p>
                </div>
            </div>
            <span class="badge">Capítulo</span>
        </div>
        <div class="card fade-up">
            <p><?= e($chapter['history'] ?? 'História do capítulo disponível no painel administrativo.') ?></p>
        </div>
    </div>
</section>

<?php
$leadershipHistoryTitle = 'Diretorias e gestões';
$leadershipHistoryEmptyMessage = 'Nenhuma gestão pública foi cadastrada para este capítulo.';
require __DIR__ . '/../partials/leadership-history.php';
?>

<section class="section">
    <div class="container">
        <div class="section-title">
            <h2>Galeria do capítulo</h2>
        </div>
        <div class="card-grid">
            <?php foreach ($gallery as $photo): ?>
                <div class="card fade-up">
                    <img src="<?= url($photo['file_path']) ?>" alt="<?= e($photo['title']) ?>">
                    <p><?= e($photo['title']) ?></p>
                </div>
            <?php endforeach; ?>
        </div>
    </div>
</section>

<section class="section">
    <div class="container">
        <div class="section-title">
            <h2>Eventos públicos</h2>
        </div>
        <div class="card-grid">
            <?php foreach ($events as $event): ?>
                <div class="card fade-up">
                    <h3><?= e($event['title']) ?></h3>
                    <p><?= date('d/m/Y H:i', strtotime($event['start_datetime'])) ?> · <?= e($event['location']) ?></p>
                    <a class="btn btn-outline" href="<?= url('evento/' . $event['id']) ?>">Detalhes</a>
                </div>
            <?php endforeach; ?>
        </div>
    </div>
</section>
