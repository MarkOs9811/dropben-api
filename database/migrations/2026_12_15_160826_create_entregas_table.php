<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('entregas', function (Blueprint $table) {
            $table->id();
            $table->foreignId('requisito_id')->constrained('requisitos')->cascadeOnDelete();
            $table->text('valor_texto')->nullable();
            $table->string('archivo_key')->nullable();
            $table->string('archivo_nombre')->nullable();
            $table->unsignedBigInteger('archivo_peso')->nullable();
            $table->enum('estado_revision', ['pendiente', 'aprobado', 'correccion'])->default('pendiente');
            $table->text('comentario_correccion')->nullable();
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('entregas');
    }
};
