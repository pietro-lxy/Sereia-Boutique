<?php
/**
 * includes/reserva_carrinho.php
 * ─────────────────────────────────────────────────────────────
 * Reserva temporária de estoque ao adicionar itens ao carrinho.
 *
 * Regras:
 *   - Ao adicionar um item, as unidades ficam reservadas para o usuário por
 *     CARRINHO_TTL_MINUTOS (30 min). Outros usuários não conseguem adicioná-las.
 *   - O timer é ÚNICO por carrinho: definido ao adicionar o 1º item e NÃO é
 *     renovado por novos cliques (evita "acaparar" estoque).
 *   - Vencido o prazo, as unidades voltam a ficar disponíveis para todos. Isso é
 *     calculado por timestamp (expira_em > NOW()), então não depende do cron;
 *     o cron apenas apaga linhas vencidas.
 *   - $_SESSION['carrinho'] é apenas um espelho de carrinho_reservas; a fonte da
 *     verdade é o banco (veja carrinhoSincronizarSessao).
 *
 * Disponível para um usuário =
 *      quantidade - quantidade_reservada (pedidos pendentes)
 *    - SUM(reservas de carrinho ativas de OUTROS usuários)
 * ─────────────────────────────────────────────────────────────
 */

require_once __DIR__ . '/estoque.php';

const CARRINHO_TTL_MINUTOS = 30;

/**
 * Expressão SQL do estoque disponível para um usuário específico (nunca negativa).
 * Contém UM placeholder '?' = id do usuário (use 0 para visitante).
 * Usado principalmente na página do carrinho para calcular o teto individual do usuário.
 */
function carrinhoSqlDisponivel(string $alias = 'e'): string
{
    return "GREATEST(
                CAST({$alias}.quantidade AS SIGNED)
              - CAST({$alias}.quantidade_reservada AS SIGNED)
              - COALESCE((SELECT SUM(r.quantidade)
                            FROM carrinho_reservas r
                           WHERE r.produto_id = {$alias}.produto_id
                             AND r.tamanho    = {$alias}.tamanho
                             AND r.usuario_id <> ?
                             AND r.expira_em  > NOW()), 0),
              0)";
}

/**
 * Expressão SQL do estoque disponível absoluto (físico - pedidos pendentes - TODAS as reservas ativas em carrinhos).
 * Indica quantas unidades reais ainda estão livres para qualquer cliente adicionar.
 * Não requer parâmetros/binds.
 */
function carrinhoSqlDisponivelAbsoluto(string $alias = 'e'): string
{
    return "GREATEST(
                CAST({$alias}.quantidade AS SIGNED)
              - CAST({$alias}.quantidade_reservada AS SIGNED)
              - COALESCE((SELECT SUM(r.quantidade)
                            FROM carrinho_reservas r
                           WHERE r.produto_id = {$alias}.produto_id
                             AND r.tamanho    = {$alias}.tamanho
                             AND r.expira_em  > NOW()), 0),
              0)";
}

/**
 * Retorna as reservas ativas do próprio usuário para um produto: [tamanho => quantidade]
 */
function carrinhoMinhasReservas(mysqli $conn, int $usuarioId, int $produtoId): array
{
    if ($usuarioId <= 0 || $produtoId <= 0) {
        return [];
    }

    $stmt = estoquePrepare(
        $conn,
        "SELECT tamanho, quantidade
           FROM carrinho_reservas
          WHERE usuario_id = ? AND produto_id = ? AND expira_em > NOW()"
    );
    $stmt->bind_param('ii', $usuarioId, $produtoId);
    estoqueExecutar($stmt);
    $res = $stmt->get_result();
    $minhas = [];
    while ($row = $res->fetch_assoc()) {
        $minhas[$row['tamanho']] = (int)$row['quantidade'];
    }
    $stmt->close();

    return $minhas;
}

/**
 * Retorna a soma de reservas ativas no carrinho por tamanho para um produto: [tamanho => total_reservado]
 * Útil para o painel de administração e relatórios de estoque.
 */
function carrinhoReservasPorProduto(mysqli $conn, int $produtoId): array
{
    if ($produtoId <= 0) {
        return [];
    }

    $stmt = estoquePrepare(
        $conn,
        "SELECT tamanho, COALESCE(SUM(quantidade), 0) AS total
           FROM carrinho_reservas
          WHERE produto_id = ? AND expira_em > NOW()
          GROUP BY tamanho"
    );
    $stmt->bind_param('i', $produtoId);
    estoqueExecutar($stmt);
    $res = $stmt->get_result();
    $totais = [];
    while ($row = $res->fetch_assoc()) {
        $totais[$row['tamanho']] = (int)$row['total'];
    }
    $stmt->close();

    return $totais;
}

