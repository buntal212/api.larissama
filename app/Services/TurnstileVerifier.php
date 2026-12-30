<?php

namespace App\Services;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

class TurnstileVerifier
{
    private const MAX_TOKEN_LENGTH = 2048;

    private const REPLAY_CACHE_PREFIX = 'turnstile:used_token:';

    public function verify(?string $token, ?string $remoteIp = null, ?string $expectedAction = null): TurnstileVerificationResult
    {
        if (! (bool) config('services.turnstile.enabled', true)) {
            return TurnstileVerificationResult::pass();
        }

        $normalizedToken = trim((string) $token);

        if ($normalizedToken === '') {
            return TurnstileVerificationResult::fail(
                reason: 'missing_token',
                message: 'Verifikasi keamanan wajib diselesaikan.',
                errorCodes: ['missing-input-response'],
            );
        }

        if (strlen($normalizedToken) > self::MAX_TOKEN_LENGTH) {
            return TurnstileVerificationResult::fail(
                reason: 'invalid_token',
                message: 'Token verifikasi keamanan tidak valid. Silakan ulangi verifikasi.',
                errorCodes: ['invalid-input-response'],
            );
        }

        $secretKey = trim((string) config('services.turnstile.secret_key', ''));

        if ($secretKey === '') {
            Log::error('Turnstile verification rejected because TURNSTILE_SECRET_KEY is not configured.');

            return TurnstileVerificationResult::fail(
                reason: 'misconfigured',
                message: 'Verifikasi keamanan belum tersedia. Hubungi administrator.',
                errorCodes: ['missing-input-secret'],
            );
        }

        $replayKey = $this->replayCacheKey($normalizedToken);

        if (Cache::has($replayKey)) {
            return TurnstileVerificationResult::fail(
                reason: 'token_reused',
                message: 'Token verifikasi sudah digunakan atau kedaluwarsa. Silakan ulangi verifikasi.',
                errorCodes: ['timeout-or-duplicate'],
            );
        }

        $verifyUrl = (string) config(
            'services.turnstile.verify_url',
            'https://challenges.cloudflare.com/turnstile/v0/siteverify',
        );
        $timeout = max(1, (int) config('services.turnstile.timeout', 5));

        $payload = [
            'secret' => $secretKey,
            'response' => $normalizedToken,
        ];

        $normalizedIp = trim((string) $remoteIp);
        if ($normalizedIp !== '') {
            $payload['remoteip'] = $normalizedIp;
        }

        try {
            $response = Http::asForm()
                ->acceptJson()
                ->timeout($timeout)
                ->post($verifyUrl, $payload);
        } catch (ConnectionException $exception) {
            Log::warning('Turnstile siteverify connection failed.', [
                'exception' => $exception::class,
            ]);

            return TurnstileVerificationResult::fail(
                reason: 'service_unavailable',
                message: 'Gagal menghubungi layanan verifikasi keamanan. Silakan coba lagi.',
                errorCodes: ['internal-error'],
            );
        } catch (Throwable $exception) {
            Log::warning('Turnstile siteverify request threw an unexpected error.', [
                'exception' => $exception::class,
            ]);

            return TurnstileVerificationResult::fail(
                reason: 'service_unavailable',
                message: 'Verifikasi keamanan tidak dapat diproses. Silakan coba lagi.',
                errorCodes: ['internal-error'],
            );
        }

        if (! $response->successful()) {
            Log::warning('Turnstile siteverify returned non-success HTTP status.', [
                'status' => $response->status(),
            ]);

            return TurnstileVerificationResult::fail(
                reason: 'service_unavailable',
                message: 'Layanan verifikasi keamanan sedang bermasalah. Silakan coba lagi.',
                errorCodes: ['internal-error'],
            );
        }

        $body = $response->json();

        if (! is_array($body)) {
            return TurnstileVerificationResult::fail(
                reason: 'invalid_response',
                message: 'Respons verifikasi keamanan tidak valid. Silakan coba lagi.',
                errorCodes: ['internal-error'],
            );
        }

        $errorCodes = array_values(array_filter(
            is_array($body['error-codes'] ?? null) ? $body['error-codes'] : [],
            static fn (mixed $code): bool => is_string($code) && $code !== '',
        ));

        if (($body['success'] ?? false) !== true) {
            if (in_array('timeout-or-duplicate', $errorCodes, true)) {
                return TurnstileVerificationResult::fail(
                    reason: 'token_expired_or_reused',
                    message: 'Token verifikasi kedaluwarsa atau sudah digunakan. Silakan ulangi verifikasi.',
                    errorCodes: $errorCodes,
                );
            }

            return TurnstileVerificationResult::fail(
                reason: 'verification_failed',
                message: 'Verifikasi keamanan gagal. Silakan ulangi verifikasi.',
                errorCodes: $errorCodes !== [] ? $errorCodes : ['invalid-input-response'],
            );
        }

        $responseHostname = strtolower(trim((string) ($body['hostname'] ?? '')));

        if ($responseHostname === '' || ! $this->isAllowedHostname($responseHostname)) {
            Log::warning('Turnstile verification rejected due to hostname mismatch.', [
                'hostname' => $responseHostname !== '' ? $responseHostname : null,
            ]);

            return TurnstileVerificationResult::fail(
                reason: 'hostname_mismatch',
                message: 'Verifikasi keamanan tidak cocok dengan domain aplikasi.',
                errorCodes: ['hostname-mismatch'],
                hostname: $responseHostname !== '' ? $responseHostname : null,
            );
        }

        if ($expectedAction !== null && $expectedAction !== '') {
            $responseAction = trim((string) ($body['action'] ?? ''));

            if ($responseAction !== '' && $responseAction !== $expectedAction) {
                Log::warning('Turnstile verification rejected due to action mismatch.', [
                    'expected_action' => $expectedAction,
                    'actual_action' => $responseAction,
                ]);

                return TurnstileVerificationResult::fail(
                    reason: 'action_mismatch',
                    message: 'Verifikasi keamanan tidak sesuai untuk tindakan ini.',
                    errorCodes: ['action-mismatch'],
                    hostname: $responseHostname,
                );
            }
        }

        $replayTtl = max(60, (int) config('services.turnstile.replay_ttl_seconds', 360));
        if (! Cache::add($replayKey, true, $replayTtl)) {
            return TurnstileVerificationResult::fail(
                reason: 'token_reused',
                message: 'Token verifikasi sudah digunakan. Silakan ulangi verifikasi.',
                errorCodes: ['timeout-or-duplicate'],
                hostname: $responseHostname,
            );
        }

        return TurnstileVerificationResult::pass($responseHostname);
    }

