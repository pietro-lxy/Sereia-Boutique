<?php
session_start();
require_once 'includes/functions.php';
requireAdmin();
require_once 'includes/conexao.php';
require_once 'includes/estoque.php';

$mensagem        = '';
$classe_mensagem = '';
$tamanhos_letras   = ESTOQUE_TAMANHOS_LETRAS;
$tamanhos_numerico = ESTOQUE_TAMANHOS_NUMERICO;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $titulo      = trim($_POST['titulo']      ?? '');
    $descricao   = trim($_POST['descricao']   ?? '');
    $preco       = floatval(str_replace(',', '.', $_POST['preco'] ?? '0'));
    $tipo_tamanho = in_array($_POST['tipo_tamanho'] ?? '', ['letras', 'numerico'])
                    ? $_POST['tipo_tamanho']
                    : 'letras';
    $tamanhos_lista = getTamanhosPorTipo($tipo_tamanho);

    // Coleta quantidades por tamanho conforme o tipo escolhido
    $estoque = [];
    foreach ($tamanhos_lista as $tam) {
        $qty = intval($_POST['estoque_' . $tam] ?? 0);
        $estoque[$tam] = max(0, $qty);
    }

    // Tamanho principal = maior estoque ou primeiro tamanho como fallback
    $tamanho_principal = $tamanhos_lista[2] ?? $tamanhos_lista[0]; // M ou 38
    $max_qty = -1;
    foreach ($estoque as $tam => $qty) {
        if ($qty > $max_qty) { $max_qty = $qty; $tamanho_principal = $tam; }
    }

    if (empty($titulo) || empty($descricao) || $preco <= 0) {
        $mensagem        = 'Preencha todos os campos obrigatórios corretamente.';
        $classe_mensagem = 'alert-danger';
    } else {
        // Produto_id = 0 → imagens vão para uploads/produtos/novo/ temporariamente
        $imagem1 = processarImagem('imagem',  0);
        $imagem2 = processarImagem('imagem2', 0);
        $imagem3 = processarImagem('imagem3', 0);
        $imagem4 = processarImagem('imagem4', 0);

        if ($imagem1 === null) {
            $mensagem        = 'A imagem principal é obrigatória. Formatos aceitos: JPG, PNG, GIF, WEBP.';
            $classe_mensagem = 'alert-danger';
        } else {
            // Insere o produto para obter o ID real
            $stmt = $conn->prepare(
                "INSERT INTO produtos (titulo, descricao, preco, tamanho, tipo_tamanho, imagem, imagem2, imagem3, imagem4)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)"
            );
            $stmt->bind_param("ssdssssss", $titulo, $descricao, $preco, $tamanho_principal, $tipo_tamanho, $imagem1, $imagem2, $imagem3, $imagem4);

            if ($stmt->execute()) {
                $produto_id = $conn->insert_id;

                // Move a pasta "novo" para o ID real do produto
                $caminhos_atualizados = moverPastaParaId($produto_id, [$imagem1, $imagem2, $imagem3, $imagem4]);
                [$img1, $img2, $img3, $img4] = $caminhos_atualizados;

                // Atualiza os caminhos definitivos no banco
                $stmt_upd = $conn->prepare(
                    "UPDATE produtos SET imagem = ?, imagem2 = ?, imagem3 = ?, imagem4 = ? WHERE id = ?"
                );
                $stmt_upd->bind_param("ssssi", $img1, $img2, $img3, $img4, $produto_id);
                $stmt_upd->execute();
                $stmt_upd->close();

                // Insere/atualiza estoque por tamanho
                $stmt_est = $conn->prepare(
                    "INSERT INTO estoque_tamanhos (produto_id, tamanho, quantidade)
                     VALUES (?, ?, ?)
                     ON DUPLICATE KEY UPDATE quantidade = VALUES(quantidade)"
                );
                foreach ($estoque as $tam => $qty) {
                    $stmt_est->bind_param("isi", $produto_id, $tam, $qty);
                    $stmt_est->execute();
                }
                $stmt_est->close();

                $mensagem        = "Produto cadastrado com sucesso! (ID: #{$produto_id})";
                $classe_mensagem = 'alert-success';
            } else {
                // Falha no INSERT: remove os arquivos já enviados para a pasta temporária
                foreach ([$imagem1, $imagem2, $imagem3, $imagem4] as $img) {
                    if (!empty($img) && file_exists($img)) @unlink($img);
                }
                @rmdir(UPLOAD_BASE . 'novo/');
                $mensagem        = 'Erro ao salvar no banco de dados.';
                $classe_mensagem = 'alert-danger';
            }
            $stmt->close();
        }
    }
}
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Adicionar Produto - Admin | Sereia Boutique</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Dancing+Script:wght@600;700&family=Inter:wght@300;400;500;600&family=Outfit:wght@400;600;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="style.css">
    <style>
        .tipo-tamanho-selector {
            display: flex;
            gap: 16px;
            margin-bottom: 16px;
        }
        .tipo-tamanho-selector label {
            display: flex;
            align-items: center;
            gap: 8px;
            cursor: pointer;
            font-weight: 600;
            font-size: 0.9rem;
            padding: 10px 20px;
            border-radius: 10px;
            border: 2px solid var(--surface-border);
            background: var(--surface);
            transition: all 0.2s;
            user-select: none;
        }
        .tipo-tamanho-selector input[type="radio"] {
            accent-color: var(--primary-dark, #58a2a3);
            width: 16px;
            height: 16px;
        }
        .tipo-tamanho-selector label:has(input:checked) {
            border-color: var(--primary-dark, #58a2a3);
            background: rgba(88, 162, 163, 0.1);
            color: var(--primary-dark, #58a2a3);
        }
        .estoque-grid {
            display: grid;
            grid-template-columns: repeat(5, 1fr);
            gap: 12px;
            margin-top: 8px;
        }
        .estoque-grid-numerico {
            grid-template-columns: repeat(4, 1fr);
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
        .estoque-item input[type="number"]::-webkit-inner-spin-button,
        .estoque-item input[type="number"]::-webkit-outer-spin-button {
            opacity: 1;
        }
        .estoque-section-label {
            font-size: 0.85rem;
            color: var(--text-secondary);
            margin-bottom: 4px;
            display: block;
        }
        .estoque-panel { display: none; }
        .estoque-panel.ativo { display: block; }
        @media (max-width: 480px) {
            .estoque-grid { grid-template-columns: repeat(3, 1fr); }
            .estoque-grid-numerico { grid-template-columns: repeat(3, 1fr); }
        }
    </style>
</head>
<body>
    <?php include 'includes/cabecalho.php'; ?>

    <div class="form-container glass">
        <h2>Cadastrar Novo Produto</h2>

        <?php if (!empty($mensagem)): ?>
            <div class="alert <?= $classe_mensagem ?>" role="alert"><?= htmlspecialchars($mensagem) ?></div>
        <?php endif; ?>

        <form method="POST" enctype="multipart/form-data" id="form-add-produto">
            <div class="form-group">
                <label for="titulo">Título do Produto</label>
                <input type="text" id="titulo" name="titulo" class="form-control"
                       placeholder="Ex: Vestido Sereia Noturno" required
                       value="<?= htmlspecialchars($_POST['titulo'] ?? '') ?>">
            </div>

            <div class="form-group">
                <label for="descricao">Descrição</label>
                <textarea id="descricao" name="descricao" class="form-control"
                          placeholder="Detalhes do produto..." required><?= htmlspecialchars($_POST['descricao'] ?? '') ?></textarea>
            </div>

            <div class="form-group">
                <label for="preco">Preço (R$)</label>
                <input type="text" id="preco" name="preco" class="form-control"
                       placeholder="Ex: 199,99" required
                       value="<?= htmlspecialchars($_POST['preco'] ?? '') ?>">
            </div>

            <!-- TIPO DE TAMANHO -->
            <div class="form-group">
                <label>Tipo de Tamanho</label>
                <div class="tipo-tamanho-selector">
                    <label>
                        <input type="radio" name="tipo_tamanho" value="letras"
                               <?= (($_POST['tipo_tamanho'] ?? 'letras') === 'letras') ? 'checked' : '' ?>
                               onchange="alternarTipoTamanho(this.value)">
                        🔤 PP / P / M / G / GG
                    </label>
                    <label>
                        <input type="radio" name="tipo_tamanho" value="numerico"
                               <?= (($_POST['tipo_tamanho'] ?? '') === 'numerico') ? 'checked' : '' ?>
                               onchange="alternarTipoTamanho(this.value)">
                        🔢 Numérico (34–46)
                    </label>
                </div>
            </div>

            <!-- ESTOQUE — LETRAS -->
            <div class="form-group estoque-panel <?= (($_POST['tipo_tamanho'] ?? 'letras') === 'letras') ? 'ativo' : '' ?>" id="painel-letras">
                <label>Estoque por Tamanho (PP / P / M / G / GG)</label>
                <span class="estoque-section-label">Informe a quantidade disponível em cada tamanho (0 = indisponível)</span>
                <div class="estoque-grid">
                    <?php foreach ($tamanhos_letras as $tam): ?>
                    <div class="estoque-item">
                        <label for="estoque_<?= $tam ?>"><?= $tam ?></label>
                        <input type="number" id="estoque_<?= $tam ?>"
                               name="estoque_<?= $tam ?>"
                               class="form-control"
                               min="0" max="9999" step="1"
                               value="<?= intval($_POST['estoque_' . $tam] ?? 0) ?>">
                    </div>
                    <?php endforeach; ?>
                </div>
            </div>

            <!-- ESTOQUE — NUMÉRICO -->
            <div class="form-group estoque-panel <?= (($_POST['tipo_tamanho'] ?? '') === 'numerico') ? 'ativo' : '' ?>" id="painel-numerico">
                <label>Estoque por Tamanho Numérico</label>
                <span class="estoque-section-label">Informe a quantidade disponível em cada numeração (0 = indisponível)</span>
                <div class="estoque-grid estoque-grid-numerico">
                    <?php foreach ($tamanhos_numerico as $tam): ?>
                    <div class="estoque-item">
                        <label for="estoque_<?= $tam ?>"><?= $tam ?></label>
                        <input type="number" id="estoque_<?= $tam ?>"
                               name="estoque_<?= $tam ?>"
                               class="form-control"
                               min="0" max="9999" step="1"
                               value="<?= intval($_POST['estoque_' . $tam] ?? 0) ?>">
                    </div>
                    <?php endforeach; ?>
                </div>
            </div>

            <?php
            $slots_img = [
                ['imagem',  'Foto Principal', true],
                ['imagem2', 'Foto Adicional 2', false],
                ['imagem3', 'Foto Adicional 3', false],
                ['imagem4', 'Foto Adicional 4', false],
            ];
            foreach ($slots_img as [$campo, $label, $obrigatorio]):
            ?>
            <div class="form-group">
                <label for="<?= $campo ?>">
                    <?= $label ?>
                    <?= $obrigatorio
                        ? '<span style="color:var(--danger);">*</span>'
                        : '<small style="color:var(--text-secondary);">(opcional)</small>' ?>
                </label>
                <input type="file" id="<?= $campo ?>" name="<?= $campo ?>" class="form-control"
                       accept="image/jpeg,image/png,image/gif,image/webp"
                       style="padding: 10px;"
                       <?= $obrigatorio ? 'required' : '' ?>>
            </div>
            <?php endforeach; ?>

            <button type="submit" class="btn btn-block">Salvar Produto</button>
            <a href="admin_produtos.php" class="btn btn-secondary btn-block" style="margin-top: 15px;">← Voltar ao Painel</a>
        </form>
    </div>

    <?php include 'includes/rodape.php'; ?>
<script>
function alternarTipoTamanho(tipo) {
    document.querySelectorAll('.estoque-panel').forEach(el => el.classList.remove('ativo'));
    document.getElementById('painel-' + tipo).classList.add('ativo');

    // Zera inputs do painel inativo para não enviar lixo
    const inativo = tipo === 'letras' ? 'painel-numerico' : 'painel-letras';
    document.querySelectorAll('#' + inativo + ' input[type="number"]').forEach(inp => inp.value = 0);
}
</script>
</body>
</html>
