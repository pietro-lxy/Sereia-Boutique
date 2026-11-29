<?php
/**
 * includes/estoque.php
 * ─────────────────────────────────────────────────────────────
 * Reserva e baixa de estoque (Sereia Boutique).
 *
 * Fluxo:
 *   1. criarPedidoComReserva()      -> inicia o checkout: reserva unidades
 *                                      (quantidade_reservada++) por N minutos.
 *   2. confirmarPagamentoPedido()   -> pagamento aprovado: baixa definitiva
 *                                      (quantidade-- e quantidade_reservada--).
 *   3. cancelarOuExpirarPedido()    -> cancelamento/expiração: libera a reserva
 *                                      (quantidade_reservada--).
 *
 * Estoque disponível para venda = quantidade - quantidade_reservada.
 *
 * Convenções:
 *   - Cada função abre e finaliza a PRÓPRIA transação. Não chame dentro de
 *     outra transação (begin_transaction() faria commit implícito da anterior).
 *   - Todas as travas seguem a mesma ordem (pedido -> linhas de estoque
 *     ordenadas por produto_id, tamanho) para evitar deadlocks.
 *   - Em erro, é feito rollback e a exceção original é relançada.
 *   - Em movimentacoes_estoque, 'quantidade' é gravada em valor absoluto.
 * ─────────────────────────────────────────────────────────────
 */

const ESTOQUE_TAMANHOS_LETRAS   = ['PP', 'P', 'M', 'G', 'GG'];
const ESTOQUE_TAMANHOS_NUMERICO = ['34', '36', '38', '40', '42', '44', '46'];
const ESTOQUE_TAMANHOS_VALIDOS  = ['PP', 'P', 'M', 'G', 'GG', '34', '36', '38', '40', '42', '44', '46'];

/** Retorna os tamanhos válidos conforme o tipo do produto. */
function getTamanhosPorTipo(string $tipo): array
{
    return $tipo === 'numerico' ? ESTOQUE_TAMANHOS_NUMERICO : ESTOQUE_TAMANHOS_LETRAS;
}

/** Verifica se um tamanho é válido para um determinado tipo. */
function tamanhoValido(string $tamanho, string $tipo): bool
{
    return in_array(strtoupper(trim($tamanho)), getTamanhosPorTipo($tipo), true);
}

/** prepare() que sempre lança exceção em caso de falha (independe do mysqli_report). */
function estoquePrepare(mysqli $conn, string $sql): mysqli_stmt
{
    $stmt = $conn->prepare($sql);
    if ($stmt === false) {
        throw new RuntimeException('Falha ao preparar SQL: ' . $conn->error);
    }
    return $stmt;
}

/** execute() que sempre lança exceção em caso de falha. */
function estoqueExecutar(mysqli_stmt $stmt): void
{
    if (!$stmt->execute()) {
        throw new RuntimeException('Falha ao executar SQL: ' . $stmt->error);
    }
}

/**
 * Converte o carrinho da sessão ("id|tamanho" => qtd) em uma lista validada,
 * consolidada e ordenada por (produto_id, tamanho).
 *
 * @return array<int, array{produto_id:int, tamanho:string, quantidade:int}>
 */
function estoqueNormalizarCarrinho(array $carrinho): array
{
    $consolidado = [];

    foreach ($carrinho as $chave => $quantidade) {
        $partes = explode('|', (string)$chave, 2);
        if (count($partes) !== 2) {
            throw new InvalidArgumentException("Item de carrinho sem tamanho: '{$chave}'.");
        }

        $produtoId = (int)$partes[0];
        $tamanho   = strtoupper(trim($partes[1]));
        $qtd       = (int)$quantidade;

        if ($produtoId <= 0 || !in_array($tamanho, ESTOQUE_TAMANHOS_VALIDOS, true) || $qtd <= 0) {
            throw new InvalidArgumentException("Item de carrinho inválido: '{$chave}'.");
        }

        $k = $produtoId . '|' . $tamanho;
        if (!isset($consolidado[$k])) {
            $consolidado[$k] = ['produto_id' => $produtoId, 'tamanho' => $tamanho, 'quantidade' => 0];
        }
        $consolidado[$k]['quantidade'] += $qtd;
    }

    $itens = array_values($consolidado);
    usort($itens, static fn(array $a, array $b): int =>
        [$a['produto_id'], $a['tamanho']] <=> [$b['produto_id'], $b['tamanho']]
    );

    return $itens;
}

