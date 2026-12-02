<?php
$message = sprintf(
    "Evento: %s\nData: %s\nLocal: %s\nMais informações: %s",
    $event['title'],
    date('d/m/Y H:i', strtotime($event['start_datetime'])),
    $event['location'],
    url('evento/' . $event['id'])
);
$waLink = 'https://wa.me/?text=' . urlencode($message);
?>
<section class="section">
    <div class="container">
        <div class="section-title">
            <h2><?= e($event['title']) ?></h2>
            <span class="badge"><?= e($event['category']) ?></span>
        </div>
        <div class="card fade-up">
            <p><strong>Quando:</strong> <?= date('d/m/Y H:i', strtotime($event['start_datetime'])) ?></p>
            <p><strong>Local:</strong> <?= e($event['location']) ?></p>
            <p><?= e($event['description']) ?></p>
            <div class="hero-actions">
                <a class="btn" href="<?= e($waLink) ?>" target="_blank" rel="noopener">Compartilhar no WhatsApp</a>
                <a class="btn btn-outline" href="<?= url('evento/' . $event['id'] . '?ics=1') ?>">Adicionar ao calendário</a>
            </div>
        </div>
    </div>
</section>
