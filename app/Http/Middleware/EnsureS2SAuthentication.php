<?php

namespace App\Http\Middleware;

use App\Http\Responses\ApiErrorResponse;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureS2SAuthentication
{
    /**
     * Handle an incoming request.
     *
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $expectedToken = config('services.s2s.catalog_token');

        // Fail-closed jika token belum dikonfigurasi atau berupa string kosong
        if (! is_string($expectedToken) || trim($expectedToken) === '') {
            $response = ApiErrorResponse::make(
                'UNAUTHENTICATED',
                'Layanan autentikasi S2S belum dikonfigurasi.',
                401,
            );

            return $this->attachCorrelationId($request, $response);
        }

        $bearerToken = $request->bearerToken();

        if (! is_string($bearerToken) || $bearerToken === '' || ! hash_equals($expectedToken, $bearerToken)) {
            $response = ApiErrorResponse::make(
                'UNAUTHENTICATED',
                'Token autentikasi S2S tidak valid.',
                401,
            );

            return $this->attachCorrelationId($request, $response);
        }

        $response = $next($request);

        return $this->attachCorrelationId($request, $response);
    }

    private function attachCorrelationId(Request $request, Response $response): Response
    {
        $correlationId = $request->header('X-Correlation-ID');
        if (is_string($correlationId) && trim($correlationId) !== '') {
            $response->headers->set('X-Correlation-ID', trim($correlationId));
        }

        return $response;
    }
}
