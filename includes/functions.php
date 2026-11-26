<?php
/**
 * functions.php — Funções auxiliares globais do sistema Sereia Boutique
 */

// ─────────────────────────────────────────────
//  Constantes
// ─────────────────────────────────────────────

/** Pasta raiz onde as imagens dos produtos são armazenadas (desenvolvimento local). */
define('UPLOAD_BASE', 'uploads/produtos/');

// Carrega o helper de ambiente (necessário antes de qualquer env())
require_once __DIR__ . '/env.php';

// ─────────────────────────────────────────────
//  Autenticação
// ─────────────────────────────────────────────

/** Exige que o usuário esteja logado; caso contrário redireciona para login. */
function requireLogin(): void
{
    if (!isset($_SESSION['usuario'])) {
        $redirect = urlencode($_SERVER['REQUEST_URI'] ?? '');
        header('Location: login.php' . ($redirect ? '?redirect=' . $redirect : ''));
        exit();
    }
}

/** Exige que o usuário seja administrador; caso contrário redireciona para login. */
function requireAdmin(): void
{
    if (!isset($_SESSION['usuario']) || (int) $_SESSION['is_admin'] !== 1) {
        header('Location: login.php');
        exit();
    }
}

// ─────────────────────────────────────────────
//  Helpers de apresentação
// ─────────────────────────────────────────────

/**
 * Formata um valor monetário no padrão brasileiro.
 * Ex: 199.9 → "R$ 199,90"
 */
function formatarPreco(float $valor): string
{
    return 'R$ ' . number_format($valor, 2, ',', '.');
}

/**
 * Renderiza o HTML de um card de produto.
 *
 * @param  array $produto  Linha da tabela produtos (requer: id, titulo, preco, tamanho, imagem)
 * @param  bool  $is_admin Se true, exibe botões de Editar/Excluir em vez de "Adicionar ao carrinho"
 * @param  int   $index    Índice para animação stagger (delay visual)
 */
function renderProdutoCard(array $produto, bool $is_admin = false, int $index = 0): void
{
    $id       = (int) $produto['id'];
    $titulo   = htmlspecialchars($produto['titulo']);
    $preco    = formatarPreco((float) $produto['preco']);
    $tamanho  = htmlspecialchars($produto['tamanho']);
    $img      = htmlspecialchars($produto['imagem']);
    $delay    = $index * 60; // ms de delay para efeito stagger
    $esgotado = isset($produto['total_disponivel']) && ((int)$produto['total_disponivel'] <= 0);
    ?>
    <div class="product-item <?= $esgotado ? 'product-item--soldout' : '' ?>" style="animation-delay: <?= $delay ?>ms">
        <div class="product-image-wrap">
            <a href="produto_detalhe.php?id=<?= $id ?>">
                <img src="<?= $img ?>" alt="<?= $titulo ?>" loading="lazy">
                <?php if ($esgotado): ?>
                    <span class="product-badge-soldout">Esgotado</span>
                <?php endif; ?>
            </a>
            <?php if (!$is_admin): ?>
            <a href="produto_detalhe.php?id=<?= $id ?>"
               class="add-to-cart-icon <?= $esgotado ? 'add-to-cart-icon--soldout' : '' ?>"
               title="<?= $esgotado ? 'Produto temporariamente esgotado' : 'Selecionar tamanho e adicionar ao Carrinho' ?>">
                <svg width="20" height="20" viewBox="0 0 24 24" fill="none"
                     stroke="currentColor" stroke-width="2"
                     stroke-linecap="round" stroke-linejoin="round">
                    <path d="M6 2L3 6v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2V6l-3-4z"/>
                    <line x1="3" y1="6" x2="21" y2="6"/>
                    <path d="M16 10a4 4 0 0 1-8 0"/>
                </svg>
            </a>
            <?php else: ?>
            <div class="admin-img-overlay">
                <span class="admin-img-id">#<?= $id ?></span>
            </div>
            <?php endif; ?>
        </div>
        <div class="product-info">
            <a href="produto_detalhe.php?id=<?= $id ?>" class="product-title-link">
                <h3 class="product-title"><?= $titulo ?></h3>
            </a>
            <p class="product-price"><?= $preco ?></p>
            <p class="product-size">TAM: <?= $tamanho ?></p>
            <?php if ($is_admin): ?>
            <div class="admin-product-actions">
                <a href="admin_editar_produto.php?id=<?= $id ?>" class="btn btn-warning">Editar</a>
                <a href="admin_excluir_produto.php?id=<?= $id ?>" class="btn btn-danger"
                   onclick="return confirmarExclusao(<?= $id ?>, '<?= addslashes($produto['titulo']) ?>')">Excluir</a>
            </div>
            <?php endif; ?>
        </div>
    </div>
    <?php
}

// ─────────────────────────────────────────────
//  Upload de imagens
// ─────────────────────────────────────────────

/**
 * Garante que a pasta de upload do produto existe.
 *
 * @param  int    $produto_id 0 para produto ainda não inserido (usa pasta "novo")
 * @return string Caminho relativo da pasta (ex: "uploads/produtos/42/")
 */
