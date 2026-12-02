<section class="section">
    <div class="container">
        <div class="section-title">
            <h2>Complementar cadastro</h2>
        </div>
        <div class="card fade-up">
            <p class="muted">Preencha seus dados de membro para facilitar a aprovação do seu cadastro pelo administrador regional.</p>
            <form method="post" id="graus-form">
                <?= csrf_field() ?>

                <div class="form-control">
                    <label for="member_id">ID de membro</label>
                    <input type="text" id="member_id" name="member_id" placeholder="Seu número de registro na Ordem">
                </div>

                <div class="form-control">
                    <label for="degree">Grau</label>
                    <select id="degree" name="degree">
                        <option value="">Selecione</option>
                        <option value="iniciático">Grau Iniciático</option>
                        <option value="pleno">Grau Pleno</option>
                    </select>
                </div>

                <div class="form-control" id="cavaleiro-field" style="display:none">
                    <label class="inline-check">
                        <input type="checkbox" id="is_cavaleiro" name="is_cavaleiro" value="1">
                        <span>É cavaleiro?</span>
                    </label>
                </div>

                <div class="form-control" id="ceremony-field" style="display:none">
                    <label for="chivalric_ceremony">Cerimônia da Cavalaria</label>
                    <select id="chivalric_ceremony" name="chivalric_ceremony">
                        <option value="">Selecione a cerimônia</option>
                        <option value="Cavaleiro da Capela">Cavaleiro da Capela</option>
                        <option value="Cavaleiro da Cruz de Salém">Cavaleiro da Cruz de Salém</option>
                        <option value="Cavaleiro Ex-Templário">Cavaleiro Ex-Templário</option>
                        <option value="Cavaleiro da Tríade">Cavaleiro da Tríade</option>
                        <option value="Cavaleiro do Ébano">Cavaleiro do Ébano</option>
                        <option value="Cavaleiro Anon">Cavaleiro Anon</option>
                        <option value="Cavaleiro da Cadência">Cavaleiro da Cadência</option>
                    </select>
                </div>

                <div class="form-control">
                    <label for="chapter_id">Capítulo / Priorado</label>
                    <select id="chapter_id" name="chapter_id">
                        <option value="">Selecione</option>
                        <?php
                        $types = ['chapter' => 'Capítulo', 'priorado' => 'Priorado'];
                        $grouped = [];
                        foreach ($chapters as $ch) {
                            $grouped[$ch['type']][] = $ch;
                        }
                        foreach ($types as $typeKey => $typeLabel):
                            if (empty($grouped[$typeKey])) continue;
                        ?>
                        <optgroup label="<?= e($typeLabel) ?>">
                            <?php foreach ($grouped[$typeKey] as $ch): ?>
                            <option value="<?= (int)$ch['id'] ?>"><?= e($ch['name']) ?> (<?= e($ch['number']) ?>)</option>
                            <?php endforeach; ?>
                        </optgroup>
                        <?php endforeach; ?>
                    </select>
                </div>

                <button class="btn" type="submit">Finalizar cadastro</button>
            </form>
        </div>
    </div>
</section>
<script>
(function () {
    var degree = document.getElementById('degree');
    var cavField = document.getElementById('cavaleiro-field');
    var cavCheck = document.getElementById('is_cavaleiro');
    var ceremonyField = document.getElementById('ceremony-field');

    function update() {
        var isPleno = degree.value === 'pleno';
        cavField.style.display = isPleno ? '' : 'none';
        if (!isPleno) {
            cavCheck.checked = false;
        }
        var showCeremony = isPleno && cavCheck.checked;
        ceremonyField.style.display = showCeremony ? '' : 'none';
    }

    degree.addEventListener('change', update);
    cavCheck.addEventListener('change', update);
    update();
})();
</script>
