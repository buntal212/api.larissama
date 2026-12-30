<?php

namespace App\Services;

final readonly class TurnstileVerificationResult
{
    /**
     * @param  list<string>  $errorCodes
     */
    private function __construct(
        public bool $passed,
        public string $reason,
        public string $message,
        public array $errorCodes = [],
        public ?string $hostname = null,
    ) {}

    public static function pass(?string $hostname = null): self
    {
        return new self(
            passed: true,
            reason: 'ok',
            message: 'Verifikasi keamanan berhasil.',
            errorCodes: [],
            hostname: $hostname,
        );
    }

    /**
     * @param  list<string>  $errorCodes
     */
    public static function fail(
        string $reason,
        string $message,
        array $errorCodes = [],
        ?string $hostname = null,
    ): self {
        return new self(
            passed: false,
            reason: $reason,
            message: $message,
            errorCodes: $errorCodes,
            hostname: $hostname,
        );
    }
}
