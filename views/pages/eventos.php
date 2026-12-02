<section class="section section-fluid">
    <div class="fluid-bg" aria-hidden="true">
        <span class="fluid-blob blob-a"></span>
        <span class="fluid-blob blob-b"></span>
        <span class="fluid-blob blob-b"></span>
    </div>
    <div class="container">
        <div class="section-title">
            <h2>Eventos Públicos</h2>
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
            <input type="text" name="q" placeholder="Buscar evento" value="<?= e($filters['q'] ?? '') ?>" aria-label="Buscar evento">
            <label class="inline-check" for="only-events-public">
                <input id="only-events-public" type="checkbox" name="only_events" value="1" <?= $onlyEvents ? 'checked' : '' ?>>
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
                                                data-title="<?= e($event['title']) ?>"
                                                data-category="<?= e($event['category']) ?>"
                                                data-date="<?= date('d/m/Y', strtotime($event['start_datetime'])) ?>"
                                                data-time="<?= date('H:i', strtotime($event['start_datetime'])) ?>"
                                                data-location="<?= e($event['location']) ?>"
                                                data-description="<?= e($event['description']) ?>"
                                                data-scope="<?= e($scopeName) ?>">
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
                                                data-title="<?= e($event['title']) ?>"
                                                data-category="<?= e($event['category']) ?>"
                                                data-date="<?= date('d/m/Y', strtotime($event['start_datetime'])) ?>"
                                                data-time="<?= date('H:i', strtotime($event['start_datetime'])) ?>"
                                                data-location="<?= e($event['location']) ?>"
                                                data-description="<?= e($event['description']) ?>"
                                                data-scope="<?= e($scopeName) ?>">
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

<div class="modal" id="event-modal" aria-hidden="true">
    <div class="modal-content">
        <button class="modal-close" type="button" aria-label="Fechar">×</button>
        <p class="tag" id="modal-category"></p>
        <h3 id="modal-title"></h3>
        <p><strong>Data:</strong> <span id="modal-date"></span> às <span id="modal-time"></span></p>
        <p><strong>Responsável:</strong> <span id="modal-scope"></span></p>
        <p><strong>Local:</strong> <span id="modal-location"></span></p>
        <p id="modal-description"></p>
    </div>
</div>
