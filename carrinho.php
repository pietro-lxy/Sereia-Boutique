<?php
session_start();

require_once 'includes/conexao.php';
require_once 'includes/functions.php';
require_once 'includes/reserva_carrinho.php';

requireLogin();

$usuario_id = (int)($_SESSION['usuario_id'] ?? 0);

// A sessão é apenas um espelho das reservas ativas (carrinho_reservas).
// Itens cuja reserva de 30 min venceu saem do carrinho e voltam ao estoque geral.
if (carrinhoSincronizarSessao($conn, $usuario_id)) {
    $_SESSION['carrinho_aviso'] = 'O tempo de reserva expirou e alguns itens foram removidos do seu carrinho. '
                                . 'Eles voltaram a ficar disponíveis para outros clientes.';
}

/**
 * Retorna o estoque disponível de um produto em um tamanho específico PARA O USUÁRIO.
 * Disponível = quantidade (física) - quantidade_reservada (checkouts pendentes)
 *              - reservas de carrinho ativas de OUTROS usuários.
 * As unidades que o próprio usuário já reservou continuam disponíveis para ele.
 * Nunca retorna valor negativo.
 */
function estoqueDisponivel(mysqli $conn, int $produto_id, string $tamanho, int $usuario_id = 0): int {
    return carrinhoDisponivel($conn, $produto_id, $tamanho, $usuario_id);
}

// Processar ações via GET
if (isset($_GET['acao'])) {
    $id_produto = intval($_GET['id'] ?? 0);
    $tamanho    = strtoupper(trim($_GET['tamanho'] ?? ''));
    $acao       = $_GET['acao'];

    try {
        if ($id_produto > 0 && in_array($tamanho, ESTOQUE_TAMANHOS_VALIDOS, true)) {
            $qty_antes = (int)($_SESSION['carrinho'][$id_produto . '|' . $tamanho] ?? 0);

            switch ($acao) {
                case 'add':
                case 'inc':
                    // 'inc' só faz sentido para um item que já está no carrinho
                    if ($acao === 'inc' && $qty_antes === 0) break;

                    $qty_depois = carrinhoAlterarQuantidade($conn, $usuario_id, $id_produto, $tamanho, 1);
                    if ($qty_depois <= $qty_antes) {
                        if ($qty_antes > 0) {
                            $_SESSION['carrinho_aviso'] = 'Você já adicionou todas as unidades disponíveis desse tamanho ao seu carrinho.';
                        } else {
                            $_SESSION['carrinho_aviso'] = 'Não há unidades disponíveis desse tamanho: '
                                                        . 'o produto está esgotado ou temporariamente reservado no carrinho de outro cliente. '
                                                        . 'Tente novamente em alguns minutos.';
                        }
                    }
                    break;

                case 'dec':
                    carrinhoAlterarQuantidade($conn, $usuario_id, $id_produto, $tamanho, -1);
                    break;

                case 'del':
                    carrinhoAlterarQuantidade($conn, $usuario_id, $id_produto, $tamanho, -PHP_INT_MAX);
                    break;
            }
        } elseif ($id_produto > 0 && $acao === 'del' && $tamanho === '') {
            // Suporte a remoção sem tamanho (legado) — remove qualquer tamanho desse produto
            foreach (array_keys($_SESSION['carrinho']) as $chave) {
                if (strpos($chave, $id_produto . '|') === 0) {
                    [, $tam_item] = explode('|', $chave, 2);
                    carrinhoAlterarQuantidade($conn, $usuario_id, $id_produto, $tam_item, -PHP_INT_MAX);
                }
            }
        }
    } catch (Throwable $e) {
        error_log('[carrinho] ' . $e->getMessage());
        $_SESSION['carrinho_aviso'] = 'Não foi possível atualizar o carrinho. Tente novamente.';
    }

    header('Location: carrinho.php');
    exit();
}

