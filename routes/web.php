<?php

use App\Http\Controllers\Auth\LogoutController;
use App\Livewire\Auth\Login;
use App\Livewire\Auth\Register;
use Illuminate\Support\Facades\Route;

Route::middleware('throttle:60,1')->group(function (): void {
    Route::get('/', function () {
        return view('welcome');
    });
});

Route::middleware(['throttle:60,1', 'guest'])->group(function (): void {
    Route::get('/inscription', Register::class)->name('register');
    Route::get('/connexion', Login::class)->name('login');
});

Route::middleware(['throttle:60,1', 'auth', 'auth.session', 'active'])->group(function (): void {
    Route::view('/tableau-de-bord', 'dashboard')->name('dashboard');
    Route::view('/profil', 'profile')->name('profile');
    Route::post('/deconnexion', LogoutController::class)->name('logout');
});
