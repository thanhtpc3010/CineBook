<?php

use App\Http\Controllers\Api\MasterDataController;
use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\UserController;
use App\Http\Controllers\Api\PromotionController;
use App\Http\Controllers\Api\MembershipController;
use App\Http\Controllers\Api\FnbMenuController;
use App\Http\Middleware\RequireAdmin;
use App\Services\MasterData\Queries\MasterDataQuery;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\DB;

Route::prefix('v1')->group(function (): void {
    Route::get('/movies', function (MasterDataQuery $query) { $data = $query->get(); return response()->json(['data' => ['movies' => $data['movies'], 'genres' => $data['genres']]]); });
    Route::get('/membership-tiers', [MembershipController::class, 'index']);
    Route::get('/fnb/menu', [FnbMenuController::class, 'index']);
    Route::get('/promotions/active', function () { $today=now('Asia/Ho_Chi_Minh')->toDateString(); return response()->json(['data'=>DB::table('promotions')->where('is_active',true)->whereDate('starts_on','<=',$today)->whereDate('ends_on','>=',$today)->select('id','name','code','description','discount_type','discount_value','minimum_order','maximum_discount','starts_on','ends_on')->orderBy('ends_on')->get()]); });
    Route::middleware('web')->group(function (): void {
        Route::get('/auth/csrf', [AuthController::class, 'csrf']);
        Route::post('/auth/register', [AuthController::class, 'register'])->middleware('throttle:5,1');
        Route::post('/auth/login', [AuthController::class, 'login'])->middleware('throttle:5,1');
        Route::get('/auth/me', [AuthController::class, 'me']);
        Route::post('/auth/logout', [AuthController::class, 'logout']);
        Route::middleware(RequireAdmin::class)->group(function (): void {
            Route::put('/membership-tiers/{id}', [MembershipController::class, 'update'])->whereNumber('id');
            Route::get('/promotions', [PromotionController::class, 'index']);
            Route::post('/promotions', [PromotionController::class, 'store']);
            Route::put('/promotions/{id}', [PromotionController::class, 'update'])->whereNumber('id');
            Route::delete('/promotions/{id}', [PromotionController::class, 'destroy'])->whereNumber('id');
            Route::get('/users', [UserController::class, 'index']);
            Route::post('/users', [UserController::class, 'store']);
            Route::put('/users/{id}', [UserController::class, 'update'])->whereNumber('id');
            Route::delete('/users/{id}', [UserController::class, 'destroy'])->whereNumber('id');
            Route::get('/master-data', [MasterDataController::class, 'index']);
            Route::post('/master-data/{catalog}', [MasterDataController::class, 'store']);
            Route::put('/master-data/{catalog}/{id}', [MasterDataController::class, 'update']);
            Route::delete('/master-data/{catalog}/{id}', [MasterDataController::class, 'destroy']);
        });
    });
});
