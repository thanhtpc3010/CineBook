<?php

use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\BookingController;
use App\Http\Controllers\Api\FnbAdminController;
use App\Http\Controllers\Api\FnbMenuController;
use App\Http\Controllers\Api\MasterDataController;
use App\Http\Controllers\Api\MembershipController;
use App\Http\Controllers\Api\PromotionController;
use App\Http\Controllers\Api\UserController;
use App\Http\Middleware\RequireAdmin;
use App\Http\Middleware\RequireBookingUser;
use App\Services\MasterData\Queries\MasterDataQuery;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->group(function (): void {
    Route::get('/booking/catalog', [BookingController::class, 'catalog']);
    Route::get('/movies', function (MasterDataQuery $query) {
        $data = $query->get();

        return response()->json(['data' => ['movies' => $data['movies'], 'genres' => $data['genres']]]);
    });
    Route::get('/membership-tiers', [MembershipController::class, 'index']);
    Route::get('/fnb/menu', [FnbMenuController::class, 'index']);
    Route::get('/promotions/active', function () {
        $today = now('Asia/Ho_Chi_Minh')->toDateString();

        return response()->json(['data' => DB::table('promotions')->where('is_active', true)->whereDate('starts_on', '<=', $today)->whereDate('ends_on', '>=', $today)->select('id', 'name', 'code', 'description', 'discount_type', 'discount_value', 'minimum_order', 'maximum_discount', 'starts_on', 'ends_on')->orderBy('ends_on')->get()]);
    });
    Route::middleware('web')->group(function (): void {
        Route::get('/showtimes/{id}/seats', [BookingController::class, 'seats'])->whereNumber('id');
        Route::middleware(RequireBookingUser::class)->group(function (): void {
            Route::get('/bookings/active', [BookingController::class, 'active']);
            Route::get('/bookings', [BookingController::class, 'index']);
            Route::get('/bookings/{code}', [BookingController::class, 'show']);
            Route::post('/bookings', [BookingController::class, 'store'])->middleware('throttle:30,1');
            Route::put('/bookings/{code}', [BookingController::class, 'update']);
            Route::post('/bookings/{code}/cancel', [BookingController::class, 'cancel']);
            Route::post('/bookings/{code}/confirm', [BookingController::class, 'confirm']);
        });
        Route::get('/auth/csrf', [AuthController::class, 'csrf']);
        Route::post('/auth/register', [AuthController::class, 'register'])->middleware('throttle:5,1');
        Route::post('/auth/login', [AuthController::class, 'login'])->middleware('throttle:5,1');
        Route::get('/auth/me', [AuthController::class, 'me']);
        Route::post('/auth/logout', [AuthController::class, 'logout']);
        Route::middleware(RequireAdmin::class)->group(function (): void {
            Route::get('/admin/fnb', [FnbAdminController::class, 'index']);
            Route::post('/admin/fnb/{type}', [FnbAdminController::class, 'store'])->whereIn('type', ['items', 'combos']);
            Route::put('/admin/fnb/{type}/{id}', [FnbAdminController::class, 'update'])->whereIn('type', ['items', 'combos'])->whereNumber('id');
            Route::delete('/admin/fnb/{type}/{id}', [FnbAdminController::class, 'destroy'])->whereIn('type', ['items', 'combos'])->whereNumber('id');
            Route::post('/showtimes', [BookingController::class, 'createShowtime']);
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
