<?php
return [
    'challenge_code_expires_in_minutes' => env('CHALLENGE_CODE_EXPIRES_IN_MINUTES', 10),
    'challenge_code_max_attempts' => env('CHALLENGE_CODE_MAX_ATTEMPTS', 5)
];