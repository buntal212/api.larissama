<?php

namespace Tests\Unit;

use App\Support\TestDatabaseSafety;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use RuntimeException;

class TestDatabaseSafetyTest extends TestCase
{
    public function test_approved_test_configuration_is_accepted(): void
    {
        $this->expectNotToPerformAssertions();
        TestDatabaseSafety::assertConfigurationIsSafe($this->safeConfiguration());
    }

    #[DataProvider('unsafeConfigurations')]
    public function test_unsafe_configuration_is_rejected(array $changes): void
    {
        $this->expectException(RuntimeException::class);

        TestDatabaseSafety::assertConfigurationIsSafe(array_merge($this->safeConfiguration(), $changes));
    }

    public function test_explicit_error_message_when_targeted_to_larissama_dev(): void
    {
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage("CRITICAL: Test execution blocked! Connected database is 'larissama_dev'. Tests must only run against the isolated 'larissama_test' database.");

        TestDatabaseSafety::assertConfigurationIsSafe(array_merge($this->safeConfiguration(), [
            'database' => 'larissama_dev',
        ]));
    }

    public static function unsafeConfigurations(): array
    {
        return [
            'wrong environment local' => [['app_env' => 'local']],
            'wrong environment production' => [['app_env' => 'production']],
            'targeted to larissama_dev' => [['database' => 'larissama_dev']],
            'wrong database name' => [['database' => 'other_db']],
            'wrong default connection' => [['default_connection' => 'sqlite']],
            'wrong database driver' => [['connection_driver' => 'sqlite']],
            'unapproved hostname' => [['host' => 'db']],
            'wrong port' => [['port' => '3307']],
            'wrong database user' => [['username' => 'larissama_local']],
            'wrong database password' => [['password' => 'wrong-password']],
            'unapproved database socket' => [['socket' => '/var/run/mysqld/mysqld.sock']],
            'database URL override' => [['url' => 'mysql://example.invalid/larissama_test']],
        ];
    }

    private function safeConfiguration(): array
    {
        return [
            'app_env' => 'testing',
            'default_connection' => 'mysql',
            'connection_driver' => 'mysql',
            'host' => 'test-db',
            'port' => '3306',
            'database' => 'larissama_test',
            'username' => 'larissama_test',
            'password' => 'larissama-test-only',
            'socket' => '',
            'url' => '',
        ];
    }
}
