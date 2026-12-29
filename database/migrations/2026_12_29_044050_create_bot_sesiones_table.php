<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('bot_sesiones', function (Blueprint $table) {
            $table->id();
            $table->string('canal', 20);
            $table->string('external_id', 64);
            $table->string('flujo', 50)->nullable();
            $table->string('paso', 50)->nullable();
            $table->json('datos')->nullable();
            $table->timestamp('expira_en');
            $table->timestamps();

            $table->unique(['canal', 'external_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('bot_sesiones');
    }
};
