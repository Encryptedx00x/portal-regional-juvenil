<section class="section">
    <div class="container">
        <div class="section-title">
            <h2><?= e($post['title']) ?></h2>
            <span class="badge"><?= e($post['category']) ?></span>
        </div>
        <div class="card fade-up">
            <p><?= date('d/m/Y', strtotime($post['created_at'])) ?></p>
            <div><?= $post['content'] ?></div>
        </div>
    </div>
</section>
