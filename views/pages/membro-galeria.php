<section class="section" style="padding:0; background:#f0f0f5; min-height:80vh;">
    <div class="container" style="padding-top:2.5rem; padding-bottom:3rem; max-width:1100px;">
        <!-- Header Card -->
        <div style="background:#fff; border-radius:16px; padding:1.5rem 1.75rem; box-shadow:0 2px 8px rgba(0,0,0,0.06); border:1px solid rgba(0,0,0,0.06); margin-bottom:1.5rem;">
            <div style="display:flex; align-items:center; justify-content:space-between; flex-wrap:wrap; gap:1rem;">
                <div>
                    <h2 style="font-family:'Poppins',sans-serif; font-size:1.5rem; margin-bottom:.2rem;">🖼️ Galeria</h2>
                    <p style="color:#777; font-size:.88rem;">Fotos e vídeos dos eventos e atividades.</p>
                </div>
                <div style="display:flex; gap:.5rem; flex-wrap:wrap; align-items:center;">
                    <?php if ($isAdmin ?? false): ?>
                        <button type="button" class="btn btn-sm" onclick="openUploadModal()" style="border-radius:10px;">＋ Enviar mídia</button>
                    <?php endif; ?>
                    <a class="btn btn-outline btn-sm" href="<?= url('membro') ?>" style="box-shadow:none; border-radius:10px;">← Voltar</a>
                </div>
            </div>
        </div>

        <?php if (empty($photos)): ?>
            <div style="background:#fff; border-radius:16px; padding:3rem; text-align:center; box-shadow:0 2px 8px rgba(0,0,0,0.06); border:1px solid rgba(0,0,0,0.06);">
                <p style="font-size:1.1rem; color:#888;">Nenhuma mídia encontrada.</p>
            </div>
        <?php else: ?>

        <!-- Gallery Grid -->
        <div style="display:grid; gap:1rem; grid-template-columns:repeat(auto-fill, minmax(240px, 1fr));">
            <?php foreach ($photos as $i => $photo):
                $ext = strtolower(pathinfo($photo['file_path'] ?? '', PATHINFO_EXTENSION));
                $isVideo = in_array($ext, ['mp4','webm']);
            ?>
            <div class="fade-up" style="animation-delay:<?= $i * 0.04 ?>s; background:#fff; border-radius:14px; overflow:hidden; border:1px solid rgba(0,0,0,0.06); box-shadow:0 2px 10px rgba(0,0,0,0.05); transition:transform .2s ease, box-shadow .2s ease;"
                 onmouseenter="this.style.transform='translateY(-3px)';this.style.boxShadow='0 10px 28px rgba(0,0,0,0.1)'"
                 onmouseleave="this.style.transform='';this.style.boxShadow='0 2px 10px rgba(0,0,0,0.05)'">
                <!-- Media -->
                <?php if ($isVideo): ?>
                    <div style="position:relative; cursor:pointer;" onclick="openLightbox('<?= url($photo['file_path']) ?>', '<?= e($photo['title']) ?>', true)">
                        <video src="<?= url($photo['file_path']) ?>" style="width:100%; height:180px; object-fit:cover; display:block;" muted preload="metadata"></video>
                        <div style="position:absolute; inset:0; display:flex; align-items:center; justify-content:center; background:rgba(0,0,0,0.25);">
                            <span style="font-size:2.5rem; filter:drop-shadow(0 2px 4px rgba(0,0,0,0.3));">▶️</span>
                        </div>
                    </div>
                <?php else: ?>
                    <img src="<?= url($photo['file_path']) ?>" alt="<?= e($photo['title']) ?>" style="width:100%; height:180px; object-fit:cover; display:block; cursor:pointer;" onclick="openLightbox('<?= url($photo['file_path']) ?>', '<?= e($photo['title']) ?>', false)">
                <?php endif; ?>
                <!-- Info -->
                <div style="padding:.75rem 1rem;">
                    <p style="font-family:'Poppins',sans-serif; font-weight:600; font-size:.88rem; white-space:nowrap; overflow:hidden; text-overflow:ellipsis; margin-bottom:.35rem;"><?= e($photo['title']) ?></p>
                    <div style="display:flex; align-items:center; gap:.35rem; flex-wrap:wrap;">
                        <?php if (!empty($photo['tags'])): ?>
                            <span style="font-size:.6rem; font-weight:700; color:var(--purple-700,#7c3aed); background:rgba(157,0,255,0.08); padding:.12rem .45rem; border-radius:999px;"><?= e($photo['tags']) ?></span>
                        <?php endif; ?>
                        <span style="font-size:.6rem; font-weight:700; text-transform:uppercase; color:#aaa;"><?= $isVideo ? '🎬 vídeo' : '📷 foto' ?></span>
                    </div>
                    <?php if ($isAdmin ?? false): ?>
                    <div style="display:flex; gap:.3rem; margin-top:.5rem; padding-top:.5rem; border-top:1px solid rgba(0,0,0,0.05);">
                        <button type="button" onclick='openEditModal(<?= json_encode([
                            "id" => $photo["id"],
                            "title" => $photo["title"],
                            "tags" => $photo["tags"] ?? "",
                            "visibility" => $photo["visibility"]
                        ], JSON_HEX_APOS | JSON_HEX_QUOT) ?>)' style="display:inline-flex; align-items:center; justify-content:center; width:30px; height:30px; border-radius:8px; border:none; background:rgba(0,0,0,0.05); cursor:pointer; font-size:.78rem; transition:background .15s ease;" onmouseenter="this.style.background='rgba(0,0,0,0.1)'" onmouseleave="this.style.background='rgba(0,0,0,0.05)'">✏️</button>
                        <form method="post" style="display:inline;" onsubmit="return confirm('Excluir esta mídia?');">
                            <?= csrf_field() ?>
                            <input type="hidden" name="action" value="delete_media">
                            <input type="hidden" name="photo_id" value="<?= e($photo['id']) ?>">
                            <button type="submit" style="display:inline-flex; align-items:center; justify-content:center; width:30px; height:30px; border-radius:8px; border:none; background:rgba(239,68,68,0.08); cursor:pointer; font-size:.78rem; transition:background .15s ease;" onmouseenter="this.style.background='rgba(239,68,68,0.15)'" onmouseleave="this.style.background='rgba(239,68,68,0.08)'">🗑</button>
                        </form>
                    </div>
                    <?php endif; ?>
                </div>
            </div>
            <?php endforeach; ?>
        </div>

        <?php endif; ?>
    </div>
