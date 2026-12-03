<?php

use App\Http\Controllers\Api\V1\Reports\ReportsController;
use App\Livewire\Reports\AuditPage;
use App\Livewire\Reports\LotCostHistory;
use App\Livewire\Reports\LotCosts;
use App\Livewire\Reports\ReportPage;
use Illuminate\Support\Facades\Route;

Route::get('/lot-costs', LotCosts::class)->name('crm.lot-costs.index');
Route::get('/lot-costs/{lot}', LotCostHistory::class)->whereUuid('lot')->name('crm.lot-costs.show');
Route::get('/costs/pending', LotCosts::class)->name('crm.costs.pending');
Route::get('/lots/{lot}/cost-history', LotCostHistory::class)->whereUuid('lot')->name('crm.costs.history');
Route::get('/reports/{kind}', ReportPage::class)->whereIn('kind', ['dashboard', 'sales', 'stock', 'costs', 'waste', 'transfers'])->name('crm.reports.show');
Route::get('/report-exports/{export}', [ReportsController::class, 'download'])->whereUuid('export')->name('crm.reports.exports.download');
Route::get('/audit', AuditPage::class)->name('crm.audit.index');
Route::get('/audit/{audit}', AuditPage::class)->whereUuid('audit')->name('crm.audit.show');
