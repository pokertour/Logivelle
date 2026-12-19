<?php

use App\Http\Controllers\Preferences;
use App\Http\Controllers\SignIn;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

Route::view('/{project?}', 'home')->whereNumber('project')->middleware('auth')->name('home');

Route::post('language/{locale}', function (Request $request, string $locale) {
    abort_unless(in_array($locale, ['fr', 'en']), 404);
    session(['locale' => $locale]);
    $request->user()?->forceFill(['locale' => $locale])->save();

    return back();
})->name('language');

Route::middleware(['auth', 'password.confirm'])->group(function () {
    Route::get('/security', [Preferences::class, 'security'])->name('security');
    Route::post('/security/{driver}', [SignIn::class, 'configure'])->middleware('throttle:10,1');
    Route::delete('/identity/{driver}', [SignIn::class, 'unlink']);
    Route::post('/identity/{driver}', [SignIn::class, 'start']);
});
Route::post('/sso/{driver}', [SignIn::class, 'start'])->middleware(['guest', 'throttle:15,1']);
Route::get('/sso/{driver}/callback', [SignIn::class, 'callback'])->middleware('throttle:20,1');
Route::middleware('auth')->group(function () {
    Route::get('/notifications', [Preferences::class, 'notifications']);
    Route::post('/notifications', [Preferences::class, 'subscribe'])->middleware('throttle:15,1');
    Route::delete('/notifications/{id}', [Preferences::class, 'remove']);
    Route::post('/notifications/{id}/test', [Preferences::class, 'test'])->middleware('throttle:5,1');
});
Route::view('/{project}/settings', 'home')->whereNumber('project')->middleware('auth')->name('project.settings');
Route::view('/{project}/pipeline', 'pipeline')->whereNumber('project')->middleware('auth')->name('pipeline');