</section>

<!-- Lightbox -->
<div id="gallery-lightbox" style="position:fixed; inset:0; background:rgba(0,0,0,0.85); display:flex; align-items:center; justify-content:center; z-index:100; opacity:0; pointer-events:none; transition:opacity .3s ease; padding:1.5rem;">
    <button onclick="closeLightbox()" style="position:absolute; top:1rem; right:1.5rem; border:none; background:transparent; color:#fff; font-size:2.5rem; cursor:pointer; line-height:1;">×</button>
    <div style="max-width:90vw; max-height:85vh; text-align:center;">
        <img id="lb-img" src="" alt="" style="max-width:100%; max-height:80vh; border-radius:10px; display:none;">
        <video id="lb-video" src="" controls style="max-width:100%; max-height:80vh; border-radius:10px; display:none;"></video>
        <p id="lb-title" style="color:#fff; margin-top:.75rem; font-family:'Poppins',sans-serif; font-size:1rem;"></p>
    </div>
</div>

<script>
function openLightbox(src, title, isVideo) {
    const lb = document.getElementById('gallery-lightbox');
    const img = document.getElementById('lb-img');
    const vid = document.getElementById('lb-video');
    document.getElementById('lb-title').textContent = title;
    if (isVideo) {
        img.style.display = 'none'; vid.style.display = 'block';
        vid.src = src; vid.play();
    } else {
        vid.style.display = 'none'; vid.pause(); vid.src = '';
        img.style.display = 'block'; img.src = src; img.alt = title;
    }
    lb.style.opacity = '1'; lb.style.pointerEvents = 'auto';
}
function closeLightbox() {
    const lb = document.getElementById('gallery-lightbox');
    lb.style.opacity = '0'; lb.style.pointerEvents = 'none';
    document.getElementById('lb-video').pause();
    document.getElementById('lb-video').src = '';
}
document.getElementById('gallery-lightbox').addEventListener('click', function(e) {
    if (e.target === this) closeLightbox();
});
</script>

