<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class SubscriptionNumber extends Model
{
    //
    protected $fillable = ['subscription_number','user_id','created_at','updated_at'];
    protected $keyType = 'string';
}
