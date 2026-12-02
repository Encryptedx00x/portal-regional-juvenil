<section class="section" style="padding:0; background:#f0f0f5; min-height:80vh;">
    <div class="container" style="padding-top:2.5rem; padding-bottom:3rem; max-width:1100px;">
        <!-- Header Card -->
        <div style="background:#fff; border-radius:16px; padding:1.5rem 1.75rem; box-shadow:0 2px 8px rgba(0,0,0,0.06); border:1px solid rgba(0,0,0,0.06); margin-bottom:1.5rem;">
            <div style="display:flex; align-items:center; justify-content:space-between; flex-wrap:wrap; gap:1rem;">
                <div>
                    <h2 style="font-family:'Poppins',sans-serif; font-size:1.5rem; margin-bottom:.2rem;">📚 Biblioteca de documentos</h2>
                    <p style="color:#777; font-size:.88rem;">Acesse documentos oficiais, convites e materiais de apoio.</p>
                </div>
                <div style="display:flex; gap:.5rem; flex-wrap:wrap; align-items:center;">
                    <!-- View toggle -->
                    <div style="display:inline-flex; border-radius:10px; overflow:hidden; border:1px solid rgba(0,0,0,0.1); background:#f5f5fa;" id="docViewToggle">
                        <button type="button" class="doc-view-btn active" data-view="grid" title="Cards" style="display:flex; align-items:center; justify-content:center; width:38px; height:36px; border:none; cursor:pointer; transition:all .15s ease; background:var(--purple-500,#9d00ff); color:#fff;">
                            <svg width="16" height="16" viewBox="0 0 16 16" fill="currentColor"><rect x="0" y="0" width="7" height="7" rx="1.5"/><rect x="9" y="0" width="7" height="7" rx="1.5"/><rect x="0" y="9" width="7" height="7" rx="1.5"/><rect x="9" y="9" width="7" height="7" rx="1.5"/></svg>
                        </button>
                        <button type="button" class="doc-view-btn" data-view="list" title="Lista" style="display:flex; align-items:center; justify-content:center; width:38px; height:36px; border:none; cursor:pointer; transition:all .15s ease; background:transparent; color:#777;">
                            <svg width="16" height="16" viewBox="0 0 16 16" fill="currentColor"><rect x="0" y="1" width="16" height="2.5" rx="1"/><rect x="0" y="6.75" width="16" height="2.5" rx="1"/><rect x="0" y="12.5" width="16" height="2.5" rx="1"/></svg>
                        </button>
                    </div>
                    <?php if ($isAdmin ?? false): ?>
                        <button type="button" class="btn btn-sm" onclick="openDocModal()" style="border-radius:10px;">＋ Enviar documento</button>
                    <?php endif; ?>
                    <a class="btn btn-outline btn-sm" href="<?= url('membro') ?>" style="box-shadow:none; border-radius:10px;">← Voltar</a>
                </div>
            </div>

            <!-- Filters inside header card -->
            <form method="get" style="display:flex; gap:.5rem; flex-wrap:wrap; margin-top:1.25rem; padding-top:1rem; border-top:1px solid rgba(0,0,0,0.06);">
                <input type="text" name="category" placeholder="Categoria" value="<?= e($filters['category'] ?? '') ?>" style="flex:1; min-width:120px; padding:.55rem .85rem; border:1px solid rgba(0,0,0,0.1); border-radius:10px; font-size:.85rem; background:#f9f9fc;">
                <input type="text" name="tag" placeholder="Tag" value="<?= e($filters['tag'] ?? '') ?>" style="flex:1; min-width:120px; padding:.55rem .85rem; border:1px solid rgba(0,0,0,0.1); border-radius:10px; font-size:.85rem; background:#f9f9fc;">
                <button class="btn btn-sm" type="submit" style="border-radius:10px;">Filtrar</button>
            </form>
        </div>

        <?php if (empty($documents)): ?>
            <div style="background:#fff; border-radius:16px; padding:3rem; text-align:center; box-shadow:0 2px 8px rgba(0,0,0,0.06); border:1px solid rgba(0,0,0,0.06);">
                <p style="font-size:1.1rem; color:#888;">Nenhum documento encontrado.</p>
            </div>
        <?php else: ?>

        <?php
            $docItems = [];
            foreach ($documents as $i => $doc) {
                $ext = strtolower(pathinfo($doc['file_path'] ?? '', PATHINFO_EXTENSION));
                $icon = match(true) {
                    $ext === 'pdf' => '📕',
                    in_array($ext, ['doc','docx']) => '📘',
                    in_array($ext, ['xls','xlsx']) => '📗',
                    in_array($ext, ['pptx']) => '📙',
                    in_array($ext, ['png','jpg','jpeg']) => '🖼️',
                    in_array($ext, ['zip']) => '📦',
                    default => '📄'
                };
                $colors = match(true) {
                    $ext === 'pdf' => ['#fef2f2','#fecaca','#dc2626'],
                    in_array($ext, ['doc','docx']) => ['#eff6ff','#bfdbfe','#2563eb'],
                    in_array($ext, ['xls','xlsx']) => ['#f0fdf4','#bbf7d0','#16a34a'],
                    in_array($ext, ['pptx']) => ['#fff7ed','#fed7aa','#ea580c'],
                    in_array($ext, ['png','jpg','jpeg']) => ['#faf5ff','#e9d5ff','#9333ea'],
                    default => ['#f9fafb','#e5e7eb','#6b7280']
                };
                $doc['_ext'] = $ext;
                $doc['_icon'] = $icon;
                $doc['_colors'] = $colors;
                $doc['_index'] = $i;
                $docItems[] = $doc;
            }
        ?>

        <!-- ═══ GRID (Card) View ═══ -->
        <div id="docGridView">
            <div style="display:grid; gap:1.15rem; grid-template-columns:repeat(auto-fill, minmax(280px, 1fr));">
                <?php foreach ($docItems as $doc): ?>
                <div class="fade-up" style="animation-delay:<?= $doc['_index'] * 0.04 ?>s; background:#fff; border-radius:16px; overflow:hidden; border:1px solid rgba(0,0,0,0.06); box-shadow:0 2px 10px rgba(0,0,0,0.05); display:flex; flex-direction:column; transition:transform .2s ease, box-shadow .2s ease;"
                     onmouseenter="this.style.transform='translateY(-4px)';this.style.boxShadow='0 12px 32px rgba(0,0,0,0.1)'"
                     onmouseleave="this.style.transform='';this.style.boxShadow='0 2px 10px rgba(0,0,0,0.05)'">
                    <!-- Colored header -->
                    <div style="background:linear-gradient(135deg, <?= $doc['_colors'][0] ?>, <?= $doc['_colors'][1] ?>); padding:1.15rem 1.25rem; display:flex; align-items:center; justify-content:space-between;">
                        <span style="font-size:2rem; filter:drop-shadow(0 2px 4px rgba(0,0,0,0.12));"><?= $doc['_icon'] ?></span>
                        <span style="font-size:.7rem; font-weight:800; text-transform:uppercase; color:<?= $doc['_colors'][2] ?>; letter-spacing:.05em; opacity:.7;">.<?= e($doc['_ext']) ?></span>
                    </div>
                    <!-- Body -->
                    <div style="padding:1rem 1.25rem; flex:1;">
                        <h3 style="font-family:'Poppins',sans-serif; font-size:.95rem; font-weight:700; margin-bottom:.4rem; line-height:1.3;"><?= e($doc['title']) ?></h3>
                        <div style="display:flex; align-items:center; flex-wrap:wrap; gap:.35rem; margin-bottom:.5rem;">
                            <?php if ($doc['category']): ?>
                                <span style="font-size:.65rem; font-weight:700; color:var(--purple-700,#7c3aed); background:rgba(157,0,255,0.08); padding:.15rem .55rem; border-radius:999px;"><?= e($doc['category']) ?></span>
                            <?php endif; ?>
                            <span class="status-badge status-<?= e($doc['visibility']) ?>" style="font-size:.6rem; padding:.12rem .45rem;"><?= e($doc['visibility']) ?></span>
                        </div>
                        <?php if ($doc['description']): ?>
                            <p style="font-size:.82rem; color:#777; line-height:1.45; display:-webkit-box; -webkit-line-clamp:2; -webkit-box-orient:vertical; overflow:hidden;"><?= e($doc['description']) ?></p>
                        <?php endif; ?>
                    </div>
                    <!-- Footer -->
                    <div style="display:flex; align-items:center; gap:.4rem; padding:.75rem 1.25rem; border-top:1px solid rgba(0,0,0,0.05); background:rgba(0,0,0,0.01);">
                        <a href="<?= url($doc['file_path']) ?>" download style="display:inline-flex; align-items:center; gap:.3rem; padding:.4rem .85rem; border-radius:8px; font-size:.8rem; font-weight:600; color:var(--purple-700,#7c3aed); background:rgba(157,0,255,0.07); text-decoration:none; transition:background .15s ease;" onmouseenter="this.style.background='rgba(157,0,255,0.14)'" onmouseleave="this.style.background='rgba(157,0,255,0.07)'">⬇ Download</a>
                        <?php if ($isAdmin ?? false): ?>
                            <button type="button" onclick='editDoc(<?= json_encode([
                                "id" => $doc["id"], "title" => $doc["title"], "description" => $doc["description"],
                                "category" => $doc["category"], "tags" => $doc["tags"] ?? "",
                                "visibility" => $doc["visibility"], "chapter_id" => $doc["chapter_id"] ?? ""
                            ], JSON_HEX_APOS | JSON_HEX_QUOT) ?>)' style="display:inline-flex; align-items:center; justify-content:center; width:32px; height:32px; border-radius:8px; border:none; background:rgba(0,0,0,0.05); cursor:pointer; font-size:.8rem; transition:background .15s ease;" onmouseenter="this.style.background='rgba(0,0,0,0.1)'" onmouseleave="this.style.background='rgba(0,0,0,0.05)'">✏️</button>
                            <form method="post" style="display:inline;" onsubmit="return confirm('Excluir este documento?');">
                                <?= csrf_field() ?>
                                <input type="hidden" name="action" value="delete_document">
                                <input type="hidden" name="doc_id" value="<?= e($doc['id']) ?>">
                                <button type="submit" style="display:inline-flex; align-items:center; justify-content:center; width:32px; height:32px; border-radius:8px; border:none; background:rgba(239,68,68,0.08); cursor:pointer; font-size:.8rem; transition:background .15s ease; color:#dc2626;" onmouseenter="this.style.background='rgba(239,68,68,0.15)'" onmouseleave="this.style.background='rgba(239,68,68,0.08)'">🗑</button>
                            </form>
                        <?php endif; ?>
                    </div>
                </div>
                <?php endforeach; ?>
            </div>
        </div>

        <!-- ═══ LIST View ═══ -->
        <div id="docListView" style="display:none;">
            <div style="background:#fff; border-radius:16px; overflow:hidden; border:1px solid rgba(0,0,0,0.06); box-shadow:0 2px 8px rgba(0,0,0,0.06);">
                <?php foreach ($docItems as $j => $doc): ?>
                <div style="display:flex; align-items:center; gap:.85rem; padding:.85rem 1.25rem; transition:background .15s ease; <?= $j > 0 ? 'border-top:1px solid rgba(0,0,0,0.05);' : '' ?>"
                     onmouseenter="this.style.background='rgba(157,0,255,0.02)'" onmouseleave="this.style.background=''">
                    <div style="width:42px; height:42px; border-radius:10px; display:flex; align-items:center; justify-content:center; font-size:1.2rem; flex-shrink:0; background:linear-gradient(135deg, <?= $doc['_colors'][0] ?>, <?= $doc['_colors'][1] ?>);"><?= $doc['_icon'] ?></div>
                    <div style="flex:1; min-width:0;">
                        <span style="display:block; font-weight:700; font-size:.88rem; font-family:'Poppins',sans-serif; white-space:nowrap; overflow:hidden; text-overflow:ellipsis;"><?= e($doc['title']) ?></span>
                        <div style="display:flex; align-items:center; gap:.35rem; flex-wrap:wrap; margin-top:.15rem;">
                            <?php if ($doc['category']): ?>
                                <span style="font-size:.62rem; font-weight:700; color:var(--purple-700,#7c3aed); background:rgba(157,0,255,0.08); padding:.12rem .45rem; border-radius:999px;"><?= e($doc['category']) ?></span>
                            <?php endif; ?>
                            <span style="font-size:.68rem; font-weight:700; color:#999; text-transform:uppercase;">.<?= e($doc['_ext']) ?></span>
                            <?php if ($doc['description']): ?>
                                <span style="font-size:.75rem; color:#aaa;"><?= e(mb_strimwidth($doc['description'], 0, 60, '…')) ?></span>
                            <?php endif; ?>
                        </div>
                    </div>
                    <div style="display:flex; align-items:center; gap:.3rem; flex-shrink:0;">
                        <a href="<?= url($doc['file_path']) ?>" download style="display:inline-flex; align-items:center; padding:.35rem .7rem; border-radius:8px; font-size:.78rem; font-weight:600; color:var(--purple-700,#7c3aed); background:rgba(157,0,255,0.06); text-decoration:none;">⬇</a>
                        <?php if ($isAdmin ?? false): ?>
                            <button type="button" onclick='editDoc(<?= json_encode([
                                "id" => $doc["id"], "title" => $doc["title"], "description" => $doc["description"],
                                "category" => $doc["category"], "tags" => $doc["tags"] ?? "",
                                "visibility" => $doc["visibility"], "chapter_id" => $doc["chapter_id"] ?? ""
                            ], JSON_HEX_APOS | JSON_HEX_QUOT) ?>)' style="display:inline-flex; align-items:center; justify-content:center; width:30px; height:30px; border-radius:8px; border:none; background:rgba(0,0,0,0.04); cursor:pointer; font-size:.75rem;">✏️</button>
                            <form method="post" style="display:inline;" onsubmit="return confirm('Excluir?');">
                                <?= csrf_field() ?>
                                <input type="hidden" name="action" value="delete_document">
                                <input type="hidden" name="doc_id" value="<?= e($doc['id']) ?>">
                                <button type="submit" style="display:inline-flex; align-items:center; justify-content:center; width:30px; height:30px; border-radius:8px; border:none; background:rgba(239,68,68,0.06); cursor:pointer; font-size:.75rem;">🗑</button>
                            </form>
                        <?php endif; ?>
                    </div>
                </div>
                <?php endforeach; ?>
            </div>
        </div>

        <?php endif; ?>
    </div>