    /**
     * @return list<string>
     */
    public function allowedHostnames(): array
    {
        $configured = config('services.turnstile.allowed_hostnames', []);
        if (is_array($configured) && $configured !== []) {
            $hosts = array_values(array_unique(array_filter(array_map(
                static fn (mixed $host): string => strtolower(trim((string) $host)),
                $configured,
            ))));

            if ($hosts !== []) {
                return $hosts;
            }
        }

        $derived = [];
        $origins = config('cors.allowed_origins', []);
        if (is_array($origins)) {
            foreach ($origins as $origin) {
                $host = parse_url((string) $origin, PHP_URL_HOST);
                if (is_string($host) && trim($host) !== '') {
                    $derived[] = strtolower(trim($host));
                }
            }
        }

        $appHost = parse_url((string) config('app.url', ''), PHP_URL_HOST);
        if (is_string($appHost) && trim($appHost) !== '') {
            $derived[] = strtolower(trim($appHost));
        }

        return array_values(array_unique($derived));
    }

    private function isAllowedHostname(string $hostname): bool
    {
        $allowedHostnames = $this->allowedHostnames();

        if ($allowedHostnames === []) {
            return false;
        }

        return in_array($hostname, $allowedHostnames, true);
    }

    private function replayCacheKey(string $token): string
    {
        return self::REPLAY_CACHE_PREFIX.hash('sha256', $token);
    }
}
