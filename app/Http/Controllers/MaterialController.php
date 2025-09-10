<?php

namespace App\Http\Controllers\User;

use App\Constants\MaterialType;
use App\Http\Requests\UserAssessmentSession\StoreRequest;
use App\Http\Resources\Auth\User\UserScormAssessmentSessionResource;
use App\Http\Resources\User\Material\MaterialResource;
use App\Http\Resources\User\Material\MaterialResourceCollection;
use App\Models\Material;
use App\Services\Client\ClientResolver;
use App\Services\Material\MaterialFetcher;
use App\Services\UserAssessmentSession\UserAssessmentSessionUpserter;
use App\Services\UserFavoritedResource\UserFavoritedResourceToggler;
use App\Services\UserSeenResource\UserSeenResourceToggler;
use App\Services\Vimeo\VimeoFetcher;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class MaterialController
{
    /**
     * @var \App\Services\Client\ClientResolver
     */
    private ClientResolver $clientResolver;

    /**
     * @var \App\Services\Material\MaterialFetcher
     */
    private MaterialFetcher $materialFetcher;

    /**
     * @var \App\Services\UserSeenResource\UserSeenResourceToggler
     */
    private UserSeenResourceToggler $seenResourceToggler;

    /**
     * @var \App\Services\UserFavoritedResource\UserFavoritedResourceToggler
     */
    private UserFavoritedResourceToggler $favoritedResourceToggler;

    /**
     * @var \App\Services\UserAssessmentSession\UserAssessmentSessionUpserter
     */
    private UserAssessmentSessionUpserter $sessionUpserter;

    /**
     * @var \App\Services\Vimeo\VimeoFetcher
     */
    private VimeoFetcher $vimeoFetcher;

    /**
     * @param \App\Services\Client\ClientResolver $clientResolver
     * @param \App\Services\Material\MaterialFetcher $materialFetcher
     * @param \App\Services\UserSeenResource\UserSeenResourceToggler $seenResourceToggler
     * @param \App\Services\UserFavoritedResource\UserFavoritedResourceToggler $favoritedResourceToggler
     * @param \App\Services\UserAssessmentSession\UserAssessmentSessionUpserter $sessionUpserter
     * @param \App\Services\Vimeo\VimeoFetcher $vimeoFetcher
     */
    public function __construct(
        ClientResolver $clientResolver,
        MaterialFetcher $materialFetcher,
        UserSeenResourceToggler $seenResourceToggler,
        UserFavoritedResourceToggler $favoritedResourceToggler,
        UserAssessmentSessionUpserter $sessionUpserter,
        VimeoFetcher $vimeoFetcher
    ) {
        $this->clientResolver = $clientResolver;
        $this->materialFetcher = $materialFetcher;
        $this->seenResourceToggler = $seenResourceToggler;
        $this->favoritedResourceToggler = $favoritedResourceToggler;
        $this->sessionUpserter = $sessionUpserter;
        $this->vimeoFetcher = $vimeoFetcher;
    }

    /**
     * @return \App\Http\Resources\User\Material\MaterialResourceCollection
     */
    public function index(): MaterialResourceCollection
    {
        $client = $this->clientResolver->client();

        return new MaterialResourceCollection(
            $this->materialFetcher->getByClientNonArchived($client)
        );
    }

    /**
     * @param \App\Models\Material $material
     * @return \App\Http\Resources\User\Material\MaterialResource
     */
    public function show(Material $material): MaterialResource
    {
        return new MaterialResource($material);
    }

    /**
     * @param \Illuminate\Http\Request $request
     * @param \App\Models\Material $material
     * @return \Illuminate\Http\JsonResponse
     */
    public function toggleFavorited(Request $request, Material $material): JsonResponse
    {
        $toggle = $this->favoritedResourceToggler->toggle(
            $request->user(),
            $material
        );

        return response()->json([
            'data' => [
                'is_favorited' => !empty($toggle['attached']),
            ],
        ]);
    }

    /**
     * @param \Illuminate\Http\Request $request
     * @param \App\Models\Material $material
     * @return \Illuminate\Http\JsonResponse
     */
    public function toggleSeen(Request $request, Material $material): JsonResponse
    {
        $toggle = $this->seenResourceToggler->toggle(
            $request->user(),
            $material
        );

        return response()->json([
            'data' => [
                'is_seen' => !empty($toggle['attached']),
            ],
        ]);
    }

    /**
     * @param \App\Http\Requests\UserAssessmentSession\StoreRequest $request
     * @param \App\Models\Material $material
     * @return \App\Http\Resources\Auth\User\UserScormAssessmentSessionResource
     */
    public function upsertSession(StoreRequest $request, Material $material): UserScormAssessmentSessionResource
    {
        $data = $request->validated();
        $user = $request->user();

        return new UserScormAssessmentSessionResource(
            $this->sessionUpserter->upsert($user, $material, $data)
        );
    }

    /**
     * @param \App\Models\Material $material
     * @return \Illuminate\Http\JsonResponse
     */
    public function getDownloadLink(Material $material): JsonResponse
    {
        $link = null;

        if ($material->resource_type === MaterialType::VIDEO) {
            $videoPathArray = explode('/', $material->resource_path);
            $videoId = last($videoPathArray);

            $link = $this->vimeoFetcher->getDownloadLink($videoId);
        }

        return response()->json([
            'data' => [
                'link' => $link,
            ],
        ]);
    }
}
