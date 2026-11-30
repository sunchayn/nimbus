<?php

namespace Sunchayn\Nimbus\Http\Api\Actors\Controllers;

use Illuminate\Http\JsonResponse;
use Sunchayn\Nimbus\Http\Api\Actors\Requests\ListActorsRequest;
use Sunchayn\Nimbus\Modules\Config\ActiveApplicationResolver;
use Sunchayn\Nimbus\Modules\Magic\Actions\ListActorsAction;
use Sunchayn\Nimbus\Modules\Magic\DataTransferObjects\ActorData;

class ListActorsController
{
    public function __invoke(
        ListActorsRequest $request,
        ListActorsAction $listActorsAction,
        ActiveApplicationResolver $resolver,
    ): JsonResponse {
        $listActorsData = $request->toListActorsData($resolver);

        return response()->json([
            'guard' => $listActorsData->guard,
            'guards' => array_keys((array) config('auth.guards', [])),
            'actors' => array_map(
                fn (ActorData $actor): array => $actor->toArray(),
                $listActorsAction->execute(data: $listActorsData),
            ),
        ]);
    }
}
