<?php
require_once 'conexao.php';

$sql = "SELECT * FROM vendas_crm";
$stmt = $pdo->prepare($sql);
$stmt->execute();

$vendas = $stmt->fetchAll(PDO::FETCH_ASSOC);
?>
<!DOCTYPE html>
<html lang="pt-br">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Vendas Ativas</title>
</head>
<body>
    <h1>Vendas Ativas</h1>
    <table>
        <tr>
            <th>ID</th>
            <th>STATUS</th>
            <th>DATA</th>
        </tr>
        <?php foreach ($vendas as $venda): ?>
        <tr>
            <td><?php echo $venda['id']; ?></td>
            <td><?php echo $venda['status_prospeccao']; ?></td>
            <td><?php echo $venda['create_at']; ?></td>
        <?php endforeach; ?>
        </tr>
    </table>
</body>
</html>