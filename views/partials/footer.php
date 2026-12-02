</main>
<footer class="site-footer">
    <div class="container footer-grid">
        <div>
            <h3>Região Norte Horizonte</h3>
            <p>Tradição, liderança e serviço fraterno para os jovens da região.</p>
            <div class="social-links">
                <a href="#" aria-label="Instagram oficial">IG</a>
                <a href="#" aria-label="Facebook oficial">FB</a>
                <a href="#" aria-label="YouTube oficial">YT</a>
                <a href="#" aria-label="WhatsApp oficial">WA</a>
            </div>
        </div>
        <div>
            <h4>Navegação</h4>
            <a href="<?= url('regiao') ?>">Região</a>
            <a href="<?= url('capitulos') ?>">Capítulos</a>
            <a href="<?= url('priorado') ?>">Priorado</a>
            <a href="<?= url('eventos') ?>">Eventos</a>
        </div>
        <div>
            <h4>Conteúdos</h4>
            <a href="<?= url('galeria') ?>">Galeria</a>
            <a href="<?= url('noticias') ?>">Notícias</a>
            <a href="<?= url('login') ?>">Área do Membro</a>
        </div>
        <div>
            <h4>Contato Oficial</h4>
            <p>Email: contato@exemplo.org</p>
            <p>Brasil</p>
        </div>
    </div>
    <div class="footer-bottom">
        <p>© <?= date('Y') ?> Região Norte da Ordem Horizonte. Todos os direitos reservados.</p>
    </div>
</footer>
<script src="<?= asset_url('assets/js/main.js') ?>"></script>
</body>
</html>
