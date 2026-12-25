<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class OtpCode extends Model
{
    //
    protected $fillable = [
        'code',
        'phone',
        'purpose',
        'expires_at',
        'last_sent_at',
        'used_at',
    ];
    protected $casts = [
        'last_sent_at' => 'datetime',
        'used_at' => 'datetime',
        'expires_at' => 'datetime',
    ];
}
