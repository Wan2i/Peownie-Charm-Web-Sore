<?php
namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Product extends Model
{
    protected $table = 'products';
    protected $primaryKey = 'product_id';

    protected $fillable = ['category_id', 'name', 'image', 'description', 'base_price', 'is_active'];

    public function variants() {return $this->hasMany(ProductVariant::class, 'product_id', 'product_id');}

    public function getRouteKeyName() { return 'product_id'; }
}