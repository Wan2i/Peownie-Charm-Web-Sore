<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class OrderDetail extends Model
{
    protected $primaryKey = 'order_id';
    public $incrementing = false;
    public $timestamps = false;
    protected $fillable = ['order_id', 'email', 'recipient_name', 
                            'phone', 'line1', 'city', 'postcode',
                            'state', 'country', 'courier', 
                            'tracking_number', 'payment_ref', 'idempotency_key'];
}
