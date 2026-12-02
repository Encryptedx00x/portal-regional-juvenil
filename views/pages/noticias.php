<section class="section section-fluid">
    <div class="fluid-bg" aria-hidden="true">
        <span class="fluid-blob blob-a"></span>
        <span class="fluid-blob blob-b"></span>
        <span class="fluid-blob blob-b"></span>
    </div>
    <div class="container">
        <div class="section-title">
            <h2>Notícias e Comunicados</h2>
        </div>
        <div class="card-grid news-grid">
            <?php foreach ($posts as $post): ?>
                <?php $catClass = 'cat-' . strtolower(preg_replace('/[^a-z]/', '', iconv('UTF-8', 'ASCII//TRANSLIT', $post['category']))); ?>
                <article class="card news-card fade-up">
                    <div class="news-thumb" aria-hidden="true"></div>
                    <?php if ($post['pinned']): ?>
                        <span class="badge">Fixado</span>
                    <?php endif; ?>
                    <span class="post-badge <?= e($catClass) ?>"><?= e($post['category']) ?></span>
                    <h3><?= e($post['title']) ?></h3>
                    <p><?= e(mb_strimwidth(strip_tags($post['content']), 0, 140, '...')) ?></p>
                    <a class="btn btn-outline" href="<?= url('post/' . $post['slug']) ?>">Ler mais</a>
                </article>
            <?php endforeach; ?>
        </div>
    </div>
</section>
