<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Añade las categorías base que falten, sin modificar las que ya existan.
     */
    public function up(): void
    {
        $categorias = [
            ['nombre' => 'Granos y despensa', 'prefijo' => 'DES', 'descripcion' => 'Lentejas, arroz, avena, azúcar, aceite y similares.'],
            ['nombre' => 'Bebidas', 'prefijo' => 'BEB', 'descripcion' => 'Gaseosas, jugos, agua y similares.'],
            ['nombre' => 'Lácteos', 'prefijo' => 'LAC', 'descripcion' => 'Leche, queso, yogur y similares.'],
            ['nombre' => 'Snacks y dulces', 'prefijo' => 'SNK', 'descripcion' => 'Papas, galletas, chocolates y similares.'],
            ['nombre' => 'Aseo', 'prefijo' => 'ASE', 'descripcion' => 'Jabón, detergente, papel higiénico y similares.'],
        ];

        foreach ($categorias as $categoria) {
            $existe = DB::table('categorias')
                ->where('prefijo', $categoria['prefijo'])
                ->orWhere('nombre', $categoria['nombre'])
                ->exists();

            if (! $existe) {
                DB::table('categorias')->insert([
                    ...$categoria,
                    'estado' => 'activo',
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }
        }
    }

    /**
     * No elimina las categorías: al borrarlas se borrarían también sus productos.
     */
    public function down(): void {}
};