<?php if ($isAdmin ?? false): ?>
<!-- Upload Modal -->
<div class="modal" id="upload-modal" aria-hidden="true">
    <div class="modal-content" style="max-width:500px;">
        <button class="modal-close" type="button" onclick="closeUploadModal()">×</button>
        <h3 style="font-family:'Poppins',sans-serif; margin-bottom:1.25rem;">📤 Enviar mídia</h3>
        <form method="post" enctype="multipart/form-data">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="upload_media">
            <div style="display:grid; gap:.85rem; grid-template-columns:1fr 1fr;">
                <div class="form-control" style="grid-column:1/-1;">
                    <label>Título *</label>
                    <input type="text" name="title" required>
                </div>
                <div class="form-control">
                    <label>Tags</label>
                    <input type="text" name="tags" placeholder="separar por vírgulas">
                </div>
                <div class="form-control">
                    <label>Visibilidade</label>
                    <select name="visibility">
                        <option value="members">Membros</option>
                        <option value="public">Público</option>
                    </select>
                </div>
                <div class="form-control">
                    <label>Álbum</label>
                    <select name="album_id">
                        <option value="">Sem álbum</option>
                        <?php foreach ($albums as $a): ?>
                            <option value="<?= e($a['id']) ?>"><?= e($a['title']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="form-control">
                    <label>Capítulo</label>
                    <select name="chapter_id">
                        <option value="">Regional</option>
                        <?php foreach ($chapters as $ch): ?>
                            <option value="<?= e($ch['id']) ?>"><?= e($ch['name']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="form-control" style="grid-column:1/-1;">
                    <label>Arquivo *</label>
                    <input type="file" name="media" accept="image/*,video/mp4,video/webm" required>
                </div>
            </div>
            <div style="display:flex; gap:.5rem; margin-top:1.25rem;">
                <button type="submit" class="btn btn-sm">📤 Enviar</button>
                <button type="button" class="btn btn-outline btn-sm" onclick="closeUploadModal()" style="box-shadow:none;">Cancelar</button>
            </div>
        </form>
    </div>
</div>

<!-- Edit Modal -->
<div class="modal" id="edit-modal" aria-hidden="true">
    <div class="modal-content" style="max-width:440px;">
        <button class="modal-close" type="button" onclick="closeEditModal()">×</button>
        <h3 style="font-family:'Poppins',sans-serif; margin-bottom:1.25rem;">✏️ Editar mídia</h3>
        <form method="post" id="edit-form">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="edit_media">
            <input type="hidden" name="photo_id" id="edit-id" value="">
            <div style="display:grid; gap:.85rem;">
                <div class="form-control">
                    <label>Título *</label>
                    <input type="text" name="title" id="edit-title" required>
                </div>
                <div class="form-control">
                    <label>Tags</label>
                    <input type="text" name="tags" id="edit-tags">
                </div>
                <div class="form-control">
                    <label>Visibilidade</label>
                    <select name="visibility" id="edit-visibility">
                        <option value="members">Membros</option>
                        <option value="public">Público</option>
                    </select>
                </div>
            </div>
            <div style="display:flex; gap:.5rem; margin-top:1.25rem;">
                <button type="submit" class="btn btn-sm">💾 Salvar</button>
                <button type="button" class="btn btn-outline btn-sm" onclick="closeEditModal()" style="box-shadow:none;">Cancelar</button>
            </div>
        </form>
    </div>
</div>

<script>
function openUploadModal() {
    const m = document.getElementById('upload-modal');
    m.classList.add('open'); m.setAttribute('aria-hidden','false');
}
function closeUploadModal() {
    const m = document.getElementById('upload-modal');
    m.classList.remove('open'); m.setAttribute('aria-hidden','true');
}
document.getElementById('upload-modal').addEventListener('click', function(e) {
    if (e.target === this) closeUploadModal();
});

function openEditModal(data) {
    document.getElementById('edit-id').value = data.id;
    document.getElementById('edit-title').value = data.title;
    document.getElementById('edit-tags').value = data.tags || '';
    document.getElementById('edit-visibility').value = data.visibility || 'members';
    const m = document.getElementById('edit-modal');
    m.classList.add('open'); m.setAttribute('aria-hidden','false');
}
function closeEditModal() {
    const m = document.getElementById('edit-modal');
    m.classList.remove('open'); m.setAttribute('aria-hidden','true');
}
document.getElementById('edit-modal').addEventListener('click', function(e) {
    if (e.target === this) closeEditModal();
});
</script>
<?php endif; ?>
