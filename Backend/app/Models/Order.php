<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Order extends Model
{
    public const PENDING = 1, PAID = 2, SHIPPED = 3, DELIVERED = 4, CANCELLED = 5;

    protected $primaryKey = 'order_id';
    public $timestamps = false;                       // created_at comes from the DB default
    protected $fillable = ['user_id', 'orderstatus_id', 'subtotal', 'delivery_fee', 'total'];

    public function items()    { return $this->hasMany(OrderItem::class, 'order_id', 'order_id'); }
    public function detail()   { return $this->hasOne(OrderDetail::class, 'order_id', 'order_id'); }
    public function payments() { return $this->hasMany(Payment::class, 'order_id', 'order_id'); }
}
