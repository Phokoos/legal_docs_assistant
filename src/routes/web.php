<?php

use App\Http\Controllers\ChatController;
use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return view('welcome');
});

// No authentication yet and every request costs money: local use only.
Route::post('/chat', ChatController::class)->middleware('throttle:10,1');
