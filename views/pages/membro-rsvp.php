<?php $eventGroups = $eventGroups ?? []; ?>
<section class="section" style="padding:0; background:#f5f5fa; min-height:80vh;">
    <div class="container" style="padding-top:2.5rem; padding-bottom:3rem; max-width:860px;">
        <!-- Header -->
        <div style="display:flex; align-items:center; justify-content:space-between; flex-wrap:wrap; gap:1rem; margin-bottom:2rem;">
            <div>
                <h2 style="font-family:'Poppins',sans-serif; font-size:1.5rem; margin-bottom:.2rem;">✋ Confirmação de presença</h2>
                <p style="color:var(--gray-600); font-size:.88rem;">Confirme sua participação nos eventos. Clique novamente na sua resposta atual para removê-la.</p>
            </div>
            <a class="btn btn-outline btn-sm" href="<?= url('membro') ?>" style="box-shadow:none; border-radius:10px;">← Área do membro</a>
        </div>

        <?php if (empty($eventGroups)): ?>
            <div class="admin-card" style="text-align:center; padding:3rem;">
                <p style="font-size:1.1rem; color:var(--gray-600);">Nenhum evento com RSVP disponível no momento.</p>
            </div>
        <?php endif; ?>

        <!-- Grouped event list -->
        <div class="rsvp-list">
            <?php foreach ($eventGroups as $groupIndex => $group): ?>
            <details class="rsvp-group rsvp-group-<?= e($group['type']) ?>" <?= $groupIndex === array_key_first($eventGroups) ? 'open' : '' ?>>
                <summary class="rsvp-group-summary">
                    <span class="rsvp-group-heading">
                        <span class="rsvp-group-kicker"><?= $group['type'] === 'regional' ? 'Agenda regional' : ($group['type'] === 'priorado' ? 'Priorado' : 'Capítulo') ?></span>
                        <span class="rsvp-group-title"><?= e($group['label']) ?></span>
                    </span>
                    <span class="rsvp-group-count"><?= count($group['events']) ?> <?= count($group['events']) === 1 ? 'evento' : 'eventos' ?></span>
                </summary>

                <div class="rsvp-group-events">
                    <?php foreach ($group['events'] as $i => $event):
                        $myStatus = $userRsvps[(int)$event['id']] ?? '';
                        $isPast = strtotime($event['start_datetime']) < time();
                        $counts = $rsvpCounts[$event['id']] ?? null;
                        $list = $rsvpLists[$event['id']] ?? [];
                        $totalRsvp = $counts ? ($counts['yes'] + $counts['maybe'] + $counts['no']) : 0;
                    ?>
                    <div class="rsvp-card fade-up" style="animation-delay:<?= $i * 0.07 ?>s;background:#fff;border-radius:16px;padding:1.5rem;box-shadow:0 2px 8px rgba(0,0,0,0.06);border:1px solid rgba(0,0,0,0.05);margin-bottom:1rem;">
                        <!-- Event info -->
                        <div class="rsvp-card-top">
                            <div class="rsvp-event-info">
                                <div class="rsvp-date-badge" style="width:52px;height:52px;border-radius:12px;display:flex;flex-direction:column;align-items:center;justify-content:center;flex-shrink:0;background:linear-gradient(135deg,rgba(157,0,255,0.1),rgba(157,0,255,0.18));border:1px solid rgba(157,0,255,0.2);">
                                    <span class="rsvp-date-month"><?= strftime('%b', strtotime($event['start_datetime'])) !== false ? strtoupper(date('M', strtotime($event['start_datetime']))) : date('M', strtotime($event['start_datetime'])) ?></span>
                                    <span class="rsvp-date-day"><?= date('d', strtotime($event['start_datetime'])) ?></span>
                                </div>
                                <div>
                                    <h3 class="rsvp-event-title"><?= e($event['title']) ?></h3>
                                    <div class="rsvp-event-meta">
                                        <span>📍 <?= e($event['location']) ?></span>
                                        <span>🕐 <?= date('H:i', strtotime($event['start_datetime'])) ?></span>
                                        <?php if ($isPast): ?>
                                            <span class="rsvp-past-badge">Encerrado</span>
                                        <?php endif; ?>
                                    </div>
                                </div>
                            </div>

                            <?php if ($myStatus): ?>
                                <div class="rsvp-my-status rsvp-status-<?= e($myStatus) ?>">
                                    <?= $myStatus === 'yes' ? '✓ Confirmado' : ($myStatus === 'maybe' ? '? Talvez' : '✕ Não vou') ?>
                                </div>
                            <?php endif; ?>
                        </div>

                        <!-- RSVP Buttons -->
                        <?php if (!$isPast): ?>
                        <form method="post" class="rsvp-buttons">
                            <?= csrf_field() ?>
                            <input type="hidden" name="event_id" value="<?= e($event['id']) ?>">
                            <button class="rsvp-btn rsvp-btn-yes <?= $myStatus === 'yes' ? 'rsvp-btn-active' : '' ?>" type="submit" name="status" value="yes" aria-pressed="<?= $myStatus === 'yes' ? 'true' : 'false' ?>" title="<?= $myStatus === 'yes' ? 'Remover confirmação' : 'Confirmar presença' ?>">
                                <span class="rsvp-btn-icon">✓</span>
                                Vou
                            </button>
                            <button class="rsvp-btn rsvp-btn-maybe <?= $myStatus === 'maybe' ? 'rsvp-btn-active' : '' ?>" type="submit" name="status" value="maybe" aria-pressed="<?= $myStatus === 'maybe' ? 'true' : 'false' ?>" title="<?= $myStatus === 'maybe' ? 'Remover resposta talvez' : 'Responder talvez' ?>">
                                <span class="rsvp-btn-icon">?</span>
                                Talvez
                            </button>
                            <button class="rsvp-btn rsvp-btn-no <?= $myStatus === 'no' ? 'rsvp-btn-active' : '' ?>" type="submit" name="status" value="no" aria-pressed="<?= $myStatus === 'no' ? 'true' : 'false' ?>" title="<?= $myStatus === 'no' ? 'Remover recusa' : 'Informar que não vai' ?>">
                                <span class="rsvp-btn-icon">✕</span>
                                Não vou
                            </button>
                        </form>
                        <?php if ($myStatus): ?>
                            <p class="rsvp-toggle-hint">Clique novamente em “<?= $myStatus === 'yes' ? 'Vou' : ($myStatus === 'maybe' ? 'Talvez' : 'Não vou') ?>” para remover sua resposta.</p>
                        <?php endif; ?>
                        <?php endif; ?>

                        <!-- Admin: RSVP stats & list -->
                        <?php if ($counts): ?>
                        <div class="rsvp-admin-section" style="margin-top:1rem;padding-top:1rem;border-top:1px solid rgba(0,0,0,0.06);">
                            <div class="rsvp-stats" style="display:flex;gap:1rem;flex-wrap:wrap;margin-bottom:.75rem;">
                                <div class="rsvp-stat" style="text-align:center;background:rgba(16,185,129,0.06);border-radius:10px;padding:.5rem .85rem;">
                                    <span class="rsvp-stat-num rsvp-stat-yes" style="display:block;font-size:1.2rem;font-weight:800;font-family:'Poppins',sans-serif;line-height:1;"><?= $counts['yes'] ?></span>
                                    <span class="rsvp-stat-label" style="font-size:.65rem;color:#059669;text-transform:uppercase;letter-spacing:.06em;font-weight:700;">Confirmados</span>
                                </div>
                                <div class="rsvp-stat" style="text-align:center;background:rgba(245,158,11,0.06);border-radius:10px;padding:.5rem .85rem;">
                                    <span class="rsvp-stat-num rsvp-stat-maybe" style="display:block;font-size:1.2rem;font-weight:800;font-family:'Poppins',sans-serif;line-height:1;"><?= $counts['maybe'] ?></span>
                                    <span class="rsvp-stat-label" style="font-size:.65rem;color:#d97706;text-transform:uppercase;letter-spacing:.06em;font-weight:700;">Talvez</span>
                                </div>
                                <div class="rsvp-stat" style="text-align:center;background:rgba(239,68,68,0.06);border-radius:10px;padding:.5rem .85rem;">
                                    <span class="rsvp-stat-num rsvp-stat-no" style="display:block;font-size:1.2rem;font-weight:800;font-family:'Poppins',sans-serif;line-height:1;"><?= $counts['no'] ?></span>
                                    <span class="rsvp-stat-label" style="font-size:.65rem;color:#dc2626;text-transform:uppercase;letter-spacing:.06em;font-weight:700;">Recusados</span>
                                </div>
                                <div class="rsvp-stat" style="text-align:center;background:rgba(0,0,0,0.04);border-radius:10px;padding:.5rem .85rem;">
                                    <span class="rsvp-stat-num" style="display:block;font-size:1.2rem;font-weight:800;font-family:'Poppins',sans-serif;line-height:1;color:#0b0b0f;"><?= $totalRsvp ?></span>
                                    <span class="rsvp-stat-label" style="font-size:.65rem;color:#353542;text-transform:uppercase;letter-spacing:.06em;font-weight:700;">Total</span>
                                </div>
                            </div>

                            <!-- Progress bar -->
                            <?php if ($totalRsvp > 0): ?>
                            <div class="rsvp-progress">
                                <div class="rsvp-progress-yes" style="width:<?= round($counts['yes'] / $totalRsvp * 100) ?>%;"></div>
                                <div class="rsvp-progress-maybe" style="width:<?= round($counts['maybe'] / $totalRsvp * 100) ?>%;"></div>
                                <div class="rsvp-progress-no" style="width:<?= round($counts['no'] / $totalRsvp * 100) ?>%;"></div>
                            </div>
                            <?php endif; ?>

                            <!-- Expandable attendee list -->
                            <?php if (!empty($list)): ?>
                            <details class="rsvp-details">
                                <summary class="rsvp-details-toggle">
                                    Ver lista de respostas (<?= count($list) ?>)
                                </summary>
                                <div class="rsvp-attendee-list">
                                    <?php foreach ($list as $rsvp): ?>
                                    <div class="rsvp-attendee">
                                        <span class="rsvp-attendee-dot rsvp-dot-<?= e($rsvp['status']) ?>"></span>
                                        <span class="rsvp-attendee-name"><?= e($rsvp['name']) ?></span>
                                        <span class="rsvp-attendee-status"><?= $rsvp['status'] === 'yes' ? 'Confirmado' : ($rsvp['status'] === 'maybe' ? 'Talvez' : 'Não vai') ?></span>
                                    </div>
                                    <?php endforeach; ?>
                                </div>
                                <a class="btn btn-outline btn-sm" href="<?= url('rsvp-export/' . $event['id']) ?>" style="margin-top:.75rem; box-shadow:none;">📥 Exportar CSV</a>
                            </details>
                            <?php endif; ?>
                        </div>
                        <?php endif; ?>
                    </div>
                    <?php endforeach; ?>
                </div>
            </details>
            <?php endforeach; ?>
        </div>
    </div>
</section>