/** Registra uma linha de auditoria em movimentacoes_estoque. */
function estoqueRegistrarMovimentacao(
    mysqli_stmt $stmtMov,
    int $produtoId,
    string $tamanho,
    string $tipo,
    int $quantidade,
    int $pedidoId
): void {
    $stmtMov->bind_param('issii', $produtoId, $tamanho, $tipo, $quantidade, $pedidoId);
    estoqueExecutar($stmtMov);
}

/** SQL de auditoria compartilhado pelas três funções. */
const ESTOQUE_SQL_MOVIMENTACAO =
    "INSERT INTO movimentacoes_estoque (produto_id, tamanho, tipo, quantidade, pedido_id)
     VALUES (?, ?, ?, ?, ?)";

/**
 * Trava o pedido (FOR UPDATE) e devolve seus dados, ou null se não existir.
 *
 * @return array{id:int, status:string}|null
 */
function estoqueTravarPedido(mysqli $conn, int $pedidoId): ?array
{
    $stmt = estoquePrepare($conn, "SELECT id, status FROM pedidos WHERE id = ? FOR UPDATE");
    $stmt->bind_param('i', $pedidoId);
    estoqueExecutar($stmt);
    $pedido = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    return $pedido ?: null;
}

/**
 * Lista os itens do pedido ordenados (mesma ordem de trava da criação).
 *
 * @return array<int, array{produto_id:int, tamanho:string, quantidade:int}>
 */
function estoqueItensDoPedido(mysqli $conn, int $pedidoId): array
{
    $stmt = estoquePrepare(
        $conn,
        "SELECT produto_id, tamanho, quantidade
           FROM pedido_itens
          WHERE pedido_id = ?
          ORDER BY produto_id, tamanho"
    );
    $stmt->bind_param('i', $pedidoId);
    estoqueExecutar($stmt);
    $itens = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();

    return $itens;
}

/**
 * 1) Cria o pedido 'pendente' e reserva o estoque de cada item.
 *
 * - Trava as linhas de estoque (SELECT ... FOR UPDATE) para evitar overselling.
 * - Preço vem SEMPRE do banco (nunca da sessão); fica gravado em preco_unitario.
 * - Em sucesso: commit, limpa $_SESSION['carrinho'] e retorna o id do pedido.
 *
 * @throws InvalidArgumentException carrinho vazio ou malformado
 * @throws Exception                estoque insuficiente / falha de banco (rollback feito)
 */
