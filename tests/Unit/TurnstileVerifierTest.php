<?php

namespace Tests\Unit;

use App\Services\TurnstileVerifier;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class TurnstileVerifierTest extends TestCase
{
    protected function setUpTraits()
    {
        // Pure unit test: no database connection required.
        return [];
    }

    protected function setUp(): void
    {
        parent::setUp();

        Cache::flush();
        config()->set('services.turnstile.enabled', true);
        config()->set('services.turnstile.secret_key', 'test-turnstile-secret-key');
        config()->set('services.turnstile.verify_url', 'https://challenges.cloudflare.com/turnstile/v0/siteverify');
        config()->set('services.turnstile.allowed_hostnames', ['localhost', 'app.larissama.test']);
        config()->set('services.turnstile.timeout', 5);
        config()->set('services.turnstile.replay_ttl_seconds', 360);
    }

    public function test_it_passes_valid_token_with_allowed_hostname_and_action(): void
    {
        Http::fake([
            'https://challenges.cloudflare.com/turnstile/v0/siteverify' => Http::response([
                'success' => true,
                'hostname' => 'app.larissama.test',
                'action' => 'login',
                'challenge_ts' => '2026-12-30T10:00:00Z',
            ], 200),
        ]);

        $verifier = new TurnstileVerifier;
        $result = $verifier->verify('valid-turnstile-token-001', '203.0.113.10', 'login');

        $this->assertTrue($result->passed);
        $this->assertSame('ok', $result->reason);
        $this->assertSame('app.larissama.test', $result->hostname);

        Http::assertSent(static function (Request $request): bool {
            return $request->url() === 'https://challenges.cloudflare.com/turnstile/v0/siteverify'
                && $request['secret'] === 'test-turnstile-secret-key'
                && $request['response'] === 'valid-turnstile-token-001'
                && $request['remoteip'] === '203.0.113.10';
        });
    }

    public function test_it_rejects_empty_or_whitespace_token_without_calling_cloudflare(): void
    {
        Http::fake();

        $verifier = new TurnstileVerifier;

        $empty = $verifier->verify('', '203.0.113.10', 'login');
        $spaces = $verifier->verify('   ', '203.0.113.10', 'login');
        $null = $verifier->verify(null, '203.0.113.10', 'login');

        $this->assertFalse($empty->passed);
        $this->assertSame('missing_token', $empty->reason);
        $this->assertFalse($spaces->passed);
        $this->assertSame('missing_token', $spaces->reason);
        $this->assertFalse($null->passed);
        $this->assertSame('missing_token', $null->reason);

        Http::assertNothingSent();
    }

    public function test_it_rejects_invalid_token_reported_by_cloudflare(): void
    {
        Http::fake([
            'https://challenges.cloudflare.com/turnstile/v0/siteverify' => Http::response([
                'success' => false,
                'error-codes' => ['invalid-input-response'],
            ], 200),
        ]);

        $verifier = new TurnstileVerifier;
        $result = $verifier->verify('invalid-token-xyz', '203.0.113.10', 'login');

        $this->assertFalse($result->passed);
        $this->assertSame('verification_failed', $result->reason);
        $this->assertContains('invalid-input-response', $result->errorCodes);
    }

    public function test_it_rejects_expired_token_reported_by_cloudflare(): void
    {
        Http::fake([
            'https://challenges.cloudflare.com/turnstile/v0/siteverify' => Http::response([
                'success' => false,
                'error-codes' => ['timeout-or-duplicate'],
            ], 200),
        ]);

        $verifier = new TurnstileVerifier;
        $result = $verifier->verify('expired-token-xyz', '203.0.113.10', 'login');

        $this->assertFalse($result->passed);
        $this->assertSame('token_expired_or_reused', $result->reason);
        $this->assertContains('timeout-or-duplicate', $result->errorCodes);
    }

    public function test_it_rejects_reused_token_locally_without_second_cloudflare_call(): void
    {
        Http::fake([
            'https://challenges.cloudflare.com/turnstile/v0/siteverify' => Http::response([
                'success' => true,
                'hostname' => 'localhost',
                'action' => 'login',
            ], 200),
        ]);

        $verifier = new TurnstileVerifier;

        $first = $verifier->verify('one-time-token-abc', '203.0.113.10', 'login');
        $second = $verifier->verify('one-time-token-abc', '203.0.113.10', 'login');

        $this->assertTrue($first->passed);
        $this->assertFalse($second->passed);
        $this->assertSame('token_reused', $second->reason);
        Http::assertSentCount(1);
    }

    public function test_it_rejects_mismatched_or_missing_hostname(): void
    {
        Http::fake([
            'https://challenges.cloudflare.com/turnstile/v0/siteverify' => Http::sequence()
                ->push([
                    'success' => true,
                    'hostname' => 'evil.example.net',
                    'action' => 'login',
                ], 200)
                ->push([
                    'success' => true,
                    'action' => 'login',
                ], 200),
        ]);

        $verifier = new TurnstileVerifier;

        $mismatch = $verifier->verify('hostname-mismatch-token', '203.0.113.10', 'login');
        $missing = $verifier->verify('hostname-missing-token', '203.0.113.10', 'login');

        $this->assertFalse($mismatch->passed);
        $this->assertSame('hostname_mismatch', $mismatch->reason);
        $this->assertFalse($missing->passed);
        $this->assertSame('hostname_mismatch', $missing->reason);
    }

    public function test_it_rejects_mismatched_action(): void
    {
        Http::fake([
            'https://challenges.cloudflare.com/turnstile/v0/siteverify' => Http::response([
                'success' => true,
                'hostname' => 'localhost',
                'action' => 'register',
            ], 200),
        ]);

        $verifier = new TurnstileVerifier;
        $result = $verifier->verify('wrong-action-token', '203.0.113.10', 'login');

        $this->assertFalse($result->passed);
        $this->assertSame('action_mismatch', $result->reason);
    }

    public function test_it_fails_closed_when_secret_key_is_missing_or_cloudflare_is_unreachable(): void
    {
        config()->set('services.turnstile.secret_key', '');
        Http::fake();

        $verifier = new TurnstileVerifier;
        $missingSecret = $verifier->verify('token-no-secret', '203.0.113.10', 'login');

        $this->assertFalse($missingSecret->passed);
        $this->assertSame('misconfigured', $missingSecret->reason);
        Http::assertNothingSent();

        config()->set('services.turnstile.secret_key', 'test-turnstile-secret-key');
        Http::fake(static function (): never {
            throw new ConnectionException('Connection timed out');
        });

        $unreachable = $verifier->verify('token-timeout', '203.0.113.10', 'login');
        $this->assertFalse($unreachable->passed);
        $this->assertSame('service_unavailable', $unreachable->reason);
    }

    public function test_it_derives_allowed_hostnames_from_cors_and_app_url_when_not_explicitly_set(): void
    {
        config()->set('services.turnstile.allowed_hostnames', []);
        config()->set('cors.allowed_origins', ['http://localhost:9201', 'https://pos.larissama.id']);
        config()->set('app.url', 'https://api.larissama.id');

        $verifier = new TurnstileVerifier;
        $allowed = $verifier->allowedHostnames();

        $this->assertContains('localhost', $allowed);
        $this->assertContains('pos.larissama.id', $allowed);
        $this->assertContains('api.larissama.id', $allowed);
    }

    public function test_login_endpoint_rejects_missing_turnstile_token_with_d13_validation_error(): void
    {
        Http::fake();

        $response = $this->postJson('/api/v1/auth/login', [
            'username' => 'owner_a',
            'password' => 'secret-password',
        ])->assertUnprocessable();

        $this->assertSame('VALIDATION_ERROR', $response->json('code'));
        $this->assertArrayHasKey('turnstile_token', $response->json('errors'));
        Http::assertNothingSent();
    }

    public function test_login_endpoint_rejects_failed_turnstile_verification_before_database_authentication(): void
    {
        Http::fake([
            'https://challenges.cloudflare.com/turnstile/v0/siteverify' => Http::response([
                'success' => false,
                'error-codes' => ['invalid-input-response'],
            ], 200),
        ]);

        $response = $this->postJson('/api/v1/auth/login', [
            'username' => 'owner_a',
            'password' => 'secret-password',
            'turnstile_token' => 'invalid-login-turnstile-token',
        ])->assertUnprocessable();

        $this->assertSame('VALIDATION_ERROR', $response->json('code'));
        $this->assertArrayHasKey('turnstile_token', $response->json('errors'));
        Http::assertSentCount(1);
    }

    public function test_register_endpoint_rejects_missing_turnstile_token_with_d13_validation_error(): void
    {
        Http::fake();

        $response = $this->postJson('/api/v1/auth/register', [
            'nama' => 'Warung Baru',
            'timezone' => 'Asia/Jakarta',
            'data_consent' => true,
            'data_notice_version' => '2026-10-25.v2',
        ])->assertUnprocessable();

        $this->assertSame('VALIDATION_ERROR', $response->json('code'));
        $this->assertArrayHasKey('turnstile_token', $response->json('errors'));
        Http::assertNothingSent();
    }

    public function test_register_endpoint_rejects_failed_turnstile_verification_with_action_check(): void
    {
        Http::fake([
            'https://challenges.cloudflare.com/turnstile/v0/siteverify' => Http::response([
                'success' => true,
                'hostname' => 'localhost',
                'action' => 'login',
            ], 200),
        ]);

        $verifier = new TurnstileVerifier;
        $result = $verifier->verify('login-action-token-used-for-register', '203.0.113.10', 'register');

        $this->assertFalse($result->passed);
        $this->assertSame('action_mismatch', $result->reason);
    }
}
