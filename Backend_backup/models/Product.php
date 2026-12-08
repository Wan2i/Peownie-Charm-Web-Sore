<?php

class Product
{
    public function getAllProducts(): array
    {
        return [
            [
                "id" => 1,
                "name" => "Star Charm",
                "price" => 15.00
            ],
            [
                "id" => 2,
                "name" => "Heart Charm",
                "price" => 12.00
            ]
        ];
    }
}