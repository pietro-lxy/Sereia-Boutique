<?php
session_start();
require_once 'includes/functions.php';
requireAdmin();
require_once 'includes/conexao.php';
require_once 'includes/reserva_carrinho.php';

$id = intval($_GET['id'] ?? 0);
$tamanhos_lista = ['PP', 'P', 'M', 'G', 'GG'];

if ($id <= 0) {
    header('Location: admin_produtos.php');
    exit();
}

// Busca produto
$stmt_busca = $conn->prepare("SELECT * FROM produtos WHERE id = ?");
$stmt_busca->bind_param("i", $id);
$stmt_busca->execute();
$resultado = $stmt_busca->get_result();
$produto   = $resultado->fetch_assoc();
$stmt_busca->close();

if (!$produto) {
    header('Location: admin_produtos.php');
    exit();
}

// Busca estoque atual por tamanho
$estoque_atual = [];
foreach ($tamanhos_lista as $tam) {
    $estoque_atual[$tam] = 0; // padrão
}
$stmt_est = $conn->prepare("SELECT tamanho, quantidade FROM estoque_tamanhos WHERE produto_id = ?");
$stmt_est->bind_param("i", $id);
$stmt_est->execute();
$res_est = $stmt_est->get_result();
while ($row = $res_est->fetch_assoc()) {
    $estoque_atual[$row['tamanho']] = (int) $row['quantidade'];
}
$stmt_est->close();

// Busca reservas ativas de carrinhos por tamanho
$reservas_carrinho = carrinhoReservasPorProduto($conn, $id);

$mensagem        = '';
$classe_mensagem = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $titulo    = trim($_POST['titulo']    ?? '');
    $descricao = trim($_POST['descricao'] ?? '');
    $preco     = floatval(str_replace(',', '.', $_POST['preco'] ?? '0'));

    // Coleta quantidades por tamanho
    $estoque_novo = [];
    foreach ($tamanhos_lista as $tam) {
        $qty = intval($_POST['estoque_' . $tam] ?? 0);
        $estoque_novo[$tam] = max(0, $qty);
    }

    // Tamanho principal = maior estoque ou manter o atual
    $tamanho_principal = $produto['tamanho'];
    $max_qty = -1;
    foreach ($estoque_novo as $tam => $qty) {
        if ($qty > $max_qty) { $max_qty = $qty; $tamanho_principal = $tam; }
    }
    if ($max_qty <= 0) $tamanho_principal = $produto['tamanho'];

    if (empty($titulo) || empty($descricao) || $preco <= 0) {
        $mensagem        = 'Preencha todos os campos obrigatórios corretamente.';
        $classe_mensagem = 'alert-danger';
    } else {
        // Passa o ID do produto → imagens salvas em uploads/produtos/{id}/
        $caminho_img1 = processarImagem('imagem',  $id, $produto['imagem'])  ?? $produto['imagem'];
        $caminho_img2 = processarImagem('imagem2', $id, $produto['imagem2']) ?? $produto['imagem2'];
        $caminho_img3 = processarImagem('imagem3', $id, $produto['imagem3']) ?? $produto['imagem3'];
        $caminho_img4 = processarImagem('imagem4', $id, $produto['imagem4']) ?? $produto['imagem4'];

        $stmt_update = $conn->prepare(
            "UPDATE produtos
             SET titulo = ?, descricao = ?, preco = ?, tamanho = ?,
                 imagem = ?, imagem2 = ?, imagem3 = ?, imagem4 = ?
             WHERE id = ?"
        );
        $stmt_update->bind_param(
            "ssdsssssi",
            $titulo, $descricao, $preco, $tamanho_principal,
            $caminho_img1, $caminho_img2, $caminho_img3, $caminho_img4,
            $id
        );

        if ($stmt_update->execute()) {
            // Atualiza estoque por tamanho (INSERT ... ON DUPLICATE KEY UPDATE)
            $stmt_est_upd = $conn->prepare(
                "INSERT INTO estoque_tamanhos (produto_id, tamanho, quantidade)
                 VALUES (?, ?, ?)
                 ON DUPLICATE KEY UPDATE quantidade = VALUES(quantidade)"
            );
            foreach ($estoque_novo as $tam => $qty) {
                $stmt_est_upd->bind_param("isi", $id, $tam, $qty);
                $stmt_est_upd->execute();
            }
            $stmt_est_upd->close();

            // Atualiza dados locais para refletir no formulário
            $produto = array_merge($produto, [
                'titulo'    => $titulo,
                'descricao' => $descricao,
                'preco'     => $preco,
                'tamanho'   => $tamanho_principal,
                'imagem'    => $caminho_img1,
                'imagem2'   => $caminho_img2,
                'imagem3'   => $caminho_img3,
                'imagem4'   => $caminho_img4,
            ]);
            $estoque_atual = $estoque_novo;

            $mensagem        = 'Produto atualizado com sucesso!';
            $classe_mensagem = 'alert-success';
        } else {
            $mensagem        = 'Erro ao atualizar o produto.';
            $classe_mensagem = 'alert-danger';
        }
        $stmt_update->close();
    }
}