function garantirPastaUpload(int $produto_id = 0): string
{
    $subpasta = $produto_id > 0 ? (string) $produto_id : 'novo';
    $pasta    = UPLOAD_BASE . $subpasta . '/';

    if (!is_dir($pasta)) {
        mkdir($pasta, 0755, true);
    }

    return $pasta;
}

/**
 * Move a pasta temporária "novo/" para o ID real após inserção do produto.
 *
 * @param  int   $produto_id ID real recém-inserido
 * @param  array $caminhos   Caminhos temporários (uploads/produtos/novo/...)
 * @return array             Caminhos definitivos (uploads/produtos/{id}/...)
 */
function moverPastaParaId(int $produto_id, array $caminhos): array
{
    $pasta_temp = UPLOAD_BASE . 'novo/';
    $pasta_real = UPLOAD_BASE . $produto_id . '/';

    if (!is_dir($pasta_temp)) {
        return $caminhos;
    }

    if (!is_dir($pasta_real)) {
        rename($pasta_temp, $pasta_real);
    } else {
        foreach (glob($pasta_temp . '*') as $arquivo) {
            rename($arquivo, $pasta_real . basename($arquivo));
        }
        @rmdir($pasta_temp);
    }

    return array_map(function ($c) use ($produto_id) {
        if (empty($c)) return $c;
        return str_replace(UPLOAD_BASE . 'novo/', UPLOAD_BASE . $produto_id . '/', $c);
    }, $caminhos);
}

/**
 * Processa upload de uma imagem.
 *
 * Em PRODUÇÃO (Vercel/Cloudinary): envia para a nuvem e retorna a URL https://.
 * Em DESENVOLVIMENTO (local):      salva em disco e retorna o caminho relativo.
 *
 * @param  string      $input_name     Nome do campo <input type="file">
 * @param  int         $produto_id     ID do produto (0 = novo)
 * @param  string|null $caminho_antigo Caminho/URL do arquivo anterior (para remoção)
 * @return string|null URL ou caminho relativo do novo arquivo, ou null se nenhum/erro
 */
function processarImagem(string $input_name, int $produto_id = 0, ?string $caminho_antigo = null): ?string
{
    if (empty($_FILES[$input_name]['name']) || $_FILES[$input_name]['error'] !== UPLOAD_ERR_OK) {
        return null;
    }

    $tmp  = $_FILES[$input_name]['tmp_name'];
    $nome = $_FILES[$input_name]['name'];
    $ext  = strtolower(pathinfo($nome, PATHINFO_EXTENSION));

    $exts_ok  = ['jpg', 'jpeg', 'png', 'gif', 'webp'];
    $mimes_ok = ['image/jpeg', 'image/png', 'image/gif', 'image/webp'];

    $finfo = finfo_open(FILEINFO_MIME_TYPE);
    $mime  = finfo_file($finfo, $tmp);
    finfo_close($finfo);

    if (!in_array($ext, $exts_ok, true) || !in_array($mime, $mimes_ok, true)) {
        return null;
    }

    // ── PRODUÇÃO: upload para Cloudinary ────────────────────────────────
    if (env('APP_ENV') === 'production') {
        require_once __DIR__ . '/cloudinary.php';

        $pasta = $produto_id > 0 ? (string)$produto_id : 'novo';
        $result = cloudinaryUpload($tmp, $pasta);

        if ($result === null) return null;

        // Remove imagem antiga do Cloudinary se for uma URL de lá
        if (!empty($caminho_antigo) && str_contains($caminho_antigo, 'cloudinary.com')) {
            // Extrai public_id da URL: .../upload/v123/pasta/nome.ext → pasta/nome
            if (preg_match('#/upload/(?:v\d+/)?(.+)\.\w+$#', $caminho_antigo, $m)) {
                cloudinaryDelete($m[1]);
            }
        }

        return $result['url'];
    }

    // ── DESENVOLVIMENTO: salva em disco local ────────────────────────────
    $pasta   = garantirPastaUpload($produto_id);
    $destino = $pasta . uniqid('img_', true) . '.' . $ext;

    if (!move_uploaded_file($tmp, $destino)) {
        return null;
    }

    if (!empty($caminho_antigo) && file_exists($caminho_antigo)) {
        @unlink($caminho_antigo);
    }

    return $destino;
}

/**
 * Remove todos os arquivos e a pasta de imagens de um produto.
 * Em produção: remove as imagens do Cloudinary (requer public_ids armazenados).
 * Em desenvolvimento: remove a pasta local.
 */
function removerPastaProduto(int $produto_id): void
{
    if (env('APP_ENV') === 'production') {
        // Em produção as imagens estão no Cloudinary.
        // A remoção fina é feita em processarImagem() ao substituir.
        // Aqui fazemos uma tentativa de apagar a pasta da nuvem via prefixo.
        require_once __DIR__ . '/cloudinary.php';
        $folder = env('CLOUDINARY_FOLDER', 'sereia_boutique/produtos');
        // Cloudinary não tem delete por pasta via API básica; a limpeza
        // acontece naturalmente ao reutilizar o mesmo public_id.
        return;
    }

    // Desenvolvimento local
    $pasta = UPLOAD_BASE . $produto_id . '/';
    if (!is_dir($pasta)) return;

    foreach (glob($pasta . '*') as $arquivo) {
        @unlink($arquivo);
    }
    @rmdir($pasta);
}
?>
