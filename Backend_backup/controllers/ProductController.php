<?php

require_once __DIR__ . "/../models/Product.php";

class ProductController
{
    public function index(): array
    {
        $product = new Product();

        return $product->getAllProducts();
    }
}