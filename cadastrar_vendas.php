<?php
require_once "conexao.php";

if($_SERVER["REQUEST_METHOD"] != "POST"){
    header("Location: nova_venda.php");
    exit;
}

$id_cliente = filter_input(INPUT_POST, "id_cliente", FILTER_VALIDATE_INT);
$id_atendente = filter_input(INPUT_POST, "id_atendente", FILTER_VALIDATE_INT);
$status_prospecao = $_POST["status_prospecao"] ?? "contado";
$valor_estimado = str_replace(',', '.', $_POST['valor_estimado'] ?? '0');
$observacoes = trim($_POST["observacoes"] ?? "");

$status_validos = ["contatado", "negociando", "fechado", "perdido"];

if (!$id_cliente || !$id_atendente) {
    header('Location: nova_venda.php?erro=' . urlencode('Selecione o cliente e o atendente.'));
    exit;
}

if (!in_array($status_prospeccao, $status_validos)) {
    header('Location: nova_venda.php?erro=' . urlencode('Status de prospecção inválido.'));
    exit;
}

if (!is_numeric($valor_estimado) || $valor_estimado < 0) {
    header('Location: nova_venda.php?erro=' . urlencode('Valor estimado inválido.'));
    exit;
}

// 3. Insere no banco de dados
try {
    $sql = "INSERT INTO vendas_crm (id_cliente, id_atendente, status_prospeccao, valor_estimado, observacoes) 
            VALUES (:id_cliente, :id_atendente, :status_prospeccao, :valor_estimado, :observacoes)";
    
    $stmt = $pdo->prepare($sql);
    $stmt->execute([
        ':id_cliente'        => $id_cliente,
        ':id_atendente'      => $id_atendente,
        ':status_prospeccao' => $status_prospeccao,
        ':valor_estimado'    => $valor_estimado,
        ':observacoes'       => $observacoes
    ]);

    header('Location: nova_venda.php?sucesso=1');
    exit;

} catch (PDOException $e) {
    header('Location: nova_venda.php?erro=' . urlencode('Erro no banco: ' . $e->getMessage()));
    exit;
}
?>