<?php

use App\Http\Controllers\PayController;
use Illuminate\Support\Facades\Route;

// Dipanggil oleh gateway bayaran. Setiap akaun ada alamat rahsia sendiri.
Route::post('webhooks/pay/{hook}', [PayController::class, 'hook'])->where('hook', '[a-z0-9]{40}')->name('pay.hook');
Route::match(['get', 'post'], 'pay/back/{hook}', [PayController::class, 'back'])->where('hook', '[a-z0-9]{40}')->name('pay.back');
