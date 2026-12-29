<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('bot_vinculos', function (Blueprint $table) {
            $table->id();
            $table->foreignId('id_usuario')->constrained('users')->onDelete('cascade');
            $table->string('canal', 20)->default('telegram');
            $table->string('external_id', 64);
            $table->string('username')->nullable();
            $table->timestamp('vinculado_en')->useCurrent();
            $table->timestamp('ultimo_uso_en')->nullable();
            $table->timestamps();

            $table->unique(['canal', 'external_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('bot_vinculos');
    }
};
