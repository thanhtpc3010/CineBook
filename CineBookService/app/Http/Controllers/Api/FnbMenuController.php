<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\Fnb\Queries\FnbMenuQuery;
use Illuminate\Http\JsonResponse;

class FnbMenuController extends Controller
{
    public function index(FnbMenuQuery $query): JsonResponse
    {
        return response()->json(['data' => $query->get()]);
    }
}