function criarPedidoComReserva(mysqli $conn, int $usuarioId, array $carrinhoSession, int $ttlMinutos = 15): int
{
    if ($ttlMinutos < 1) {
        throw new InvalidArgumentException('O TTL da reserva deve ser de pelo menos 1 minuto.');
    }

    $itens = estoqueNormalizarCarrinho($carrinhoSession);
    if (empty($itens)) {
        throw new InvalidArgumentException('O carrinho está vazio.');
    }

    $conn->begin_transaction();

    try {
        $stmtLock = estoquePrepare(
            $conn,
            "SELECT quantidade, quantidade_reservada
               FROM estoque_tamanhos
              WHERE produto_id = ? AND tamanho = ?
                FOR UPDATE"
        );
        $stmtPreco = estoquePrepare($conn, "SELECT titulo, preco FROM produtos WHERE id = ?");
        // Reservas de carrinho ativas de OUTROS usuários (as do próprio usuário viram o pedido)
        $stmtOutros = estoquePrepare(
            $conn,
            "SELECT COALESCE(SUM(quantidade), 0) AS total
               FROM carrinho_reservas
              WHERE produto_id = ? AND tamanho = ? AND usuario_id <> ? AND expira_em > NOW()"
        );

        // ── Fase 1: trava, valida estoque e calcula o total (em centavos) ──
        $totalCentavos = 0;
        foreach ($itens as $i => $item) {
            $stmtLock->bind_param('is', $item['produto_id'], $item['tamanho']);
            estoqueExecutar($stmtLock);
            $estoque = $stmtLock->get_result()->fetch_assoc();

            if (!$estoque) {
                throw new Exception(
                    "Produto #{$item['produto_id']} (tam. {$item['tamanho']}) não possui estoque cadastrado."
                );
            }

            $stmtOutros->bind_param('isi', $item['produto_id'], $item['tamanho'], $usuarioId);
            estoqueExecutar($stmtOutros);
            $reservadoPorOutros = (int)$stmtOutros->get_result()->fetch_assoc()['total'];

            $disponivel = (int)$estoque['quantidade'] - (int)$estoque['quantidade_reservada'] - $reservadoPorOutros;

            $stmtPreco->bind_param('i', $item['produto_id']);
            estoqueExecutar($stmtPreco);
            $produto = $stmtPreco->get_result()->fetch_assoc();
            if (!$produto) {
                throw new Exception("Produto #{$item['produto_id']} não encontrado.");
            }

            if ($disponivel < $item['quantidade']) {
                $disponivel = max($disponivel, 0);
                throw new Exception(
                    "Estoque insuficiente para \"{$produto['titulo']}\" (tam. {$item['tamanho']}): "
                    . "solicitado {$item['quantidade']}, disponível {$disponivel}."
                );
            }

            $itens[$i]['preco_unitario'] = number_format((float)$produto['preco'], 2, '.', '');
            $totalCentavos += (int)round((float)$produto['preco'] * 100) * $item['quantidade'];
        }
        $stmtLock->close();
        $stmtPreco->close();
        $stmtOutros->close();

        // ── Fase 2: cria o pedido ──
        $total = number_format($totalCentavos / 100, 2, '.', '');

        $stmtPedido = estoquePrepare(
            $conn,
            "INSERT INTO pedidos (usuario_id, total, status, expira_em)
             VALUES (?, ?, 'pendente', DATE_ADD(NOW(), INTERVAL ? MINUTE))"
        );
        $stmtPedido->bind_param('isi', $usuarioId, $total, $ttlMinutos);
        estoqueExecutar($stmtPedido);
        $pedidoId = (int)$conn->insert_id;
        $stmtPedido->close();

        // ── Fase 3: reserva, itens e auditoria ──
        $stmtReserva = estoquePrepare(
            $conn,
            "UPDATE estoque_tamanhos
                SET quantidade_reservada = quantidade_reservada + ?
              WHERE produto_id = ? AND tamanho = ?"
        );
        $stmtItem = estoquePrepare(
            $conn,
            "INSERT INTO pedido_itens (pedido_id, produto_id, tamanho, quantidade, preco_unitario)
             VALUES (?, ?, ?, ?, ?)"
        );
        $stmtMov = estoquePrepare($conn, ESTOQUE_SQL_MOVIMENTACAO);

        foreach ($itens as $item) {
            $stmtReserva->bind_param('iis', $item['quantidade'], $item['produto_id'], $item['tamanho']);
            estoqueExecutar($stmtReserva);

            $stmtItem->bind_param(
                'iisis',
                $pedidoId, $item['produto_id'], $item['tamanho'], $item['quantidade'], $item['preco_unitario']
            );
            estoqueExecutar($stmtItem);

            estoqueRegistrarMovimentacao(
                $stmtMov, $item['produto_id'], $item['tamanho'], 'reserva', $item['quantidade'], $pedidoId
            );
        }
        $stmtReserva->close();
        $stmtItem->close();
        $stmtMov->close();

        // A reserva temporária do carrinho foi convertida na reserva do pedido.
        $stmtLimpa = estoquePrepare($conn, "DELETE FROM carrinho_reservas WHERE usuario_id = ?");
        $stmtLimpa->bind_param('i', $usuarioId);
        estoqueExecutar($stmtLimpa);
        $stmtLimpa->close();

        $conn->commit();
    } catch (Throwable $e) {
        $conn->rollback();
        throw $e;
    }

    // Só limpa o carrinho depois do commit bem-sucedido.
    if (session_status() === PHP_SESSION_ACTIVE) {
        $_SESSION['carrinho'] = [];
    }

    return $pedidoId;
}

