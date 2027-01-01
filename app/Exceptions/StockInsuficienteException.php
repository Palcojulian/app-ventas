<?php

namespace App\Exceptions;

use RuntimeException;

class StockInsuficienteException extends RuntimeException
{
    public function __construct(
        public readonly string $producto,
        public readonly int $solicitado,
        public readonly int $disponible,
    ) {
        parent::__construct("Cantidad disponible insuficiente para \"{$producto}\": se solicitan {$solicitado} y hay {$disponible}.");
    }
}
