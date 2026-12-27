<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class InventoryMovement extends Model
{
    protected $primaryKey = 'inventorym_id';
    public $timestamps = false;
    protected $fillable = ['variant_id', 'change_qty', 'reason', 'order_id'];
}
