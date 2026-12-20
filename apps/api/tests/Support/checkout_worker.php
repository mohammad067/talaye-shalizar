<?php

declare(strict_types=1);

use Illuminate\Contracts\Http\Kernel;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Tests\Support\EnsureIsolatedMySql;

require dirname(__DIR__, 2).'/vendor/autoload.php';

$app = require dirname(__DIR__, 2).'/bootstrap/app.php';
$kernel = $app->make(Kernel::class);
$kernel->bootstrap();
EnsureIsolatedMySql::assert('talaye_shalizar_test', 'talaye_test');

$input = json_decode(stream_get_contents(STDIN), true, flags: JSON_THROW_ON_ERROR);
$request = Request::create('/api/v1/orders', 'POST', server: [
    'CONTENT_TYPE' => 'application/json',
    'HTTP_ACCEPT' => 'application/json',
    'HTTP_AUTHORIZATION' => 'Bearer '.$input['token'],
    ...(isset($input['cartToken']) ? ['HTTP_X_CART_TOKEN' => $input['cartToken']] : []),
    'HTTP_X_IDEMPOTENCY_KEY' => $input['key'],
], content: json_encode($input['body'], JSON_THROW_ON_ERROR));

// The parent holds this row until both connections reach the locking query.
$table = DB::connection()->getQueryGrammar()->wrapTable($input['table']);
DB::connection()->beforeExecuting(static function (string $sql) use ($table): void {
    if (str_contains($sql, 'from '.$table) && str_ends_with($sql, 'for update')) {
        fwrite(STDOUT, "ready\n");
        fflush(STDOUT);
    }
});

$response = $kernel->handle($request);
$body = json_decode($response->getContent(), true, flags: JSON_THROW_ON_ERROR);
fwrite(STDOUT, json_encode([
    'status' => $response->getStatusCode(),
    'id' => $body['data']['id'] ?? null,
    'error' => $body['error']['code'] ?? null,
], JSON_THROW_ON_ERROR).PHP_EOL);
$kernel->terminate($request, $response);
