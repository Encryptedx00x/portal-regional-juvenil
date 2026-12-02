<section class="section">
    <div class="container">
        <div class="section-title">
            <h2>Calendário privado</h2>
            <?php if ($isAdmin ?? false): ?>
                <button type="button" class="btn" onclick="openEventModal()">＋ Adicionar evento</button>
            <?php endif; ?>
        </div>
        <?php
        $monthsLongPt = [1 => 'Janeiro', 'Fevereiro', 'Março', 'Abril', 'Maio', 'Junho', 'Julho', 'Agosto', 'Setembro', 'Outubro', 'Novembro', 'Dezembro'];
        $monthsShortPt = [1 => 'JAN', 'FEV', 'MAR', 'ABR', 'MAI', 'JUN', 'JUL', 'AGO', 'SET', 'OUT', 'NOV', 'DEZ'];
        $onlyEvents = ($filters['only_events'] ?? '0') === '1';
        ?>
        <form class="filter-bar" method="get">
            <input type="hidden" name="filtered" value="1">
            <select name="chapter_id" aria-label="Filtro por capítulo">
                <option value="">Todos os capítulos</option>
                <?php foreach ($chapters as $chapter): ?>
                    <option value="<?= e($chapter['id']) ?>" <?= ($filters['chapter_id'] ?? '') == $chapter['id'] ? 'selected' : '' ?>><?= e($chapter['name']) ?></option>
                <?php endforeach; ?>
            </select>
            <select name="category" aria-label="Filtro por categoria">
                <option value="">Todas as categorias</option>
                <?php foreach (($categories ?? []) as $categoryOption): ?>
                    <option value="<?= e($categoryOption['category']) ?>" <?= ($filters['category'] ?? '') === $categoryOption['category'] ? 'selected' : '' ?>><?= e($categoryOption['category']) ?></option>
                <?php endforeach; ?>
            </select>
            <select name="month_num" aria-label="Filtro por mês">
                <?php if ($onlyEvents): ?>
                    <option value="all" <?= ($filters['month_num'] ?? '') === 'all' ? 'selected' : '' ?>>Todos os meses</option>
                <?php endif; ?>
                <?php foreach ($monthsLongPt as $monthNumber => $monthLabel): ?>
                    <option value="<?= $monthNumber ?>" <?= ((string)($filters['month_num'] ?? date('n')) === (string)$monthNumber) ? 'selected' : '' ?>><?= $monthLabel ?></option>
                <?php endforeach; ?>
            </select>
            <select name="year" aria-label="Filtro por ano">
                <?php $year = 2026; ?>
                    <option value="<?= $year ?>" <?= (int)($filters['year'] ?? $year) === $year ? 'selected' : '' ?>><?= $year ?></option>
            </select>
            <label class="inline-check" for="only-events-member">
                <input id="only-events-member" type="checkbox" name="only_events" value="1" <?= $onlyEvents ? 'checked' : '' ?>>
                <span>Somente com eventos</span>
            </label>
            <button class="btn" type="submit">Filtrar</button>
        </form>
        <?php
        $calendarMonth = $filters['month'] ?? date('Y-m');
        $calendarMonth = $calendarMonth ?: date('Y-m');
        $monthStart = strtotime($calendarMonth . '-01');
        $daysInMonth = (int)date('t', $monthStart);
        $startWeekday = (int)date('w', $monthStart);
        $eventsByDay = [];
        $eventsByDate = [];
        foreach ($events as $event) {
            $eventStart = strtotime($event['start_datetime']);
            if (!$onlyEvents && date('Y-m', $eventStart) !== $calendarMonth) {
                continue;
            }
            $day = (int)date('j', $eventStart);
            $eventsByDay[$day][] = $event;
            $dateKey = date('Y-m-d', $eventStart);
            if (!isset($eventsByDate[$dateKey])) {
                $eventsByDate[$dateKey] = [
                    'day' => (int)date('j', $eventStart),
                    'month' => (int)date('n', $eventStart),
                    'events' => [],
                ];
            }
            $eventsByDate[$dateKey]['events'][] = $event;
        }
        ksort($eventsByDate);
        $totalCells = (int)ceil(($startWeekday + $daysInMonth) / 7) * 7;
        ?>
        <div class="calendar-wrapper">
            <?php if (!$onlyEvents): ?>
                <div class="calendar-header">
                    <span>DOM</span><span>SEG</span><span>TER</span><span>QUA</span><span>QUI</span><span>SEX</span><span>SÁB</span>
                </div>
            <?php endif; ?>
            <div class="calendar-grid<?= $onlyEvents ? ' calendar-grid-events-only' : '' ?>">
                <?php if ($onlyEvents): ?>
                    <?php if (empty($eventsByDay)): ?>
                        <div class="calendar-empty-state">Nenhum evento encontrado para os filtros selecionados.</div>
                    <?php else: ?>
                        <?php foreach ($eventsByDate as $dateData): ?>
                            <div class="calendar-cell">
                                <div class="calendar-date">
                                    <?= $dateData['day'] ?>
                                    <span><?= $monthsShortPt[$dateData['month']] ?></span>
                                </div>
                                <div class="calendar-events">
                                    <?php foreach ($dateData['events'] as $event): ?>
                                        <?php $scopeName = $event['chapter_name'] ?? 'Regional'; ?>
                                        <button type="button" class="calendar-item event-open"
                                                data-id="<?= e($event['id']) ?>"
                                                data-title="<?= e($event['title']) ?>"
                                                data-category="<?= e($event['category']) ?>"
                                                data-date="<?= date('d/m/Y', strtotime($event['start_datetime'])) ?>"
                                                data-time="<?= date('H:i', strtotime($event['start_datetime'])) ?>"
                                                data-start="<?= date('Y-m-d\TH:i', strtotime($event['start_datetime'])) ?>"
                                                data-end="<?= $event['end_datetime'] ? date('Y-m-d\TH:i', strtotime($event['end_datetime'])) : '' ?>"
                                                data-location="<?= e($event['location']) ?>"
                                                data-description="<?= e($event['description']) ?>"
                                                data-scope="<?= e($scopeName) ?>"
                                                data-visibility="<?= e($event['visibility']) ?>"
                                                data-chapter-id="<?= e($event['chapter_id'] ?? '') ?>"
                                                data-allow-rsvp="<?= e($event['allow_rsvp']) ?>">
                                            <span class="calendar-event-tag"><?= e($event['category']) ?></span>
                                            <strong><?= e($event['title']) ?></strong>
                                            <small><?= e($scopeName) ?></small>
                                            <small><?= date('H:i', strtotime($event['start_datetime'])) ?> · <?= e($event['location']) ?></small>
                                        </button>
                                    <?php endforeach; ?>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    <?php endif; ?>
                <?php else: ?>
                    <?php for ($cell = 0; $cell < $totalCells; $cell++): ?>
                        <?php $dayNumber = $cell - $startWeekday + 1; ?>
                        <?php if ($dayNumber < 1 || $dayNumber > $daysInMonth): ?>
                            <div class="calendar-cell is-empty" aria-hidden="true"></div>
                        <?php else: ?>
                            <?php $dayHasEvents = !empty($eventsByDay[$dayNumber]); ?>
                            <div class="calendar-cell<?= $dayHasEvents ? ' has-events' : '' ?>">
                                <div class="calendar-date">
                                    <?= $dayNumber ?>
                                    <span><?= $monthsShortPt[(int)date('n', $monthStart)] ?></span>
                                </div>
                                <div class="calendar-events">
                                    <?php foreach (($eventsByDay[$dayNumber] ?? []) as $event): ?>
                                        <?php $scopeName = $event['chapter_name'] ?? 'Regional'; ?>
                                        <button type="button" class="calendar-item event-open"
                                                data-id="<?= e($event['id']) ?>"
                                                data-title="<?= e($event['title']) ?>"
                                                data-category="<?= e($event['category']) ?>"
                                                data-date="<?= date('d/m/Y', strtotime($event['start_datetime'])) ?>"
                                                data-time="<?= date('H:i', strtotime($event['start_datetime'])) ?>"
                                                data-start="<?= date('Y-m-d\TH:i', strtotime($event['start_datetime'])) ?>"
                                                data-end="<?= $event['end_datetime'] ? date('Y-m-d\TH:i', strtotime($event['end_datetime'])) : '' ?>"
                                                data-location="<?= e($event['location']) ?>"
                                                data-description="<?= e($event['description']) ?>"
                                                data-scope="<?= e($scopeName) ?>"
                                                data-visibility="<?= e($event['visibility']) ?>"
                                                data-chapter-id="<?= e($event['chapter_id'] ?? '') ?>"
                                                data-allow-rsvp="<?= e($event['allow_rsvp']) ?>">
                                            <span class="calendar-event-tag"><?= e($event['category']) ?></span>
                                            <strong><?= e($event['title']) ?></strong>
                                            <small><?= e($scopeName) ?></small>
                                            <small><?= date('H:i', strtotime($event['start_datetime'])) ?> · <?= e($event['location']) ?></small>
                                        </button>
                                    <?php endforeach; ?>
                                </div>
                            </div>
                        <?php endif; ?>
                    <?php endfor; ?>
                <?php endif; ?>
            </div>
        </div>
    </div>
