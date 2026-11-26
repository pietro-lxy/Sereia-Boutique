<footer class="site-footer">
    <div class="footer-content">
        <div class="footer-brand">
            <h2>Sereia Boutique</h2>
            <p>Elegância e profundidade em cada peça.</p>
        </div>
        <div class="footer-links">
            <a href="index.php">Início</a>
            <a href="index.php#produtos">Coleção</a>
            <a href="carrinho.php">Carrinho</a>
            <?php if (isset($_SESSION['usuario'])): ?>
            <a href="dashboard.php">Meu Perfil</a>
            <a href="logout.php">Sair</a>
            <?php else: ?>
            <a href="login.php">Entrar</a>
            <a href="cadastro.php">Criar Conta</a>
            <?php endif; ?>
        </div>
        <div class="footer-social">
            <p>Siga-nos nas redes sociais</p>
            <div class="social-icons">
                <a href="https://instagram.com" target="_blank" rel="noopener noreferrer"
                   class="social-link" aria-label="Instagram">
                    <svg width="18" height="18" viewBox="0 0 24 24" fill="none"
                         stroke="currentColor" stroke-width="2"
                         stroke-linecap="round" stroke-linejoin="round">
                        <rect x="2" y="2" width="20" height="20" rx="5" ry="5"/>
                        <circle cx="12" cy="12" r="4"/>
                        <circle cx="17.5" cy="6.5" r="0.5" fill="currentColor"/>
                    </svg>
                    Instagram
                </a>
                <a href="https://facebook.com" target="_blank" rel="noopener noreferrer"
                   class="social-link" aria-label="Facebook">
                    <svg width="18" height="18" viewBox="0 0 24 24" fill="none"
                         stroke="currentColor" stroke-width="2"
                         stroke-linecap="round" stroke-linejoin="round">
                        <path d="M18 2h-3a5 5 0 0 0-5 5v3H7v4h3v8h4v-8h3l1-4h-4V7a1 1 0 0 1 1-1h3z"/>
                    </svg>
                    Facebook
                </a>
            </div>
        </div>
    </div>
    <div class="footer-bottom">
        <p>&copy; <?= date('Y') ?> Sereia Boutique. Todos os direitos reservados.</p>
    </div>
</footer>