/** Estoque disponível de um produto/tamanho para o usuário (exclui reservas dos outros). */
function carrinhoDisponivel(mysqli $conn, int $produtoId, string $tamanho, int $usuarioId = 0): int
{
    $stmt = estoquePrepare(
        $conn,
        'SELECT ' . carrinhoSqlDisponivel('e') . " AS disponivel
           FROM estoque_tamanhos e
          WHERE e.produto_id = ? AND e.tamanho = ?"
    );
    $stmt->bind_param('iis', $usuarioId, $produtoId, $tamanho);
    estoqueExecutar($stmt);
    $row = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    return (int)($row['disponivel'] ?? 0);
}

/**
 * Altera a quantidade reservada de um item do carrinho (delta > 0 adiciona,
 * delta < 0 remove) de forma atômica e segura contra concorrência.
 *
 * Trava a linha de estoque (FOR UPDATE) para serializar usuários disputando
 * o mesmo produto/tamanho. Se não houver estoque disponível, a quantidade não
 * é alterada.
 *
 * @return int quantidade reservada do usuário para o item APÓS a operação
 *             (compare com a anterior para saber se o pedido foi atendido)
 */
function carrinhoAlterarQuantidade(
    mysqli $conn,
    int $usuarioId,
    int $produtoId,
    string $tamanho,
    int $delta,
    int $ttlMinutos = CARRINHO_TTL_MINUTOS
): int {
    if (!in_array($tamanho, ESTOQUE_TAMANHOS_VALIDOS, true) || $produtoId <= 0) {
        throw new InvalidArgumentException('Produto ou tamanho inválido.');
    }

    // READ COMMITTED evita gap locks desnecessários entre usuários diferentes;
    // a consistência vem do lock da linha de estoque.
    $conn->query('SET TRANSACTION ISOLATION LEVEL READ COMMITTED');
    $conn->begin_transaction();

    try {
        // 1) Trava o estoque do item (serializa todos os usuários nesse item).
        $stmt = estoquePrepare(
            $conn,
            "SELECT quantidade, quantidade_reservada
               FROM estoque_tamanhos
              WHERE produto_id = ? AND tamanho = ?
                FOR UPDATE"
        );
        $stmt->bind_param('is', $produtoId, $tamanho);
        estoqueExecutar($stmt);
        $estoque = $stmt->get_result()->fetch_assoc();
        $stmt->close();

        if (!$estoque) {
            $conn->rollback();
            return 0;
        }

        // 2) Descarta reservas vencidas do próprio usuário (libera a UNIQUE KEY).
        $stmt = estoquePrepare($conn, "DELETE FROM carrinho_reservas WHERE usuario_id = ? AND expira_em <= NOW()");
        $stmt->bind_param('i', $usuarioId);
        estoqueExecutar($stmt);
        $stmt->close();

        // 3) Quantidade ativa do usuário neste item.
        $stmt = estoquePrepare(
            $conn,
            "SELECT quantidade FROM carrinho_reservas
              WHERE usuario_id = ? AND produto_id = ? AND tamanho = ?
                FOR UPDATE"
        );
        $stmt->bind_param('iis', $usuarioId, $produtoId, $tamanho);
        estoqueExecutar($stmt);
        $atual = (int)($stmt->get_result()->fetch_assoc()['quantidade'] ?? 0);
        $stmt->close();

        // 4) Reservas ativas de outros usuários neste item.
        $stmt = estoquePrepare(
            $conn,
            "SELECT COALESCE(SUM(quantidade), 0) AS total
               FROM carrinho_reservas
              WHERE produto_id = ? AND tamanho = ? AND usuario_id <> ? AND expira_em > NOW()"
        );
        $stmt->bind_param('isi', $produtoId, $tamanho, $usuarioId);
        estoqueExecutar($stmt);
        $outros = (int)$stmt->get_result()->fetch_assoc()['total'];
        $stmt->close();

        // 5) Nova quantidade.
        if ($delta > 0) {
            $limite = max(0, (int)$estoque['quantidade'] - (int)$estoque['quantidade_reservada'] - $outros);
            $novo   = $atual + min($delta, max(0, $limite - $atual));
        } else {
            $novo = max(0, $atual + $delta);
        }

        if ($novo === $atual) {
            $conn->commit();
            return $atual;
        }

        if ($novo === 0) {
            $stmt = estoquePrepare(
                $conn,
                "DELETE FROM carrinho_reservas WHERE usuario_id = ? AND produto_id = ? AND tamanho = ?"
            );
            $stmt->bind_param('iis', $usuarioId, $produtoId, $tamanho);
        } elseif ($atual > 0) {
            // Mantém expira_em: o timer do carrinho não é renovado.
            $stmt = estoquePrepare(
                $conn,
                "UPDATE carrinho_reservas SET quantidade = ?
                  WHERE usuario_id = ? AND produto_id = ? AND tamanho = ?"
            );
            $stmt->bind_param('iiis', $novo, $usuarioId, $produtoId, $tamanho);
        } else {
            // Timer do carrinho: herda o vencimento já existente ou inicia um novo.
            $stmtTimer = estoquePrepare(
                $conn,
                "SELECT COALESCE(MIN(expira_em), DATE_ADD(NOW(), INTERVAL ? MINUTE)) AS expira
                   FROM carrinho_reservas WHERE usuario_id = ?"
            );
            $stmtTimer->bind_param('ii', $ttlMinutos, $usuarioId);
            estoqueExecutar($stmtTimer);
            $expiraEm = $stmtTimer->get_result()->fetch_assoc()['expira'];
            $stmtTimer->close();

            $stmt = estoquePrepare(
                $conn,
                "INSERT INTO carrinho_reservas (usuario_id, produto_id, tamanho, quantidade, expira_em)
                 VALUES (?, ?, ?, ?, ?)"
            );
            $stmt->bind_param('iisis', $usuarioId, $produtoId, $tamanho, $novo, $expiraEm);
        }
        estoqueExecutar($stmt);
        $stmt->close();

        $conn->commit();
        return $novo;
    } catch (Throwable $e) {
        $conn->rollback();
        throw $e;
    }
}

