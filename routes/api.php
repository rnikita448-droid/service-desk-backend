<?php

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use App\Http\Controllers\Api\TicketController;
use App\Http\Controllers\Api\AttachmentController;
use App\Http\Controllers\Api\CommentController;
use App\Http\Controllers\Api\CategoryController;
use App\Http\Controllers\Api\UserController;

Route::middleware('auth:api')->group(function () {
    // Получить данные текущего пользователя
    Route::get('/me', function (Request $request) {
        return response()->json($request->user()->load('role', 'department'));
    });

    // Маршруты для заявок (разрешаем удаление)
    Route::apiResource('tickets', TicketController::class)->except(['update']);
    Route::patch('/tickets/{id}/status', [TicketController::class, 'changeStatus']);
    Route::get('/stats', [TicketController::class, 'stats']);
    Route::patch('/user/password', [UserController::class, 'updatePassword']);
    
    // Маршруты для комментариев и файлов
    Route::post('/tickets/{ticket}/comments', [CommentController::class, 'store']);
    Route::post('/tickets/{ticket}/attachments', [AttachmentController::class, 'store']);

    // Маршруты для категорий
    Route::get('/categories', [CategoryController::class, 'index']);
    Route::post('/categories', [CategoryController::class, 'store']);
});