$aviso_carrinho = $_SESSION['carrinho_aviso'] ?? null;
unset($_SESSION['carrinho_aviso']);
$segundos_restantes = empty($_SESSION['carrinho']) ? 0 : carrinhoSegundosRestantes($conn, $usuario_id);

// ── Buscar todos os produtos do carrinho em UMA única query ──
$produtos_carrinho = [];
$ids_unicos = [];

foreach (array_keys($_SESSION['carrinho']) as $chave) {
    [$pid] = explode('|', $chave);
    $ids_unicos[(int)$pid] = true;
}

if (!empty($ids_unicos)) {
    $ids         = array_map('intval', array_keys($ids_unicos));
    $placeholders = implode(',', array_fill(0, count($ids), '?'));
    $types       = str_repeat('i', count($ids));

    $stmt = $conn->prepare("SELECT id, titulo, preco, imagem FROM produtos WHERE id IN ($placeholders)");
    $stmt->bind_param($types, ...$ids);
    $stmt->execute();
    $resultado = $stmt->get_result();

    while ($row = $resultado->fetch_assoc()) {
        $produtos_carrinho[$row['id']] = $row;
    }
    $stmt->close();
}

// Estoque disponível PARA ESTE USUÁRIO de todos os produtos no carrinho
// (físico - pedidos pendentes - reservas ativas de outros usuários)
$estoques_carrinho = [];
if (!empty($ids_unicos)) {
    $ids = array_map('intval', array_keys($ids_unicos));
    $placeholders = implode(',', array_fill(0, count($ids), '?'));
    $types = 'i' . str_repeat('i', count($ids));
    $stmt_est = $conn->prepare(
        "SELECT e.produto_id, e.tamanho, " . carrinhoSqlDisponivel('e') . " AS quantidade
           FROM estoque_tamanhos e WHERE e.produto_id IN ($placeholders)"
    );
    $stmt_est->bind_param($types, $usuario_id, ...$ids);
    $stmt_est->execute();
    $res_est = $stmt_est->get_result();
    while ($row = $res_est->fetch_assoc()) {
        $estoques_carrinho[$row['produto_id']][$row['tamanho']] = (int)$row['quantidade'];
    }
    $stmt_est->close();
}
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Carrinho - Sereia Boutique</title>
    <meta name="description" content="Seu carrinho de compras na Sereia Boutique.">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Dancing+Script:wght@600;700&family=Inter:wght@300;400;500;600&family=Outfit:wght@400;600;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="style.css">
    <style>
        .cart-item-size-badge {
            display: inline-flex;
            align-items: center;
            padding: 2px 10px;
            border-radius: 20px;
            font-size: 0.72rem;
            font-weight: 700;
            letter-spacing: 0.06em;
            background: rgba(var(--accent-rgb, 180,120,220), 0.12);
            color: var(--accent);
            border: 1px solid rgba(var(--accent-rgb, 180,120,220), 0.25);
            margin-bottom: 4px;
        }
        .cart-qty-btn.disabled-btn {
            opacity: 0.3;
            pointer-events: none;
            cursor: not-allowed;
        }
        .estoque-aviso {
            font-size: 0.74rem;
            color: #d97706;
            margin-top: 4px;
        }
        .cart-aviso {
            padding: 12px 16px;
            margin-bottom: 20px;
            border-radius: 10px;
            font-size: 0.9rem;
            background: rgba(217, 119, 6, 0.12);
            border: 1px solid rgba(217, 119, 6, 0.35);
            color: #d97706;
        }
        .cart-timer {
            display: flex;
            align-items: center;
            gap: 10px;
            padding: 12px 16px;
            margin-bottom: 20px;
            border-radius: 10px;
            font-size: 0.9rem;
            background: rgba(59, 130, 246, 0.1);
            border: 1px solid rgba(59, 130, 246, 0.3);
            color: #60a5fa;
        }
        .cart-timer strong { font-variant-numeric: tabular-nums; font-size: 1.05rem; }
        .cart-timer.urgente {
            background: rgba(231, 76, 60, 0.1);
            border-color: rgba(231, 76, 60, 0.35);
            color: #e74c3c;
        }
    </style>
