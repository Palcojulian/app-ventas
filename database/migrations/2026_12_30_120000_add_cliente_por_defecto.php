<?php

use App\Actions\Usuarios\ObtenerClientePorDefectoAction;
use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    /**
     * Crea el cliente al que se asignan las ventas, sin modificarlo si ya existe.
     */
    public function up(): void
    {
        app(ObtenerClientePorDefectoAction::class)->handle();
    }

    /**
     * No elimina el cliente: al borrarlo se borrarían también sus ventas.
     */
    public function down(): void {}
};
