<?php

use App\Http\Controllers\Bot\TelegramWebhookController;
use Illuminate\Support\Facades\Route;

Route::post('/telegram', [TelegramWebhookController::class, 'handle'])
    ->middleware('throttle:bot-webhook')
    ->name('webhooks.telegram');
