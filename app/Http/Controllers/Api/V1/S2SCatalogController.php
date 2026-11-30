<?php

namespace App\Http\Controllers\Api\V1;

use App\Actions\Catalog\DiscoverS2SCatalog;
use App\Actions\Catalog\SearchS2SCatalog;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\S2SCatalogDiscoveryRequest;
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

    public function discovery(S2SCatalogDiscoveryRequest $request, DiscoverS2SCatalog $discoverCatalog): JsonResponse
    {
        $featuredLimit = (int) $request->validated('featured_limit', 10);
        $latestLimit = (int) $request->validated('latest_limit', 10);

        $result = $discoverCatalog->execute($featuredLimit, $latestLimit);

        return response()->json([
            'data' => [
                'featured' => S2SCatalogItemResource::collection($result['featured'])->resolve($request),
                'latest' => S2SCatalogItemResource::collection($result['latest'])->resolve($request),
            ],
        ]);
    }
}
