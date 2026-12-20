<?php

namespace App\Support;

use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class ApiRateLimits
{
    /** @return list<Limit> */
    public function storefront(Request $request): array
    {
        $ip = $request->ip() ?? 'unknown';
        $limits = [$this->limit('ip', $ip)];

        if ($request->routeIs('api.v1.products.*', 'api.v1.blog.*')) {
            $limits[] = $this->limit('products', $ip);
        } elseif ($request->routeIs('api.v1.analytics.*')) {
            // Visitor IDs and user agents are supplied by the browser.
            $limits[] = $this->limit('analytics', $ip);
        } elseif ($request->routeIs('api.v1.carts.*')) {
            $limits[] = $this->limit('cart', $ip);
            if ($request->routeIs('api.v1.carts.store')
                || ($request->routeIs('api.v1.carts.sync') && ! $request->filled('cartId') && ! empty($request->input('items')))) {
                $limits[] = $this->limit('new_cart', $ip);
            }
        } elseif ($request->routeIs('api.v1.orders.store')) {
            $limits[] = $this->limit('checkout_ip', $ip);
        } elseif ($request->routeIs('api.v1.auth.login', 'api.v1.auth.register', 'api.v1.auth.password.*')) {
            $limits[] = $this->limit('auth', $ip);
            $phone = $request->input('phone');
            if ($request->routeIs('api.v1.auth.password.*') && is_string($phone) && preg_match('/^09[0-9]{9}$/D', $phone)) {
                $scope = $request->routeIs('api.v1.auth.password.request') ? 'otp_request' : 'otp_confirm';
                $limits[] = $this->limit($scope, hash_hmac('sha256', $phone, config('app.key')), 10);
            }
        }

        return $limits;
    }

    public function customer(Request $request): Limit
    {
        $id = (string) $request->user()->getAuthIdentifier();

        return match (true) {
            $request->routeIs('api.v1.orders.store') => $this->limit('checkout_user', $id),
            $request->routeIs('api.v1.account.phone-verification.request') => $this->limit('otp_request', $id, 10),
            $request->routeIs('api.v1.account.phone-verification.confirm') => $this->limit('otp_confirm', $id, 10),
            $request->isMethod('GET'), $request->isMethod('HEAD') => $this->limit('account_read', $id),
            default => $this->limit('account_write', $id),
        };
    }

    private function limit(string $scope, string $identity, int $minutes = 1): Limit
    {
        return Limit::perMinute(config("rate_limits.{$scope}"), $minutes)
            ->by("{$scope}:{$identity}")
            ->response(static function (Request $request, array $headers): JsonResponse {
                $message = 'تعداد درخواست‌ها زیاد است. کمی صبر کنید و دوباره تلاش کنید.';

                return response()->json([
                    'message' => $message,
                    'error' => ['code' => 'RATE_LIMITED', 'message' => $message],
                ], 429, $headers)->header('Cache-Control', 'no-store');
            });
    }
}
