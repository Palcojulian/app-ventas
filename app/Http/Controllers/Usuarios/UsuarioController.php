<?php

namespace App\Http\Controllers\Usuarios;

use App\Http\Controllers\Controller;
use App\Http\Requests\Usuarios\StoreUsuarioRequest;
use App\Http\Requests\Usuarios\UpdateUsuarioRequest;
use App\Services\Usuarios\UsuarioService;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\JsonResponse;
use Throwable;

class UsuarioController extends Controller
{
    public function __construct(
        private UsuarioService $usuarioService
    ) {}

    public function index(): JsonResponse
    {
        try {
            return response()->json($this->usuarioService->getAll());
        } catch (Throwable $e) {
            return response()->json([
                'error' => 'Error al obtener los usuarios.',
                'message' => $e->getMessage(),
            ], 500);
        }
    }

    public function store(StoreUsuarioRequest $request): JsonResponse
    {
        try {
            $usuario = $this->usuarioService->create($request->validated(), $request->user());

            return response()->json($usuario, 201);
        } catch (Throwable $e) {
            return response()->json([
                'error' => 'Error al crear el usuario.',
                'message' => $e->getMessage(),
            ], 500);
        }
    }

    public function update(UpdateUsuarioRequest $request, int $id): JsonResponse
    {
        try {
            $usuario = $this->usuarioService->update($id, $request->validated(), $request->user());

            return response()->json($usuario);
        } catch (ModelNotFoundException $e) {
            return response()->json([
                'error' => 'Usuario no encontrado.',
                'message' => 'El usuario con el ID especificado no existe.',
            ], 404);
        } catch (Throwable $e) {
            return response()->json([
                'error' => 'Error al actualizar el usuario.',
                'message' => $e->getMessage(),
            ], 500);
        }
    }
}
