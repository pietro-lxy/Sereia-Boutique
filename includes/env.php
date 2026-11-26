<?php
/**
 * includes/env.php — Carregador de variáveis de ambiente
 *
 * Em desenvolvimento local: lê o arquivo .env da raiz do projeto.
 * Em produção (Vercel):     as variáveis já estão no $_ENV / getenv().
 *
 * Uso: require_once __DIR__ . '/env.php';
 *      $val = env('DB_HOST', 'fallback');
 */

/**
 * Lê uma variável de ambiente com suporte a fallback.
 */
function env(string $key, mixed $default = null): mixed
{
    $val = $_ENV[$key] ?? getenv($key);
    if ($val === false || $val === null || $val === '') {
        return $default;
    }
    return $val;
}

// ── Carrega .env local somente fora do Vercel ────────────────────────────
// No Vercel, APP_ENV já vem como "production" via painel de variáveis.
$envFile = dirname(__DIR__) . DIRECTORY_SEPARATOR . '.env';

if (file_exists($envFile) && (env('APP_ENV') !== 'production')) {
    $lines = file($envFile, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
    foreach ($lines as $line) {
        $line = trim($line);
        // Ignora comentários
        if ($line === '' || str_starts_with($line, '#')) continue;
        // Formato: CHAVE=valor  ou  CHAVE="valor"
        if (!str_contains($line, '=')) continue;
        [$chave, $valor] = explode('=', $line, 2);
        $chave = trim($chave);
        $valor = trim($valor, " \t\"'");
        if ($chave !== '' && !isset($_ENV[$chave])) {
            $_ENV[$chave] = $valor;
            putenv("{$chave}={$valor}");
        }
    }
}
