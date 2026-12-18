<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('planes', function (Blueprint $table) {
            $table->id();
            $table->string('slug', 40)->unique(); // dropb, pro, dropbenaia
            $table->string('nombre', 80);
            $table->unsignedInteger('precio_mensual_centavos')->default(0);
            $table->unsignedInteger('precio_anual_centavos')->default(0);
            $table->string('moneda', 3)->default('PEN'); // Cambia a USD si cobras en dólares
            $table->unsignedInteger('max_solicitudes_activas')->nullable(); // null = ilimitado
            $table->unsignedInteger('max_miembros')->nullable()->default(1);
            $table->unsignedInteger('max_mb_archivo')->default(10);
            $table->unsignedInteger('max_almacenamiento_mb')->nullable(); // null = ilimitado
            $table->json('features')->nullable();
            $table->boolean('activo')->default(true);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('planes');
    }
};
