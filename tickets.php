<?php 
require_once 'conexao.php';

$sql = "SELECT * FROM tickets";
$stmt = $pdo->prepare($sql);
$stmt->execute();
$tickets = $stmt->fetchAll(PDO::FETCH_ASSOC);
?>
<!DOCTYPE html>
<html lang="pt-br">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Tickets</title>
</head>
<body>
    <h1>Tickets</h1>
    <table>
        <tr>
            <th>EM ABERTO</th>
            <th>EM ANDAMENTO</th>
            <th>FINALIZADO</th>
        </tr>
        <?php foreach ($tickets as $ticket): ?>
        <tr>
            <td><?php echo $ticket['aberto']; ?></td>
            <td><?php echo $ticket['em_andamento']; ?></td>
            <td><?php echo $ticket['resolvido']; ?></td>
        </tr>
        <?php endforeach; ?>
    </table>
</body>
</html>