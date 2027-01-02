<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ProductVariant extends Model
{
    protected $table = 'product_variants';
    protected $primaryKey = 'productvariant_id';
    public $timestamps = false;
    protected $fillable = ['product_id', 'colour', 'price', 'stock_qty', 'stock_threshold', 'is_active'];
    protected $casts = ['is_active' => 'boolean'];

    public function product(){
        return $this->belongsTo(Product::class, 'product_id', 'product_id');
    }
}
