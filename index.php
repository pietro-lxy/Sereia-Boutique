<?php
session_start();
require_once 'includes/conexao.php';
require_once 'includes/functions.php';
require_once 'includes/reserva_carrinho.php';

// Busca colunas do produto e o total disponível em estoque considerando reservas ativas de carrinho
$stmt = $conn->prepare(
    "SELECT p.id, p.titulo, p.preco, p.tamanho, p.imagem,
            COALESCE(SUM(" . carrinhoSqlDisponivelAbsoluto('e') . "), 0) AS total_disponivel
       FROM produtos p
       LEFT JOIN estoque_tamanhos e ON e.produto_id = p.id
      GROUP BY p.id
      ORDER BY p.data_criacao DESC"
);
$stmt->execute();
$resultado  = $stmt->get_result();
$produtos   = $resultado->fetch_all(MYSQLI_ASSOC);
$stmt->close();
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Sereia Boutique — Nova Coleção</title>
    <meta name="description" content="Descubra a nova coleção da Sereia Boutique. Moda moderna e elegância minimalista direto para o seu estilo.">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Dancing+Script:wght@600;700&family=Inter:wght@300;400;500;600&family=Outfit:wght@400;600;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="style.css">
</head>
<body>

<?php include 'includes/cabecalho.php'; ?>

<section id="produtos" class="products-section">
    <div class="section-header">
        <h2 class="section-title">Nova Coleção</h2>
        <p class="section-subtitle">Moda moderna e elegância minimalista direto para o seu estilo.</p>
    </div>

    <div class="products">
        <?php if (empty($produtos)): ?>
            <div class="empty-state glass" style="grid-column: 1 / -1;">
                <div class="empty-state-icon">
                    <svg width="44" height="44" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round">
                        <path d="M6 2L3 6v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2V6l-3-4z"/>
                        <line x1="3" y1="6" x2="21" y2="6"/>
                        <path d="M16 10a4 4 0 0 1-8 0"/>
                    </svg>
                </div>
                <h3>Nenhum produto cadastrado</h3>
                <p>Em breve teremos novidades em nossa coleção.</p>
            </div>
        <?php else: ?>
            <?php foreach ($produtos as $i => $produto): ?>
                <?php renderProdutoCard($produto, false, $i); ?>
            <?php endforeach; ?>
        <?php endif; ?>
    </div>
</section>

<?php include 'includes/rodape.php'; ?>

</body>
</html>