<?php

use Illuminate\Support\Facades\Route;

Route::view('/{project?}', 'home')->whereNumber('project')->middleware('auth')->name('home');
