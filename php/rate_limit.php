<?php

/**
 * Obtém o diretório padrão para armazenamento dos contadores de rate limit.
 */
function diretorioRateLimitPadrao(): string
{
    return sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'pnld_rate_limit';
}

/**
 * Obtém o endereço IP do cliente a partir das variáveis de servidor.
 */
function obterIpCliente(): string
{
    $forwardedFor = $_SERVER['HTTP_X_FORWARDED_FOR'] ?? '';
    if (is_string($forwardedFor) && trim($forwardedFor) !== '') {
        $partes = explode(',', $forwardedFor);
        $ip = trim($partes[0]);
        if ($ip !== '') {
            return $ip;
        }
    }

    $remoteAddr = $_SERVER['REMOTE_ADDR'] ?? '';
    if (is_string($remoteAddr) && trim($remoteAddr) !== '') {
        return trim($remoteAddr);
    }

    return '127.0.0.1';
}

/**
 * Gera o caminho do arquivo de controle para uma chave de rate limit.
 */
function caminhoArquivoRateLimit(string $chave, ?string $diretorio = null): string
{
    $dir = $diretorio ?? diretorioRateLimitPadrao();
    return $dir . DIRECTORY_SEPARATOR . sha1($chave) . '.json';
}

/**
 * Verifica e registra uma tentativa para a chave informada dentro da janela de tempo.
 *
 * @return array{permitido: bool, restantes: int, retry_after: int}
 */
function verificarRateLimit(
    string $chave,
    int $limite = 5,
    int $janelaSegundos = 60,
    ?string $diretorio = null,
    ?int $agora = null
): array {
    $dir = $diretorio ?? diretorioRateLimitPadrao();
    if (!is_dir($dir)) {
        mkdir($dir, 0777, true);
    }

    $instanteAtual = $agora ?? time();
    $arquivo = caminhoArquivoRateLimit($chave, $dir);

    $handle = fopen($arquivo, 'c+');
    if ($handle === false) {
        return [
            'permitido' => true,
            'restantes' => max(0, $limite - 1),
            'retry_after' => 0,
        ];
    }

    try {
        flock($handle, LOCK_EX);
        $conteudo = stream_get_contents($handle);
        $dados = is_string($conteudo) && $conteudo !== '' ? json_decode($conteudo, true) : null;

        /** @var array<int, int> $timestamps */
        $timestamps = [];
        if (is_array($dados) && isset($dados['timestamps']) && is_array($dados['timestamps'])) {
            foreach ($dados['timestamps'] as $ts) {
                if (is_int($ts) && ($instanteAtual - $ts) < $janelaSegundos) {
                    $timestamps[] = $ts;
                }
            }
        }

        if (count($timestamps) >= $limite) {
            $maisAntigo = min($timestamps);
            $retryAfter = max(1, ($maisAntigo + $janelaSegundos) - $instanteAtual);

            return [
                'permitido' => false,
                'restantes' => 0,
                'retry_after' => $retryAfter,
            ];
        }

        $timestamps[] = $instanteAtual;

        ftruncate($handle, 0);
        rewind($handle);
        fwrite($handle, (string) json_encode(['timestamps' => $timestamps]));
        fflush($handle);

        return [
            'permitido' => true,
            'restantes' => max(0, $limite - count($timestamps)),
            'retry_after' => 0,
        ];
    } finally {
        flock($handle, LOCK_UN);
        fclose($handle);
    }
}

/**
 * Limpa o histórico de rate limit para uma chave específica.
 */
function limparRateLimit(string $chave, ?string $diretorio = null): void
{
    $arquivo = caminhoArquivoRateLimit($chave, $diretorio);
    if (is_file($arquivo)) {
        unlink($arquivo);
    }
}
