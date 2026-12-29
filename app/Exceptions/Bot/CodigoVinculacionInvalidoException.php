<?php

namespace App\Exceptions\Bot;

use RuntimeException;

class CodigoVinculacionInvalidoException extends RuntimeException
{
    public function __construct()
    {
        parent::__construct('El código de vinculación no es válido o ya expiró.');
    }
}
