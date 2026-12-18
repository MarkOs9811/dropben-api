<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('suscripciones', function (Blueprint $table) {
            $table->id();
            $table->foreignId('workspace_id')->constrained('workspaces')->cascadeOnDelete();
            $table->foreignId('plan_id')->constrained('planes')->restrictOnDelete();
            $table->string('estado', 30)->default('activa'); // prueba, activa, pago_pendiente, cancelada, vencida
            $table->string('ciclo', 20)->default('mensual'); // mensual, anual
            $table->string('proveedor', 40)->nullable(); // manual, mercadopago, etc.
            $table->string('referencia_externa')->nullable()->index();
            $table->timestamp('inicia_en')->nullable();
            $table->timestamp('prueba_termina_en')->nullable();
            $table->timestamp('termina_en')->nullable();
            $table->timestamp('cancelada_en')->nullable();
            $table->timestamps();

            $table->index(['workspace_id', 'estado']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('suscripciones');
    }
};