/**
 * Reconstrói $_SESSION['carrinho'] a partir das reservas ATIVAS do usuário.
 * Itens cuja reserva venceu deixam de aparecer no carrinho.
 *
 * @return bool true se algum item/quantidade foi perdido por expiração
 */
function carrinhoSincronizarSessao(mysqli $conn, int $usuarioId): bool
{
    $stmt = estoquePrepare($conn, "DELETE FROM carrinho_reservas WHERE usuario_id = ? AND expira_em <= NOW()");
    $stmt->bind_param('i', $usuarioId);
    estoqueExecutar($stmt);
    $stmt->close();

    $stmt = estoquePrepare(
        $conn,
        "SELECT produto_id, tamanho, quantidade
           FROM carrinho_reservas
          WHERE usuario_id = ? AND expira_em > NOW()
          ORDER BY id"
    );
    $stmt->bind_param('i', $usuarioId);
    estoqueExecutar($stmt);
    $linhas = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();

    $novo = [];
    foreach ($linhas as $l) {
        $novo[$l['produto_id'] . '|' . $l['tamanho']] = (int)$l['quantidade'];
    }

    $perdeu = false;
    foreach (($_SESSION['carrinho'] ?? []) as $chave => $qtd) {
        if (($novo[$chave] ?? 0) < (int)$qtd) {
            $perdeu = true;
            break;
        }
    }

    $_SESSION['carrinho'] = $novo;
    return $perdeu;
}

/** Segundos restantes até o carrinho expirar (0 se não há reservas ativas). */
function carrinhoSegundosRestantes(mysqli $conn, int $usuarioId): int
{
    $stmt = estoquePrepare(
        $conn,
        "SELECT TIMESTAMPDIFF(SECOND, NOW(), MIN(expira_em)) AS segundos
           FROM carrinho_reservas
          WHERE usuario_id = ? AND expira_em > NOW()"
    );
    $stmt->bind_param('i', $usuarioId);
    estoqueExecutar($stmt);
    $row = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    return max(0, (int)($row['segundos'] ?? 0));
}

/** Total de unidades com reserva ativa do usuário (contador do cabeçalho). */
function carrinhoTotalItens(mysqli $conn, int $usuarioId): int
{
    $stmt = estoquePrepare(
        $conn,
        "SELECT COALESCE(SUM(quantidade), 0) AS total
           FROM carrinho_reservas
          WHERE usuario_id = ? AND expira_em > NOW()"
    );
    $stmt->bind_param('i', $usuarioId);
    estoqueExecutar($stmt);
    $row = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    return (int)$row['total'];
}

/** Remove reservas de carrinho vencidas (limpeza; usada pelo cron). Retorna o nº de linhas apagadas. */
function carrinhoLimparExpiradas(mysqli $conn): int
{
    if (!$conn->query("DELETE FROM carrinho_reservas WHERE expira_em <= NOW()")) {
        throw new RuntimeException('Falha ao limpar reservas de carrinho: ' . $conn->error);
    }
    return (int)$conn->affected_rows;
}
