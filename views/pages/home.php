<section class="hero">
    <div class="fluid-bg" aria-hidden="true">
        <span class="fluid-blob blob-a"></span>
        <span class="fluid-blob blob-b"></span>
        <span class="fluid-blob blob-b"></span>
        <span class="fluid-blob blob-c"></span>
    </div>
    <div class="container hero-grid">
        <div class="hero-content">
            <p class="badge">Região Norte Horizonte</p>
            <h1>Tradição e liderança juvenil em uma presença digital moderna.</h1>
            <p>Conectamos capítulos, eventos e projetos filantrópicos com uma experiência premium, responsiva e confiável para membros e público externo.</p>
            <div class="hero-actions">
                <a class="btn" href="<?= url('capitulos') ?>">Conhecer Capítulos</a>
                <a class="btn btn-soft" href="<?= url('galeria') ?>">Galeria</a>
                <a class="btn btn-soft" href="<?= url('login') ?>">Área do Membro</a>
            </div>
        </div>
        <?php
        $leaderTitles = [
            'regional' => 'Mestre Conselheiro Regional',
            'chapter'  => 'Mestre Conselheiro',
            'priorado' => 'Ilustre Comendador Cavaleiro',
        ];
        $heroLeaders = $leaders ?? [];
        ?>
        <div class="hero-visual fade-up">
            <?php if (!empty($heroLeaders)): ?>
            <div class="hero-slider" data-autoplay="6000" aria-roledescription="carrossel" aria-label="Lideranças da Região Norte">
                <div class="hero-slides">
                    <?php foreach ($heroLeaders as $i => $leader):
                        $title = $leaderTitles[$leader['type']] ?? 'Liderança';
                        $context = $leader['type'] === 'regional' ? '' : $leader['name'];
                        $bio = trim((string)($leader['history'] ?? ''));
                        if ($bio === '') {
                            $bio = 'Liderança comprometida com os valores da Ordem Horizonte e com a juventude da região.';
                        }
                        $bio = mb_strimwidth($bio, 0, 220, '...');
                    ?>
                        <article class="hero-slide<?= $i === 0 ? ' is-active' : '' ?>" role="group" aria-roledescription="slide" aria-label="<?= ($i + 1) . ' de ' . count($heroLeaders) ?>">
                            <p class="hero-kicker">
                                <?= e($title) ?><?php if ($context !== ''): ?> · <?= e($context) ?><?php endif; ?>
                            </p>
                            <h3><?= e($leader['leader_name']) ?></h3>
                            <p class="hero-term">Gestão <?= e($leader['term']) ?></p>
                            <p><?= e($bio) ?></p>
                        </article>
                    <?php endforeach; ?>
                </div>
                <?php if (count($heroLeaders) > 1): ?>
                    <button type="button" class="hero-slider-arrow prev" aria-label="Liderança anterior">
                        <svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><polyline points="15 18 9 12 15 6"/></svg>
                    </button>
                    <button type="button" class="hero-slider-arrow next" aria-label="Próxima liderança">
                        <svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><polyline points="9 18 15 12 9 6"/></svg>
                    </button>
                    <div class="hero-slider-dots" role="tablist">
                        <?php foreach ($heroLeaders as $i => $leader): ?>
                            <button type="button" class="hero-slider-dot<?= $i === 0 ? ' is-active' : '' ?>" data-index="<?= $i ?>" role="tab" aria-label="Slide <?= $i + 1 ?>"></button>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </div>
            <?php else: ?>
            <div class="hero-panel">
                <p class="hero-kicker">Região Norte Horizonte</p>
                <h3>Liderança em construção</h3>
                <p>Em breve apresentaremos as lideranças do mandato atual.</p>
            </div>
            <?php endif; ?>
        </div>
    </div>
</section>

<section class="section">
    <div class="container">
        <div class="section-title">
            <h2>Sobre a Região</h2>
        </div>
        <div class="card fade-up">
            <p><?= e($region['history'] ?? 'A Região Norte da Ordem Horizonte promove o desenvolvimento de jovens líderes com base em valores éticos, fraternidade e serviço. Nossa atuação integra capítulos, priorado e projetos comunitários em todo o estado.') ?></p>
        </div>
    </div>
</section>

<section class="section">
    <div class="container">
        <div class="section-title">
            <h2>Capítulos e Priorado</h2>
        </div>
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
                    <a href="<?= url($chapter['type'] === 'chapter' ? 'capitulo/' . $chapter['id'] : 'priorado') ?>" class="btn btn-outline">Detalhes</a>
                </div>
            <?php endforeach; ?>
        </div>
    </div>
</section>

<section class="section section-fluid">
    <div class="fluid-bg" aria-hidden="true">
        <span class="fluid-blob blob-a"></span>
        <span class="fluid-blob blob-b"></span>
        <span class="fluid-blob blob-b"></span>
    </div>
    <div class="container">
        <div class="section-title">
            <h2>Últimos comunicados</h2>
            <a href="<?= url('noticias') ?>" class="btn btn-outline">Ver todos</a>
        </div>
        <div class="card-grid news-grid">
            <?php foreach ($news as $post): ?>
                <?php $catClass = 'cat-' . strtolower(preg_replace('/[^a-z]/', '', iconv('UTF-8', 'ASCII//TRANSLIT', $post['category']))); ?>
                <article class="card news-card fade-up">
                    <div class="news-thumb" aria-hidden="true"></div>
                    <span class="post-badge <?= e($catClass) ?>"><?= e($post['category']) ?></span>
                    <h3><?= e($post['title']) ?></h3>
                    <p><?= e(mb_strimwidth(strip_tags($post['content']), 0, 120, '...')) ?></p>
                    <a href="<?= url('post/' . $post['slug']) ?>" class="btn btn-outline">Ler mais</a>
                </article>
            <?php endforeach; ?>
        </div>
    </div>
</section>

<section class="section">
    <div class="container">
        <div class="section-title">
            <h2>Próximos eventos públicos</h2>
            <a href="<?= url('eventos') ?>" class="btn btn-outline">Calendário</a>
        </div>
        <div class="card-grid">
            <?php foreach ($events as $event): ?>
                <div class="card fade-up">
                    <span class="tag"><?= e($event['category']) ?></span>
                    <h3><?= e($event['title']) ?></h3>
                    <p><?= date('d/m/Y H:i', strtotime($event['start_datetime'])) ?> · <?= e($event['location']) ?></p>
                    <a href="<?= url('evento/' . $event['id']) ?>" class="btn btn-outline">Detalhes</a>
                </div>
            <?php endforeach; ?>
        </div>
    </div>
</section>
