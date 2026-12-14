<?php

use App\Http\Controllers\Companies\DashboardController;
use App\Http\Controllers\Companies\EntryController;
use Illuminate\Support\Facades\Route;

Route::inertia('/', 'welcome')->name('home');

Route::middleware(['auth', 'verified'])->group(function () {
    Route::get('dashboard', EntryController::class)->name('dashboard');
    Route::get('empresas/{company}/painel', DashboardController::class)->name('company.dashboard');
});

require __DIR__.'/settings.php';
