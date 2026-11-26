<?php
session_start();

if (!isset($_SESSION["usuario"])) {
    header("Location: login.php");
    exit();
}

require_once 'includes/conexao.php';

// --- Dados do usuario logado ---
$usuario_id = $_SESSION['usuario_id'] ?? 0;
$is_admin   = $_SESSION['is_admin']   ?? 0;

$stmt = $conn->prepare("SELECT nome, email, is_admin, created_at FROM usuarios WHERE id = ?");
$stmt->bind_param("i", $usuario_id);
$stmt->execute();
$result = $stmt->get_result();
$usuario = $result->fetch_assoc();
$stmt->close();

$nome_usuario  = $usuario['nome']  ?? ($_SESSION["usuario"] ?? '');
$email_usuario = $usuario['email'] ?? '-';
$tipo_conta    = ($usuario['is_admin'] ?? $is_admin) == 1 ? 'Administrador' : 'Cliente';
$membro_desde  = isset($usuario['created_at'])
    ? date('d/m/Y', strtotime($usuario['created_at']))
    : '-';
$inicial = strtoupper(mb_substr($nome_usuario, 0, 1, 'UTF-8'));

// --- Contagem de produtos ---
$total_produtos = 0;
$res_prod = $conn->query("SELECT COUNT(*) as total FROM produtos");
if ($res_prod) {
    $row_prod = $res_prod->fetch_assoc();
    $total_produtos = $row_prod['total'] ?? 0;
}

// --- Pedidos ---
$pedidos = [];
$total_pedidos = 0;
$tabela_check  = $conn->query("SHOW TABLES LIKE 'pedidos'");
$tabela_existe = ($tabela_check && $tabela_check->num_rows > 0);

if ($tabela_existe) {
    if ($is_admin == 1) {
        $stmt_ped = $conn->prepare(
            "SELECT p.*, u.nome AS cliente_nome 
               FROM pedidos p 
          LEFT JOIN usuarios u ON u.id = p.usuario_id 
           ORDER BY p.created_at DESC"
        );
    } else {
        $stmt_ped = $conn->prepare("SELECT * FROM pedidos WHERE usuario_id = ? ORDER BY created_at DESC");
        $stmt_ped->bind_param("i", $usuario_id);
    }
    $stmt_ped->execute();
    $res_ped = $stmt_ped->get_result();
    while ($row = $res_ped->fetch_assoc()) { $pedidos[] = $row; }
    $stmt_ped->close();
    $total_pedidos = count($pedidos);
}

function statusColor(string $s): string {
    return match(strtolower($s)) {
        'pago', 'entregue', 'concluido' => '#2ecc71',
        'pendente'                      => '#f39c12',
        'cancelado', 'expirado'         => '#e74c3c',
        'enviado', 'em transporte'      => '#3498db',
        default                         => '#95a5a6',
    };
}
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Painel do Usuario &mdash; Sereia Boutique</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Dancing+Script:wght@600;700&family=Inter:wght@300;400;500;600;700&family=Outfit:wght@400;600;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="style.css">
</head>
<body class="db-body">

<?php include 'includes/cabecalho.php'; ?>

