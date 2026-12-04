<?php

use Illuminate\Support\Facades\Route;

Route::get('/', fn () => response()->json(['service' => 'marketcrm-backend', 'status' => 'ok']))->name('home');
