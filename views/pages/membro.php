<section class="section" style="padding:0; background:#f5f5fa; min-height:80vh;">
    <div class="container" style="padding-top:2.5rem; padding-bottom:3rem;">
        <!-- Welcome header -->
        <div style="display:flex; align-items:center; justify-content:space-between; flex-wrap:wrap; gap:1rem; margin-bottom:2rem;">
            <div>
                <h2 style="font-family:'Poppins',sans-serif; font-size:1.6rem; margin-bottom:.25rem;">
                    Olá, <?= e(auth_user()['name'] ?? 'Membro') ?> 👋
                </h2>
                <p style="color:var(--gray-600); font-size:.92rem;">Bem-vindo à sua área exclusiva.</p>
            </div>
            <div style="display:flex; gap:.75rem; flex-wrap:wrap;">
                <?php
                    $user = auth_user();
                    $showAdmin = user_is_admin();
                ?>
                <?php if ($showAdmin): ?>
                    <a class="btn btn-sm" href="<?= url('admin/index.php') ?>" style="padding:.55rem 1.1rem; font-size:.82rem; border-radius:10px;">
                        ⚙ Painel Admin
                    </a>
                <?php endif; ?>
                <a class="btn btn-outline btn-sm" href="<?= url('logout') ?>" style="padding:.55rem 1.1rem; font-size:.82rem; border-radius:10px; box-shadow:none;">
                    Sair
                </a>
            </div>
        </div>

        <!-- Quick stats -->
        <div class="kpi-grid" style="display:grid; grid-template-columns:repeat(auto-fit, minmax(200px, 1fr)); gap:1.25rem; margin-bottom:2rem;">
            <?php
                $userChapterIds = $user['_chapter_ids'] ?? [];
                $upcomingCount = 0;
                $docCount = 0;
                try {
                    $sql = "SELECT COUNT(*) as c FROM events WHERE visibility IN ('members','public') AND start_datetime >= NOW()";
                    if (!empty($userChapterIds)) {
                        $ids = implode(',', array_map('intval', $userChapterIds));
                        $sql .= " AND (chapter_id IS NULL OR chapter_id IN ($ids))";
                    }
                    $upcomingCount = (int)db()->query($sql)->fetch()['c'];

                    $sqlD = "SELECT COUNT(*) as c FROM documents WHERE visibility IN ('members','public')";
                    if (!empty($userChapterIds)) {
                        $ids = implode(',', array_map('intval', $userChapterIds));
                        $sqlD .= " AND (chapter_id IS NULL OR chapter_id IN ($ids))";
                    }
                    $docCount = (int)db()->query($sqlD)->fetch()['c'];
                } catch (Exception $e) {}
            ?>
            <div class="kpi-card" style="background:#fff;border-radius:16px;padding:1.5rem;display:flex;align-items:flex-start;gap:1rem;box-shadow:0 2px 8px rgba(0,0,0,0.06);border:1px solid rgba(0,0,0,0.05);">
                <div class="kpi-icon kpi-blue">📅</div>
                <div class="kpi-info">
                    <h3><?= $upcomingCount ?></h3>
                    <span>Eventos próximos</span>
                </div>
            </div>
            <div class="kpi-card" style="background:#fff;border-radius:16px;padding:1.5rem;display:flex;align-items:flex-start;gap:1rem;box-shadow:0 2px 8px rgba(0,0,0,0.06);border:1px solid rgba(0,0,0,0.05);">
                <div class="kpi-icon kpi-green">📄</div>
                <div class="kpi-info">
                    <h3><?= $docCount ?></h3>
                    <span>Documentos disponíveis</span>
                </div>
            </div>
            <div class="kpi-card" style="background:#fff;border-radius:16px;padding:1.5rem;display:flex;align-items:flex-start;gap:1rem;box-shadow:0 2px 8px rgba(0,0,0,0.06);border:1px solid rgba(0,0,0,0.05);">
                <div class="kpi-icon kpi-purple">👤</div>
                <div class="kpi-info">
                    <h3 style="font-size:1rem; font-weight:600;"><?= e($user['_role']['name'] ?? 'Membro') ?></h3>
                    <span>Seu perfil</span>
                </div>
            </div>
        </div>

        <!-- Action cards -->
        <div class="admin-section-title" style="margin-top:0;">Acesso rápido</div>
        <div style="display:grid; gap:1.25rem; grid-template-columns:repeat(auto-fit, minmax(280px, 1fr));">
            <a href="<?= url('membro-calendario') ?>" style="text-decoration:none; color:inherit;">
                <div class="activity-card" style="background:#fff; border-radius:16px; border:1px solid rgba(0,0,0,0.05); box-shadow:0 2px 8px rgba(0,0,0,0.06); padding:1.5rem; transition:transform .2s ease, box-shadow .2s ease; cursor:pointer;">
                    <div style="display:flex; align-items:center; gap:1rem; margin-bottom:1rem;">
                        <div class="kpi-icon kpi-blue" style="width:44px; height:44px; font-size:1.15rem;">📆</div>
                        <h3 style="font-family:'Poppins',sans-serif; font-size:1.05rem; font-weight:700;">Calendário</h3>
                    </div>
                    <p style="color:var(--gray-600); font-size:.88rem; line-height:1.5; margin-bottom:1rem;">Visualize eventos regionais e do seu capítulo com filtros avançados.</p>
                    <span class="btn btn-outline btn-sm" style="box-shadow:none;">Abrir calendário →</span>
                </div>
            </a>
            <a href="<?= url('membro-rsvp') ?>" style="text-decoration:none; color:inherit;">
                <div class="activity-card" style="background:#fff; border-radius:16px; border:1px solid rgba(0,0,0,0.05); box-shadow:0 2px 8px rgba(0,0,0,0.06); padding:1.5rem; transition:transform .2s ease, box-shadow .2s ease; cursor:pointer;">
                    <div style="display:flex; align-items:center; gap:1rem; margin-bottom:1rem;">
                        <div class="kpi-icon kpi-orange" style="width:44px; height:44px; font-size:1.15rem;">✋</div>
                        <h3 style="font-family:'Poppins',sans-serif; font-size:1.05rem; font-weight:700;">Confirmação de presença</h3>
                    </div>
                    <p style="color:var(--gray-600); font-size:.88rem; line-height:1.5; margin-bottom:1rem;">Confirme sua participação e acompanhe status dos eventos.</p>
                    <span class="btn btn-outline btn-sm" style="box-shadow:none;">RSVP →</span>
                </div>
            </a>
            <a href="<?= url('membro-documentos') ?>" style="text-decoration:none; color:inherit;">
                <div class="activity-card" style="background:#fff; border-radius:16px; border:1px solid rgba(0,0,0,0.05); box-shadow:0 2px 8px rgba(0,0,0,0.06); padding:1.5rem; transition:transform .2s ease, box-shadow .2s ease; cursor:pointer;">
                    <div style="display:flex; align-items:center; gap:1rem; margin-bottom:1rem;">
                        <div class="kpi-icon kpi-green" style="width:44px; height:44px; font-size:1.15rem;">📚</div>
                        <h3 style="font-family:'Poppins',sans-serif; font-size:1.05rem; font-weight:700;">Biblioteca de documentos</h3>
                    </div>
                    <p style="color:var(--gray-600); font-size:.88rem; line-height:1.5; margin-bottom:1rem;">Acesse documentos oficiais, convites e materiais de apoio.</p>
                    <span class="btn btn-outline btn-sm" style="box-shadow:none;">Documentos →</span>
                </div>
            </a>
            <a href="<?= url('membro-galeria') ?>" style="text-decoration:none; color:inherit;">
                <div class="activity-card" style="background:#fff; border-radius:16px; border:1px solid rgba(0,0,0,0.05); box-shadow:0 2px 8px rgba(0,0,0,0.06); padding:1.5rem; transition:transform .2s ease, box-shadow .2s ease; cursor:pointer;">
                    <div style="display:flex; align-items:center; gap:1rem; margin-bottom:1rem;">
                        <div class="kpi-icon kpi-purple" style="width:44px; height:44px; font-size:1.15rem;">🖼️</div>
                        <h3 style="font-family:'Poppins',sans-serif; font-size:1.05rem; font-weight:700;">Galeria</h3>
                    </div>
                    <p style="color:var(--gray-600); font-size:.88rem; line-height:1.5; margin-bottom:1rem;">Fotos e vídeos dos eventos e atividades regionais.</p>
                    <span class="btn btn-outline btn-sm" style="box-shadow:none;">Galeria →</span>
                </div>
            </a>
        </div>
    </div>
</section>
