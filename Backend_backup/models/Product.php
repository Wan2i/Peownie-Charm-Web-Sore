<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Product extends Model
{
   /**  public function getAllProducts(): array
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
    }*/

    protected $table = 'products';
    protected $primaryKey = 'product_id';

    protected $fillable = ['category_id', 'name', 'image', 'description', 'base_price', 'is_active'];

    public function variants()
    {
        return $this->hasMany(ProductVariant::class, 'product_id', 'product_id');
    }
}