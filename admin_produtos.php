<?php
session_start();
require_once 'includes/functions.php';
requireAdmin();
require_once 'includes/conexao.php';

// Busca de produtos com filtro opcional
$busca = trim($_GET['q'] ?? '');
if ($busca !== '') {
    $stmt = $conn->prepare(
        "SELECT id, titulo, preco, tamanho, imagem
         FROM produtos
         WHERE titulo LIKE ?
         ORDER BY data_criacao DESC"
    );
    $like = '%' . $busca . '%';
    $stmt->bind_param("s", $like);
} else {
    $stmt = $conn->prepare(
        "SELECT id, titulo, preco, tamanho, imagem
         FROM produtos
         ORDER BY data_criacao DESC"
    );
}
$stmt->execute();
$resultado = $stmt->get_result();
$produtos  = $resultado->fetch_all(MYSQLI_ASSOC);
$stmt->close();

// Contagem total (para o stats bar)
$row_count = $conn->query("SELECT COUNT(*) as total FROM produtos")->fetch_assoc();
$total_produtos = (int) ($row_count['total'] ?? 0);
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Gerenciar Produtos — Admin | Sereia Boutique</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Dancing+Script:wght@600;700&family=Inter:wght@300;400;500;600&family=Outfit:wght@400;600;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="style.css">
</head>
<body>
    <?php include 'includes/cabecalho.php'; ?>

    <div class="dashboard-container">

        <!-- Stats Bar -->
        <div class="admin-stats-bar">
            <div class="admin-stats-item">
                <span class="admin-stats-number"><?= $total_produtos ?></span>
                <span class="admin-stats-label">produto<?= $total_produtos !== 1 ? 's' : '' ?> no catálogo</span>
            </div>
            <div class="admin-stats-actions">
                <a href="admin_adicionar_produto.php" class="btn">
                    <svg width="16" height="16" viewBox="0 0 24 24" fill="none"
                         stroke="currentColor" stroke-width="2.5"
                         stroke-linecap="round" stroke-linejoin="round" style="margin-right:6px">
                        <line x1="12" y1="5" x2="12" y2="19"/>
                        <line x1="5" y1="12" x2="19" y2="12"/>
                    </svg>
                    Novo Produto
                </a>
            </div>
        </div>

        <!-- Barra de busca -->
        <form method="GET" class="admin-search-form" role="search">
            <div class="admin-search-wrap">
                <svg class="admin-search-icon" width="18" height="18" viewBox="0 0 24 24"
                     fill="none" stroke="currentColor" stroke-width="2"
                     stroke-linecap="round" stroke-linejoin="round">
                    <circle cx="11" cy="11" r="8"/>
                    <line x1="21" y1="21" x2="16.65" y2="16.65"/>
                </svg>
                <input type="search" name="q" class="admin-search-input"
                       placeholder="Buscar produto por nome..."
                       value="<?= htmlspecialchars($busca) ?>"
                       aria-label="Buscar produto">
                <?php if ($busca): ?>
                    <a href="admin_produtos.php" class="admin-search-clear" title="Limpar busca" aria-label="Limpar busca">
                        <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round">
                            <line x1="18" y1="6" x2="6" y2="18"/>
                            <line x1="6" y1="6" x2="18" y2="18"/>
                        </svg>
                    </a>
                <?php endif; ?>
            </div>
        </form>

        <!-- Resultados -->
        <?php if ($busca && empty($produtos)): ?>
            <div class="empty-state glass" style="margin-top: 40px;">
                <div class="empty-state-icon">
                    <svg width="44" height="44" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round">
                        <circle cx="11" cy="11" r="8"/>
                        <line x1="21" y1="21" x2="16.65" y2="16.65"/>
                    </svg>
                </div>
                <h3>Nenhum resultado para "<?= htmlspecialchars($busca) ?>"</h3>
                <p>Tente buscar por outro nome.</p>
                <a href="admin_produtos.php" class="btn btn-secondary" style="margin-top:10px;">Limpar busca</a>
            </div>
        <?php elseif (empty($produtos)): ?>
            <div class="empty-state glass" style="margin-top: 40px; grid-column: 1 / -1;">
                <div class="empty-state-icon">
                    <svg width="44" height="44" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round">
                        <path d="M21 16V8a2 2 0 0 0-1-1.73l-7-4a2 2 0 0 0-2 0l-7 4A2 2 0 0 0 3 8v8a2 2 0 0 0 1 1.73l7 4a2 2 0 0 0 2 0l7-4A2 2 0 0 0 21 16z"/>
                        <polyline points="3.27 6.96 12 12.01 20.73 6.96"/>
                        <line x1="12" y1="22.08" x2="12" y2="12"/>
                    </svg>
                </div>
                <h3>Nenhum produto cadastrado</h3>
                <p>Utilize o botão acima para adicionar o seu primeiro produto.</p>
            </div>
        <?php else: ?>
            <section class="products" style="margin-top: 32px;" aria-label="Lista de produtos">
                <?php foreach ($produtos as $i => $produto): ?>
                    <?php renderProdutoCard($produto, true, $i); ?>
                <?php endforeach; ?>
            </section>
        <?php endif; ?>
    </div>

    <?php include 'includes/rodape.php'; ?>

    <script>
        // Confirmação de exclusão com modal nativo mais amigável
        function confirmarExclusao(id, nome) {
            return confirm(`Tem certeza que deseja excluir o produto:\n\n"${nome}"\n\nEsta ação não pode ser desfeita.`);
        }
    </script>
</body>
</html>