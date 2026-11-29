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

$erro          = '';
$nome          = '';
$email         = '';
$aceita_termos = false;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $nome          = trim($_POST['nome']  ?? '');
    $email         = trim($_POST['email'] ?? '');
    $senha         = $_POST['senha'] ?? '';
    $aceita_termos = isset($_POST['aceita_termos']) && $_POST['aceita_termos'] === '1';

    // Validações
    if (empty($nome) || empty($email) || empty($senha)) {
        $erro = 'Preencha todos os campos.';
    } elseif (mb_strlen($nome) < 2) {
        $erro = 'O nome deve ter pelo menos 2 caracteres.';
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $erro = 'Informe um e-mail válido.';
    } elseif (strlen($senha) < 6) {
        $erro = 'A senha deve ter pelo menos 6 caracteres.';
    } elseif (!$aceita_termos) {
        $erro = 'Você deve ler e aceitar os Termos e Condições para criar sua conta.';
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
    <style>
        .terms-check-group {
            display: flex;
            align-items: flex-start;
            gap: 10px;
            margin: 16px 0 22px;
            font-size: 0.88rem;
            color: var(--text-secondary);
            line-height: 1.45;
        }
        .terms-check-group input[type="checkbox"] {
            width: 18px;
            height: 18px;
            margin-top: 2px;
            flex-shrink: 0;
            accent-color: var(--primary-dark, #58a2a3);
            cursor: pointer;
        }
        .terms-link {
            color: var(--primary-dark, #58a2a3);
            font-weight: 600;
            text-decoration: underline;
            cursor: pointer;
            background: none;
            border: none;
            padding: 0;
            font-family: inherit;
            font-size: inherit;
        }
        .terms-link:hover {
            opacity: 0.85;
        }
        .terms-modal-overlay {
            position: fixed;
            inset: 0;
            background: rgba(10, 15, 25, 0.65);
            backdrop-filter: blur(6px);
            -webkit-backdrop-filter: blur(6px);
            display: none;
            align-items: center;
            justify-content: center;
            z-index: 2000;
            padding: 20px;
        }
        .terms-modal-overlay.aberto {
            display: flex;
        }
        .terms-modal {
            width: 100%;
            max-width: 640px;
            max-height: 85vh;
            display: flex;
            flex-direction: column;
            border-radius: 20px;
            overflow: hidden;
            box-shadow: 0 20px 50px rgba(0, 0, 0, 0.35);
            background: var(--surface, #ffffff);
            border: 1px solid var(--surface-border, rgba(255, 255, 255, 0.25));
        }
        .terms-modal-header {
            display: flex;
            align-items: center;
            justify-content: space-between;
            padding: 18px 24px;
            border-bottom: 1px solid var(--surface-border, rgba(0, 0, 0, 0.08));
        }
        .terms-modal-header h3 {
            margin: 0;
            font-family: 'Outfit', sans-serif;
            font-size: 1.2rem;
            color: var(--text-primary);
        }
        .terms-modal-close {
            background: none;
            border: none;
            font-size: 1.5rem;
            line-height: 1;
            color: var(--text-secondary);
            cursor: pointer;
            padding: 4px 8px;
            border-radius: 8px;
        }
        .terms-modal-close:hover {
            background: rgba(0, 0, 0, 0.06);
        }
        .terms-modal-body {
            padding: 20px 24px;
            overflow-y: auto;
            font-size: 0.9rem;
            line-height: 1.65;
            color: var(--text-secondary);
        }
        .terms-modal-body h4 {
            color: var(--text-primary);
            margin: 16px 0 6px;
            font-size: 0.98rem;
        }
        .terms-modal-body h4:first-child {
            margin-top: 0;
        }
        .terms-modal-body p {
            margin: 0 0 10px;
        }
        .terms-modal-footer {
            display: flex;
            gap: 12px;
            justify-content: flex-end;
            padding: 16px 24px;
            border-top: 1px solid var(--surface-border, rgba(0, 0, 0, 0.08));
        }
    </style>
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

        <div class="terms-check-group">
            <input type="checkbox" id="aceita_termos" name="aceita_termos" value="1"
                   <?= $aceita_termos ? 'checked' : '' ?> required>
            <label for="aceita_termos">
                Li e concordo com os
                <button type="button" class="terms-link" onclick="abrirModalTermos()">Termos e Condições de Uso e Política de Privacidade</button>
                da Sereia Boutique.
            </label>
        </div>

        <button type="submit" class="btn btn-block">Cadastrar</button>

        <div style="text-align: center; margin-top: 25px; padding-top: 20px; border-top: 1px solid rgba(0,0,0,0.08);">
            <p style="margin-bottom: 15px; color: var(--text-secondary);">Já tem uma conta?</p>
            <a href="login.php<?= $redirect !== '' ? '?redirect=' . urlencode($redirect) : '' ?>"
               class="btn btn-secondary btn-block">Fazer Login</a>
        </div>
    </form>
</div>

<!-- Modal Termos e Condições -->
<div class="terms-modal-overlay" id="modal-termos" role="dialog" aria-modal="true" aria-labelledby="titulo-termos">
    <div class="terms-modal">
        <div class="terms-modal-header">
            <h3 id="titulo-termos">Termos e Condições — Sereia Boutique</h3>
            <button type="button" class="terms-modal-close" onclick="fecharModalTermos()" aria-label="Fechar">&times;</button>
        </div>
        <div class="terms-modal-body">
            <h4>1. Aceitação dos Termos</h4>
            <p>Ao criar uma conta e utilizar os serviços da Sereia Boutique, você concorda integralmente com estes Termos e Condições de Uso e com nossa Política de Privacidade.</p>

            <h4>2. Cadastro e Conta do Usuário</h4>
            <p>Você é responsável pela veracidade das informações fornecidas no cadastro e pela confidencialidade da sua senha. Todas as atividades realizadas em sua conta são de sua responsabilidade.</p>

            <h4>3. Privacidade e Proteção de Dados (LGPD)</h4>
            <p>Os dados pessoais informados (como nome e e-mail) são utilizados exclusivamente para identificação, processamento de pedidos, reserva de estoque no carrinho e comunicação sobre suas compras. Não compartilhamos seus dados com terceiros sem autorização, exceto quando necessário para entrega ou obrigação legal.</p>

            <h4>4. Produtos, Estoque e Reservas</h4>
            <p>As peças adicionadas ao carrinho ficam reservadas temporariamente por até 30 minutos para garantir a disponibilidade durante a finalização da compra. Após esse prazo, caso o pedido não seja concluído, os itens retornam automaticamente ao estoque.</p>

            <h4>5. Pagamentos, Trocas e Devoluções</h4>
            <p>De acordo com o Código de Defesa do Consumidor, você tem o direito de solicitar a devolução ou troca por arrependimento em até 7 (sete) dias corridos após o recebimento do pedido, desde que o produto esteja sem sinais de uso e com etiquetas originais.</p>

            <h4>6. Alterações nos Termos</h4>
            <p>A Sereia Boutique reserva-se o direito de atualizar estes termos a qualquer momento para refletir melhorias no serviço ou adequações legais.</p>
        </div>
        <div class="terms-modal-footer">
            <button type="button" class="btn btn-secondary" onclick="fecharModalTermos()">Fechar</button>
            <button type="button" class="btn" onclick="aceitarEFecharTermos()">Li e Concordo</button>
        </div>
    </div>
</div>

<?php include 'includes/rodape.php'; ?>

<script>
    const modalTermos = document.getElementById('modal-termos');
    const checkTermos = document.getElementById('aceita_termos');

    function abrirModalTermos() {
        modalTermos.classList.add('aberto');
        document.body.style.overflow = 'hidden';
    }

    function fecharModalTermos() {
        modalTermos.classList.remove('aberto');
        document.body.style.overflow = '';
    }

    function aceitarEFecharTermos() {
        checkTermos.checked = true;
        fecharModalTermos();
    }

    modalTermos.addEventListener('click', function (e) {
        if (e.target === modalTermos) fecharModalTermos();
    });

    document.addEventListener('keydown', function (e) {
        if (e.key === 'Escape' && modalTermos.classList.contains('aberto')) {
            fecharModalTermos();
        }
    });
</script>

</body>
</html>