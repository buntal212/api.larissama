<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;
use RuntimeException;

final class TestDatabaseSafety
{
    private const APPROVED_TEST_PASSWORD = 'larissama-test-only';

    /**
     * Assert that the given database configuration parameters match the isolated testing target.
     *
     * @param  array<string, mixed>  $config
     *
     * @throws RuntimeException
     */
    public static function assertConfigurationIsSafe(array $config): void
    {
        $appEnv = $config['app_env'] ?? null;
        if ($appEnv !== 'testing') {
            throw new RuntimeException("Unsafe test environment: APP_ENV must be 'testing', got '{$appEnv}'.");
        }

        $database = $config['database'] ?? null;
        if ($database === 'larissama_dev') {
            throw new RuntimeException("CRITICAL: Test execution blocked! Connected database is 'larissama_dev'. Tests must only run against the isolated 'larissama_test' database.");
        }

        $expected = [
            'app_env' => 'testing',
            'default_connection' => 'mysql',
            'connection_driver' => 'mysql',
            'host' => 'test-db',
            'port' => '3306',
            'database' => 'larissama_test',
            'username' => 'larissama_test',
            'password' => self::APPROVED_TEST_PASSWORD,
            'socket' => '',
        ];

        foreach ($expected as $key => $value) {
            if (($config[$key] ?? null) !== $value) {
                throw new RuntimeException("Unsafe test database configuration: {$key} is not approved.");
            }
        }

        if (trim((string) ($config['url'] ?? '')) !== '') {
            throw new RuntimeException('Unsafe test database configuration: DB_URL must be empty.');
        }
    }

    /**
     * Assert that both the configured settings and the active database connection belong to the isolated test database.
     *
     * @throws RuntimeException
     */
    public static function assertSafe(): void
    {
        self::assertConfigurationIsSafe([
            'app_env' => app()->environment(),
            'default_connection' => config('database.default'),
            'connection_driver' => config('database.connections.mysql.driver'),
            'host' => config('database.connections.mysql.host'),
            'port' => (string) config('database.connections.mysql.port'),
            'database' => config('database.connections.mysql.database'),
            'username' => config('database.connections.mysql.username'),
            'password' => config('database.connections.mysql.password'),
            'socket' => (string) (config('database.connections.mysql.unix_socket') ?? ''),
            'url' => (string) (config('database.connections.mysql.url') ?? ''),
        ]);

        $identity = DB::selectOne(
            'SELECT DATABASE() AS database_name, @@port AS port, VERSION() AS version, @@default_storage_engine AS engine'
        );

        if (! $identity
            || $identity->database_name !== 'larissama_test'
            || (string) $identity->port !== '3306'
            || ! str_starts_with((string) $identity->version, '8.0.40')
            || strtoupper((string) $identity->engine) !== 'INNODB') {
            throw new RuntimeException('Unsafe test database identity: connected MySQL instance does not match the disposable test target (expected larissama_test on MySQL 8.0.40 InnoDB).');
        }
    }
}
