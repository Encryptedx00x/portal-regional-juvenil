<section class="section">
    <div class="container">
        <div class="section-title">
            <h2>Galeria</h2>
        </div>
        <form class="filter-bar" method="get">
            <select name="chapter_id" aria-label="Filtro por escopo">
                <option value="">Geral</option>
                <?php foreach ($chapters as $chapter): ?>
                    <option value="<?= e($chapter['id']) ?>" <?= ($filters['chapter_id'] ?? '') == $chapter['id'] ? 'selected' : '' ?>><?= e($chapter['name']) ?></option>
                <?php endforeach; ?>
            </select>
            <select name="album_id" aria-label="Filtrar por álbum">
                <option value="">Todos os álbuns</option>
                <?php foreach ($albums as $album): ?>
                    <option value="<?= e($album['id']) ?>" <?= ($filters['album_id'] ?? '') == $album['id'] ? 'selected' : '' ?>><?= e($album['title']) ?></option>
                <?php endforeach; ?>
            </select>
            <input type="text" name="tag" placeholder="Tag" value="<?= e($filters['tag'] ?? '') ?>" aria-label="Filtrar por tags">
            <input type="text" name="q" placeholder="Buscar por título" value="<?= e($filters['q'] ?? '') ?>" aria-label="Buscar fotos">
            <button class="btn" type="submit">Filtrar</button>
        </form>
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
