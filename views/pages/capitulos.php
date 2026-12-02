<section class="section">
    <div class="container">
        <div class="section-title">
            <h2>Capítulos</h2>
        </div>
        <form class="filter-bar" method="get">
            <input type="text" name="q" placeholder="Buscar por nome ou número" value="<?= e($query) ?>" aria-label="Buscar capítulo">
            <button class="btn" type="submit">Buscar</button>
        </form>
        <div class="card-grid">
            <?php foreach ($chapters as $chapter): ?>
                <div class="card chapter-card fade-up">
                    <div class="chapter-top">
                        <div class="chapter-crest" aria-hidden="true">
                            <?php if (!empty($chapter['logo_path'])): ?>
                                <img src="<?= url($chapter['logo_path']) ?>" alt="<?= e($chapter['name']) ?>">
                            <?php else: ?>
                                <?= e(mb_substr($chapter['name'], 0, 1)) ?>
                            <?php endif; ?>
                        </div>
                        <span class="tag"><?= e($chapter['type'] === 'priorado' ? 'Priorado' : 'Capítulo') ?></span>
                    </div>
                    <h3><?= e($chapter['name']) ?> nº <?= e($chapter['number']) ?></h3>
                    <p class="leader-name"><?= e($chapter['leader_name']) ?></p>
                    <p class="leader-term">Gestão <?= e($chapter['term']) ?></p>
                    <a class="btn btn-outline" href="<?= url('capitulo/' . $chapter['id']) ?>">Detalhes</a>
                </div>
            <?php endforeach; ?>
        </div>
    </div>
</section>
