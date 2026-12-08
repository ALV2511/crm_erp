<?php
declare(strict_types=1);

(function (string $arquivo): void {
    if (!is_file($arquivo)) {
        return;
    }
    foreach (file($arquivo, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) as $linha) {
        $linha = trim($linha);
        if ($linha === '' || $linha[0] === '#' || !str_contains($linha, '=')) {
            continue;
        }
        [$chave, $valor] = array_map('trim', explode('=', $linha, 2));
        $_ENV[$chave] = trim($valor, "\"'");
    }
})(__DIR__ . '/../.env');

function env(string $chave, string $padrao = ''): string
{
    return $_ENV[$chave] ?? (getenv($chave) !== false ? (string) getenv($chave) : $padrao);
}

date_default_timezone_set('America/Sao_Paulo');
ini_set('display_errors', '0');

set_exception_handler(function (Throwable $e): void {
    error_log((string) $e);
    if (PHP_SAPI === 'cli') {
        fwrite(STDERR, $e->getMessage() . PHP_EOL);
        exit(1);
    }
    if (!headers_sent()) {
        http_response_code(500);
    }
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(['erro' => 'Erro interno. Tente novamente.'], JSON_UNESCAPED_UNICODE);
});

function db(): PDO
{
    static $pdo = null;
    if ($pdo === null) {
        $dsn = sprintf('mysql:host=%s;port=%s;dbname=%s;charset=utf8mb4',
            env('DB_HOST', '127.0.0.1'), env('DB_PORT', '3306'), env('DB_NAME', 'senai_erp'));
        try {
            $pdo = new PDO($dsn, env('DB_USER', 'root'), env('DB_PASS'), [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES => false,
            ]);
            $pdo->exec("SET time_zone = '-03:00'");
        } catch (PDOException $e) {
            error_log('Falha de conexão: ' . $e->getMessage());
            responder_json(['erro' => 'Banco de dados indisponível.'], 503);
        }
    }
    return $pdo;
}

function rh_funcionarios_table(): string
{
    $tabela = env('RH_FUNCIONARIOS_TABLE', 'funcionarios');
    if (!preg_match('/\A[A-Za-z_][A-Za-z0-9_]*\z/', $tabela)) {
        throw new RuntimeException('RH_FUNCIONARIOS_TABLE deve conter apenas um nome de tabela válido.');
    }
    return $tabela;
}

function rh_db(): PDO
{
    static $pdo = null;
    if ($pdo === null) {
        rh_funcionarios_table();
        $dsn = sprintf(
            'mysql:host=%s;port=%s;dbname=%s;charset=utf8mb4',
            env('RH_DB_HOST') ?: env('DB_HOST', '127.0.0.1'),
            env('RH_DB_PORT') ?: env('DB_PORT', '3306'),
            env('RH_DB_NAME') ?: env('DB_NAME', 'senai_erp')
        );
        $usuario = env('RH_DB_USER') ?: env('DB_USER', 'root');
        $senha = env('RH_DB_PASS') ?: env('DB_PASS');
        $pdo = new PDO($dsn, $usuario, $senha, [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
        ]);
    }
    return $pdo;
}

function texto_valido(string $v, int $min, int $max): bool
{
    return mb_check_encoding($v, 'UTF-8')
        && !preg_match('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/', $v)
        && mb_strlen($v) >= $min && mb_strlen($v) <= $max;
}

function so_digitos(string $v): string
{
    return preg_replace('/\D+/', '', $v) ?? '';
}

function cpf_valido(string $cpf): bool
{
    $cpf = so_digitos($cpf);
    if (strlen($cpf) !== 11 || preg_match('/^(\d)\1{10}$/', $cpf)) {
        return false;
    }
    for ($t = 9; $t < 11; $t++) {
        $soma = 0;
        for ($i = 0; $i < $t; $i++) {
            $soma += (int) $cpf[$i] * (($t + 1) - $i);
        }
        $digito = ((10 * $soma) % 11) % 10;
        if ((int) $cpf[$t] !== $digito) {
            return false;
        }
    }
    return true;
}

const TIPOS_SUPORTE = [
    'duvida' => 'Dúvida',
    'reembolso' => 'Reembolso',
    'troca' => 'Troca',
    'atraso_entrega' => 'Atraso de entrega',
    'pagamento' => 'Pagamento',
    'outro' => 'Outro',
];

const STATUS_SUPORTE = [
    'aberto' => 'Aberto',
    'em_andamento' => 'Em andamento',
    'resolvido' => 'Resolvido',
];

function registrar_evento(PDO $pdo, string $squad, string $tipo, int $referenciaId, array $payload): void
{
    $stmt = $pdo->prepare('INSERT INTO eventos_integracao (squad_destino, tipo, referencia_id, payload)
                           VALUES (:s, :t, :r, :p)');
    $stmt->execute([
        ':s' => $squad,
        ':t' => $tipo,
        ':r' => $referenciaId,
        ':p' => json_encode($payload, JSON_UNESCAPED_UNICODE),
    ]);
}

function responder_json(array $dados, int $status = 200): never
{
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($dados, JSON_UNESCAPED_UNICODE);
    exit;
}

function exigir_api_key(): void
{
    $esperada = env('API_KEY_INTEGRACAO');
    $enviada = $_SERVER['HTTP_X_API_KEY'] ?? '';
    if ($esperada === '' || !is_string($enviada) || !hash_equals($esperada, $enviada)) {
        responder_json(['erro' => 'Não autorizado'], 401);
    }
}
