<?php

use App\Http\Controllers\Api\AppVideoController;
use App\Http\Controllers\Api\HelpdeskController;
use App\Http\Middleware\AuthenticateHelpdesk;
use Illuminate\Support\Facades\Route;

// Video panduan untuk menu Bantuan aplikasi SAM dan WMS; publik seperti Galeri Video.
Route::get('videos', [AppVideoController::class, 'index'])->middleware('throttle:app-videos')->name('api.videos.index');

// Integrasi helpdesk v1 (Permintaan Dokumen). base_url di helpdesk: {APP_URL}/api/helpdesk/v1.
Route::prefix('helpdesk/v1')->name('api.helpdesk.')
    // Throttle lebih dulu, supaya percobaan dengan token salah ikut dibatasi.
    ->middleware(['throttle:helpdesk-api', AuthenticateHelpdesk::class])
    ->controller(HelpdeskController::class)
    ->group(function () {
        Route::get('categories', 'categories')->name('categories');
        Route::get('forms/{categoryKey}', 'form')->name('forms.show');
        Route::get('tickets', 'index')->name('tickets.index');
        Route::post('tickets', 'store')->name('tickets.store');
        Route::get('tickets/{ref}', 'show')->name('tickets.show');
        Route::put('webhook', 'registerWebhook')->name('webhook.register');
        Route::post('webhook/test', 'testWebhook')->name('webhook.test');
    });
