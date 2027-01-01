<?php

namespace App\Services\Productos;

class CodigoBarras
{
    /** Dígitos iniciales que suelen compartir los productos de un mismo fabricante. */
    private const LONGITUD_FABRICANTE = 9;

    /**
     * Devuelve el código EAN-8 o EAN-13, o null si no es válido.
     *
     * Un UPC-A de 12 dígitos es el mismo código que el EAN-13 con un cero delante, así que se guarda de esa forma.
     */
    public static function normalizar(string $codigo): ?string
    {
        $codigo = preg_replace('/[\s-]+/', '', $codigo) ?? '';

        if (preg_match('/^(\d{8}|\d{12}|\d{13})$/', $codigo) !== 1 || ! self::digitoControlValido($codigo)) {
            return null;
        }

        return strlen($codigo) === 12 ? '0'.$codigo : $codigo;
    }

    /**
     * Prefijo para buscar productos parecidos. Un EAN-8 es demasiado corto para tenerlo.
     */
    public static function prefijoFabricante(string $codigo): ?string
    {
        return strlen($codigo) === 13 ? substr($codigo, 0, self::LONGITUD_FABRICANTE) : null;
    }

    private static function digitoControlValido(string $codigo): bool
    {
        $suma = 0;

        foreach (array_reverse(str_split(substr($codigo, 0, -1))) as $posicion => $digito) {
            $suma += (int) $digito * ($posicion % 2 === 0 ? 3 : 1);
        }

        return (10 - $suma % 10) % 10 === (int) substr($codigo, -1);
    }
}
