<?php

return [
    // Requests per minute. OTP limits use a ten-minute window.
    'ip' => 300,
    'products' => 100,
    'analytics' => 120,
    'cart' => 60,
    'new_cart' => 20,
    'auth' => 6,
    'checkout_ip' => 24,
    'checkout_user' => 6,
    'account_read' => 90,
    'account_write' => 20,
    'otp_request' => 3,
    'otp_confirm' => 6,
];
