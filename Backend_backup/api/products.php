<?php

header("Content-Type: application/json");

require_once __DIR__ . "/../controllers/ProductController.php";

$controller = new ProductController();

echo json_encode([
    "success" => true,
    "data" => $controller->index()
]);