/**
 * 2) Confirma o pagamento: converte a reserva em baixa definitiva.
 *
 * Idempotente: pedido já 'pago' retorna true sem tocar no estoque.
 * Retorna false se o pedido estiver 'cancelado'/'expirado' (a reserva já foi
 * liberada; o chamador deve tratar estorno/reembolso). Pedido 'pendente' com
 * expira_em vencido, mas ainda não processado pelo cron, é aceito.
 *
 * @throws Exception pedido inexistente, inconsistência de estoque ou falha de banco
 */
function confirmarPagamentoPedido(mysqli $conn, int $pedidoId): bool
{
    $conn->begin_transaction();

    try {
        // Trava o pedido primeiro: serializa webhooks duplicados e a corrida com o cron.
        $pedido = estoqueTravarPedido($conn, $pedidoId);
        if ($pedido === null) {
            throw new Exception("Pedido #{$pedidoId} não encontrado.");
        }

        if ($pedido['status'] === 'pago') {
            $conn->rollback();
            return true;
        }
        if ($pedido['status'] !== 'pendente') {
            $conn->rollback();
            return false;
        }

        $itens = estoqueItensDoPedido($conn, $pedidoId);
        if (empty($itens)) {
            throw new Exception("Pedido #{$pedidoId} não possui itens.");
        }

        $stmtLock = estoquePrepare(
            $conn,
            "SELECT quantidade, quantidade_reservada
               FROM estoque_tamanhos
              WHERE produto_id = ? AND tamanho = ?
                FOR UPDATE"
        );
        $stmtBaixa = estoquePrepare(
            $conn,
            "UPDATE estoque_tamanhos
                SET quantidade           = quantidade - ?,
                    quantidade_reservada = quantidade_reservada - ?
              WHERE produto_id = ? AND tamanho = ?
                AND quantidade >= ? AND quantidade_reservada >= ?"
        );
        $stmtMov = estoquePrepare($conn, ESTOQUE_SQL_MOVIMENTACAO);

        foreach ($itens as $item) {
            $produtoId = (int)$item['produto_id'];
            $tamanho   = $item['tamanho'];
            $qtd       = (int)$item['quantidade'];

            $stmtLock->bind_param('is', $produtoId, $tamanho);
            estoqueExecutar($stmtLock);
            $estoque = $stmtLock->get_result()->fetch_assoc();

            if (!$estoque
                || (int)$estoque['quantidade'] < $qtd
                || (int)$estoque['quantidade_reservada'] < $qtd
            ) {
                throw new Exception(
                    "Inconsistência de estoque ao confirmar o pedido #{$pedidoId} "
                    . "(produto #{$produtoId}, tam. {$tamanho})."
                );
            }

            $stmtBaixa->bind_param('iiisii', $qtd, $qtd, $produtoId, $tamanho, $qtd, $qtd);
            estoqueExecutar($stmtBaixa);
            if ($stmtBaixa->affected_rows !== 1) {
                throw new Exception("Falha ao baixar estoque (produto #{$produtoId}, tam. {$tamanho}).");
            }

            estoqueRegistrarMovimentacao($stmtMov, $produtoId, $tamanho, 'baixa_venda', $qtd, $pedidoId);
        }
        $stmtLock->close();
        $stmtBaixa->close();
        $stmtMov->close();

        $stmtStatus = estoquePrepare($conn, "UPDATE pedidos SET status = 'pago' WHERE id = ?");
        $stmtStatus->bind_param('i', $pedidoId);
        estoqueExecutar($stmtStatus);
        $stmtStatus->close();

        $conn->commit();
        return true;
    } catch (Throwable $e) {
        $conn->rollback();
        throw $e;
    }
}

