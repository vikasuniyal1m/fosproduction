<?php
include './db.php';
header('Content-Type: application/json');

$products = $conn->query("SELECT id, name, price FROM products WHERE status='active'");
$result = [];

while($product = $products->fetch_assoc()) {
    $result[] = $product;
}

echo json_encode($result);
?>