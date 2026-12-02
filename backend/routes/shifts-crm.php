<?php

use App\Livewire\Shifts\Index;
use App\Livewire\Shifts\Periods\Index as PeriodsIndex;
use App\Livewire\Shifts\Periods\Show as PeriodsShow;
use App\Livewire\Shifts\Show;
use Illuminate\Support\Facades\Route;

Route::get('/periods', PeriodsIndex::class)->name('crm.periods.index');
Route::get('/periods/{period}', PeriodsShow::class)->whereUuid('period')->name('crm.periods.show');
Route::get('/shifts', Index::class)->name('crm.shifts.index');
Route::get('/shifts/{shift}', Show::class)->whereUuid('shift')->name('crm.shifts.show');
