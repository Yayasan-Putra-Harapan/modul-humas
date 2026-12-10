<?php

use App\Http\Controllers\Auth\SsoController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\StakeholderController;
use App\Http\Controllers\InteraksiController;
use App\Http\Controllers\MasukanController;
use App\Http\Controllers\TindakLanjutController;
use Illuminate\Support\Facades\Route;

Route::get('/auth/redirect', [SsoController::class, 'redirect'])->name('sso.redirect');
Route::get('/auth/callback', [SsoController::class, 'callback'])->name('sso.callback');

Route::get('/', function () {
    return view('welcome');
});

Route::get('/dashboard', [DashboardController::class, 'index'])
    ->middleware(['auth', 'verified'])
    ->name('dashboard');

Route::get('/stakeholder', [StakeholderController::class, 'orangTua'])
    ->middleware(['auth', 'verified'])
    ->name('stakeholder.index');

Route::middleware('auth')->group(function () {

    Route::get('/profile', [ProfileController::class, 'edit'])
        ->name('profile.edit');

    Route::patch('/profile', [ProfileController::class, 'update'])
        ->name('profile.update');

    Route::delete('/profile', [ProfileController::class, 'destroy'])
        ->name('profile.destroy');

    // Modul Interaksi
    Route::resource('interaksi', InteraksiController::class);

    // Modul Masukan
    Route::resource('masukan', MasukanController::class);

    // Modul Tindak Lanjut
    Route::resource('tindak-lanjut', TindakLanjutController::class);
});

require __DIR__.'/auth.php';
