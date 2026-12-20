<?php

declare(strict_types=1);

namespace Tests\Support;

use Illuminate\Support\Facades\DB;
use RuntimeException;

final class EnsureIsolatedMySql
{
    public static function assert(
        string $expectedDatabase,
        string $expectedUsername,
        string $expectedPort = '3307',
    ): void {
        if (! app()->environment('testing')) {
            throw new RuntimeException('MySQL integration tools require APP_ENV=testing.');
        }

        $connection = (string) config('database.default');
        $configuration = (array) config("database.connections.{$connection}", []);
        $database = (string) ($configuration['database'] ?? '');
        $host = (string) ($configuration['host'] ?? '');
        $port = (string) ($configuration['port'] ?? '');
        $username = (string) ($configuration['username'] ?? '');
        $url = (string) ($configuration['url'] ?? '');
        $socket = (string) ($configuration['unix_socket'] ?? '');

        if ($connection !== 'mysql') {
            throw new RuntimeException('The MySQL integration tools require DB_CONNECTION=mysql.');
        }

        if (filled($url) || filled($socket)) {
            throw new RuntimeException('DB_URL and DB_SOCKET must be empty for isolated MySQL tests.');
        }

        if ($host !== '127.0.0.1' || $port !== '3307' || $port !== $expectedPort) {
            throw new RuntimeException("Refusing MySQL test target [{$host}:{$port}].");
        }

        $allowed = [
            'talaye_shalizar_test' => 'talaye_test',
            'talaye_shalizar_migration_test' => 'talaye_migrator',
        ];
        if ($database !== $expectedDatabase || ($allowed[$database] ?? null) !== $username) {
            throw new RuntimeException("Refusing non-isolated MySQL database [{$database}].");
        }

        if ($username !== $expectedUsername) {
            throw new RuntimeException("Refusing unexpected MySQL user [{$username}].");
        }

        $identity = DB::connection()->selectOne(
            'SELECT DATABASE() AS database_name, CURRENT_USER() AS authenticated_user,
                    VERSION() AS server_version, @@default_storage_engine AS storage_engine',
        );
        $actualDatabase = (string) ($identity->database_name ?? '');
        $actualUsername = explode('@', (string) ($identity->authenticated_user ?? ''), 2)[0];

        if ($actualDatabase !== $expectedDatabase || $actualUsername !== $expectedUsername) {
            throw new RuntimeException('MySQL server identity does not match the isolated test target.');
        }

        if (! str_starts_with($identity->server_version, '8.4.') || $identity->storage_engine !== 'InnoDB') {
            throw new RuntimeException('The integration suite requires MySQL 8.4 with InnoDB.');
        }
    }
}
