<?php
require_once __DIR__ . '/../includes/bootstrap.php';
exigir_api_key();

$campos = 'id, nome, telefone, email, cpf, created_at';

if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    $id = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);
    $cpf = so_digitos((string) ($_GET['cpf'] ?? ''));
    if ($id) {
        $stmt = db()->prepare("SELECT $campos FROM clientes WHERE id = :v");
        $stmt->execute([':v' => $id]);
    } elseif (strlen($cpf) === 11) {
        $stmt = db()->prepare("SELECT $campos FROM clientes WHERE cpf = :v");
        $stmt->execute([':v' => $cpf]);
    } else {
        responder_json(['erro' => 'Informe id ou cpf (11 dígitos).'], 400);
    }
    $cliente = $stmt->fetch();
    responder_json(['existe' => (bool) $cliente, 'cliente' => $cliente ?: null], $cliente ? 200 : 404);
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $d = json_decode((string) file_get_contents('php://input'), true);
    if (!is_array($d)) {
        responder_json(['erro' => 'Corpo JSON inválido.'], 400);
    }
    $nome = trim((string) ($d['nome'] ?? ''));
    $telefone = trim((string) ($d['telefone'] ?? ''));
    $email = mb_strtolower(trim((string) ($d['email'] ?? '')));
    $cpf = so_digitos((string) ($d['cpf'] ?? ''));
    $senha = (string) ($d['senha'] ?? '');

    $erros = [];
    if (!texto_valido($nome, 3, 100)) $erros['nome'] = 'Nome inválido.';
    if (strlen(so_digitos($telefone)) < 10 || strlen(so_digitos($telefone)) > 11) $erros['telefone'] = 'Telefone inválido.';
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) $erros['email'] = 'E-mail inválido.';
    if (!cpf_valido($cpf)) $erros['cpf'] = 'CPF inválido.';
    if (strlen($senha) < 8) $erros['senha'] = 'Senha com no mínimo 8 caracteres.';
    if ($erros) {
        responder_json(['erro' => 'Dados inválidos.', 'campos' => $erros], 422);
    }

    try {
        $stmt = db()->prepare('INSERT INTO clientes (nome, telefone, email, cpf, senha) VALUES (:n, :t, :e, :c, :s)');
        $stmt->execute([':n' => $nome, ':t' => $telefone, ':e' => $email, ':c' => $cpf, ':s' => password_hash($senha, PASSWORD_DEFAULT)]);
    } catch (PDOException $e) {
        if ($e->getCode() === '23000') {
            responder_json(['erro' => 'E-mail ou CPF já cadastrado.'], 409);
        }
        throw $e;
    }
    responder_json(['id' => (int) db()->lastInsertId()], 201);
}

responder_json(['erro' => 'Método não permitido.'], 405);
