<?php

use App\Http\Controllers\Api\SummaryController;
use Illuminate\Support\Facades\Route;

/*
 * 外部連携 API（/api/v1/...）。認証は API キー（auth.apikey）。
 * throttle を先に置き、認証失敗（キーの総当たり）も IP 単位で制限する。
 */
Route::prefix('v1')->middleware(['throttle:60,1', 'auth.apikey'])->group(function () {
    Route::get('me/summary', [SummaryController::class, 'show'])->name('api.v1.me.summary');
});
