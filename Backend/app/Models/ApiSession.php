<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ApiSession extends Model
{
    protected $table = 'sessions';
    protected $primaryKey = 'session_id';
    public $timestamps = false;                 // created_at is filled by the DB default
    protected $fillable = ['user_id', 'token', 'expires_at'];
}
