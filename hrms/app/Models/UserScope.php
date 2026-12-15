<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class UserScope extends Model
{
    protected $fillable = ['user_id', 'scope_type', 'scope_id'];
}
