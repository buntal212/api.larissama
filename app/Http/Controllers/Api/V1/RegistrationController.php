<?php

namespace App\Http\Controllers\Api\V1;

use App\Actions\Auth\RegisterWarung;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\RegisterWarungRequest;
use App\Http\Resources\Api\V1\UserResource;
use App\Http\Resources\Api\V1\WarungResource;
use App\Http\Responses\ApiErrorResponse;
use App\Services\TurnstileVerifier;
use Illuminate\Http\JsonResponse;

class RegistrationController extends Controller
{
    public function store(
        RegisterWarungRequest $request,
        RegisterWarung $registerWarung,
        TurnstileVerifier $turnstileVerifier,
    ): JsonResponse {
        $validated = $request->validated();

        $turnstileResult = $turnstileVerifier->verify(
            $validated['turnstile_token'],
            $request->ip(),
            'register',
        );

        if (! $turnstileResult->passed) {
            return ApiErrorResponse::make(
                'VALIDATION_ERROR',
                $turnstileResult->message,
                422,
                ['turnstile_token' => [$turnstileResult->message]],
            );
        }

        unset($validated['turnstile_token']);

        $result = $registerWarung->execute($validated);

        return response()->json([
            'data' => [
                'warung' => (new WarungResource($result['warung']))->resolve($request),
                'owner' => (new UserResource($result['owner']))->resolve($request),
                'status_pendaftaran' => 'aktif_trial',
            ],
        ], 201);
    }
}
