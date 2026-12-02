<section class="section">
    <div class="container">
        <div class="section-title">
            <h2>Trocar senha</h2>
        </div>
        <div class="card fade-up">
            <div class="notice notice-info" role="alert">Você precisa definir uma nova senha antes de acessar o sistema.</div>
            <?php if (!empty($error)): ?>
                <div class="notice" role="alert"><?= e($error) ?></div>
            <?php endif; ?>
            <form method="post">
                <?= csrf_field() ?>
                <div class="form-control">
                    <label for="new_password">Nova senha</label>
                    <input type="password" id="new_password" name="new_password" required minlength="8" placeholder="Mínimo 8 caracteres">
                </div>
                <div class="form-control">
                    <label for="confirm_password">Confirmar nova senha</label>
                    <input type="password" id="confirm_password" name="confirm_password" required minlength="8">
                </div>
                <button class="btn" type="submit">Salvar nova senha</button>
            </form>
        </div>
    </div>
</section>
