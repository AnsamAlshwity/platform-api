<?php

return [
    'otp_max_attempts' => env('OTP_MAX_ATTEMPTS', 5),
    'otp_code_ttl_minutes' => env('OTP_CODE_TTL_MINUTES', 5),
    'otp_code_last_sent_period' => env('OTP_CODE_LAST_SENT_PERIOD', 1),
];