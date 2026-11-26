<?php
/**
 * cron_expirar_reservas.php
 * ─────────────────────────────────────────────────────────────
 * Rotina que libera o estoque de pedidos 'pendente' com
 * reserva vencida (expira_em < NOW()).
 *
 * Modos de execução:
 *  1. CLI local (desenvolvimento):
 *     php cron_expirar_reservas.php
 *
 *  2. HTTP via cron externo (produção/Vercel):
 *     Configure o cron-job.org para chamar a cada minuto:
 *     https://seu-dominio.vercel.app/cron_expirar_reservas.php?token=SEU_TOKEN
 *     (o token é o valor de CRON_SECRET_TOKEN no .env / painel Vercel)
 *
 * Agendamento local (Linux):
 *   * * * * * /usr/bin/php /var/www/PHP/cron_expirar_reservas.php >> /var/log/sereia_cron.log 2>&1
 * ─────────────────────────────────────────────────────────────
 */

require_once __DIR__ . '/includes/env.php';

$is_cli      = PHP_SAPI === 'cli';
$em_producao = env('APP_ENV') === 'production';

if ($is_cli) {
    // Execução local via linha de comando — OK
} elseif ($em_producao) {
    // HTTP em produção: valida token secreto
    $token_esperado = env('CRON_SECRET_TOKEN', '');
    $token_recebido = $_GET['token'] ?? '';

    if ($token_esperado === '' || !hash_equals($token_esperado, $token_recebido)) {
        http_response_code(403);
        header('Content-Type: text/plain');
        exit("Acesso negado.\n");
    }
    // Responde em texto simples para o cron externo
    header('Content-Type: text/plain; charset=utf-8');
} else {
    // HTTP em desenvolvimento: só aceita localhost
    $ip = $_SERVER['REMOTE_ADDR'] ?? '';
    if (!in_array($ip, ['127.0.0.1', '::1'], true)) {
        http_response_code(403);
        exit("Acesso negado.\n");
    }
    header('Content-Type: text/plain; charset=utf-8');
}

require_once __DIR__ . '/includes/conexao.php';
require_once __DIR__ . '/includes/estoque.php';
require_once __DIR__ . '/includes/reserva_carrinho.php';

/** @var mysqli $conn */

const CRON_LOTE_MAXIMO = 200;

// Impede execuções sobrepostas caso uma rodada demore mais que o intervalo do cron.
$lockFile = fopen(sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'sereia_cron_expirar_reservas.lock', 'c');
if ($lockFile === false || !flock($lockFile, LOCK_EX | LOCK_NB)) {
    echo '[' . date('Y-m-d H:i:s') . "] Outra instância em execução. Encerrando.\n";
    exit(0);
}

$expirados = 0;
$ignorados = 0;
$falhas    = 0;

try {
    // Usa NOW() do MySQL (mesmo relógio que gravou expira_em).
    $res = $conn->query(
        "SELECT id
           FROM pedidos
          WHERE status = 'pendente' AND expira_em < NOW()
          ORDER BY expira_em ASC
          LIMIT " . CRON_LOTE_MAXIMO
    );
    $ids = array_column($res->fetch_all(MYSQLI_ASSOC), 'id');
} catch (Throwable $e) {
    fwrite(STDERR, '[' . date('Y-m-d H:i:s') . '] Erro ao buscar pedidos: ' . $e->getMessage() . "\n");
    exit(1);
}

foreach ($ids as $pedidoId) {
    try {
        // false => já foi pago/cancelado entre o SELECT e a trava; nada a fazer.
        if (cancelarOuExpirarPedido($conn, (int)$pedidoId, 'expirado')) {
            $expirados++;
        } else {
            $ignorados++;
        }
    } catch (Throwable $e) {
        $falhas++;
        fwrite(STDERR, '[' . date('Y-m-d H:i:s') . "] Falha no pedido #{$pedidoId}: " . $e->getMessage() . "\n");
    }
}

// Limpeza de reservas de carrinho vencidas (30 min). Apenas higiene da tabela:
// a disponibilidade já ignora reservas com expira_em <= NOW().
try {
    $carrinhosLimpos = carrinhoLimparExpiradas($conn);
} catch (Throwable $e) {
    $carrinhosLimpos = 0;
    $falhas++;
    fwrite(STDERR, '[' . date('Y-m-d H:i:s') . '] Falha ao limpar reservas de carrinho: ' . $e->getMessage() . "\n");
}

echo '[' . date('Y-m-d H:i:s') . "] Encontrados: " . count($ids)
   . " | Expirados: {$expirados} | Ignorados: {$ignorados} | Falhas: {$falhas}"
   . " | Reservas de carrinho limpas: {$carrinhosLimpos}\n";

flock($lockFile, LOCK_UN);
fclose($lockFile);
$conn->close();

exit($falhas > 0 ? 1 : 0);
