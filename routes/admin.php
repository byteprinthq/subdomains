<?php

use Illuminate\Support\Facades\Route;
use Subdomains\AdminController;

// /api/admin/extensions/subdomains, administrators only.
Route::get('/', [AdminController::class, 'index']);
Route::post('/test', [AdminController::class, 'test'])->middleware('throttle:20,1,subdomains-test');
Route::get('/test/{id}', [AdminController::class, 'tested'])->where('id', '[A-Za-z0-9]{40}');
Route::post('/domains', [AdminController::class, 'store']);
Route::patch('/domains/{domain}', [AdminController::class, 'update'])->whereNumber('domain');
Route::delete('/domains/{domain}', [AdminController::class, 'destroy'])->whereNumber('domain');
Route::post('/domains/{domain}/compare', [AdminController::class, 'compare'])->whereNumber('domain');
Route::post('/away', [AdminController::class, 'takeAway']);
Route::get('/names', [AdminController::class, 'names']);
Route::post('/names/{name}/again', [AdminController::class, 'again'])->whereNumber('name');
Route::post('/names/{name}/claim', [AdminController::class, 'claim'])->whereNumber('name');
Route::post('/trials/{trial}/again', [AdminController::class, 'clearTrial'])->whereNumber('trial');
Route::delete('/trials/{trial}', [AdminController::class, 'forgetTrial'])->whereNumber('trial');
Route::delete('/names/{name}', [AdminController::class, 'removeName'])->whereNumber('name');
