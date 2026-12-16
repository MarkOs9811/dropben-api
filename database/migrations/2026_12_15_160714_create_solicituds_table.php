<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // 1. Diferenciar Proyecto vs Servicio en solicitudes
        Schema::table('solicitudes', function (Blueprint $table) {
            $table->enum('tipo', ['proyecto', 'servicio'])
                ->default('proyecto')
                ->after('workspace_id');

            $table->string('cliente_nombre')->nullable()->change();
            $table->string('cliente_email')->nullable()->change();
        });

        // 2. Crear tabla envios (aisla a cada cliente/postulante)
        Schema::create('envios', function (Blueprint $table) {
            $table->id();
            $table->foreignId('solicitud_id')
                ->constrained('solicitudes')
                ->cascadeOnDelete();
            $table->string('cliente_nombre');
            $table->string('cliente_email');
            $table->enum('estado', ['en_progreso', 'enviado', 'en_revision', 'observado', 'aprobado'])
                ->default('en_progreso');
            $table->timestamp('confirmado_at')->nullable();
            $table->timestamps();
        });

        // 3. Vincular cada entrega (archivo/texto) a su envio específico
        Schema::table('entregas', function (Blueprint $table) {
            $table->foreignId('envio_id')
                ->after('id')
                ->constrained('envios')
                ->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('entregas', function (Blueprint $table) {
            $table->dropForeign(['envio_id']);
            $table->dropColumn('envio_id');
        });

        Schema::dropIfExists('envios');

        Schema::table('solicitudes', function (Blueprint $table) {
            $table->dropColumn('tipo');
            $table->string('cliente_nombre')->nullable(false)->change();
            $table->string('cliente_email')->nullable(false)->change();
        });
    }
};
