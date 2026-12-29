<?php

namespace App\Services\Bot;

use App\Models\VinculoBot;

class IdentityResolver
{
    public function resolver(string $canal, string $externalId): ?VinculoBot
    {
        return VinculoBot::query()
            ->with('usuario')
            ->where('canal', $canal)
            ->where('external_id', $externalId)
            ->first();
    }

    public function registrarUso(VinculoBot $vinculo, ?string $username): void
    {
        $ultimoUso = $vinculo->ultimo_uso_en;

        if ($ultimoUso !== null && $ultimoUso->gt(now()->subMinutes(5)) && $vinculo->username === $username) {
            return;
        }

        $vinculo->forceFill([
            'username' => $username ?? $vinculo->username,
            'ultimo_uso_en' => now(),
        ])->save();
    }
}
