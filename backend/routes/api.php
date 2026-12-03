<?php

use Illuminate\Support\Facades\Route;

Route::get('/health', fn () => response()->json(['status' => 'ok']));

require __DIR__.'/identity-api.php';
require __DIR__.'/catalog-api.php';
require __DIR__.'/notifications-api.php';
require __DIR__.'/shifts-api.php';
require __DIR__.'/inventory-api.php';
require __DIR__.'/inventory-images-api.php';
require __DIR__.'/purchasing-api.php';
require __DIR__.'/sales-api.php';
require __DIR__.'/sale-return-images-api.php';
require __DIR__.'/stock-counts-api.php';

require __DIR__.'/sale-corrections-api.php';
require __DIR__.'/transfers-api.php';
require __DIR__.'/reports-api.php';
require __DIR__.'/payments-api.php';
