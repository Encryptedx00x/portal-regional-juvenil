<?php
$terms = is_array($terms ?? null) ? $terms : [];
$termOfficersByTerm = is_array($termOfficersByTerm ?? null) ? $termOfficersByTerm : [];
$leadershipHistoryTitle = trim((string)($leadershipHistoryTitle ?? 'Histórico de gestões'));
$leadershipHistoryEmptyMessage = trim((string)($leadershipHistoryEmptyMessage ?? 'Nenhuma gestão pública disponível no momento.'));

$formatLeadershipDate = static function ($value): string {
    $rawValue = trim((string)($value ?? ''));
    if ($rawValue === '') {
        return '';
    }

    $dateText = substr($rawValue, 0, 10);
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $dateText)) {
        return '';
    }

    $date = DateTimeImmutable::createFromFormat('!Y-m-d', $dateText);
    $errors = DateTimeImmutable::getLastErrors();
    if (
        !$date ||
        ($errors !== false && ((int)$errors['warning_count'] > 0 || (int)$errors['error_count'] > 0)) ||
        $date->format('Y-m-d') !== $dateText
    ) {
        return '';
    }

    return $date->format('d/m/Y');
};

$formatLeadershipRange = static function (string $startDate, string $endDate): string {
    if ($startDate !== '' && $endDate !== '') {
        return $startDate . ' – ' . $endDate;
    }

    if ($startDate !== '') {
        return 'Desde ' . $startDate;
    }

    if ($endDate !== '') {
        return 'Até ' . $endDate;
    }

    return '';
};
?>
<section class="section leadership-history" aria-labelledby="leadership-history-title">
    <div class="container">
        <div class="section-title">
            <h2 id="leadership-history-title"><?= e($leadershipHistoryTitle !== '' ? $leadershipHistoryTitle : 'Histórico de gestões') ?></h2>
        </div>

        <?php if (empty($terms)): ?>
            <div class="card fade-up leadership-history__empty" role="status">
                <p><?= e($leadershipHistoryEmptyMessage !== '' ? $leadershipHistoryEmptyMessage : 'Nenhuma gestão pública disponível no momento.') ?></p>
            </div>
        <?php else: ?>
            <div class="list-grid leadership-history__list">
                <?php foreach ($terms as $term): ?>
                    <?php
                    $term = is_array($term) ? $term : [];
                    $termId = (int)($term['id'] ?? 0);
                    $label = trim((string)($term['label'] ?? ''));
                    $notes = trim((string)($term['notes'] ?? ''));
                    $startDate = $formatLeadershipDate($term['start_date'] ?? null);
                    $endDate = $formatLeadershipDate($term['end_date'] ?? null);
                    $dateRange = $formatLeadershipRange($startDate, $endDate);
                    $officerGroup = $termOfficersByTerm[$termId] ?? [];
                    $officers = is_array($officerGroup) ? $officerGroup : [];
                    ?>
                    <article class="card fade-up leadership-history__term">
                        <header class="leadership-history__term-header">
                            <h3><?= e($label !== '' ? $label : 'Gestão') ?></h3>
                            <?php if ($dateRange !== ''): ?>
                                <p class="leadership-history__dates"><?= e($dateRange) ?></p>
                            <?php endif; ?>
                        </header>

                        <?php if ($notes !== ''): ?>
                            <p class="leadership-history__notes"><?= e($notes) ?></p>
                        <?php endif; ?>

                        <?php if (empty($officers)): ?>
                            <p class="leadership-history__officers-empty">Nenhum oficial cadastrado para esta gestão.</p>
                        <?php else: ?>
                            <ul class="leadership-history__officers" aria-label="Oficiais desta gestão">
                                <?php foreach ($officers as $officer): ?>
                                    <?php
                                    $officer = is_array($officer) ? $officer : [];
                                    $roleTitle = trim((string)($officer['role_title'] ?? ''));
                                    $personName = trim((string)($officer['person_name'] ?? ''));
                                    ?>
                                    <li class="leadership-history__officer">
                                        <span class="leadership-history__officer-role"><?= e($roleTitle !== '' ? $roleTitle : 'Oficial') ?></span>
                                        <span class="leadership-history__officer-name"><?= e($personName !== '' ? $personName : 'Nome não informado') ?></span>
                                    </li>
                                <?php endforeach; ?>
                            </ul>
                        <?php endif; ?>
                    </article>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </div>
</section>
