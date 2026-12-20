<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Symfony\Component\HttpFoundation\Response;

// Keep the IP check ahead of token lookups and model binding. Laravel sorts
// ordinary throttle middleware after authentication for the customer check.
final class ThrottleApiByIp
{
    public function __construct(private readonly ThrottleRequests $throttle) {}

    public function handle(Request $request, Closure $next): Response
    {
        return $this->throttle->handle($request, $next, 'storefront');
    }
}
