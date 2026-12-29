<?php

namespace App\Exceptions;

use RuntimeException;

class CategoriaConProductosException extends RuntimeException
{
    public function __construct(public readonly string $categoria)
    {
        parent::__construct("La categoría \"{$categoria}\" tiene productos asociados y no se puede eliminar. Puedes desactivarla.");
    }
}
