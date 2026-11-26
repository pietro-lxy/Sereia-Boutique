<?php
session_start();
require_once 'includes/functions.php';
requireAdmin();
require_once 'includes/conexao.php';

// ── Atualização de status via POST ──────────────────────────────────────────
$msg_sucesso = '';
$msg_erro    = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['pedido_id'], $_POST['novo_status'])) {
    $pedido_id  = (int) $_POST['pedido_id'];
    $novo_status = $_POST['novo_status'];
    $status_ok   = ['pendente', 'pago', 'cancelado', 'expirado'];

    if ($pedido_id > 0 && in_array($novo_status, $status_ok, true)) {
        $upd = $conn->prepare("UPDATE pedidos SET status = ? WHERE id = ?");
        $upd->bind_param("si", $novo_status, $pedido_id);
        if ($upd->execute()) {
            $msg_sucesso = "Status do pedido #{$pedido_id} atualizado para <strong>" . htmlspecialchars($novo_status) . "</strong>.";
        } else {
            $msg_erro = "Falha ao atualizar o pedido #{$pedido_id}.";
        }
        $upd->close();
    }
}

// ── Filtros ─────────────────────────────────────────────────────────────────
$filtro_status = $_GET['status'] ?? 'todos';
$filtro_busca  = trim($_GET['q'] ?? '');
$status_validos = ['pendente', 'pago', 'cancelado', 'expirado'];

// ── Contagens por status ─────────────────────────────────────────────────────
$contagens = ['todos' => 0];
foreach ($status_validos as $s) $contagens[$s] = 0;

$res_cont = $conn->query(
    "SELECT status, COUNT(*) as n FROM pedidos GROUP BY status"
);
if ($res_cont) {
    while ($row = $res_cont->fetch_assoc()) {
        $k = $row['status'];
        $contagens[$k] = (int) $row['n'];
        $contagens['todos'] += (int) $row['n'];
    }
}

// ── Query principal ──────────────────────────────────────────────────────────
$where_parts = [];
$bind_types  = '';
$bind_values = [];

if ($filtro_status !== 'todos' && in_array($filtro_status, $status_validos, true)) {
    $where_parts[] = "p.status = ?";
    $bind_types   .= 's';
    $bind_values[] = $filtro_status;
}

if ($filtro_busca !== '') {
    $where_parts[] = "(u.nome LIKE ? OR u.email LIKE ? OR CAST(p.id AS CHAR) LIKE ?)";
    $bind_types   .= 'sss';
    $like = '%' . $filtro_busca . '%';
    $bind_values[] = $like;
    $bind_values[] = $like;
    $bind_values[] = $like;
}

$where_sql = $where_parts ? ('WHERE ' . implode(' AND ', $where_parts)) : '';

$sql = "SELECT p.id, p.total, p.status, p.created_at, p.expira_em,
               u.nome AS cliente_nome, u.email AS cliente_email
          FROM pedidos p
     LEFT JOIN usuarios u ON u.id = p.usuario_id
        {$where_sql}
        ORDER BY p.created_at DESC";

$stmt = $conn->prepare($sql);
if ($bind_types) {
    $stmt->bind_param($bind_types, ...$bind_values);
}
$stmt->execute();
$pedidos = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
$stmt->close();

// ── Helper: itens de um pedido ───────────────────────────────────────────────
function buscarItensPedido(mysqli $conn, int $pedido_id): array
{
    $s = $conn->prepare(
        "SELECT pi.quantidade, pi.tamanho, pi.preco_unitario,
                pr.titulo, pr.imagem
           FROM pedido_itens pi
      LEFT JOIN produtos pr ON pr.id = pi.produto_id
          WHERE pi.pedido_id = ?"
    );
    $s->bind_param("i", $pedido_id);
    $s->execute();
    $rows = $s->get_result()->fetch_all(MYSQLI_ASSOC);
    $s->close();
    return $rows;
}

