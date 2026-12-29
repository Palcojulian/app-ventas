<?php

namespace App\Exceptions\Bot;

use RuntimeException;

class ChatVinculadoException extends RuntimeException
{
    public function __construct()
    {
        parent::__construct('Este chat ya está vinculado a otro usuario. Desvíncula la cuenta desde el cliente web antes de volver a intentarlo.');
    }
}