</head>
<body>

<?php include 'includes/cabecalho.php'; ?>

<div class="cart-container glass">
    <h2 style="margin-bottom: 30px;">Seu Carrinho de Compras</h2>

    <?php if ($aviso_carrinho): ?>
        <div class="cart-aviso" role="alert"><?= htmlspecialchars($aviso_carrinho) ?></div>
    <?php endif; ?>

    <?php if ($segundos_restantes > 0): ?>
        <div class="cart-timer" id="cart-timer" data-segundos="<?= $segundos_restantes ?>">
            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"/><polyline points="12 6 12 12 16 14"/></svg>
            <span>Seus itens estão reservados por <strong id="cart-timer-valor">--:--</strong>. Depois disso voltam ao estoque.</span>
        </div>
    <?php endif; ?>

    <?php if (empty($_SESSION['carrinho'])): ?>
        <div class="empty-state">
            <div class="empty-state-icon">
                <svg width="44" height="44" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round">
                    <path d="M6 2L3 6v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2V6l-3-4z"/>
                    <line x1="3" y1="6" x2="21" y2="6"/>
                    <path d="M16 10a4 4 0 0 1-8 0"/>
                </svg>
            </div>
            <h3>Seu carrinho está vazio!</h3>
            <p>Adicione produtos da nossa coleção para continuar.</p>
            <a href="index.php" class="btn">Explorar Produtos</a>
        </div>
    <?php else: ?>
        <?php
        $total = 0;

        foreach ($_SESSION['carrinho'] as $chave => $quantidade) {
            // Chave pode ser "id|tamanho" (novo) ou apenas "id" (legado)
            if (strpos($chave, '|') !== false) {
                [$id_str, $tamanho_item] = explode('|', $chave, 2);
            } else {
                $id_str       = $chave;
                $tamanho_item = '';
            }

            $id = intval($id_str);
            if (!isset($produtos_carrinho[$id])) continue;

            $produto  = $produtos_carrinho[$id];
            $subtotal = $produto['preco'] * $quantidade;
            $total   += $subtotal;

            // Estoque disponível para este tamanho
            $estoque_disp = $tamanho_item
                ? ($estoques_carrinho[$id][$tamanho_item] ?? 0)
                : PHP_INT_MAX;

            $no_maximo = ($quantidade >= $estoque_disp);

            // URL codificada do tamanho para ações
            $tamanho_param = $tamanho_item ? '&tamanho=' . urlencode($tamanho_item) : '';
        ?>
        <div class="cart-item">
            <div class="cart-item-info">
                <a href="produto_detalhe.php?id=<?= $id ?>" class="cart-item-img-link" title="Ver detalhes de <?= htmlspecialchars($produto['titulo']) ?>">
                    <img src="<?= htmlspecialchars($produto['imagem']) ?>" alt="<?= htmlspecialchars($produto['titulo']) ?>">
                </a>
                <div>
                    <a href="produto_detalhe.php?id=<?= $id ?>" class="cart-item-title-link" title="Ver detalhes de <?= htmlspecialchars($produto['titulo']) ?>">
                        <h3><?= htmlspecialchars($produto['titulo']) ?></h3>
                    </a>
                    <?php if ($tamanho_item): ?>
                    <span class="cart-item-size-badge">TAM: <?= htmlspecialchars($tamanho_item) ?></span>
                    <?php endif; ?>
                    <p>R$ <?= number_format($produto['preco'], 2, ',', '.') ?> / un.</p>
                    <div class="cart-qty-controls">
                        <a href="?acao=dec&id=<?= $id ?><?= $tamanho_param ?>"
                           class="cart-qty-btn" title="Diminuir">−</a>
                        <span class="cart-qty-value"><?= $quantidade ?>x</span>
                        <a href="?acao=inc&id=<?= $id ?><?= $tamanho_param ?>"
                           class="cart-qty-btn <?= $no_maximo ? 'disabled-btn' : '' ?>"
                           title="<?= $no_maximo ? 'Limite de estoque atingido' : 'Aumentar' ?>"
                           <?= $no_maximo ? 'onclick="return false;" aria-disabled="true"' : '' ?>>+</a>
                    </div>
                    <?php if ($no_maximo): ?>
                    <p class="estoque-aviso">⚠ Máximo disponível em estoque</p>
                    <?php endif; ?>
                </div>
            </div>
            <div class="cart-item-price">
                <div class="subtotal">R$ <?= number_format($subtotal, 2, ',', '.') ?></div>
                <a href="?acao=del&id=<?= $id ?><?= $tamanho_param ?>" class="btn btn-danger"
                   style="padding: 6px 14px; font-size: 0.85rem;"
                   onclick="return confirm('Remover este item do carrinho?')">Remover</a>
            </div>
        </div>
        <?php } ?>

        <div class="cart-total">
            <h2>Total: R$ <?= number_format($total, 2, ',', '.') ?></h2>
            <button class="btn" style="font-size: 1.1rem; padding: 15px 40px;"
                    onclick="document.getElementById('modal-checkout').classList.add('open')">
                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" style="margin-right: 8px; vertical-align: -2px;">
                    <rect x="2" y="5" width="20" height="14" rx="2"/>
                    <line x1="2" y1="10" x2="22" y2="10"/>
                </svg>
                Finalizar Compra
            </button>
        </div>
    <?php endif; ?>
