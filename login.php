<?php
session_start();
require_once 'includes/conexao.php';
require_once 'includes/functions.php';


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
        header('Location: ' . ($_SESSION['is_admin'] == 1 ? 'admin_produtos.php' : 'dashboard.php'));
    }
    exit();
}

$erro  = '';
$email = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $email = trim($_POST['email'] ?? '');
    $senha = $_POST['senha'] ?? '';

    if (empty($email) || empty($senha)) {
        $erro = 'Preencha todos os campos.';
    } else {
        $stmt = $conn->prepare("SELECT id, nome, email, senha, is_admin FROM usuarios WHERE email = ?");
        $stmt->bind_param("s", $email);
        $stmt->execute();
        $resultado = $stmt->get_result();

        if ($resultado->num_rows > 0) {
            $usuario = $resultado->fetch_assoc();

            if (password_verify($senha, $usuario['senha'])) {
                // Regenera o ID de sessão para prevenir session fixation
                session_regenerate_id(true);

                $_SESSION['usuario']    = $usuario['nome'];
                $_SESSION['usuario_id'] = (int) $usuario['id'];
                $_SESSION['email']      = $usuario['email'];
                $_SESSION['is_admin']   = (int) $usuario['is_admin'];

                $stmt->close();

                if ($redirect !== '') {
                    header('Location: ' . $redirect);
                } else {
                    header('Location: ' . ($usuario['is_admin'] == 1 ? 'admin_produtos.php' : 'dashboard.php'));
                }
                exit();
            }
        }

        $stmt->close();
        $erro = 'E-mail ou senha inválidos.';
    }
}
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Login — Sereia Boutique</title>
    <meta name="description" content="Acesse sua conta na Sereia Boutique.">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Dancing+Script:wght@600;700&family=Inter:wght@300;400;500;600&family=Outfit:wght@400;600;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="style.css">
</head>
<body>

<?php include 'includes/cabecalho.php'; ?>

<div class="form-container glass">
    <h2>Acessar Conta</h2>

    <?php if (!empty($erro)): ?>
        <div class="alert alert-danger" role="alert"><?= htmlspecialchars($erro) ?></div>
    <?php endif; ?>

    <form method="POST" id="form-login" novalidate>
        <?php if ($redirect !== ''): ?>
            <input type="hidden" name="redirect" value="<?= htmlspecialchars($redirect) ?>">
        <?php endif; ?>

        <div class="form-group">
            <label for="email">E-mail</label>
            <input type="email" id="email" name="email" class="form-control"
                   placeholder="Seu e-mail" required
                   value="<?= htmlspecialchars($email) ?>">
        </div>
        <div class="form-group">
            <label for="senha">Senha</label>
            <input type="password" id="senha" name="senha" class="form-control"
                   placeholder="Sua senha" required>
        </div>
        <button type="submit" class="btn btn-block">Entrar</button>

        <div style="text-align: center; margin-top: 25px; padding-top: 20px; border-top: 1px solid rgba(0,0,0,0.08);">
            <p style="margin-bottom: 15px; color: var(--text-secondary);">Ainda não tem uma conta?</p>
            <a href="cadastro.php<?= $redirect !== '' ? '?redirect=' . urlencode($redirect) : '' ?>"
               class="btn btn-secondary btn-block">Criar minha conta</a>
        </div>
    </form>
</div>

<?php include 'includes/rodape.php'; ?>

</body>
</html>