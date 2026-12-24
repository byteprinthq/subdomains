<?php

use Illuminate\Support\Facades\Route;
use Subdomains\ServerController;

// /api/client/servers/{server}/extensions/subdomains. The panel lets every person of a server through: each action checks its own right.
Route::get('/', [ServerController::class, 'index']);
Route::get('/free', [ServerController::class, 'free'])->middleware('throttle:60,1,subdomains-free');
Route::get('/{name}/answers', [ServerController::class, 'answers'])->whereNumber('name')->middleware('throttle:60,1,subdomains-answers');
Route::middleware('throttle:20,1,subdomains-write')->group(function (): void {
    Route::post('/', [ServerController::class, 'store']);
    Route::patch('/{name}', [ServerController::class, 'update'])->whereNumber('name');
    Route::delete('/{name}', [ServerController::class, 'destroy'])->whereNumber('name');
});
