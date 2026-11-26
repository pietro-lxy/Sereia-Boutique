<?php
session_start();
require_once 'includes/functions.php';
requireAdmin();
require_once 'includes/conexao.php';

$id = intval($_GET['id'] ?? 0);

if ($id > 0) {
    // Produtos com histórico de pedidos/movimentações são protegidos por FK (RESTRICT)
    try {
        $stmt_del = $conn->prepare("DELETE FROM produtos WHERE id = ?");
        $stmt_del->bind_param("i", $id);

        if ($stmt_del->execute() && $stmt_del->affected_rows > 0) {
            // Remove toda a pasta de imagens do produto (uploads/produtos/{id}/)
            removerPastaProduto($id);
        }

        $stmt_del->close();
    } catch (mysqli_sql_exception $e) {
        // Mantém o produto: possui pedidos vinculados
    }
}

header('Location: admin_produtos.php');
exit();
?>