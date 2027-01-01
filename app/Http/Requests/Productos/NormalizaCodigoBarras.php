<?php

namespace App\Http\Requests\Productos;

use App\Services\Productos\CodigoBarras;
use Closure;

trait NormalizaCodigoBarras
{
    /**
     * Normaliza antes de validar para que la unicidad se compruebe con el valor que se guarda.
     */
    protected function prepareForValidation(): void
    {
        $codigo = $this->input('codigo_barras');

        if (is_string($codigo) || is_int($codigo)) {
            $this->merge(['codigo_barras' => CodigoBarras::normalizar((string) $codigo) ?? (string) $codigo]);
        }
    }

    private function codigoBarrasValido(): Closure
    {
        return function (string $atributo, mixed $valor, Closure $fallar): void {
            if (! is_string($valor) || CodigoBarras::normalizar($valor) === null) {
                $fallar('El código de barras no es válido. Revisa que tenga todos los dígitos.');
            }
        };
    }
}
