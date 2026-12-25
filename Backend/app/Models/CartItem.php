<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class CartItem extends Model
{
    protected $table = 'cart_items';
    protected $primaryKey = 'cartitem_id';
    public $timestamps = false;
    protected $fillable = ['cart_id', 'productvariant_id', 'quantity', 'unit_price'];

    public function variant() {
        return $this->belongsTo(ProductVariant::class, 'productvariant_id', 'productvariant_id');
    }

}
