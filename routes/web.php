<?php

use App\Http\Controllers\DashboardController;
use App\Http\Controllers\ExportController;
use App\Http\Controllers\PositionRequirementController;
use App\Http\Controllers\TemplateController;
use Illuminate\Support\Facades\Route;

Route::get('/', DashboardController::class)->name('dashboard');
// Route sementara untuk fokus desain
Route::view('/offline', 'public-dashboard.offline-page');
Route::get('/dashboard', DashboardController::class);
Route::get('/persyaratan-jabatan', PositionRequirementController::class)->name('position.requirements');
Route::get('/blank', fn (\Illuminate\Http\Request $request) => response(
    '<!DOCTYPE html><html lang="id"><head><meta charset="utf-8"><title>'.e($request->query('jabatan', '')).'</title></head><body></body></html>',
    200
))->name('position.blank');
Route::middleware(['auth', 'throttle:30,1'])->group(function () {
    Route::get('/exports/{source}/{format}', ExportController::class)->whereIn('source', ['personnel', 'positions'])->whereIn('format', ['xlsx', 'csv'])->name('exports');
    Route::get('/templates/{source}', TemplateController::class)->whereIn('source', ['personnel', 'positions'])->name('templates');
});
