<?php
session_start();
require_once 'includes/conexao.php';
require_once 'includes/functions.php';

// Sanitiza destino de redirecionamento opcional
$raw_redirect = trim($_GET['redirect'] ?? $_POST['redirect'] ?? '');
$redirect     = '';
if ($raw_redirect !== '' && !preg_match('#^https?://#i', $raw_redirect) && !str_starts_with($raw_redirect, '//')) {
    $redirect = $raw_redirect;
}

// Se já está logado, redireciona direto
if (isset($_SESSION['usuario'])) {
    if ($redirect !== '') {
        header('Location: ' . $redirect);
    } else {
        header('Location: dashboard.php');
    }
    exit();
}

$erro  = '';
$nome  = '';
$email = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $nome  = trim($_POST['nome']  ?? '');
    $email = trim($_POST['email'] ?? '');
    $senha = $_POST['senha'] ?? '';

    // Validações
    if (empty($nome) || empty($email) || empty($senha)) {
        $erro = 'Preencha todos os campos.';
    } elseif (mb_strlen($nome) < 2) {
        $erro = 'O nome deve ter pelo menos 2 caracteres.';
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $erro = 'Informe um e-mail válido.';
    } elseif (strlen($senha) < 6) {
        $erro = 'A senha deve ter pelo menos 6 caracteres.';
    } else {
        $senha_hash = password_hash($senha, PASSWORD_DEFAULT);

        $stmt = $conn->prepare("INSERT INTO usuarios (nome, email, senha) VALUES (?, ?, ?)");
        $stmt->bind_param("sss", $nome, $email, $senha_hash);

        if ($stmt->execute()) {
            $novo_id = (int) $conn->insert_id;

            // Regenera sessão para prevenir session fixation
            session_regenerate_id(true);

            $_SESSION['usuario']    = $nome;
            $_SESSION['usuario_id'] = $novo_id;
            $_SESSION['email']      = $email;
            $_SESSION['is_admin']   = 0;

            $stmt->close();

            if ($redirect !== '') {
                header('Location: ' . $redirect);
            } else {
                header('Location: dashboard.php');
            }
            exit();
        } else {
            $erro = 'Este e-mail já está em uso. Tente outro.';
        }

        $stmt->close();
    }
}
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Cadastro — Sereia Boutique</title>
    <meta name="description" content="Crie sua conta na Sereia Boutique.">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Dancing+Script:wght@600;700&family=Inter:wght@300;400;500;600&family=Outfit:wght@400;600;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="style.css">
</head>
<body>

<?php include 'includes/cabecalho.php'; ?>

<div class="form-container glass">
    <h2>Criar Conta</h2>

    <?php if (!empty($erro)): ?>
        <div class="alert alert-danger" role="alert"><?= htmlspecialchars($erro) ?></div>
    <?php endif; ?>

    <form method="POST" id="form-cadastro" novalidate>
        <?php if ($redirect !== ''): ?>
            <input type="hidden" name="redirect" value="<?= htmlspecialchars($redirect) ?>">
        <?php endif; ?>

        <div class="form-group">
            <label for="nome">Nome Completo</label>
            <input type="text" id="nome" name="nome" class="form-control"
                   placeholder="Seu nome" required
                   value="<?= htmlspecialchars($nome) ?>">
        </div>
        <div class="form-group">
            <label for="email">E-mail</label>
            <input type="email" id="email" name="email" class="form-control"
                   placeholder="seu@email.com" required
                   value="<?= htmlspecialchars($email) ?>">
        </div>
        <div class="form-group">
            <label for="senha">Senha <small style="color:var(--text-secondary); font-weight:normal;">(mínimo 6 caracteres)</small></label>
            <input type="password" id="senha" name="senha" class="form-control"
                   placeholder="Sua senha segura" required minlength="6">
        </div>
        <button type="submit" class="btn btn-block">Cadastrar</button>

        <div style="text-align: center; margin-top: 25px; padding-top: 20px; border-top: 1px solid rgba(0,0,0,0.08);">
            <p style="margin-bottom: 15px; color: var(--text-secondary);">Já tem uma conta?</p>
            <a href="login.php<?= $redirect !== '' ? '?redirect=' . urlencode($redirect) : '' ?>"
               class="btn btn-secondary btn-block">Fazer Login</a>
        </div>
    </form>
</div>

<?php include 'includes/rodape.php'; ?>

</body>
</html>