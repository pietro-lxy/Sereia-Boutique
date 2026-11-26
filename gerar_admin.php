<?php
/**
 * gerar_admin.php — Script de setup inicial do administrador.
 *
 * SEGURANÇA:
 *  - Em desenvolvimento: só pode ser executado localmente (127.0.0.1 / ::1) ou via CLI.
 *  - Em produção (Vercel): exige o token CRON_SECRET_TOKEN na query string.
 *    Exemplo: https://seu-dominio.vercel.app/gerar_admin.php?token=SEU_TOKEN
 */

require_once __DIR__ . '/includes/env.php';

$ip_solicitante = $_SERVER['REMOTE_ADDR'] ?? 'cli';
$is_cli         = PHP_SAPI === 'cli';
$em_producao    = env('APP_ENV') === 'production';

if ($em_producao) {
    // Em produção: valida token secreto
    $token_esperado = env('CRON_SECRET_TOKEN', '');
    $token_recebido = $_GET['token'] ?? '';

    if ($token_esperado === '' || !hash_equals($token_esperado, $token_recebido)) {
        http_response_code(403);
        die('Acesso negado.');
    }
} else {
    // Em desenvolvimento: apenas local ou CLI
    $is_local = in_array($ip_solicitante, ['127.0.0.1', '::1'], true);
    if (!$is_cli && !$is_local) {
        http_response_code(403);
        die('Acesso negado. Este script só pode ser executado localmente.');
    }
}

require_once __DIR__ . '/includes/conexao.php';

$nome        = 'Administrador';
$email       = 'admin@gmail.com';
$senha_plana = '123';

// Verifica se o admin já existe
$stmt_check = $conn->prepare("SELECT id FROM usuarios WHERE email = ?");
$stmt_check->bind_param("s", $email);
$stmt_check->execute();
$resultado = $stmt_check->get_result();

$senha_hash = password_hash($senha_plana, PASSWORD_DEFAULT);

if ($resultado->num_rows > 0) {
    $stmt_update = $conn->prepare("UPDATE usuarios SET nome = ?, senha = ?, is_admin = 1 WHERE email = ?");
    $stmt_update->bind_param("sss", $nome, $senha_hash, $email);
    $stmt_update->execute();
    $stmt_update->close();
    echo "Admin já existia — senha e permissões atualizadas.\n";
} else {
    $stmt_insert = $conn->prepare("INSERT INTO usuarios (nome, email, senha, is_admin) VALUES (?, ?, ?, 1)");
    $stmt_insert->bind_param("sss", $nome, $email, $senha_hash);

    if ($stmt_insert->execute()) {
        echo "Administrador criado com sucesso!\n";
    } else {
        echo "Erro ao cadastrar: " . $conn->error . "\n";
    }
    $stmt_insert->close();
}

$stmt_check->close();

echo "\nCredenciais:\n";
echo "  E-mail: $email\n";
echo "  Senha:  $senha_plana\n";
echo "\nLembre-se de trocar a senha após o primeiro login!\n";
?>