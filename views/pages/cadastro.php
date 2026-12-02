<section class="section">
    <div class="container">
        <div class="section-title">
            <h2>Criar conta</h2>
        </div>
        <div class="card fade-up">
            <?php if (!empty($success)): ?>
                <div class="notice notice-success" role="alert">
                    ✓ Cadastro realizado com sucesso! Seu acesso será liberado após a aprovação de um administrador.
                </div>
                <p style="text-align:center; margin-top:1rem;">
                    <a href="<?= url('login') ?>">Voltar ao login</a>
                </p>
            <?php else: ?>
                <?php if (!empty($error)): ?>
                    <div class="notice" role="alert"><?= e($error) ?></div>
                <?php endif; ?>
                <form method="post" id="cadastro-form">
                    <?= csrf_field() ?>
                    <div class="form-control">
                        <label for="name">Nome completo</label>
                        <input type="text" id="name" name="name" required value="<?= e($_POST['name'] ?? '') ?>">
                    </div>
                    <div class="form-control">
                        <label for="member_id">ID de membro</label>
                        <input type="text" id="member_id" name="member_id" required value="<?= e($_POST['member_id'] ?? '') ?>">
                    </div>
                    <div class="form-control">
                        <label for="email">Email</label>
                        <input type="email" id="email" name="email" required value="<?= e($_POST['email'] ?? '') ?>">
                    </div>
                    <div class="form-control">
                        <label for="password">Senha</label>
                        <input type="password" id="password" name="password" required minlength="8">
                    </div>

                    <!-- Capítulos (multi-select pesquisável) -->
                    <div class="form-control">
                        <label>Capítulo(s) a que pertence</label>
                        <div class="multi-select-wrapper" id="chapterSelectWrapper">
                            <div class="multi-select-tags" id="chapterTags"></div>
                            <input type="text" class="multi-select-search" id="chapterSearch" placeholder="Pesquisar capítulo..." autocomplete="off">
                            <div class="multi-select-dropdown" id="chapterDropdown"></div>
                        </div>
                        <div id="chapterHiddenInputs"></div>
                    </div>

                    <!-- Grau -->
                    <div class="form-control">
                        <label for="degree_id">Grau</label>
                        <select id="degree_id" name="degree_id" required>
                            <option value="">Selecione...</option>
                            <?php foreach ($degrees as $deg): ?>
                                <option value="<?= e($deg['id']) ?>" data-knight="<?= $deg['has_knight_option'] ?>" <?= (($_POST['degree_id'] ?? '') == $deg['id']) ? 'selected' : '' ?>><?= e($deg['name']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <!-- É cavaleiro? (visível apenas se grau tem opção cavaleiro) -->
                    <div class="form-control" id="knightSection" style="display:none;">
                        <label class="checkbox-label">
                            <input type="checkbox" id="is_knight" name="is_knight" value="1" <?= !empty($_POST['is_knight']) ? 'checked' : '' ?>>
                            <span>É cavaleiro?</span>
                        </label>
                    </div>

                    <!-- Detalhes cavaleiro (visível se é cavaleiro) -->
                    <div id="knightDetails" style="display:none;">
                        <div class="form-control">
                            <label for="priory_id">Priorado</label>
                            <select id="priory_id" name="priory_id">
                                <option value="">Selecione o priorado...</option>
                                <?php foreach ($priories as $pri): ?>
                                    <option value="<?= e($pri['id']) ?>" <?= (($_POST['priory_id'] ?? '') == $pri['id']) ? 'selected' : '' ?>><?= e($pri['name']) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="form-control">
                            <label for="knight_grade_id">Grau de cavaleiro</label>
                            <select id="knight_grade_id" name="knight_grade_id">
                                <option value="">Selecione...</option>
                                <?php foreach ($knightGrades as $kg): ?>
                                    <option value="<?= e($kg['id']) ?>" <?= (($_POST['knight_grade_id'] ?? '') == $kg['id']) ? 'selected' : '' ?>><?= e($kg['name']) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                    </div>

                    <button class="btn" type="submit">Criar conta</button>
                </form>

                <script>
                (function() {
                    // ── Chapter multi-select ──
                    const chapters = <?= json_encode($chapters ?? [], JSON_UNESCAPED_UNICODE) ?>;
                    const wrapper = document.getElementById('chapterSelectWrapper');
                    const tagsEl = document.getElementById('chapterTags');
                    const searchEl = document.getElementById('chapterSearch');
                    const dropdownEl = document.getElementById('chapterDropdown');
                    const hiddenEl = document.getElementById('chapterHiddenInputs');
                    let selected = new Set(<?= json_encode(array_map('intval', (array)($_POST['chapters'] ?? []))) ?>);

                    function renderTags() {
                        tagsEl.innerHTML = '';
                        hiddenEl.innerHTML = '';
                        selected.forEach(id => {
                            const ch = chapters.find(c => c.id == id);
                            if (!ch) return;
                            const tag = document.createElement('span');
                            tag.className = 'multi-select-tag';
                            tag.innerHTML = ch.name + ' <button type="button" data-id="' + id + '">&times;</button>';
                            tag.querySelector('button').onclick = () => { selected.delete(id); renderTags(); };
                            tagsEl.appendChild(tag);
                            hiddenEl.innerHTML += '<input type="hidden" name="chapters[]" value="' + id + '">';
                        });
                    }

                    function renderDropdown(filter) {
                        const q = (filter || '').toLowerCase();
                        const filtered = chapters.filter(c => c.type !== 'regional' && !selected.has(c.id) && c.name.toLowerCase().includes(q));
                        if (!q && filtered.length === chapters.filter(c => c.type !== 'regional').length) {
                            dropdownEl.style.display = 'none';
                            return;
                        }
                        dropdownEl.innerHTML = '';
                        if (filtered.length === 0) {
                            dropdownEl.innerHTML = '<div class="multi-select-option disabled">Nenhum resultado</div>';
                        } else {
                            filtered.forEach(ch => {
                                const opt = document.createElement('div');
                                opt.className = 'multi-select-option';
                                opt.textContent = ch.name;
                                opt.onclick = () => { selected.add(ch.id); renderTags(); searchEl.value = ''; dropdownEl.style.display = 'none'; };
                                dropdownEl.appendChild(opt);
                            });
                        }
                        dropdownEl.style.display = 'block';
                    }

                    searchEl.addEventListener('focus', () => renderDropdown(searchEl.value));
                    searchEl.addEventListener('input', () => renderDropdown(searchEl.value));
                    document.addEventListener('click', e => { if (!wrapper.contains(e.target)) dropdownEl.style.display = 'none'; });
                    renderTags();

                    // ── Degree / Knight toggle ──
                    const degreeSelect = document.getElementById('degree_id');
                    const knightSection = document.getElementById('knightSection');
                    const knightCheckbox = document.getElementById('is_knight');
                    const knightDetails = document.getElementById('knightDetails');

                    function toggleKnight() {
                        const opt = degreeSelect.options[degreeSelect.selectedIndex];
                        const hasKnight = opt && opt.dataset.knight === '1';
                        knightSection.style.display = hasKnight ? '' : 'none';
                        if (!hasKnight) {
                            knightCheckbox.checked = false;
                            knightDetails.style.display = 'none';
                        }
                        toggleKnightDetails();
                    }
                    function toggleKnightDetails() {
                        knightDetails.style.display = knightCheckbox.checked ? '' : 'none';
                    }
                    degreeSelect.addEventListener('change', toggleKnight);
                    knightCheckbox.addEventListener('change', toggleKnightDetails);
                    toggleKnight();
                })();
                </script>
            <?php endif; ?>
        </div>
    </div>
</section>