<main class="db-page">
    <div class="db-wrapper">

        <!-- CARD DE PERFIL -->
        <div class="db-profile-card">
            <div class="db-avatar"><?= htmlspecialchars($inicial) ?></div>
            <div class="db-profile-info">
                <div class="db-profile-top">
                    <h1 class="db-profile-name"><?= htmlspecialchars($nome_usuario) ?></h1>
                    <?php if ($is_admin == 1): ?>
                        <span class="db-badge-admin">Administrador</span>
                    <?php endif; ?>
                </div>
                <p class="db-profile-email"><?= htmlspecialchars($email_usuario) ?></p>
                <p class="db-profile-since">Membro desde <?= $membro_desde ?></p>
            </div>
        </div>

        <!-- GRID DUAS COLUNAS -->
        <div class="db-grid">

            <!-- SIDEBAR ESQUERDA -->
            <aside class="db-sidebar">

                <div class="db-stat-card">
                    <span class="db-stat-number"><?= $total_pedidos ?></span>
                    <span class="db-stat-label"><?= $is_admin == 1 ? 'Pedidos no Sistema' : 'Pedido(s)' ?></span>
                </div>

                <div class="db-stat-card db-stat-card--orange">
                    <span class="db-stat-number"><?= $total_produtos ?></span>
                    <span class="db-stat-label">Produtos no Catalogo</span>
                </div>

                <div class="db-quicklinks-card">
                    <span class="db-ql-heading">Menu Rapido</span>
                    <ul class="db-quicklinks">
                        <li>
                            <a href="index.php#produtos" class="db-ql-item">
                                <span class="db-ql-icon-wrap">
                                    <svg class="db-ql-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M3 9l9-7 9 7v11a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2z"/><polyline points="9 22 9 12 15 12 15 22"/></svg>
                                </span>
                                <span class="db-ql-text">Ver Catalogo</span>
                                <span class="db-ql-arrow">&#8594;</span>
                            </a>
                        </li>
                        <?php if ($is_admin == 1): ?>
                        <li>
                            <a href="admin_produtos.php" class="db-ql-item">
                                <span class="db-ql-icon-wrap">
                                    <svg class="db-ql-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M12 20h9"/><path d="M16.5 3.5a2.121 2.121 0 0 1 3 3L7 19l-4 1 1-4L16.5 3.5z"/></svg>
                                </span>
                                <span class="db-ql-text">Painel de Produtos</span>
                                <span class="db-ql-arrow">&#8594;</span>
                            </a>
                        </li>
                        <?php endif; ?>
                        <li>
                            <a href="carrinho.php" class="db-ql-item">
                                <span class="db-ql-icon-wrap">
                                    <svg class="db-ql-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="9" cy="21" r="1"/><circle cx="20" cy="21" r="1"/><path d="M1 1h4l2.68 13.39a2 2 0 0 0 2 1.61h9.72a2 2 0 0 0 2-1.61L23 6H6"/></svg>
                                </span>
                                <span class="db-ql-text">Meu Carrinho</span>
                                <span class="db-ql-arrow">&#8594;</span>
                            </a>
                        </li>
                        <li>
                            <a href="logout.php" class="db-ql-item db-ql-item--danger">
                                <span class="db-ql-icon-wrap">
                                    <svg class="db-ql-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4"/><polyline points="16 17 21 12 16 7"/><line x1="21" y1="12" x2="9" y2="12"/></svg>
                                </span>
                                <span class="db-ql-text">Sair da Conta</span>
                                <span class="db-ql-arrow">&#8594;</span>
                            </a>
                        </li>
                    </ul>
                </div>

            </aside>

            <!-- CONTEUDO PRINCIPAL -->
            <section class="db-main">

                <!-- Card Meus Dados -->
                <div class="db-card">
                    <h2 class="db-card-title">Informacoes da Conta</h2>
                    <div class="db-data-grid">
                        <div class="db-data-item">
                            <span class="db-data-label">NOME COMPLETO</span>
                            <span class="db-data-value"><?= htmlspecialchars($nome_usuario) ?></span>
                        </div>
                        <div class="db-data-item">
                            <span class="db-data-label">E-MAIL</span>
                            <span class="db-data-value"><?= htmlspecialchars($email_usuario) ?></span>
                        </div>
                        <div class="db-data-item">
                            <span class="db-data-label">TIPO DE CONTA</span>
                            <span class="db-data-value">
                                <span class="db-badge-tipo <?= $is_admin == 1 ? 'db-badge-tipo--admin' : '' ?>">
                                    <?= $tipo_conta ?>
                                </span>
                            </span>
                        </div>
                        <div class="db-data-item">
                            <span class="db-data-label">MEMBRO DESDE</span>
                            <span class="db-data-value db-data-value--strong"><?= $membro_desde ?></span>
                        </div>
                    </div>
                </div>

                <!-- Card Pedidos -->
                <div class="db-card">
                    <h2 class="db-card-title">
                        <?= $is_admin == 1 ? 'Todos os Pedidos do Sistema' : 'Meus Pedidos' ?>
                    </h2>

                    <?php if (!$tabela_existe): ?>
                        <div class="db-empty">
                            <div class="db-empty-icon">
                                <svg width="38" height="38" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round">
                                    <ellipse cx="12" cy="5" rx="9" ry="3"/>
                                    <path d="M21 12c0 1.66-4 3-9 3s-9-1.34-9-3"/>
                                    <path d="M3 5v14c0 1.66 4 3 9 3s9-1.34 9-3V5"/>
                                </svg>
                            </div>
                            <p>A tabela de pedidos ainda não foi criada no banco de dados.</p>
                        </div>
                    <?php elseif (empty($pedidos)): ?>
                        <div class="db-empty">
                            <div class="db-empty-icon">
                                <svg width="38" height="38" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round">
                                    <path d="M21 16V8a2 2 0 0 0-1-1.73l-7-4a2 2 0 0 0-2 0l-7 4A2 2 0 0 0 3 8v8a2 2 0 0 0 1 1.73l7 4a2 2 0 0 0 2 0l7-4A2 2 0 0 0 21 16z"/>
                                    <polyline points="3.27 6.96 12 12.01 20.73 6.96"/>
                                    <line x1="12" y1="22.08" x2="12" y2="12"/>
                                </svg>
                            </div>
                            <p><?= $is_admin == 1 ? 'Nenhum pedido registrado no sistema ainda.' : 'Você ainda não realizou nenhum pedido.' ?></p>
                            <?php if ($is_admin != 1): ?>
                                <a href="index.php#produtos" class="db-btn-primary">Ver Catálogo</a>
                            <?php endif; ?>
                        </div>
                    <?php else: ?>
                        <div class="db-table-wrap">
                            <table class="db-table">
                                <thead>
                                    <tr>
                                        <th>PEDIDO</th>
                                        <?php if ($is_admin == 1): ?><th>CLIENTE</th><?php endif; ?>
                                        <th>DATA</th>
                                        <th>STATUS</th>
                                        <th>TOTAL</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($pedidos as $p): ?>
                                    <tr>
                                        <td><strong>#<?= htmlspecialchars($p['id']) ?></strong></td>
                                        <?php if ($is_admin == 1): ?>
                                            <td><?= htmlspecialchars($p['cliente_nome'] ?? ('Cliente #' . ($p['usuario_id'] ?? '-'))) ?></td>
                                        <?php endif; ?>
                                        <?php $data_ped = $p['created_at'] ?? $p['data'] ?? null; ?>
                                        <td><?= $data_ped ? date('d/m/Y H:i', strtotime($data_ped)) : '-' ?></td>
                                        <td>
                                            <?php $st = htmlspecialchars($p['status'] ?? 'Pendente'); ?>
                                            <span class="db-dot" style="background:<?= statusColor($st) ?>"></span><?= $st ?>
                                        </td>
                                        <td class="db-td-valor">R$ <?= number_format($p['total'] ?? 0, 2, ',', '.') ?></td>
                                    </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    <?php endif; ?>
                </div>

                <!-- Card Painel Administrativo (somente admin) -->
                <?php if ($is_admin == 1): ?>
                <div class="db-card db-card--admin">
                    <div class="db-admin-header">
                        <h2 class="db-card-title db-card-title--admin">Painel Administrativo</h2>
                        <span class="db-admin-badge"><?= $total_produtos ?> produto<?= $total_produtos != 1 ? 's' : '' ?></span>
                    </div>
                    <p class="db-admin-desc">Gerencie os produtos, estoque e catalogo da loja.</p>

                    <div class="db-admin-links">
                        <a href="admin_produtos.php" class="db-admin-link">
                            <div class="db-admin-link-left">
                                <span class="db-admin-link-icon">
                                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" width="18" height="18"><path d="M9 5H7a2 2 0 0 0-2 2v12a2 2 0 0 0 2 2h10a2 2 0 0 0 2-2V7a2 2 0 0 0-2-2h-2"/><rect x="9" y="3" width="6" height="4" rx="1"/><line x1="9" y1="12" x2="15" y2="12"/><line x1="9" y1="16" x2="13" y2="16"/></svg>
                                </span>
                                <div>
                                    <strong>Gerenciar Produtos</strong>
                                    <small>Ver, editar e excluir produtos do catalogo</small>
                                </div>
                            </div>
                            <span class="db-admin-link-arrow">&#8594;</span>
                        </a>

                        <a href="admin_adicionar_produto.php" class="db-admin-link db-admin-link--highlight">
                            <div class="db-admin-link-left">
                                <span class="db-admin-link-icon">
                                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" width="18" height="18"><line x1="12" y1="5" x2="12" y2="19"/><line x1="5" y1="12" x2="19" y2="12"/></svg>
                                </span>
                                <div>
                                    <strong>Adicionar Produto</strong>
                                    <small>Criar um novo produto no catalogo</small>
                                </div>
                            </div>
                            <span class="db-admin-link-arrow">&#8594;</span>
                        </a>

                        <a href="admin_pedidos.php" class="db-admin-link">
                            <div class="db-admin-link-left">
                                <span class="db-admin-link-icon">
                                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" width="18" height="18"><path d="M9 5H7a2 2 0 0 0-2 2v12a2 2 0 0 0 2 2h10a2 2 0 0 0 2-2V7a2 2 0 0 0-2-2h-2"/><rect x="9" y="3" width="6" height="4" rx="1"/><line x1="9" y1="12" x2="15" y2="12"/><line x1="9" y1="16" x2="13" y2="16"/></svg>
                                </span>
                                <div>
                                    <strong>Pedidos dos Clientes</strong>
                                    <small>Ver e gerenciar todos os pedidos</small>
                                </div>
                            </div>
                            <span class="db-admin-link-arrow">&#8594;</span>
                        </a>

                        <a href="index.php" class="db-admin-link">
                            <div class="db-admin-link-left">
                                <span class="db-admin-link-icon">
                                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" width="18" height="18"><path d="M3 9l9-7 9 7v11a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2z"/><polyline points="9 22 9 12 15 12 15 22"/></svg>
                                </span>
                                <div>
                                    <strong>Ver Vitrine Publica</strong>
                                    <small>Como os clientes veem o catalogo</small>
                                </div>
                            </div>
                            <span class="db-admin-link-arrow">&#8594;</span>
                        </a>
                    </div>
                </div>
                <?php endif; ?>

            </section>
        </div><!-- /.db-grid -->

    </div><!-- /.db-wrapper -->
</main>

<?php include 'includes/rodape.php'; ?>
</body>
</html>
