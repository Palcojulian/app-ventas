<?php

namespace App\Http\Controllers\Bot;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\Bot\VinculoService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class BotVinculoController extends Controller
{
    public function __construct(
        private VinculoService $vinculoService
    ) {}

    public function index(Request $request): JsonResponse
    {
        Gate::authorize('bot.vincular');

        return response()->json([
            'success' => true,
            'data' => $this->vinculoService->listar($this->usuario($request)),
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        Gate::authorize('bot.vincular');

        $codigo = $this->vinculoService->generarCodigo($this->usuario($request));

        return response()->json([
            'success' => true,
            'message' => 'Código de vinculación generado.',
            'data' => [
                'codigo' => $codigo['codigo'],
                'expira_en' => $codigo['expira_en']->toIso8601String(),
                'bot_username' => $codigo['bot_username'],
                'enlace' => $codigo['enlace'],
            ],
        ], 201);
    }

    public function destroy(Request $request, int $id): JsonResponse
    {
        Gate::authorize('bot.vincular');

        if (! $this->vinculoService->desvincular($this->usuario($request), $id)) {
            return response()->json([
                'success' => false,
                'message' => 'Vínculo no encontrado.',
            ], 404);
        }

        return response()->json([
            'success' => true,
            'message' => 'Vínculo eliminado correctamente.',
        ]);
    }

    private function usuario(Request $request): User
    {
        return $request->user();
    }
}
