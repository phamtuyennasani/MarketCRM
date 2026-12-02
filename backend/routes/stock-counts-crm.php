<?php

use App\Livewire\Inventory\Counts\Index;
use App\Livewire\Inventory\Counts\Show;
use App\Livewire\Shifts\CloseReport;
use Illuminate\Support\Facades\Route;

foreach (['waste' => 'Waste', 'stock/condition-changes' => 'ConditionChanges'] as $path => $component) {
    $name = $component === 'Waste' ? 'waste' : 'condition-changes';
    Route::get('/'.$path, 'App\\Livewire\\Inventory\\'.$component.'\\Index')->name('crm.'.$name.'.index');
    Route::get('/'.$path.'/create', 'App\\Livewire\\Inventory\\'.$component.'\\Form')->name('crm.'.$name.'.create');
    Route::get('/'.$path.'/{document}', 'App\\Livewire\\Inventory\\'.$component.'\\Show')->whereUuid('document')->name('crm.'.$name.'.show');
}
Route::get('/stock-counts', Index::class)->name('crm.stock-counts.index');
Route::get('/stock-counts/{count}', Show::class)->whereUuid('count')->name('crm.stock-counts.show');
Route::get('/shifts/{shift}/close-report', CloseReport::class)->whereUuid('shift')->name('crm.shifts.close-report');