/**
 * 3) Cancela ou expira um pedido 'pendente', liberando a reserva de estoque.
 *
 * Retorna true se o pedido foi processado agora; false se não estava
 * 'pendente' (já pago/cancelado/expirado) — nada é alterado nesse caso.
 *
 * @param string $novoStatus 'cancelado' ou 'expirado'
 * @throws InvalidArgumentException $novoStatus inválido
 * @throws Exception                pedido inexistente, inconsistência ou falha de banco
 */
function cancelarOuExpirarPedido(mysqli $conn, int $pedidoId, string $novoStatus = 'cancelado'): bool
{
    if (!in_array($novoStatus, ['cancelado', 'expirado'], true)) {
        throw new InvalidArgumentException("Status inválido para cancelamento: '{$novoStatus}'.");
    }

    $conn->begin_transaction();

    try {
        $pedido = estoqueTravarPedido($conn, $pedidoId);
        if ($pedido === null) {
            throw new Exception("Pedido #{$pedidoId} não encontrado.");
        }

        if ($pedido['status'] !== 'pendente') {
            $conn->rollback();
            return false;
        }

        $itens = estoqueItensDoPedido($conn, $pedidoId);

        $stmtLock = estoquePrepare(
            $conn,
            "SELECT quantidade_reservada
               FROM estoque_tamanhos
              WHERE produto_id = ? AND tamanho = ?
                FOR UPDATE"
        );
        $stmtLibera = estoquePrepare(
            $conn,
            "UPDATE estoque_tamanhos
                SET quantidade_reservada = quantidade_reservada - ?
              WHERE produto_id = ? AND tamanho = ?
                AND quantidade_reservada >= ?"
        );
        $stmtMov = estoquePrepare($conn, ESTOQUE_SQL_MOVIMENTACAO);

        foreach ($itens as $item) {
            $produtoId = (int)$item['produto_id'];
            $tamanho   = $item['tamanho'];
            $qtd       = (int)$item['quantidade'];

            $stmtLock->bind_param('is', $produtoId, $tamanho);
            estoqueExecutar($stmtLock);
            $stmtLock->get_result()->free();

            $stmtLibera->bind_param('iisi', $qtd, $produtoId, $tamanho, $qtd);
            estoqueExecutar($stmtLibera);
            if ($stmtLibera->affected_rows !== 1) {
                throw new Exception(
                    "Inconsistência ao liberar reserva do pedido #{$pedidoId} "
                    . "(produto #{$produtoId}, tam. {$tamanho})."
                );
            }

            estoqueRegistrarMovimentacao(
                $stmtMov, $produtoId, $tamanho, 'estorno_cancelamento', $qtd, $pedidoId
            );
        }
        $stmtLock->close();
        $stmtLibera->close();
        $stmtMov->close();

        $stmtStatus = estoquePrepare($conn, "UPDATE pedidos SET status = ? WHERE id = ?");
        $stmtStatus->bind_param('si', $novoStatus, $pedidoId);
        estoqueExecutar($stmtStatus);
        $stmtStatus->close();

        $conn->commit();
        return true;
    } catch (Throwable $e) {
        $conn->rollback();
        throw $e;
    }
}