$slots_img = [
    ['imagem',  'Foto Principal',   true],
    ['imagem2', 'Foto Adicional 2', false],
    ['imagem3', 'Foto Adicional 3', false],
    ['imagem4', 'Foto Adicional 4', false],
];
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Editar Produto - Admin | Sereia Boutique</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Dancing+Script:wght@600;700&family=Inter:wght@300;400;500;600&family=Outfit:wght@400;600;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="style.css">
    <style>
        .estoque-grid {
            display: grid;
            grid-template-columns: repeat(5, 1fr);
            gap: 12px;
            margin-top: 8px;
        }
        .estoque-item {
            display: flex;
            flex-direction: column;
            align-items: center;
            gap: 6px;
        }
        .estoque-item label {
            font-size: 0.78rem;
            font-weight: 700;
            letter-spacing: 0.08em;
            color: var(--accent);
            padding: 4px 10px;
            background: rgba(var(--accent-rgb, 180,120,220), 0.12);
            border-radius: 20px;
            border: 1px solid rgba(var(--accent-rgb, 180,120,220), 0.3);
        }
        .estoque-item input[type="number"] {
            width: 100%;
            text-align: center;
            font-size: 1rem;
            font-weight: 600;
            padding: 8px 4px;
        }
        .estoque-item.sem-estoque label {
            color: var(--text-secondary);
            background: rgba(150,150,150,0.08);
            border-color: rgba(150,150,150,0.2);
        }
        .estoque-total {
            margin-top: 10px;
            font-size: 0.82rem;
            color: var(--text-secondary);
        }
        .estoque-total span {
            font-weight: 600;
            color: var(--accent);
        }
        .estoque-section-label {
            font-size: 0.85rem;
            color: var(--text-secondary);
            margin-bottom: 4px;
            display: block;
        }
        @media (max-width: 480px) {
            .estoque-grid { grid-template-columns: repeat(3, 1fr); }
        }
    </style>
