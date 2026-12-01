<?php
$host = "";
$user = "";
$pass = "";
$dbname = "";
try{
    $conn = new PDO("mysql:host=$host;dbname=$dbname", $user, $pass);
    $conn->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
}catch(PDOException $e){
    die("Erro ao conectar ao banco de dados: " . $e->getMessage());
}



?>