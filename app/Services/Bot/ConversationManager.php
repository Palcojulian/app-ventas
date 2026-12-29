<?php

namespace App\Services\Bot;

use App\Models\SesionBot;
use Illuminate\Support\Facades\DB;

class ConversationManager
{
    public const DURACION_MINUTOS = 15;

    public function obtener(string $canal, string $externalId): ?SesionBot
    {
        $sesion = SesionBot::query()
            ->where('canal', $canal)
            ->where('external_id', $externalId)
            ->first();

        if ($sesion === null) {
            return null;
        }

        if ($sesion->expira_en->isPast()) {
            $sesion->delete();

            return null;
        }

        return $sesion;
    }

    /**
     * @param  array<string, mixed>  $datos
     */
    public function iniciar(string $canal, string $externalId, string $flujo, string $paso, array $datos = []): SesionBot
    {
        return SesionBot::query()->updateOrCreate(
            [
                'canal' => $canal,
                'external_id' => $externalId,
            ],
            [
                'flujo' => $flujo,
                'paso' => $paso,
                'datos' => $datos,
                'expira_en' => now()->addMinutes(self::DURACION_MINUTOS),
            ]
        );
    }

    /**
     * @param  array<string, mixed>|null  $datos
     */
    public function actualizar(SesionBot $sesion, ?string $paso = null, ?array $datos = null): SesionBot
    {
        $sesion->paso = $paso ?? $sesion->paso;
        $sesion->datos = $datos ?? $sesion->datos;
        $sesion->expira_en = now()->addMinutes(self::DURACION_MINUTOS);
        $sesion->save();

        return $sesion;
    }

    public function finalizar(string $canal, string $externalId): void
    {
        SesionBot::query()
            ->where('canal', $canal)
            ->where('external_id', $externalId)
            ->delete();
    }

    /**
     * Consume de forma atómica una confirmación pendiente para evitar registros duplicados.
     */
    public function consumirConfirmacion(SesionBot $sesion, string $token): bool
    {
        return DB::transaction(function () use ($sesion, $token): bool {
            $actual = SesionBot::query()->lockForUpdate()->find($sesion->id);

            if ($actual === null || $actual->paso !== 'confirmacion') {
                return false;
            }

            $tokenEsperado = $actual->datos['token'] ?? null;

            if (! is_string($tokenEsperado) || ! hash_equals($tokenEsperado, $token)) {
                return false;
            }

            return (bool) $actual->delete();
        });
    }

    public function limpiarExpiradas(): int
    {
        return SesionBot::query()->where('expira_en', '<', now())->delete();
    }
}
