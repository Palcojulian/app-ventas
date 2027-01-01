<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const TABLAS = ['ventas', 'compras'];

    /**
     * Identifica cada operación enviada por la app móvil para no registrarla dos veces al reintentar.
     */
    public function up(): void
    {
        foreach (self::TABLAS as $tabla) {
            Schema::table($tabla, function (Blueprint $table) {
                $table->uuid('id_operacion')->nullable()->unique();
            });
        }
    }

    public function down(): void
    {
        foreach (self::TABLAS as $tabla) {
            Schema::table($tabla, function (Blueprint $table) {
                $table->dropUnique(['id_operacion']);
                $table->dropColumn('id_operacion');
            });
        }
    }
};
