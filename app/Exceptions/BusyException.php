<?php

namespace App\Exceptions;

use Exception;

class BusyException extends Exception
{
    //
    public function __construct($message = "Too many requests, try again later", $code=429) {
        parent::__construct($message, $code);
    }
}
