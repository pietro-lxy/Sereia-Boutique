<?php
/**
 * includes/cloudinary.php — Helper para upload de imagens no Cloudinary
 *
 * Usa a API REST do Cloudinary diretamente via cURL (sem SDK),
 * evitando a necessidade do Composer em ambientes simples.
 *
 * Documentação: https://cloudinary.com/documentation/image_upload_api_reference
 *
 * Uso:
 *   require_once __DIR__ . '/cloudinary.php';
 *   $resultado = cloudinaryUpload('/tmp/foto.jpg', 'sereia/produtos/42');
 *   // $resultado['url']       → URL pública permanente
 *   // $resultado['public_id'] → ID para deletar/transformar depois
 */

require_once __DIR__ . '/env.php';

/**
 * Faz upload de um arquivo para o Cloudinary.
 *
 * @param  string      $caminho_tmp  Caminho do arquivo temporário ($_FILES[...]['tmp_name'])
 * @param  string|null $pasta        Sub-pasta dentro do CLOUDINARY_FOLDER (ex: "42")
 * @return array{url: string, public_id: string}|null  Null em caso de erro.
 */
function cloudinaryUpload(string $caminho_tmp, ?string $pasta = null): ?array
{
    $cloud  = env('CLOUDINARY_CLOUD_NAME');
    $key    = env('CLOUDINARY_API_KEY');
    $secret = env('CLOUDINARY_API_SECRET');
    $folder = env('CLOUDINARY_FOLDER', 'sereia_boutique/produtos');

    if (!$cloud || !$key || !$secret) {
        error_log('[Cloudinary] Credenciais não configuradas.');
        return null;
    }

    // Monta a pasta final
    if ($pasta !== null && $pasta !== '') {
        $folder = rtrim($folder, '/') . '/' . ltrim($pasta, '/');
    }

    $timestamp = time();
    $params_to_sign = "folder={$folder}&timestamp={$timestamp}";
    $signature = hash('sha256', $params_to_sign . $secret);

    $endpoint = "https://api.cloudinary.com/v1_1/{$cloud}/image/upload";

    $postFields = [
        'file'      => new CURLFile($caminho_tmp),
        'api_key'   => $key,
        'timestamp' => $timestamp,
        'folder'    => $folder,
        'signature' => $signature,
    ];

    $ch = curl_init($endpoint);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_POST           => true,
        CURLOPT_POSTFIELDS     => $postFields,
        CURLOPT_TIMEOUT        => 30,
    ]);

    $response = curl_exec($ch);
    $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $curlErr  = curl_error($ch);
    curl_close($ch);

    if ($curlErr) {
        error_log("[Cloudinary] cURL error: {$curlErr}");
        return null;
    }

    $data = json_decode($response, true);

    if ($httpCode !== 200 || empty($data['secure_url'])) {
        error_log("[Cloudinary] Upload falhou ({$httpCode}): " . ($data['error']['message'] ?? $response));
        return null;
    }

    return [
        'url'       => $data['secure_url'],
        'public_id' => $data['public_id'],
    ];
}

/**
 * Remove uma imagem do Cloudinary pelo public_id.
 *
 * @param  string $public_id  O public_id retornado no upload.
 * @return bool
 */
function cloudinaryDelete(string $public_id): bool
{
    $cloud  = env('CLOUDINARY_CLOUD_NAME');
    $key    = env('CLOUDINARY_API_KEY');
    $secret = env('CLOUDINARY_API_SECRET');

    if (!$cloud || !$key || !$secret || $public_id === '') return false;

    $timestamp = time();
    $signature = hash('sha256', "public_id={$public_id}&timestamp={$timestamp}{$secret}");

    $endpoint = "https://api.cloudinary.com/v1_1/{$cloud}/image/destroy";

    $ch = curl_init($endpoint);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_POST           => true,
        CURLOPT_POSTFIELDS     => http_build_query([
            'public_id' => $public_id,
            'api_key'   => $key,
            'timestamp' => $timestamp,
            'signature' => $signature,
        ]),
        CURLOPT_TIMEOUT        => 15,
    ]);

    $response = curl_exec($ch);
    curl_close($ch);

    $data = json_decode($response, true);
    return ($data['result'] ?? '') === 'ok';
}

/**
 * Detecta se a aplicação está rodando em produção (Vercel).
 */
function emProducao(): bool
{
    return env('APP_ENV') === 'production';
}
