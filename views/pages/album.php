<section class="section">
    <div class="container">
        <div class="section-title">
            <h2><?= e($album['title']) ?></h2>
        </div>
        <div class="card fade-up">
            <p><?= e($album['description']) ?></p>
        </div>
        <div class="card-grid">
            <?php foreach ($photos as $photo): ?>
                <button type="button" class="card fade-up lightbox-trigger" data-src="<?= url($photo['file_path']) ?>" data-title="<?= e($photo['title']) ?>">
                    <img src="<?= url($photo['file_path']) ?>" alt="<?= e($photo['title']) ?>">
                    <p><?= e($photo['title']) ?></p>
                </button>
            <?php endforeach; ?>
        </div>
    </div>
</section>

<div class="lightbox" id="lightbox" aria-hidden="true">
    <div class="lightbox-content">
        <button class="lightbox-close" id="lightbox-close" aria-label="Fechar">×</button>
        <img id="lightbox-image" alt="">
        <p id="lightbox-title"></p>
    </div>
</div>