</section>

<!-- Event Detail Modal (view) -->
<div class="modal" id="event-modal" aria-hidden="true">
    <div class="modal-content">
        <button class="modal-close" type="button" aria-label="Fechar">×</button>
        <p class="tag" id="modal-category"></p>
        <h3 id="modal-title"></h3>
        <p><strong>Data:</strong> <span id="modal-date"></span> às <span id="modal-time"></span></p>
        <p><strong>Responsável:</strong> <span id="modal-scope"></span></p>
        <p><strong>Local:</strong> <span id="modal-location"></span></p>
        <p id="modal-description"></p>
        <?php if ($isAdmin ?? false): ?>
        <div style="display:flex; gap:.5rem; margin-top:1.25rem; padding-top:1rem; border-top:1px solid rgba(0,0,0,0.08);">
            <button type="button" class="btn btn-sm" id="modal-edit-btn" onclick="editCurrentEvent()">✏️ Editar</button>
            <form method="post" id="modal-delete-form" style="display:inline;" onsubmit="return confirm('Deseja realmente excluir este evento?');">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="delete_event">
                <input type="hidden" name="event_id" id="modal-delete-id" value="">
                <button type="submit" class="btn btn-danger btn-sm">🗑 Excluir</button>
            </form>
        </div>
        <?php endif; ?>
    </div>
