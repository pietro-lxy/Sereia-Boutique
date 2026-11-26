<?php
/**
 * api/index.php — Front Controller único para o Vercel (plano Hobby: máx. 12 funções)
 *
 * Roteia todas as requisições PHP através de 1 única Serverless Function,
 * mantendo 100% de compatibilidade com a estrutura original do WAMP.
 */

$root = dirname(__DIR__);
chdir($root);

$uriPath = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
$uriPath = ltrim($uriPath, '/');

// Raiz -> index.php
if ($uriPath === '' || $uriPath === '/') {
    $uriPath = 'index.php';
}

// Bloqueia acesso direto a pastas internas ou path traversal
if (
    str_contains($uriPath, '..') ||
    str_starts_with($uriPath, 'includes/') ||
    str_starts_with($uriPath, 'api/') ||
    str_starts_with($uriPath, '.')
) {
    http_response_code(403);
    exit('Acesso negado.');
}

// Só permite arquivos .php na raiz do projeto
$arquivo = basename($uriPath);
$caminhoCompleto = $root . DIRECTORY_SEPARATOR . $arquivo;

if (!str_ends_with($arquivo, '.php') || !is_file($caminhoCompleto)) {
    http_response_code(404);
    exit('Página não encontrada.');
}

// Ajusta variáveis de servidor para que basename($_SERVER['PHP_SELF']) funcione no cabecalho.php
$_SERVER['PHP_SELF']    = '/' . $arquivo;
$_SERVER['SCRIPT_NAME'] = '/' . $arquivo;

require $caminhoCompleto;
