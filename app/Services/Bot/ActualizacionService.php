<?php

namespace App\Services\Bot;

use App\Models\ActualizacionBot;
use Illuminate\Database\UniqueConstraintViolationException;

class ActualizacionService
{
    /**
     * Registra la actualización recibida. Devuelve false si ya había sido registrada.
     */
    public function registrar(string $canal, int $updateId): bool
    {
        try {
            ActualizacionBot::create([
                'canal' => $canal,
                'update_id' => $updateId,
                'recibido_en' => now(),
            ]);

            return true;
        } catch (UniqueConstraintViolationException) {
            return false;
        }
    }

    public function ultimoUpdateId(string $canal): ?int
    {
        $ultimo = ActualizacionBot::query()->where('canal', $canal)->max('update_id');

        return $ultimo === null ? null : (int) $ultimo;
    }

    public function limpiar(string $canal, int $dias): int
    {
        return ActualizacionBot::query()
            ->where('canal', $canal)
            ->where('recibido_en', '<', now()->subDays($dias))
            ->delete();
    }
}