</section>

<!-- View toggle JS -->
<script>
(function() {
    const saved = localStorage.getItem('docView') || 'grid';
    const gridView = document.getElementById('docGridView');
    const listView = document.getElementById('docListView');
    const btns = document.querySelectorAll('.doc-view-btn');
    function setView(view) {
        if (!gridView || !listView) return;
        gridView.style.display = view === 'list' ? 'none' : '';
        listView.style.display = view === 'list' ? '' : 'none';
        btns.forEach(b => {
            const isActive = b.dataset.view === view;
            b.classList.toggle('active', isActive);
            b.style.background = isActive ? 'var(--purple-500,#9d00ff)' : 'transparent';
            b.style.color = isActive ? '#fff' : '#777';
        });
        localStorage.setItem('docView', view);
    }
    setView(saved);
    btns.forEach(b => b.addEventListener('click', () => setView(b.dataset.view)));
})();
</script>

<?php if ($isAdmin ?? false): ?>
<!-- Upload / Edit Document Modal -->
<div class="modal" id="doc-modal" aria-hidden="true">
    <div class="modal-content" style="max-width:540px;">
        <button class="modal-close" type="button" aria-label="Fechar" onclick="closeDocModal()">×</button>
        <h3 id="doc-modal-title" style="font-family:'Poppins',sans-serif; margin-bottom:1.25rem;">📄 Enviar documento</h3>
        <form method="post" enctype="multipart/form-data" id="doc-form">
            <?= csrf_field() ?>
            <input type="hidden" name="action" id="doc-action" value="upload_document">
            <input type="hidden" name="doc_id" id="doc-id" value="">
            <div style="display:grid; gap:.85rem; grid-template-columns:1fr 1fr;">
                <div class="form-control" style="grid-column:1/-1;">
                    <label>Título *</label>
                    <input type="text" name="title" id="doc-title" required>
                </div>
                <div class="form-control">
                    <label>Categoria</label>
                    <input type="text" name="category" id="doc-category">
                </div>
                <div class="form-control">
                    <label>Tags</label>
                    <input type="text" name="tags" id="doc-tags" placeholder="separar por vírgulas">
                </div>
                <div class="form-control">
                    <label>Visibilidade</label>
                    <select name="visibility" id="doc-visibility">
                        <option value="members">Membros</option>
                        <option value="public">Público</option>
                        <option value="admins">Admins</option>
                    </select>
                </div>
                <div class="form-control">
                    <label>Capítulo/Priorado</label>
                    <select name="chapter_id" id="doc-chapter">
                        <option value="">Regional</option>
                        <?php foreach ($chapters as $ch): ?>
                            <option value="<?= e($ch['id']) ?>"><?= e($ch['name']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="form-control" style="grid-column:1/-1;">
                    <label>Descrição</label>
                    <textarea name="description" id="doc-description" rows="2"></textarea>
                </div>
                <div class="form-control" style="grid-column:1/-1;" id="doc-file-group">
                    <label>Arquivo *</label>
                    <input type="file" name="file" id="doc-file" accept=".pdf,.docx,.doc,.xlsx,.xls,.pptx,.png,.jpg,.jpeg,.zip">
                </div>
            </div>
            <div style="display:flex; gap:.5rem; margin-top:1.25rem;">
                <button type="submit" class="btn btn-sm">💾 Salvar</button>
                <button type="button" class="btn btn-outline btn-sm" onclick="closeDocModal()" style="box-shadow:none;">Cancelar</button>
            </div>
        </form>
    </div>
</div>

<script>
function openDocModal() {
    document.getElementById('doc-modal-title').textContent = '📄 Enviar documento';
    document.getElementById('doc-action').value = 'upload_document';
    document.getElementById('doc-id').value = '';
    document.getElementById('doc-title').value = '';
    document.getElementById('doc-category').value = '';
    document.getElementById('doc-tags').value = '';
    document.getElementById('doc-visibility').value = 'members';
    document.getElementById('doc-chapter').value = '';
    document.getElementById('doc-description').value = '';
    document.getElementById('doc-file').value = '';
    document.getElementById('doc-file-group').style.display = '';
    document.getElementById('doc-file').required = true;
    const modal = document.getElementById('doc-modal');
    modal.classList.add('open');
    modal.setAttribute('aria-hidden', 'false');
}

function editDoc(data) {
    document.getElementById('doc-modal-title').textContent = '✏️ Editar documento';
    document.getElementById('doc-action').value = 'edit_document';
    document.getElementById('doc-id').value = data.id;
    document.getElementById('doc-title').value = data.title;
    document.getElementById('doc-category').value = data.category;
    document.getElementById('doc-tags').value = data.tags;
    document.getElementById('doc-visibility').value = data.visibility;
    document.getElementById('doc-chapter').value = data.chapter_id || '';
    document.getElementById('doc-description').value = data.description;
    document.getElementById('doc-file-group').style.display = 'none';
    document.getElementById('doc-file').required = false;
    const modal = document.getElementById('doc-modal');
    modal.classList.add('open');
    modal.setAttribute('aria-hidden', 'false');
}

function isDocFormDirty() {
    return document.getElementById('doc-title').value.trim() !== '' ||
           document.getElementById('doc-description').value.trim() !== '';
}

function closeDocModal(force) {
    if (!force && isDocFormDirty()) {
        if (!confirm('Descartar alterações?')) return;
    }
    const modal = document.getElementById('doc-modal');
    modal.classList.remove('open');
    modal.setAttribute('aria-hidden', 'true');
}

document.getElementById('doc-modal').addEventListener('click', function(e) {
    if (e.target === this) closeDocModal(false);
});
</script>
<?php endif; ?>
