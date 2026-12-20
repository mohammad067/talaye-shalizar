<?php

declare(strict_types=1);

namespace Tests\Integration\MySql;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Process\Process;

class DatabaseGuardTest extends TestCase
{
    public static function unsafeTargets(): array
    {
        return [
            'unapproved schema' => [
                ['DB_DATABASE' => 'unapproved_schema'],
                'Refusing non-isolated MySQL database',
            ],
            'connection URL override' => [
                ['DB_URL' => 'mysql://127.0.0.1:3307/unapproved_schema'],
                'DB_URL and DB_SOCKET must be empty',
            ],
        ];
    }

    #[DataProvider('unsafeTargets')]
    public function test_guard_stops_the_migration_script(array $overrides, string $reason): void
    {
        $process = new Process([
            PHP_BINARY, dirname(__DIR__, 2).'/Support/assert_mysql_connection.php',
            'talaye_shalizar_migration_test', 'talaye_migrator', '3307',
        ], env: $overrides + [
            'APP_ENV' => 'testing',
            'DB_CONNECTION' => 'mysql',
            'DB_HOST' => '127.0.0.1',
            'DB_PORT' => '3307',
            'DB_DATABASE' => 'talaye_shalizar_migration_test',
            'DB_USERNAME' => 'talaye_migrator',
            'DB_PASSWORD' => '(null)',
            'DB_URL' => '(null)',
            'DB_SOCKET' => '(null)',
        ]);

        $this->assertSame(1, $process->run());
        $this->assertStringContainsString($reason, $process->getErrorOutput());
    }
}
