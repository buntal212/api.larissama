<?php

namespace Tests\Feature;

use App\Support\TestDatabaseSafety;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class TestDatabaseSafetyExecutionGuardTest extends TestCase
{
    use RefreshDatabase;

    public function test_test_environment_is_verified_and_connected_to_larissama_test(): void
    {
        $identity = DB::selectOne(
            'SELECT DATABASE() AS database_name, @@port AS port, VERSION() AS version, @@default_storage_engine AS engine'
        );

        $this->assertNotNull($identity);
        $this->assertSame('larissama_test', $identity->database_name);
        $this->assertSame('3306', (string) $identity->port);
        $this->assertTrue(str_starts_with((string) $identity->version, '8.0.40'));
        $this->assertSame('INNODB', strtoupper((string) $identity->engine));

        TestDatabaseSafety::assertSafe();
    }

    public function test_artisan_command_verifies_test_database(): void
    {
        $this->artisan('larissama:verify-test-database')
            ->expectsOutput('The disposable Larissama test database is safe.')
            ->assertSuccessful();
    }
}
