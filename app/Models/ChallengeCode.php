<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Concerns\HasUuids;

class ChallengeCode extends Model
{
    //
    protected $fillable = ['id', 'used_at','expires_at','user_id','purpose','attempts','created_at','updated_at'];
    protected $casts = [
        'used_at' => 'datetime',
        'expires_at' => 'datetime',
    ];
    public $incrementing = false;
    protected $keyType = 'string';

}
