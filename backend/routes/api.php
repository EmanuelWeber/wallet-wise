<?php

use App\Http\Controllers\CostController;
use App\Http\Controllers\CostTypeController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| API Routes
|--------------------------------------------------------------------------
|
| Here is where you can register API routes for your application. These
| routes are loaded by the RouteServiceProvider within a group which
| is assigned the "api" middleware group. Enjoy building your API!
|
*/

Route::middleware('auth:sanctum')->get('/user', function (Request $request) {
    return $request->user();
});

Route::apiResource('costs', CostController::class)->only(['index', 'store', 'destroy']);
Route::apiResource('cost-types', CostTypeController::class);
