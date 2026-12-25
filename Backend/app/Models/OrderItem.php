<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class OrderItem extends Model
{
    protected $primaryKey = 'orderitem_id';
    public $timestamps = false;
    protected $fillable = ['order_id', 'variant_id', 'unit_price', 'quantity', 'line_total'];

    public function variant() { return $this->belongsTo(ProductVariant::class, 'variant_id', 'productvariant_id'); }
}
