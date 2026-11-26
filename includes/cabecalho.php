<?php
// Contagem de itens no carrinho
$carrinho_count = 0;
if (isset($conn) && $conn instanceof mysqli && !empty($_SESSION['usuario_id'])) {
    // Fonte da verdade: reservas ativas (as vencidas não contam)
    require_once __DIR__ . '/reserva_carrinho.php';
    try {
        $carrinho_count = carrinhoTotalItens($conn, (int)$_SESSION['usuario_id']);
    } catch (Throwable $e) {
        $carrinho_count = 0;
    }
} elseif (isset($_SESSION['carrinho']) && is_array($_SESSION['carrinho'])) {
    $carrinho_count = array_sum($_SESSION['carrinho']);
}

// Detecta a página atual para marcar o link ativo
$pagina_atual = basename($_SERVER['PHP_SELF']);
?>
<header class="site-header glass">
    <a href="index.php" class="header-brand">
        <h1>Sereia Boutique</h1>
    </a>
    <nav class="site-nav">
        <a href="index.php#produtos"
           class="nav-link <?= in_array($pagina_atual, ['index.php', 'produto_detalhe.php']) ? 'nav-link--active' : '' ?>">
            Coleção
        </a>
        <a href="carrinho.php"
           class="nav-link nav-cart-link <?= $pagina_atual === 'carrinho.php' ? 'nav-link--active' : '' ?>">
            Carrinho
            <?php if ($carrinho_count > 0): ?>
                <span class="cart-badge"><?= $carrinho_count ?></span>
            <?php endif; ?>
        </a>
        <?php if (isset($_SESSION['usuario'])): ?>
            <a href="dashboard.php"
               class="nav-link <?= $pagina_atual === 'dashboard.php' ? 'nav-link--active' : '' ?>">
                Meu Perfil
            </a>
            <?php if (!empty($_SESSION['is_admin'])): ?>
            <a href="admin_produtos.php"
               class="nav-link nav-link--admin <?= in_array($pagina_atual, ['admin_produtos.php','admin_adicionar_produto.php','admin_editar_produto.php']) ? 'nav-link--active' : '' ?>">
                Produtos
            </a>
            <a href="admin_pedidos.php"
               class="nav-link nav-link--admin <?= $pagina_atual === 'admin_pedidos.php' ? 'nav-link--active' : '' ?>">
                Pedidos
            </a>
            <?php endif; ?>
        <?php else: ?>
            <a href="login.php"
               class="nav-link <?= $pagina_atual === 'login.php' ? 'nav-link--active' : '' ?>">
                Entrar
            </a>
        <?php endif; ?>
    </nav>
</header>