</div>

<!-- Modal de checkout em breve -->
<div id="modal-checkout" class="modal-overlay" role="dialog" aria-modal="true" aria-labelledby="modal-title">
    <div class="modal-box">
        <button class="modal-close" onclick="document.getElementById('modal-checkout').classList.remove('open')"
                aria-label="Fechar">
            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round">
                <line x1="18" y1="6" x2="6" y2="18"/>
                <line x1="6" y1="6" x2="18" y2="18"/>
            </svg>
        </button>
        <div class="modal-icon">
            <svg width="48" height="48" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round">
                <circle cx="12" cy="12" r="10"/>
                <polyline points="12 6 12 12 16 14"/>
            </svg>
        </div>
        <h2 id="modal-title" class="modal-title">Em Breve!</h2>
        <p class="modal-text">
            Estamos finalizando nosso sistema de checkout.<br>
            Em breve você poderá concluir suas compras diretamente aqui.
        </p>
        <button class="btn btn-block"
                onclick="document.getElementById('modal-checkout').classList.remove('open')">
            Continuar Comprando
        </button>
    </div>
</div>

<?php include 'includes/rodape.php'; ?>

<script>
    // Fecha modal ao clicar fora
    document.getElementById('modal-checkout').addEventListener('click', function(e) {
        if (e.target === this) this.classList.remove('open');
    });
    // Fecha com ESC
    document.addEventListener('keydown', e => {
        if (e.key === 'Escape') document.getElementById('modal-checkout').classList.remove('open');
    });

    // Contagem regressiva da reserva do carrinho
    (function () {
        const box = document.getElementById('cart-timer');
        if (!box) return;
        const valor = document.getElementById('cart-timer-valor');
        const fim = Date.now() + parseInt(box.dataset.segundos, 10) * 1000;

        function tick() {
            const restante = Math.max(0, Math.round((fim - Date.now()) / 1000));
            const mm = String(Math.floor(restante / 60)).padStart(2, '0');
            const ss = String(restante % 60).padStart(2, '0');
            valor.textContent = mm + ':' + ss;
            box.classList.toggle('urgente', restante <= 60);
            if (restante <= 0) {
                clearInterval(timer);
                window.location.reload(); // o servidor remove os itens expirados
            }
        }
        const timer = setInterval(tick, 1000);
        tick();
    })();
</script>
</body>
</html>
