<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Payment extends Model
{
    protected $primaryKey = 'payment_id';
    public $timestamps = false;
    protected $fillable = ['order_id', 'provider', 'amount', 'paymentstatus_id', 'paid_at'];
}