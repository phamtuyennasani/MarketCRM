<?php

use Illuminate\Support\Facades\Route;

Route::redirect('/', '/crm/dashboard')->name('home');
Route::redirect('/dashboard', '/crm/dashboard');

require __DIR__.'/crm.php';
require __DIR__.'/settings.php';

Route::middleware(['auth', 'auth.session', 'active'])->prefix('crm')->group(function (): void {
    require __DIR__.'/inventory-images-crm.php';
    require __DIR__.'/purchasing-crm.php';
    require __DIR__.'/sales-crm.php';
    require __DIR__.'/sale-return-images-crm.php';
    require __DIR__.'/sale-corrections-crm.php';
    require __DIR__.'/stock-counts-crm.php';
});