function statusLabel(string $s): string {
    return match($s) {
        'pago'      => 'Pago',
        'pendente'  => 'Pendente',
        'cancelado' => 'Cancelado',
        'expirado'  => 'Expirado',
        default     => ucfirst($s),
    };
}
function statusClass(string $s): string {
    return match($s) {
        'pago'      => 'ap-badge--pago',
        'pendente'  => 'ap-badge--pendente',
        'cancelado' => 'ap-badge--cancelado',
        'expirado'  => 'ap-badge--expirado',
        default     => '',
    };
}
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Pedidos dos Clientes — Admin | Sereia Boutique</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Dancing+Script:wght@600;700&family=Inter:wght@300;400;500;600&family=Outfit:wght@400;600;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="style.css">
</head>
<body>
    <?php include 'includes/cabecalho.php'; ?>

    <div class="dashboard-container">

        <!-- Notificações -->
        <?php if ($msg_sucesso): ?>
            <div class="ap-alert ap-alert--success"><?= $msg_sucesso ?></div>
        <?php endif; ?>
        <?php if ($msg_erro): ?>
            <div class="ap-alert ap-alert--danger"><?= htmlspecialchars($msg_erro) ?></div>
        <?php endif; ?>

        <!-- Stats Bar -->
        <div class="admin-stats-bar">
            <div class="admin-stats-item">
                <span class="admin-stats-number"><?= $contagens['todos'] ?></span>
                <span class="admin-stats-label">pedido<?= $contagens['todos'] !== 1 ? 's' : '' ?> no total</span>
            </div>
            <div class="ap-stats-mini">
                <span class="ap-mini-chip ap-mini-chip--pago"><?= $contagens['pago'] ?> pago<?= $contagens['pago'] !== 1 ? 's' : '' ?></span>
                <span class="ap-mini-chip ap-mini-chip--pendente"><?= $contagens['pendente'] ?> pendente<?= $contagens['pendente'] !== 1 ? 's' : '' ?></span>
                <span class="ap-mini-chip ap-mini-chip--cancelado"><?= $contagens['cancelado'] ?> cancelado<?= $contagens['cancelado'] !== 1 ? 's' : '' ?></span>
                <span class="ap-mini-chip ap-mini-chip--expirado"><?= $contagens['expirado'] ?> expirado<?= $contagens['expirado'] !== 1 ? 's' : '' ?></span>
            </div>
        </div>

        <!-- Abas de Filtro -->
        <nav class="ap-tabs" aria-label="Filtrar por status">
            <?php
            $tabs = [
                'todos'     => 'Todos',
                'pendente'  => 'Pendentes',
                'pago'      => 'Pagos',
                'cancelado' => 'Cancelados',
                'expirado'  => 'Expirados',
            ];
            foreach ($tabs as $key => $label):
                $active  = ($filtro_status === $key) ? 'ap-tab--active' : '';
                $href    = '?status=' . urlencode($key) . ($filtro_busca ? '&q=' . urlencode($filtro_busca) : '');
            ?>
            <a href="<?= $href ?>" class="ap-tab <?= $active ?>">
                <?= $label ?>
                <span class="ap-tab-badge"><?= $contagens[$key] ?></span>
            </a>
            <?php endforeach; ?>
        </nav>

        <!-- Busca -->
        <form method="GET" class="admin-search-form" role="search">
            <?php if ($filtro_status !== 'todos'): ?>
                <input type="hidden" name="status" value="<?= htmlspecialchars($filtro_status) ?>">
            <?php endif; ?>
            <div class="admin-search-wrap">
                <svg class="admin-search-icon" width="18" height="18" viewBox="0 0 24 24"
                     fill="none" stroke="currentColor" stroke-width="2"
                     stroke-linecap="round" stroke-linejoin="round">
                    <circle cx="11" cy="11" r="8"/>
                    <line x1="21" y1="21" x2="16.65" y2="16.65"/>
                </svg>
                <input type="search" name="q" class="admin-search-input"
                       placeholder="Buscar por nome, e-mail ou nº do pedido..."
                       value="<?= htmlspecialchars($filtro_busca) ?>"
                       aria-label="Buscar pedido">
                <?php if ($filtro_busca): ?>
                    <a href="?status=<?= urlencode($filtro_status) ?>" class="admin-search-clear" title="Limpar busca">
                        <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round">
                            <line x1="18" y1="6" x2="6" y2="18"/>
                            <line x1="6" y1="6" x2="18" y2="18"/>
                        </svg>
                    </a>
                <?php endif; ?>
            </div>
        </form>

        <!-- Lista de Pedidos -->
        <?php if (empty($pedidos)): ?>
            <div class="empty-state glass" style="margin-top: 32px;">
                <div class="empty-state-icon">
                    <svg width="44" height="44" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round">
                        <path d="M21 16V8a2 2 0 0 0-1-1.73l-7-4a2 2 0 0 0-2 0l-7 4A2 2 0 0 0 3 8v8a2 2 0 0 0 1 1.73l7 4a2 2 0 0 0 2 0l7-4A2 2 0 0 0 21 16z"/>
                        <polyline points="3.27 6.96 12 12.01 20.73 6.96"/>
                        <line x1="12" y1="22.08" x2="12" y2="12"/>
                    </svg>
                </div>
                <h3>Nenhum pedido encontrado</h3>
                <p><?= $filtro_busca ? 'Tente uma busca diferente.' : 'Nenhum pedido nesta categoria ainda.' ?></p>
            </div>
        <?php else: ?>
            <div class="ap-pedidos-list">
                <?php foreach ($pedidos as $p): ?>
                    <?php
                        $pid    = (int) $p['id'];
                        $itens  = buscarItensPedido($conn, $pid);
                        $st     = $p['status'] ?? 'pendente';
                        $data   = $p['created_at'] ? date('d/m/Y \à\s H:i', strtotime($p['created_at'])) : '-';
                        $total  = 'R$ ' . number_format((float)($p['total'] ?? 0), 2, ',', '.');
                    ?>
                    <div class="ap-pedido-card">
                        <!-- Cabeçalho do card -->
                        <div class="ap-pedido-header">
                            <div class="ap-pedido-meta">
                                <span class="ap-pedido-num">#<?= $pid ?></span>
                                <span class="ap-pedido-data"><?= $data ?></span>
                            </div>
                            <span class="ap-badge <?= statusClass($st) ?>"><?= statusLabel($st) ?></span>
                        </div>

                        <!-- Cliente -->
                        <div class="ap-pedido-cliente">
                            <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                                <path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"/>
                                <circle cx="12" cy="7" r="4"/>
                            </svg>
                            <strong><?= htmlspecialchars($p['cliente_nome'] ?? 'Cliente desconhecido') ?></strong>
                            <span class="ap-email"><?= htmlspecialchars($p['cliente_email'] ?? '') ?></span>
                        </div>

                        <!-- Itens do pedido -->
                        <?php if (!empty($itens)): ?>
                        <div class="ap-itens">
                            <?php foreach ($itens as $item): ?>
                                <div class="ap-item-row">
                                    <?php if (!empty($item['imagem'])): ?>
                                        <img src="<?= htmlspecialchars($item['imagem']) ?>"
                                             alt="<?= htmlspecialchars($item['titulo'] ?? '') ?>"
                                             class="ap-item-img">
                                    <?php else: ?>
                                        <div class="ap-item-img ap-item-img--placeholder">
                                            <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5"><rect x="3" y="3" width="18" height="18" rx="2"/><circle cx="8.5" cy="8.5" r="1.5"/><polyline points="21 15 16 10 5 21"/></svg>
                                        </div>
                                    <?php endif; ?>
                                    <div class="ap-item-info">
                                        <span class="ap-item-title"><?= htmlspecialchars($item['titulo'] ?? 'Produto removido') ?></span>
                                        <span class="ap-item-detalhe">Tam: <?= htmlspecialchars($item['tamanho']) ?> &nbsp;·&nbsp; Qtd: <?= (int)$item['quantidade'] ?></span>
                                    </div>
                                    <span class="ap-item-preco">R$ <?= number_format((float)$item['preco_unitario'] * (int)$item['quantidade'], 2, ',', '.') ?></span>
                                </div>
                            <?php endforeach; ?>
                        </div>
                        <?php endif; ?>

                        <!-- Rodapé do card: total + alterar status -->
                        <div class="ap-pedido-footer">
                            <span class="ap-pedido-total">Total: <strong><?= $total ?></strong></span>

                            <form method="POST" class="ap-status-form">
                                <input type="hidden" name="pedido_id" value="<?= $pid ?>">
                                <select name="novo_status" class="ap-status-select">
                                    <?php foreach ($status_validos as $sv): ?>
                                        <option value="<?= $sv ?>" <?= $sv === $st ? 'selected' : '' ?>>
                                            <?= statusLabel($sv) ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                                <button type="submit" class="btn ap-btn-salvar">Salvar</button>
                            </form>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>

    </div>

    <?php include 'includes/rodape.php'; ?>
</body>
</html>
