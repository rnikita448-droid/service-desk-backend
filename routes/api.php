<?php

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use App\Http\Controllers\Api\TicketController;

Route::middleware('auth:api')->group(function () {
    // Получить данные текущего пользователя
    Route::get('/me', function (Request $request) {
        return response()->json($request->user()->load('role', 'department'));
    });

    // Маршруты для заявок
    Route::apiResource('tickets', TicketController::class)->except(['update', 'destroy']);
    Route::patch('/tickets/{id}/status', [TicketController::class, 'changeStatus']);
});