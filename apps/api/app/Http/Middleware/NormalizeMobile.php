<?php

namespace App\Http\Middleware;

use App\Support\IranianMobile;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

final class NormalizeMobile
{
    public function handle(Request $request, Closure $next): Response
    {
        // Use the same key for validation, account lookup and the SMS rate limit.
        if ($request->routeIs('api.v1.auth.*', 'api.v1.addresses.*') && is_string($phone = $request->input('phone'))) {
            $request->merge(['phone' => IranianMobile::local($phone)]);
        }

        return $next($request);
    }
}
