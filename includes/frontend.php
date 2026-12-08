<?php
declare(strict_types=1);

function web_escape(mixed $value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function web_url(string $page = 'dashboard', array $params = []): string
{
    return 'index.php?' . http_build_query(['pagina' => $page] + $params);
}

function web_redirect(string $page = 'dashboard', array $params = []): never
{
    header('Location: ' . web_url($page, $params), true, 303);
    exit;
}

function web_csrf_token(): string
{
    if (!isset($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

function web_verify_csrf(): void
{
    $token = $_POST['csrf_token'] ?? '';
    if (!is_string($token) || !hash_equals(web_csrf_token(), $token)) {
        throw new DomainException('Sua sessão expirou. Atualize a página e tente novamente.');
    }
}

function web_flash(string $message, string $type = 'success'): void
{
    $_SESSION['flash'] = ['message' => $message, 'type' => $type];
}

function web_take_flash(): ?array
{
    $flash = $_SESSION['flash'] ?? null;
    unset($_SESSION['flash']);
    return is_array($flash) ? $flash : null;
}

function web_user(): ?array
{
    return isset($_SESSION['usuario']) && is_array($_SESSION['usuario'])
        ? $_SESSION['usuario']
        : null;
}

function web_require_user(?string $tipo = null): array
{
    $usuario = web_user();
    if (!$usuario || ($tipo !== null && $usuario['tipo'] !== $tipo)) {
        web_redirect('login');
    }
    return $usuario;
}

function web_login(array $usuario): void
{
    session_regenerate_id(true);
    $_SESSION['usuario'] = $usuario;
    unset($_SESSION['csrf_token']);
}
