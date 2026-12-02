<section class="section">
    <div class="container">
        <div class="section-title">
            <h2>Área do membro</h2>
        </div>
        <div class="card fade-up">
            <?php if (!empty($info)): ?>
                <div class="notice notice-info" role="alert"><?= e($info) ?></div>
            <?php endif; ?>
            <?php if (!empty($error)): ?>
                <div class="notice" role="alert"><?= e($error) ?></div>
            <?php endif; ?>
            <form method="post">
                <?= csrf_field() ?>
                <div class="form-control">
                    <label for="email">Email</label>
                    <input type="email" id="email" name="email" required>
                </div>
                <div class="form-control">
                    <label for="password">Senha</label>
                    <input type="password" id="password" name="password" required>
                </div>
                <button class="btn" type="submit">Entrar</button>
                <p style="margin-top:1rem;">Não tem conta? <a href="<?= url('cadastro') ?>">Cadastre-se</a></p>
            </form>
        </div>
    </div>
</section>
