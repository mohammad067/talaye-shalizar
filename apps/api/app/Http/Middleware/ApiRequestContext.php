<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

final class ApiRequestContext
{
    public function handle(Request $request, Closure $next): Response
    {
        if (! $request->is('api/*')) {
            return $next($request);
        }

        $started = hrtime(true);
        $id = $request->header('X-Request-ID');
        $request->attributes->set('request_id', Str::isUuid($id) ? $id : (string) Str::uuid());
        $response = $next($request);
        $elapsed = (int) ((hrtime(true) - $started) / 1_000_000);
        if ($elapsed >= config('commerce.slow_request_ms')) {
            Log::warning('api.slow', self::context($request) + [
                'duration_ms' => $elapsed, 'status' => $response->getStatusCode(),
            ]);
        }

        if ($response->isClientError() || $response->isServerError()) {
            $response = $this->failure($request, $response);
        }

        $response->headers->set('X-Request-ID', $request->attributes->get('request_id'));

        return $response;
    }

    // Do not log request data, URLs, exception messages or SQL bindings.
    public static function report(Request $request, Throwable $exception): void
    {
        Log::error('api.failure', self::context($request) + [
            'exception' => $exception::class,
            'file' => basename($exception->getFile()),
            'line' => $exception->getLine(),
        ]);
    }

    private static function context(Request $request): array
    {
        return [
            'request_id' => $request->attributes->get('request_id'),
            'route' => $request->route()?->getName(),
            'method' => $request->method(),
        ];
    }

    private function failure(Request $request, Response $response): JsonResponse
    {
        $status = $response->getStatusCode();
        $body = $response instanceof JsonResponse ? $response->getData(true) : [];
        [$code, $message] = match ($status) {
            401 => ['UNAUTHENTICATED', 'لطفاً وارد حساب کاربری شوید.'],
            403 => ['FORBIDDEN', 'به این بخش دسترسی ندارید.'],
            404 => ['NOT_FOUND', 'مورد درخواستی پیدا نشد.'],
            405 => ['METHOD_NOT_ALLOWED', 'روش درخواست مجاز نیست.'],
            409 => [$body['error']['code'] ?? 'CONFLICT', $body['error']['message'] ?? 'اطلاعات تغییر کرده است.'],
            422 => ['VALIDATION_FAILED', $body['message'] ?? 'اطلاعات واردشده را بررسی کنید.'],
            429 => ['RATE_LIMITED', 'تعداد درخواست‌ها زیاد است. کمی صبر کنید و دوباره تلاش کنید.'],
            503 => ['SERVICE_UNAVAILABLE', 'سرویس موقتاً در دسترس نیست.'],
            default => $status >= 500
                ? ['SERVER_ERROR', 'خطایی در سرور رخ داد. کمی بعد دوباره تلاش کنید.']
                : ['INVALID_REQUEST', 'درخواست معتبر نیست.'],
        };
        $error = ['code' => $code, 'message' => $message, 'requestId' => $request->attributes->get('request_id')];
        if ($code === 'INSUFFICIENT_STOCK') {
            $error['details'] = $body['error']['details'];
        }

        $payload = compact('message', 'error');
        if ($status === 422 && isset($body['errors'])) {
            $payload['errors'] = $body['errors'];
        }
        $result = response()->json($payload, $status)->header('Cache-Control', 'no-store');
        foreach (['Allow', 'Retry-After', 'X-RateLimit-Limit', 'X-RateLimit-Remaining', 'X-RateLimit-Reset'] as $name) {
            if ($response->headers->has($name)) {
                $result->headers->set($name, $response->headers->get($name));
            }
        }

        return $result;
    }
}
