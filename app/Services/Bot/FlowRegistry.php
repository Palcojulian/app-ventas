<?php

namespace App\Services\Bot;

class FlowRegistry
{
    /**
     * @param  list<BotFlow>  $flujos
     */
    public function __construct(private array $flujos) {}

    public function porPrefijo(string $prefijo): ?BotFlow
    {
        foreach ($this->flujos as $flujo) {
            if ($flujo->prefijo() === $prefijo) {
                return $flujo;
            }
        }

        return null;
    }

    public function iniciar(string $prefijo, BotContext $contexto): bool
    {
        $flujo = $this->porPrefijo($prefijo);

        if ($flujo === null) {
            return false;
        }

        $flujo->iniciar($contexto);

        return true;
    }
}
