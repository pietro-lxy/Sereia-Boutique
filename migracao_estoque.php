<?php
/**
 * migracao_estoque.php
 * ─────────────────────────────────────────────────────────────
 * Script de migração para adicionar gerenciamento de estoque
 * por tamanho ao banco de dados existente.
 *
 * Execute UMA ÚNICA VEZ após atualizar os arquivos PHP.
 * Após executar, DELETE ou renomeie este arquivo por segurança.
 * ─────────────────────────────────────────────────────────────
 */

require_once __DIR__ . '/includes/env.php';

// Em produção: bloquear completamente (já foi executado na configuração inicial)
if (env('APP_ENV') === 'production') {
    http_response_code(410);
    die('Este script de migração não está disponível em produção.');
}

session_start();
require_once 'includes/functions.php';
requireAdmin();
require_once 'includes/conexao.php';

$erros  = [];
$avisos = [];
$passos = [];

// 1. Verifica/altera coluna tamanho na tabela produtos (VARCHAR em vez de ENUM)
$r = $conn->query("SHOW COLUMNS FROM produtos LIKE 'tamanho'");
if ($r && $row = $r->fetch_assoc()) {
    if (strpos($row['Type'], 'enum') !== false) {
        if ($conn->query("ALTER TABLE produtos MODIFY COLUMN tamanho VARCHAR(5) NOT NULL DEFAULT 'M'")) {
            $passos[] = '✅ Coluna <code>produtos.tamanho</code> alterada de ENUM para VARCHAR(5).';
        } else {
            $erros[] = '❌ Falha ao alterar coluna tamanho: ' . $conn->error;
        }
    } else {
        $avisos[] = 'ℹ️ Coluna <code>produtos.tamanho</code> já é VARCHAR. Nenhuma alteração necessária.';
    }
} else {
    $erros[] = '❌ Coluna <code>tamanho</code> não encontrada na tabela produtos.';
}

// 2. Cria tabela estoque_tamanhos se não existir
$tabela_check = $conn->query("SHOW TABLES LIKE 'estoque_tamanhos'");
if ($tabela_check && $tabela_check->num_rows === 0) {
    $sql_create = "
        CREATE TABLE estoque_tamanhos (
            id          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            produto_id  INT UNSIGNED NOT NULL,
            tamanho     ENUM('PP','P','M','G','GG') NOT NULL,
            quantidade  INT UNSIGNED NOT NULL DEFAULT 0,
            UNIQUE KEY uk_produto_tamanho (produto_id, tamanho),
            CONSTRAINT fk_estoque_produto
                FOREIGN KEY (produto_id) REFERENCES produtos(id)
                ON DELETE CASCADE ON UPDATE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
    ";
    if ($conn->query($sql_create)) {
        $passos[] = '✅ Tabela <code>estoque_tamanhos</code> criada com sucesso.';
    } else {
        $erros[] = '❌ Falha ao criar tabela estoque_tamanhos: ' . $conn->error;
    }
} else {
    $avisos[] = 'ℹ️ Tabela <code>estoque_tamanhos</code> já existe. Nenhuma alteração necessária.';
}

// 3. Para cada produto existente, cria registros de estoque zerados (se ainda não existirem)
$tamanhos_lista = ['PP', 'P', 'M', 'G', 'GG'];
$res_prods = $conn->query("SELECT id FROM produtos");
$total_inseridos = 0;

if ($res_prods) {
    $stmt_ins = $conn->prepare(
        "INSERT IGNORE INTO estoque_tamanhos (produto_id, tamanho, quantidade) VALUES (?, ?, 0)"
    );
    while ($prod = $res_prods->fetch_assoc()) {
        foreach ($tamanhos_lista as $tam) {
            $stmt_ins->bind_param("is", $prod['id'], $tam);
            $stmt_ins->execute();
            $total_inseridos += $stmt_ins->affected_rows;
        }
    }
    $stmt_ins->close();
    if ($total_inseridos > 0) {
        $passos[] = "✅ {$total_inseridos} linha(s) de estoque inicializadas com quantidade = 0 para produtos existentes.";
    } else {
        $avisos[] = 'ℹ️ Nenhum novo registro de estoque precisou ser criado (já existiam).';
    }
}
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Migração de Estoque | Sereia Boutique</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Dancing+Script:wght@600;700&family=Inter:wght@300;400;500;600&family=Outfit:wght@400;600;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="style.css">
</head>
<body>
    <?php include 'includes/cabecalho.php'; ?>

    <div class="form-container glass" style="max-width: 700px;">
        <h2>🔧 Migração de Estoque por Tamanho</h2>
        <p style="color:var(--text-secondary); margin-bottom: 24px;">
            Este script atualiza o banco de dados para suportar o novo gerenciamento de estoque por tamanho.
        </p>

        <?php if (!empty($erros)): ?>
            <div class="alert alert-danger" style="margin-bottom: 16px;">
                <strong>Erros encontrados:</strong>
                <ul style="margin: 8px 0 0 16px;">
                    <?php foreach ($erros as $e): ?>
                        <li><?= $e ?></li>
                    <?php endforeach; ?>
                </ul>
            </div>
        <?php endif; ?>

        <?php if (!empty($avisos)): ?>
            <div class="alert" style="background: rgba(59,130,246,0.1); border-color: rgba(59,130,246,0.3); color: #60a5fa; margin-bottom: 16px;">
                <strong>Avisos:</strong>
                <ul style="margin: 8px 0 0 16px;">
                    <?php foreach ($avisos as $a): ?>
                        <li><?= $a ?></li>
                    <?php endforeach; ?>
                </ul>
            </div>
        <?php endif; ?>

        <?php if (!empty($passos)): ?>
            <div class="alert alert-success" style="margin-bottom: 16px;">
                <strong>Ações executadas:</strong>
                <ul style="margin: 8px 0 0 16px;">
                    <?php foreach ($passos as $p): ?>
                        <li><?= $p ?></li>
                    <?php endforeach; ?>
                </ul>
            </div>
        <?php endif; ?>

        <?php if (empty($erros)): ?>
        <div style="padding: 16px; background: rgba(46,204,113,0.08); border-radius: 10px; border: 1px solid rgba(46,204,113,0.25); margin-bottom: 20px;">
            <p style="color: #2ecc71; font-weight: 600; margin: 0;">
                ✅ Migração concluída com sucesso!
            </p>
            <p style="color: var(--text-secondary); font-size: 0.87rem; margin: 8px 0 0;">
                Agora você pode editar cada produto para definir as quantidades por tamanho.
                <strong>Por segurança, exclua ou renomeie este arquivo após a migração.</strong>
            </p>
        </div>
        <?php endif; ?>

        <div style="display: flex; gap: 12px; flex-wrap: wrap;">
            <a href="admin_produtos.php" class="btn">Ir para Gerenciar Produtos</a>
            <a href="dashboard.php" class="btn btn-secondary">← Voltar ao Dashboard</a>
        </div>
    </div>

    <?php include 'includes/rodape.php'; ?>
</body>
</html>
