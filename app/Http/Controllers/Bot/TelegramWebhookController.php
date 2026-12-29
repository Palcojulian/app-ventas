<?php

namespace App\Http\Controllers\Bot;

use App\Http\Controllers\Controller;
use App\Jobs\Bot\ProcessTelegramUpdate;
use App\Services\Bot\ActualizacionService;
use App\Services\Bot\VinculoService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class TelegramWebhookController extends Controller
{
    public function __construct(
        private ActualizacionService $actualizaciones
    ) {}

    public function handle(Request $request): JsonResponse
    {
        $secreto = config('services.telegram.webhook_secret');
        $recibido = $request->header('X-Telegram-Bot-Api-Secret-Token');

        if (! is_string($secreto) || $secreto === '' || ! is_string($recibido) || ! hash_equals($secreto, $recibido)) {
            return response()->json(['message' => 'No autorizado.'], 403);
        }

        $updateId = $request->input('update_id');

        if (! is_int($updateId) && ! (is_string($updateId) && ctype_digit($updateId))) {
            return response()->json(['message' => 'Payload inválido.'], 400);
        }

        if ($this->actualizaciones->registrar(VinculoService::CANAL_TELEGRAM, (int) $updateId)) {
            ProcessTelegramUpdate::dispatch($request->all());
        }

        return response()->json(['ok' => true]);
    }
}
