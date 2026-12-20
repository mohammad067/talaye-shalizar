<?php

declare(strict_types=1);

use Illuminate\Contracts\Console\Kernel;
use Tests\Support\EnsureIsolatedMySql;

require dirname(__DIR__, 2).'/vendor/autoload.php';

try {
    $app = require dirname(__DIR__, 2).'/bootstrap/app.php';
    $app->make(Kernel::class)->bootstrap();

    if (count($argv) !== 4) {
        throw new RuntimeException('Expected database, username and port arguments.');
    }

    EnsureIsolatedMySql::assert($argv[1], $argv[2], $argv[3]);
} catch (Throwable $exception) {
    // Laravel's console handler can render an exception with a zero process exit code.
    $message = $exception::class === RuntimeException::class
        ? $exception->getMessage()
        : 'Could not verify the isolated MySQL connection. Check the server and test credentials.';
    fwrite(STDERR, $message.PHP_EOL);
    exit(1);
}

fwrite(STDOUT, "Verified isolated MySQL target: {$argv[1]}\n");
