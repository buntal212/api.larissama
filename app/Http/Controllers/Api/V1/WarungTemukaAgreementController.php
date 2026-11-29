<?php

namespace App\Http\Controllers\Api\V1;

use App\Actions\Warung\GrantTemukaAgreement;
use App\Actions\Warung\RevokeTemukaAgreement;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\WarungTemukaAgreementRequest;
use App\Http\Resources\Api\V1\WarungTemukaAgreementResource;
use App\Models\User;
use App\Models\Warung;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class WarungTemukaAgreementController extends Controller
{
    public function show(Request $request): JsonResponse
    {
        $user = $request->user();
        abort_unless($user instanceof User, 401);
        Gate::authorize('viewCurrent', Warung::class);

        $warung = $user->warung;
        abort_if($warung === null, 404);

        return response()->json([
            'data' => (new WarungTemukaAgreementResource($warung))->resolve($request),
        ]);
    }

    public function store(WarungTemukaAgreementRequest $request, GrantTemukaAgreement $grant): JsonResponse
    {
        $user = $request->user();
        abort_unless($user instanceof User, 401);
        Gate::authorize('manageTemukaAgreement', Warung::class);

        $result = $grant->execute($user, [
            'ip' => $request->ip(),
            'user_agent' => $request->userAgent(),
        ]);

        return response()->json([
            'status' => $result['status'],
            'message' => $result['message'],
            'data' => (new WarungTemukaAgreementResource($result['warung']))->resolve($request),
        ]);
    }

    public function revoke(Request $request, RevokeTemukaAgreement $revoke): JsonResponse
    {
        $user = $request->user();
        abort_unless($user instanceof User, 401);
        Gate::authorize('manageTemukaAgreement', Warung::class);

        $result = $revoke->execute($user, [
            'ip' => $request->ip(),
            'user_agent' => $request->userAgent(),
        ]);

        return response()->json([
            'status' => $result['status'],
            'message' => $result['message'],
            'data' => (new WarungTemukaAgreementResource($result['warung']))->resolve($request),
        ]);
    }
}
