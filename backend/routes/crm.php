<?php

use App\Livewire\Identity\Roles;
use App\Livewire\Identity\Sites;
use App\Livewire\Identity\Users;
use App\Livewire\Notifications\Detail;
use App\Livewire\Notifications\Inbox;
use App\Livewire\Notifications\Preferences;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth', 'auth.session', 'active'])->prefix('crm')->group(function (): void {
    Route::view('/dashboard', 'dashboard')->name('dashboard');
    Route::get('/sites', Sites::class)->name('crm.sites.index');
    Route::get('/users', Users::class)->name('crm.users.index');
    Route::get('/roles', Roles::class)->name('crm.roles.index');
    Route::get('/notifications', Inbox::class)->name('crm.notifications.index');
    Route::get('/notification-preferences', Preferences::class)->name('crm.notification-preferences');
    Route::get('/notifications/{notification}', Detail::class)->name('crm.notifications.show');
    require __DIR__.'/catalog-crm.php';
    require __DIR__.'/shifts-crm.php';
    require __DIR__.'/inventory-crm.php';
    require __DIR__.'/transfers-crm.php';
    require __DIR__.'/reports-crm.php';
    require __DIR__.'/payments-crm.php';
});