</div>

<?php if ($isAdmin ?? false): ?>
<!-- Event Create/Edit Modal (admin only) -->
<div class="modal" id="event-form-modal" aria-hidden="true">
    <div class="modal-content" style="max-width:560px;">
        <button class="modal-close" type="button" aria-label="Fechar" onclick="closeEventModal()">×</button>
        <h3 id="form-modal-title" style="font-family:'Poppins',sans-serif; margin-bottom:1.25rem;">📅 Novo evento</h3>
        <form method="post" id="event-form">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="save_event">
            <input type="hidden" name="event_id" id="form-event-id" value="">
            <div style="display:grid; gap:.85rem; grid-template-columns:1fr 1fr;">
                <div class="form-control" style="grid-column:1/-1;">
                    <label>Título *</label>
                    <input type="text" name="title" id="form-title" required>
                </div>
                <div class="form-control">
                    <label>Início *</label>
                    <input type="datetime-local" name="start_datetime" id="form-start" required>
                </div>
                <div class="form-control">
                    <label>Fim</label>
                    <input type="datetime-local" name="end_datetime" id="form-end">
                </div>
                <div class="form-control">
                    <label>Local</label>
                    <input type="text" name="location" id="form-location">
                </div>
                <div class="form-control">
                    <label>Categoria</label>
                    <input type="text" name="category" id="form-category">
                </div>
                <div class="form-control">
                    <label>Visibilidade</label>
                    <select name="visibility" id="form-visibility">
                        <option value="members">Membros</option>
                        <option value="public">Público</option>
                    </select>
                </div>
                <div class="form-control">
                    <label>Capítulo/Priorado</label>
                    <?php
                        $calScope = $calMyScope ?? 'global';
                        $calManaged = $calManagedIds ?? [];
                    ?>
                    <?php if (in_array($calScope, ['capitulo', 'priorado']) && !empty($calManaged)): ?>
                        <?php
                            $fixedCalChId = $calManaged[0];
                            $fixedCalStmt = db()->prepare('SELECT name FROM chapters WHERE id = ?');
                            $fixedCalStmt->execute([$fixedCalChId]);
                            $fixedCalName = $fixedCalStmt->fetchColumn() ?: 'Sem capítulo';
                        ?>
                        <input type="hidden" name="chapter_id" id="form-chapter" value="<?= $fixedCalChId ?>">
                        <input type="text" value="<?= e($fixedCalName) ?>" disabled style="background:var(--gray-100,#f3f4f6);color:var(--gray-600,#6b7280);">
                        <small style="color:var(--gray-500,#9ca3af);">Você gerencia apenas este capítulo.</small>
                    <?php elseif (in_array($calScope, ['capitulo', 'priorado'])): ?>
                        <input type="hidden" name="chapter_id" id="form-chapter" value="">
                        <input type="text" value="Nenhum capítulo configurado" disabled style="background:var(--gray-100,#f3f4f6);color:#dc2626;">
                    <?php else: ?>
                        <select name="chapter_id" id="form-chapter">
                            <?php if (in_array($calScope, ['global', 'regional'])): ?>
                                <option value="">Regional</option>
                            <?php endif; ?>
                            <?php foreach ($allChapters as $chapter): ?>
                                <option value="<?= e($chapter['id']) ?>"><?= e($chapter['name']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    <?php endif; ?>
                </div>
                <div class="form-control" style="grid-column:1/-1;">
                    <label>Descrição</label>
                    <textarea name="description" id="form-description" rows="3"></textarea>
                </div>
                <div style="grid-column:1/-1;">
                    <label style="display:inline-flex; align-items:center; gap:.4rem; font-size:.88rem; cursor:pointer;">
                        <input type="checkbox" name="allow_rsvp" value="1" id="form-rsvp"> Permitir RSVP
                    </label>
                </div>
            </div>
            <div style="display:flex; gap:.5rem; margin-top:1.25rem;">
                <button type="submit" class="btn btn-sm">💾 Salvar evento</button>
                <button type="button" class="btn btn-outline btn-sm" onclick="closeEventModal()" style="box-shadow:none;">Cancelar</button>
            </div>
        </form>
    </div>
</div>
<?php endif; ?>

<script>
// Event detail modal (view)
document.querySelectorAll('.event-open').forEach(btn => {
    btn.addEventListener('click', function() {
        document.getElementById('modal-title').textContent = this.dataset.title;
        document.getElementById('modal-category').textContent = this.dataset.category;
        document.getElementById('modal-date').textContent = this.dataset.date;
        document.getElementById('modal-time').textContent = this.dataset.time;
        document.getElementById('modal-scope').textContent = this.dataset.scope;
        document.getElementById('modal-location').textContent = this.dataset.location;
        document.getElementById('modal-description').textContent = this.dataset.description;

        // Store current event data for edit
        const modal = document.getElementById('event-modal');
        modal.dataset.eventId = this.dataset.id || '';
        modal.dataset.start = this.dataset.start || '';
        modal.dataset.end = this.dataset.end || '';
        modal.dataset.visibility = this.dataset.visibility || 'members';
        modal.dataset.chapterId = this.dataset.chapterId || '';
        modal.dataset.allowRsvp = this.dataset.allowRsvp || '0';
        modal.dataset.title = this.dataset.title;
        modal.dataset.location = this.dataset.location;
        modal.dataset.category = this.dataset.category;
        modal.dataset.description = this.dataset.description;

        // Update delete form id
        const deleteId = document.getElementById('modal-delete-id');
        if (deleteId) deleteId.value = this.dataset.id || '';

        modal.classList.add('open');
        modal.setAttribute('aria-hidden', 'false');
    });
});

// Close view modal
document.querySelectorAll('#event-modal .modal-close').forEach(btn => {
    btn.addEventListener('click', () => {
        const modal = document.getElementById('event-modal');
        modal.classList.remove('open');
        modal.setAttribute('aria-hidden', 'true');
    });
});
document.getElementById('event-modal').addEventListener('click', function(e) {
    if (e.target === this) {
        this.classList.remove('open');
        this.setAttribute('aria-hidden', 'true');
    }
});

<?php if ($isAdmin ?? false): ?>
// Open create modal
function openEventModal() {
    document.getElementById('form-modal-title').textContent = '📅 Novo evento';
    document.getElementById('form-event-id').value = '';
    document.getElementById('form-title').value = '';
    document.getElementById('form-start').value = '';
    document.getElementById('form-end').value = '';
    document.getElementById('form-location').value = '';
    document.getElementById('form-category').value = '';
    document.getElementById('form-visibility').value = 'members';
    document.getElementById('form-chapter').value = '';
    document.getElementById('form-description').value = '';
    document.getElementById('form-rsvp').checked = false;

    const modal = document.getElementById('event-form-modal');
    modal.classList.add('open');
    modal.setAttribute('aria-hidden', 'false');
}

// Edit current event from the view modal
function editCurrentEvent() {
    const viewModal = document.getElementById('event-modal');
    viewModal.classList.remove('open');
    viewModal.setAttribute('aria-hidden', 'true');

    document.getElementById('form-modal-title').textContent = '✏️ Editar evento';
    document.getElementById('form-event-id').value = viewModal.dataset.eventId;
    document.getElementById('form-title').value = viewModal.dataset.title;
    document.getElementById('form-start').value = viewModal.dataset.start;
    document.getElementById('form-end').value = viewModal.dataset.end;
    document.getElementById('form-location').value = viewModal.dataset.location;
    document.getElementById('form-category').value = viewModal.dataset.category;
    document.getElementById('form-visibility').value = viewModal.dataset.visibility;
    document.getElementById('form-chapter').value = viewModal.dataset.chapterId;
    document.getElementById('form-description').value = viewModal.dataset.description;
    document.getElementById('form-rsvp').checked = viewModal.dataset.allowRsvp === '1';

    const modal = document.getElementById('event-form-modal');
    modal.classList.add('open');
    modal.setAttribute('aria-hidden', 'false');
}

function isFormDirty() {
    const f = document.getElementById('event-form');
    return f.querySelector('[name="title"]').value.trim() !== '' ||
           f.querySelector('[name="start_datetime"]').value !== '' ||
           f.querySelector('[name="description"]').value.trim() !== '' ||
           f.querySelector('[name="location"]').value.trim() !== '';
}

function closeEventModal(force) {
    if (!force && isFormDirty()) {
        if (!confirm('Você tem alterações não salvas. Deseja realmente sair?')) return;
    }
    const modal = document.getElementById('event-form-modal');
    modal.classList.remove('open');
    modal.setAttribute('aria-hidden', 'true');
}

document.getElementById('event-form-modal').addEventListener('click', function(e) {
    if (e.target === this) closeEventModal(false);
});
<?php endif; ?>
</script>
