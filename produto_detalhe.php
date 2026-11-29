<?php
session_start();
require_once 'includes/conexao.php';
require_once 'includes/functions.php';
require_once 'includes/reserva_carrinho.php';

// Sanitizar e validar o ID
$id = intval($_GET['id'] ?? 0);
if ($id <= 0) {
    header('Location: index.php');
    exit();
}

$stmt = $conn->prepare(
    "SELECT id, titulo, descricao, preco, tamanho, tipo_tamanho, imagem, imagem2, imagem3, imagem4
     FROM produtos WHERE id = ?"
);
$stmt->bind_param("i", $id);
$stmt->execute();
$produto = $stmt->get_result()->fetch_assoc();
$stmt->close();

if (!$produto) {
    http_response_code(404);
    $titulo_pagina = 'Produto não encontrado';
    $nao_encontrado = true;
} else {
    $nao_encontrado = false;
    $imagens = array_values(array_filter([
        $produto['imagem'],
        $produto['imagem2'],
        $produto['imagem3'],
        $produto['imagem4'],
    ]));
    $titulo_pagina = htmlspecialchars($produto['titulo']) . ' — Sereia Boutique';

    // Busca estoque por tamanho
    require_once 'includes/estoque.php';
    $tipo_tamanho   = $produto['tipo_tamanho'] ?? 'letras';
    $tamanhos_lista = getTamanhosPorTipo($tipo_tamanho);
    $estoque = [];
    foreach ($tamanhos_lista as $tam) {
        $estoque[$tam] = 0;
    }

    // Disponível real = físico - pedidos pendentes - TODAS as reservas ativas em carrinhos
    // (qualquer unidade colocada no carrinho fica imediatamente retida e indisponível para todos)
    $stmt_est = $conn->prepare(
        "SELECT e.tamanho, " . carrinhoSqlDisponivelAbsoluto('e') . " AS quantidade
           FROM estoque_tamanhos e WHERE e.produto_id = ?"
    );
    $stmt_est->bind_param("i", $id);
    $stmt_est->execute();
    $res_est = $stmt_est->get_result();
    $num_linhas_estoque = $res_est->num_rows;
    while ($row = $res_est->fetch_assoc()) {
        $estoque[$row['tamanho']] = (int) $row['quantidade'];
    }
    $stmt_est->close();

    // Estoque configurado se houver linhas em estoque_tamanhos
    $tem_estoque_configurado = ($num_linhas_estoque > 0);
    $tem_algum_disponivel    = array_sum($estoque) > 0;

    // Busca reservas ativas que o próprio usuário já possui no carrinho para este produto
    $uid_visitante = (int)($_SESSION['usuario_id'] ?? 0);
    $minhas_reservas = carrinhoMinhasReservas($conn, $uid_visitante, $id);
    $total_minhas_reservas = array_sum($minhas_reservas);
}
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= $titulo_pagina ?></title>
    <?php if (!$nao_encontrado): ?>
    <meta name="description" content="<?= htmlspecialchars(mb_substr($produto['descricao'], 0, 155)) ?>">
    <?php endif; ?>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Dancing+Script:wght@600;700&family=Inter:wght@300;400;500;600&family=Outfit:wght@400;600;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="style.css">
    <style>
        /* ─── Seletor de tamanho ─── */
        .size-picker {
            display: flex;
            flex-wrap: wrap;
            gap: 10px;
            margin-top: 12px;
        }
        .size-btn {
            position: relative;
            display: inline-flex;
            flex-direction: column;
            align-items: center;
            gap: 3px;
            min-width: 54px;
            padding: 10px 14px 8px;
            border-radius: 12px;
            border: 2px solid var(--surface-border);
            background: var(--surface);
            color: var(--text-primary);
            font-family: inherit;
            font-size: 0.9rem;
            font-weight: 700;
            cursor: pointer;
            transition: all 0.2s ease;
            letter-spacing: 0.04em;
        }
        .size-btn .size-qty {
            font-size: 0.65rem;
            font-weight: 500;
            color: var(--text-secondary);
            letter-spacing: 0;
        }
        .size-btn:hover:not(:disabled):not(.esgotado) {
            border-color: var(--primary-dark, #58a2a3);
            color: var(--primary-dark, #58a2a3);
            transform: translateY(-2px);
            box-shadow: 0 4px 12px rgba(88, 162, 163, 0.15);
        }
        .size-btn.selected {
            border-color: var(--primary-dark, #58a2a3);
            background: rgba(88, 162, 163, 0.12);
            color: var(--secondary, #1a1a1a);
            box-shadow: 0 0 0 2px var(--primary-dark, #58a2a3), 0 4px 14px rgba(88, 162, 163, 0.25);
        }
        .size-btn.selected .size-qty {
            color: var(--text-secondary, #555555);
            font-weight: 600;
        }
        .size-btn.esgotado {
            opacity: 0.38;
            cursor: not-allowed;
            text-decoration: line-through;
        }
        .size-btn.pouco-estoque::after {
            content: '';
            position: absolute;
            top: 6px;
            right: 6px;
            width: 6px;
            height: 6px;
            border-radius: 50%;
            background: #f59e0b;
        }

        /* Aviso de seleção obrigatória */
        .size-required-msg {
            display: none;
            font-size: 0.82rem;
            color: var(--danger, #e74c3c);
            margin-top: 6px;
            animation: shake 0.3s ease;
        }
        @keyframes shake {
            0%,100%{transform:translateX(0)}
            25%{transform:translateX(-6px)}
            75%{transform:translateX(6px)}
        }

        /* Badge estoque no detalhe */
        .stock-badge {
            display: inline-flex;
            align-items: center;
            gap: 5px;
            font-size: 0.78rem;
            font-weight: 600;
            padding: 3px 10px;
            border-radius: 20px;
            margin-top: 4px;
        }
        .stock-badge.ok   { background: rgba(46,204,113,0.12); color: #27ae60; }
        .stock-badge.low  { background: rgba(245,158,11,0.12); color: #d97706; }
        .stock-badge.out  { background: rgba(231,76,60,0.12);  color: #e74c3c; }

        .size-btn.no-carrinho {
            border-color: #3b82f6;
            background: rgba(59, 130, 246, 0.05);
            color: var(--text-primary);
        }
        .size-btn.no-carrinho .size-qty {
            color: #2563eb;
        }
        .size-btn.no-carrinho:hover:not(:disabled):not(.esgotado) {
            border-color: #2563eb;
            color: #1d4ed8;
            box-shadow: 0 4px 12px rgba(37, 99, 235, 0.15);
        }
        .size-btn.no-carrinho.selected {
            border-color: #2563eb;
            background: rgba(59, 130, 246, 0.14);
            color: #1e3a8a;
            box-shadow: 0 0 0 2px #2563eb, 0 4px 14px rgba(37, 99, 235, 0.25);
        }
        .size-btn.no-carrinho.selected .size-qty {
            color: #1d4ed8;
            font-weight: 600;
        }
        .user-cart-notice {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 10px;
            margin-top: 12px;
            padding: 10px 14px;
            border-radius: 10px;
            font-size: 0.85rem;
            background: rgba(59, 130, 246, 0.12);
            border: 1px solid rgba(59, 130, 246, 0.3);
            color: #60a5fa;
        }
        .user-cart-notice a {
            color: #93c5fd;
            text-decoration: underline;
            font-weight: 700;
            white-space: nowrap;
        }
        .stock-out-notice {
            margin-top: 12px;
            padding: 12px 14px;
            border-radius: 10px;
            font-size: 0.88rem;
            background: rgba(231, 76, 60, 0.12);
            border: 1px solid rgba(231, 76, 60, 0.35);
            color: #e74c3c;
            display: flex;
            align-items: center;
            gap: 8px;
        }
        .btn-add-cart--disabled {
            background: #64748b !important;
            color: #cbd5e1 !important;
            cursor: not-allowed !important;
            transform: none !important;
            box-shadow: none !important;
            pointer-events: none;
            opacity: 0.75;
            display: flex;
            align-items: center;
            justify-content: center;
        }
    </style>
</head>
<body>

<?php include 'includes/cabecalho.php'; ?>

<?php if ($nao_encontrado): ?>
    <div class="not-found-container">
        <div class="not-found-icon">
            <svg width="52" height="52" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round">
                <circle cx="11" cy="11" r="8"/>
                <line x1="21" y1="21" x2="16.65" y2="16.65"/>
            </svg>
        </div>
        <h1>Produto não encontrado</h1>
        <p>Este produto pode ter sido removido ou o link está incorreto.</p>
        <a href="index.php" class="btn">
            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" style="margin-right: 6px;">
                <line x1="19" y1="12" x2="5" y2="12"/>
                <polyline points="12 19 5 12 12 5"/>
            </svg>
            Voltar para a Coleção
        </a>
    </div>

<?php else: ?>

    <!-- Breadcrumb -->
    <nav class="breadcrumb" aria-label="Navegação de migalha de pão">
        <a href="index.php">Início</a>
        <span class="breadcrumb-sep">›</span>
        <a href="index.php#produtos">Coleção</a>
        <span class="breadcrumb-sep">›</span>
        <span><?= htmlspecialchars($produto['titulo']) ?></span>
    </nav>

    <main class="product-detail-container">
        <!-- GALERIA -->
        <div class="product-gallery">
            <?php if (count($imagens) > 1): ?>
            <div class="product-thumbnails">
                <?php foreach ($imagens as $index => $img_path): ?>
                    <img src="<?= htmlspecialchars($img_path) ?>"
                         class="thumbnail <?= $index === 0 ? 'active' : '' ?>"
                         onclick="updateImage(<?= $index ?>)"
                         alt="Foto <?= $index + 1 ?> de <?= htmlspecialchars($produto['titulo']) ?>">
                <?php endforeach; ?>
            </div>
            <?php endif; ?>

            <div class="product-main-image-wrapper">
                <?php if (count($imagens) > 1): ?>
                    <button class="nav-btn prev-btn" onclick="prevImage()" aria-label="Imagem anterior">
                        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round">
                            <polyline points="15 18 9 12 15 6"/>
                        </svg>
                    </button>
                <?php endif; ?>

                <img id="main-image"
                     src="<?= htmlspecialchars($imagens[0]) ?>"
                     alt="<?= htmlspecialchars($produto['titulo']) ?>"
                     class="main-gallery-img">

                <?php if (count($imagens) > 1): ?>
                    <button class="nav-btn next-btn" onclick="nextImage()" aria-label="Próxima imagem">
                        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round">
                            <polyline points="9 18 15 12 9 6"/>
                        </svg>
                    </button>
                <?php endif; ?>

                <?php if (count($imagens) > 1): ?>
                <div class="gallery-dots">
                    <?php foreach ($imagens as $i => $_): ?>
                        <button class="gallery-dot <?= $i === 0 ? 'active' : '' ?>"
                                onclick="updateImage(<?= $i ?>)"
                                aria-label="Imagem <?= $i + 1 ?>"></button>
                    <?php endforeach; ?>
                </div>
                <?php endif; ?>
            </div>
        </div>

        <!-- INFO DO PRODUTO -->
        <div class="product-info-detail">
            <h1 class="title"><?= htmlspecialchars($produto['titulo']) ?></h1>

            <div class="price-section">
                <h2><?= formatarPreco((float) $produto['preco']) ?></h2>
            </div>

            <!-- SELEÇÃO DE TAMANHO -->
            <div class="size-section">
                <p class="size-label">
                    Tamanho:
                    <strong id="tamanho-selecionado">—</strong>
                </p>

                <?php if ($tem_estoque_configurado): ?>
                <div class="size-picker" role="group" aria-label="Selecione o tamanho">
                    <?php foreach ($tamanhos_lista as $tam):
                        $qty         = $estoque[$tam];
                        $no_carrinho = $minhas_reservas[$tam] ?? 0;
                        $esgotado    = ($qty <= 0);
                        $pouco       = (!$esgotado && $qty <= 3);

                        $classes = 'size-btn';
                        if ($esgotado) $classes .= ' esgotado';
                        if ($pouco)    $classes .= ' pouco-estoque';
                        if ($no_carrinho > 0) $classes .= ' no-carrinho';

                        if ($no_carrinho > 0) {
                            if ($esgotado) {
                                $badge_texto = "No seu carrinho ({$no_carrinho})";
                                $btn_title   = "Você já reservou {$no_carrinho} un. no seu carrinho (limite atingido)";
                            } else {
                                $badge_texto = "{$qty} rest. ({$no_carrinho} seu)";
                                $btn_title   = "{$qty} restante(s) em estoque ({$no_carrinho} já no seu carrinho)";
                            }
                        } else {
                            if ($esgotado) {
                                $badge_texto = "Esgotado";
                                $btn_title   = "Esgotado ou temporariamente reservado no carrinho de outro cliente";
                            } else {
                                $badge_texto = ($pouco ? "{$qty} rest." : "{$qty} un.");
                                $btn_title   = ($pouco ? "Apenas {$qty} restante(s)" : "{$qty} em estoque");
                            }
                        }
                    ?>
                    <button type="button"
                            class="<?= $classes ?>"
                            data-tamanho="<?= $tam ?>"
                            data-estoque="<?= $qty ?>"
                            data-minhas="<?= $no_carrinho ?>"
                            <?= $esgotado ? 'disabled aria-disabled="true"' : '' ?>
                            onclick="selecionarTamanho(this)"
                            title="<?= htmlspecialchars($btn_title) ?>">
                        <?= $tam ?>
                        <span class="size-qty">
                            <?= $badge_texto ?>
                        </span>
                    </button>
                    <?php endforeach; ?>
                </div>

                <?php if ($total_minhas_reservas > 0): ?>
                    <div class="user-cart-notice">
                        <span>Você possui <strong><?= $total_minhas_reservas ?> unidade(s)</strong> deste produto reservadas no seu carrinho.</span>
                        <a href="carrinho.php">Ir para o Carrinho</a>
                    </div>
                <?php endif; ?>

                <?php if (!$tem_algum_disponivel): ?>
                    <div class="stock-out-notice">
                        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                            <circle cx="12" cy="12" r="10"/>
                            <line x1="12" y1="8" x2="12" y2="12"/>
                            <line x1="12" y1="16" x2="12.01" y2="16"/>
                        </svg>
                        <span>Este produto está temporariamente <strong>esgotado ou reservado</strong> no carrinho de outros clientes.</span>
                    </div>
                <?php endif; ?>

                <div id="estoque-info"></div>
                <p class="size-required-msg" id="size-required-msg">
                    ⚠ Por favor, selecione um tamanho antes de adicionar ao carrinho.
                </p>

                <?php else: ?>
                <!-- Nenhum estoque configurado por tamanho: mostra tamanho principal do produto -->
                <p style="font-size:0.85rem; color:var(--text-secondary); margin-top:8px;">
                    Tamanho disponível: <strong><?= htmlspecialchars($produto['tamanho']) ?></strong>
                </p>
                <?php endif; ?>
            </div>

            <?php if (isset($_SESSION['usuario'])): ?>
                <?php if ($tem_estoque_configurado && !$tem_algum_disponivel): ?>
                    <!-- Produto 100% esgotado / reservado -->
                    <button type="button" class="btn-add-cart btn-add-cart--disabled" disabled aria-disabled="true">
                        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" style="margin-right: 8px;">
                            <circle cx="12" cy="12" r="10"/>
                            <line x1="15" y1="9" x2="9" y2="15"/>
                            <line x1="9" y1="9" x2="15" y2="15"/>
                        </svg>
                        Produto Temporariamente Esgotado
                    </button>
                <?php elseif ($tem_estoque_configurado): ?>
                    <!-- Botão de adicionar ao carrinho com seleção de tamanho -->
                    <a href="#" id="btn-add-cart" class="btn-add-cart" onclick="adicionarAoCarrinho(event)">
                        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" style="margin-right: 8px; vertical-align: -3px;">
                            <path d="M6 2L3 6v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2V6l-3-4z"/>
                            <line x1="3" y1="6" x2="21" y2="6"/>
                            <path d="M16 10a4 4 0 0 1-8 0"/>
                        </svg>
                        Adicionar ao Carrinho
                    </a>
                <?php else: ?>
                    <!-- Sem estoque configurado: link direto (comportamento legado) -->
                    <a href="carrinho.php?acao=add&id=<?= $produto['id'] ?>&tamanho=<?= urlencode($produto['tamanho']) ?>" class="btn-add-cart">
                        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" style="margin-right: 8px; vertical-align: -3px;">
                            <path d="M6 2L3 6v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2V6l-3-4z"/>
                            <line x1="3" y1="6" x2="21" y2="6"/>
                            <path d="M16 10a4 4 0 0 1-8 0"/>
                        </svg>
                        Adicionar ao Carrinho
                    </a>
                <?php endif; ?>
            <?php else: ?>
                <?php if ($tem_estoque_configurado && !$tem_algum_disponivel): ?>
                    <button type="button" class="btn-add-cart btn-add-cart--disabled" disabled aria-disabled="true">
                        Produto Temporariamente Esgotado
                    </button>
                <?php else: ?>
                    <a href="login.php?redirect=<?= urlencode($_SERVER['REQUEST_URI'] ?? '') ?>"
                       class="btn-add-cart btn-add-cart--login">
                        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" style="margin-right: 8px; vertical-align: -3px;">
                            <rect x="3" y="11" width="18" height="11" rx="2" ry="2"/>
                            <path d="M7 11V7a5 5 0 0 1 10 0v4"/>
                        </svg>
                        Entrar para Adicionar ao Carrinho
                    </a>
                <?php endif; ?>
            <?php endif; ?>

            <div class="accordions">
                <div class="accordion-item">
                    <button class="accordion-header" onclick="toggleAccordion(this)" aria-expanded="false">
                        Descrição <span class="icon" aria-hidden="true">+</span>
                    </button>
                    <div class="accordion-content" role="region">
                        <p><?= nl2br(htmlspecialchars($produto['descricao'])) ?></p>
                    </div>
                </div>
            </div>
        </div>
    </main>
<?php endif; ?>

<?php include 'includes/rodape.php'; ?>

<script>
    // ─── Galeria ───────────────────────────────────────────
    const imagens = <?= json_encode($nao_encontrado ? [] : $imagens) ?>;
    let currentIndex = 0;
    const mainImage  = document.getElementById('main-image');
    const thumbnails = document.querySelectorAll('.thumbnail');
    const dots       = document.querySelectorAll('.gallery-dot');

    function updateImage(index) {
        if (!mainImage || imagens.length === 0) return;
        mainImage.style.opacity = '0';
        setTimeout(() => {
            currentIndex = (index + imagens.length) % imagens.length;
            mainImage.src = imagens[currentIndex];
            mainImage.style.opacity = '1';
        }, 200);
        thumbnails.forEach((t, i) => t.classList.toggle('active', i === currentIndex));
        dots.forEach((d, i) => d.classList.toggle('active', i === currentIndex));
    }

    mainImage && (mainImage.style.transition = 'opacity 0.2s ease');
    function nextImage() { updateImage(currentIndex + 1); }
    function prevImage() { updateImage(currentIndex - 1); }

    let touchStartX = 0;
    document.querySelector('.product-main-image-wrapper')?.addEventListener('touchstart', e => {
        touchStartX = e.touches[0].clientX;
    });
    document.querySelector('.product-main-image-wrapper')?.addEventListener('touchend', e => {
        const diff = touchStartX - e.changedTouches[0].clientX;
        if (Math.abs(diff) > 50) diff > 0 ? nextImage() : prevImage();
    });

    // ─── Seleção de tamanho ────────────────────────────────
    let tamanhoSelecionado = null;
    const produtoId = <?= (int)($produto['id'] ?? 0) ?>;

    function selecionarTamanho(btn) {
        if (btn.disabled) return;

        // Remove seleção anterior
        document.querySelectorAll('.size-btn').forEach(b => b.classList.remove('selected'));
        btn.classList.add('selected');

        tamanhoSelecionado = btn.dataset.tamanho;
        const qty = parseInt(btn.dataset.estoque, 10);
        const minhas = parseInt(btn.dataset.minhas || '0', 10);

        // Atualiza label
        document.getElementById('tamanho-selecionado').textContent = tamanhoSelecionado;

        // Atualiza badge de estoque
        const infoEl = document.getElementById('estoque-info');
        if (infoEl) {
            let badgeClass = 'ok';
            let msg = '';

            if (qty <= 0) {
                badgeClass = 'out';
                msg = minhas > 0
                    ? `Limite atingido (${minhas} un. no seu carrinho)`
                    : 'Esgotado (sem unidades disponíveis)';
            } else if (qty <= 3) {
                badgeClass = 'low';
                msg = `Apenas ${qty} unidade${qty !== 1 ? 's' : ''} restante${qty !== 1 ? 's' : ''}`;
                if (minhas > 0) msg += ` (${minhas} já no seu carrinho)`;
            } else {
                badgeClass = 'ok';
                msg = `${qty} unidades disponíveis`;
                if (minhas > 0) msg += ` (${minhas} já no seu carrinho)`;
            }

            infoEl.innerHTML = `<span class="stock-badge ${badgeClass}">
                <svg width="10" height="10" viewBox="0 0 24 24" fill="currentColor">
                    <circle cx="12" cy="12" r="10"/>
                </svg>
                ${msg}
            </span>`;
        }

        // Esconde aviso de obrigatoriedade
        const reqMsg = document.getElementById('size-required-msg');
        if (reqMsg) reqMsg.style.display = 'none';
    }

    function adicionarAoCarrinho(e) {
        e.preventDefault();
        if (!tamanhoSelecionado) {
            const reqMsg = document.getElementById('size-required-msg');
            if (reqMsg) {
                reqMsg.style.display = 'block';
                reqMsg.style.animation = 'none';
                void reqMsg.offsetWidth; // reflow
                reqMsg.style.animation = '';
            }
            return;
        }

        const selectedBtn = document.querySelector(`.size-btn[data-tamanho="${tamanhoSelecionado}"]`);
        const qtyDisponivel = parseInt(selectedBtn?.dataset.estoque || '0', 10);
        if (qtyDisponivel <= 0) {
            alert('Não há unidades disponíveis deste tamanho no momento.');
            return;
        }

        window.location.href = `carrinho.php?acao=add&id=${produtoId}&tamanho=${encodeURIComponent(tamanhoSelecionado)}`;
    }

    // ─── Accordion ─────────────────────────────────────────
    function toggleAccordion(element) {
        const content  = element.nextElementSibling;
        const icon     = element.querySelector('.icon');
        const isOpen   = element.getAttribute('aria-expanded') === 'true';

        document.querySelectorAll('.accordion-header').forEach(h => {
            if (h !== element) {
                h.setAttribute('aria-expanded', 'false');
                h.nextElementSibling.style.maxHeight = null;
                h.querySelector('.icon').textContent = '+';
            }
        });

        if (isOpen) {
            content.style.maxHeight = null;
            icon.textContent = '+';
            element.setAttribute('aria-expanded', 'false');
        } else {
            content.style.maxHeight = content.scrollHeight + 'px';
            icon.textContent = '−';
            element.setAttribute('aria-expanded', 'true');
        }
    }
</script>
</body>
</html>
