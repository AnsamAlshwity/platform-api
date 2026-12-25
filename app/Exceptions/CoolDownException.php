<?php

namespace App\Exceptions;

use Exception;

class CoolDownException extends Exception
{
    //
    public function __construct($message = "You can request a new OTP once per minute", public $seconds = 60,$code=429) {
        parent::__construct($message, $code);
    }
}
