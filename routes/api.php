<?php

use App\Http\Controllers\AuthController;
use App\Http\Controllers\LocationController;
use App\Http\Controllers\MemberController;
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

Route::post('/register', [AuthController::class, 'Register']);
Route::post('/login', [AuthController::class, 'login']);
Route::post('/members/register', [MemberController::class, 'register']);
Route::post('/forgot-password', [AuthController::class, 'forgotPassword']);
Route::post('/verify-reset-code', [AuthController::class, 'verifyResetCode']);
Route::post('/reset-password', [AuthController::class, 'resetPassword']);

// Location endpoints
Route::get('/counties', [LocationController::class, 'getCounties']);
Route::get('/constituencies', [LocationController::class, 'getConstituencies']);
Route::middleware('auth:sanctum')->group(function(){
    Route::get('/members/me', [MemberController::class, 'me']);
    Route::post('/members/me', [MemberController::class, 'updateMe']);
    Route::post('/members/me/avatar', [MemberController::class, 'updateAvatar']);
    Route::get('/members/dependents', [MemberController::class, 'getDependents']);
    Route::post('/members/dependents', [MemberController::class, 'addDependent']);
    Route::put('/members/dependents/{id}', [MemberController::class, 'updateDependent']);
});
