<?php

namespace App\Exceptions;

use Exception;

class DeliveryException extends Exception
{
    //
    public function __construct($message = "Failed to send OTP code ,try again later", $code=503,public $seconds=60) {
        parent::__construct($message, $code);
    }
}
