<?php
/**
 * includes/conexao.php — Conexão com o banco de dados MySQL
 *
 * Em desenvolvimento local: credenciais lidas do arquivo .env
 * Em produção (Vercel):     credenciais via variáveis de ambiente do painel
 */

require_once __DIR__ . '/env.php';

$_db_host = env('DB_HOST', 'localhost');
$_db_port = (int) env('DB_PORT', 3306);
$_db_name = env('DB_NAME', 'controle_acesso');
$_db_user = env('DB_USER', 'root');
$_db_pass = env('DB_PASS', '');

// No Windows/WAMP, passar porta separada força TCP e pode falhar via named pipe.
// Estratégia: se a porta não for a padrão (3306), incluímos no host string.
// Isso mantém compatibilidade com o WAMP local E com serviços de nuvem.
if ($_db_port !== 3306) {
    $conn = new mysqli("{$_db_host}:{$_db_port}", $_db_user, $_db_pass, $_db_name);
} else {
    $conn = new mysqli($_db_host, $_db_user, $_db_pass, $_db_name);
}

if ($conn->connect_error) {
    // Em produção: mensagem genérica. Em desenvolvimento: detalhes no log.
    error_log('[DB] Falha na conexão: ' . $conn->connect_error);

    if (env('APP_ENV') === 'production') {
        http_response_code(503);
        die('Serviço temporariamente indisponível. Tente novamente em alguns instantes.');
    } else {
        die('Erro de conexão com o banco de dados: ' . htmlspecialchars($conn->connect_error));
    }
}

// Garante que toda comunicação com o banco seja em UTF-8
$conn->set_charset('utf8mb4');
