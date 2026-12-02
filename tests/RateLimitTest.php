<?php

use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../php/http.php';
require_once __DIR__ . '/../php/rate_limit.php';

class RateLimitTest extends TestCase
{
    private mysqli $conn;
    private string $ipTeste = '198.51.100.42';

    protected function setUp(): void
    {
        $this->conn = new mysqli(
            getenv('DB_HOST') ?: 'localhost',
            getenv('DB_USER') ?: 'pnld',
            getenv('DB_PASSWORD') ?: '123456',
            getenv('DB_NAME') ?: 'SistemaHBL'
        );

        $_SERVER['REMOTE_ADDR'] = $this->ipTeste;
        unset($_SERVER['HTTP_X_FORWARDED_FOR']);
        limparRateLimit('login:' . $this->ipTeste);
    }

    protected function tearDown(): void
    {
        limparRateLimit('login:' . $this->ipTeste);
        $this->conn->close();

        $_POST = [];
        $_SESSION = [];
        unset($_SERVER['REMOTE_ADDR'], $_SERVER['REQUEST_METHOD']);
    }

    public function testDeveBloquearRequisicoesAposExcederRateLimitNoLogin(): void
    {
        $conn = $this->conn;
        $_SERVER['REQUEST_METHOD'] = 'POST';
        $_POST = [
            'matricula' => '999999999',
            'senha' => 'senha_errada',
        ];
        $_SESSION = [];

        // As 5 primeiras tentativas dentro da janela devem ser processadas normalmente (sem HTTP 429)
        for ($i = 0; $i < 5; $i++) {
            ob_start();
            include __DIR__ . '/../login.php';
            $saida = (string) ob_get_clean();

            $this->assertStringContainsString('Matrícula ou senha inválida.', $saida);
        }

        // A 6ª tentativa consecutiva deve ser bloqueada com HTTP 429 e cabeçalho Retry-After
        $excecaoCapturada = null;
        ob_start();
        try {
            include __DIR__ . '/../login.php';
        } catch (EncerramentoException $e) {
            $excecaoCapturada = $e;
        } finally {
            ob_end_clean();
        }

        $this->assertInstanceOf(
            EncerramentoException::class,
            $excecaoCapturada,
            'A 6ª requisição consecutiva deve ser bloqueada pelo rate limit.'
        );
        $this->assertSame(429, $excecaoCapturada->status);

        $cabecalhosRetryAfter = array_filter(
            $excecaoCapturada->cabecalhos,
            static fn (string $cabecalho): bool => str_starts_with($cabecalho, 'Retry-After:')
        );
        $this->assertNotEmpty(
            $cabecalhosRetryAfter,
            'A resposta HTTP 429 deve incluir o cabeçalho Retry-After.'
        );
    }
}
