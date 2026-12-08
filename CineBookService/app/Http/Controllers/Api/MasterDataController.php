<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\MasterData\StoreMasterDataRequest;
use App\Services\MasterData\Commands\MasterDataCommand;
use App\Services\MasterData\Queries\MasterDataQuery;
use Illuminate\Http\JsonResponse;

class MasterDataController extends Controller
{
    public function index(MasterDataQuery $masterDataQuery): JsonResponse
    {
        return response()->json([
            'data' => $masterDataQuery->get(),
        ]);
    }

    public function store(string $catalog, StoreMasterDataRequest $request, MasterDataCommand $masterDataCommand, MasterDataQuery $masterDataQuery): JsonResponse
    {
        $masterDataCommand->create($catalog, $request->validated());
        return response()->json(['data' => $masterDataQuery->get()], 201);
    }

    public function update(string $catalog, int $id, StoreMasterDataRequest $request, MasterDataCommand $masterDataCommand, MasterDataQuery $masterDataQuery): JsonResponse
    {
        $masterDataCommand->update($catalog, $id, $request->validated());
        return response()->json(['data' => $masterDataQuery->get()]);
    }

    public function destroy(string $catalog, int $id, MasterDataCommand $masterDataCommand, MasterDataQuery $masterDataQuery): JsonResponse
    {
        $masterDataCommand->delete($catalog, $id);
        return response()->json(['data' => $masterDataQuery->get()]);
    }
}
