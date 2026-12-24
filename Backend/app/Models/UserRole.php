<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Auth\User as Authenticatable;

class UserRole extends Model
{
    protected $table = 'user_role';
    protected $primaryKey = 'role_id';
    public $timestamps = false;                 // created_at is filled by the DB default
    protected $fillable = ['description'];
}
