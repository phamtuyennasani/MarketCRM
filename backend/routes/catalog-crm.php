<?php

use App\Http\Controllers\Api\V1\AttachmentController;
use Illuminate\Support\Facades\Route;

foreach (['products' => 'Products', 'suppliers' => 'Suppliers', 'customers' => 'Customers', 'reasons' => 'Reasons'] as $path => $component) {
    Route::get('/'.$path, 'App\\Livewire\\Catalog\\'.$component.'\\Index')->name('crm.'.$path.'.index');
    Route::get('/'.$path.'/create', 'App\\Livewire\\Catalog\\'.$component.'\\Form')->name('crm.'.$path.'.create');
    Route::get('/'.$path.'/{id}/edit', 'App\\Livewire\\Catalog\\'.$component.'\\Form')->whereUuid('id')->name('crm.'.$path.'.edit');
    Route::get('/'.$path.'/{id}', 'App\\Livewire\\Catalog\\'.$component.'\\Show')->whereUuid('id')->name('crm.'.$path.'.show');
}
Route::get('/attachments/{attachment}', [AttachmentController::class, 'show'])->whereUuid('attachment')->name('crm.attachments.show');
