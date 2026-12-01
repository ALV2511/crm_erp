<?php 
require_once "conexao.php";
$id = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);

if ($id) {
    try {
        $stmt = $pdo->prepare("DELETE FROM usuarios WHERE id = :id");
        $stmt->bindValue(':id', $id, PDO::PARAM_INT);
        $stmt->execute();

        
        header("Location: index.php?msg=excluido");
        exit;
    } catch (PDOException $e) {
        die("Erro ao excluir registro: " . $e->getMessage());
    }
} else {
    
    header("Location: index.php?msg=erro");
    exit;
}
?>