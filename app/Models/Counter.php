<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Counter extends Model
{
    //
    protected $fillable = ['private_number','counter_type', 'user_id'];
}
