<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('bot_actualizaciones', function (Blueprint $table) {
            $table->id();
            $table->string('canal', 20);
            $table->unsignedBigInteger('update_id');
            $table->timestamp('recibido_en')->useCurrent();

            $table->unique(['canal', 'update_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('bot_actualizaciones');
    }
};
