<?php

namespace App\Http\Controllers\Api\V1;

use App\Actions\Catalog\SearchS2SCatalog;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\S2SCatalogSearchRequest;
use App\Http\Resources\Api\V1\S2SCatalogItemResource;
use Illuminate\Http\JsonResponse;

class S2SCatalogController extends Controller
{
    public function search(S2SCatalogSearchRequest $request, SearchS2SCatalog $searchCatalog): JsonResponse
    {
        $query = (string) $request->validated('q');
        $limit = (int) $request->validated('limit', 20);

        $menus = $searchCatalog->execute($query, $limit);

        return response()->json([
            'data' => S2SCatalogItemResource::collection($menus)->resolve($request),
        ]);
    }
}