</head>
<body>
    <?php include 'includes/cabecalho.php'; ?>

    <div class="form-container glass">
        <h2>Editar Produto <small style="color:var(--text-secondary); font-size:0.7em;">#<?= $id ?></small></h2>

        <?php if (!empty($mensagem)): ?>
            <div class="alert <?= $classe_mensagem ?>" role="alert"><?= htmlspecialchars($mensagem) ?></div>
        <?php endif; ?>

        <form method="POST" enctype="multipart/form-data" id="form-edit-produto">
            <div class="form-group">
                <label for="titulo">Título</label>
                <input type="text" id="titulo" name="titulo" class="form-control"
                       value="<?= htmlspecialchars($produto['titulo']) ?>" required>
            </div>

            <div class="form-group">
                <label for="descricao">Descrição</label>
                <textarea id="descricao" name="descricao" class="form-control" required><?= htmlspecialchars($produto['descricao']) ?></textarea>
            </div>

            <div class="form-group">
                <label for="preco">Preço (R$)</label>
                <input type="text" id="preco" name="preco" class="form-control"
                       value="<?= number_format($produto['preco'], 2, ',', '') ?>" required>
            </div>

            <!-- ESTOQUE POR TAMANHO -->
            <div class="form-group">
                <label>Estoque por Tamanho</label>
                <span class="estoque-section-label">Informe a quantidade disponível em cada tamanho (0 = indisponível)</span>
                <div class="estoque-grid" id="estoque-grid">
                    <?php foreach ($tamanhos_lista as $tam):
                        $qty_atual = $estoque_atual[$tam] ?? 0;
                        $res_tam   = $reservas_carrinho[$tam] ?? 0;
                        $sem_estoque = $qty_atual <= 0 ? 'sem-estoque' : '';
                    ?>
                    <div class="estoque-item <?= $sem_estoque ?>">
                        <label for="estoque_<?= $tam ?>"><?= $tam ?></label>
                        <input type="number" id="estoque_<?= $tam ?>"
                               name="estoque_<?= $tam ?>"
                               class="form-control estoque-input"
                               min="0" max="9999" step="1"
                               value="<?= $qty_atual ?>">
                        <?php if ($res_tam > 0): ?>
                            <span style="font-size: 0.72rem; color: #f59e0b; margin-top: 4px; display: block;" title="Unidades atualmente reservadas em carrinhos de clientes">
                                🛒 <?= $res_tam ?> no carrinho
                            </span>
                        <?php endif; ?>
                    </div>
                    <?php endforeach; ?>
                </div>
                <div class="estoque-total">
                    Total em estoque: <span id="total-estoque"><?= array_sum($estoque_atual) ?></span> unidades
                </div>
            </div>

            <?php foreach ($slots_img as [$campo, $label, $obrigatorio]):
                $thumb = $produto[$campo] ?? '';
            ?>
            <div class="form-group">
                <label>
                    <?= $label ?>
                    <?= $obrigatorio
                        ? '<span style="color:var(--danger);">*</span>'
                        : '<small style="color:var(--text-secondary);">(opcional)</small>' ?>
                </label>
                <?php if (!empty($thumb)): ?>
                    <div style="margin-bottom: 10px;">
                        <img src="<?= htmlspecialchars($thumb) ?>"
                             style="width:120px; height:120px; object-fit:cover; border-radius:8px; border:1px solid var(--surface-border);"
                             alt="Preview">
                        <small style="display:inline-flex; align-items:center; gap:5px; color:var(--text-secondary); margin-top:4px; font-size:0.75rem;">
                            <svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                                <rect x="3" y="3" width="18" height="18" rx="2" ry="2"/>
                                <circle cx="8.5" cy="8.5" r="1.5"/>
                                <polyline points="21 15 16 10 5 21"/>
                            </svg>
                            <?= htmlspecialchars($thumb) ?>
                        </small>
                    </div>
                <?php endif; ?>
                <input type="file" name="<?= $campo ?>" class="form-control"
                       accept="image/jpeg,image/png,image/gif,image/webp"
                       style="padding:10px;">
                <small style="color:var(--text-secondary); font-size:0.8rem;">
                    <?= !empty($thumb) ? 'Deixe em branco para manter a imagem atual.' : 'Nenhuma imagem cadastrada.' ?>
                </small>
            </div>
            <?php endforeach; ?>

            <button type="submit" class="btn btn-block">Salvar Alterações</button>
            <a href="admin_produtos.php" class="btn btn-secondary btn-block" style="margin-top: 15px;">← Cancelar</a>
        </form>
    </div>

    <?php include 'includes/rodape.php'; ?>

    <script>
        // Atualiza total de estoque e destaca campos sem estoque em tempo real
        const inputs = document.querySelectorAll('.estoque-input');
        const totalEl = document.getElementById('total-estoque');

        function atualizarTotal() {
            let total = 0;
            inputs.forEach(inp => {
                const val = parseInt(inp.value) || 0;
                total += val;
                inp.closest('.estoque-item').classList.toggle('sem-estoque', val <= 0);
            });
            totalEl.textContent = total;
        }

        inputs.forEach(inp => inp.addEventListener('input', atualizarTotal));
    </script>
</body>
</html>
