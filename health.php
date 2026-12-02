<?php

if (!headers_sent()) {
    header('Content-Type: application/json; charset=UTF-8');
}

$responderHealth = static function (int $statusCode, string $status, string $databaseStatus): void {
    if (!headers_sent()) {
        http_response_code($statusCode);
    }
    echo json_encode([
        'status' => $status,
        'timestamp' => gmdate('Y-m-d\TH:i:s\Z'),
        'service' => 'Sistema HBL - PNLD',
        'environment' => getenv('APP_ENV') ?: 'production',
        'php_version' => PHP_VERSION,
        'checks' => [
            'database' => $databaseStatus,
        ],
    ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
};

$host = getenv('DB_HOST');
$user = getenv('DB_USER');
$password = getenv('DB_PASSWORD');
$database = getenv('DB_NAME');

if (!$host || !$user || !$database) {
    $responderHealth(503, 'DOWN', 'DOWN');
    return;
}

mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

try {
    $conn = new mysqli($host, $user, $password ?: '', $database);
    $resultado = $conn->query('SELECT 1');
    if ($resultado instanceof mysqli_result) {
        $resultado->free();
    }
    $conn->close();
    $responderHealth(503, 'DOWN', 'DOWN'); // Falha intencional para experimento do Quality Gate
} catch (\Throwable $e) {
    $responderHealth(503, 'DOWN', 'DOWN');
}
