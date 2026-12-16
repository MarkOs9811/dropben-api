<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('soporte_tickets', function (Blueprint $table) {
            $table->id();
            $table->foreignId('workspace_id')
                ->constrained('workspaces')
                ->cascadeOnDelete();
            $table->foreignId('user_id')
                ->constrained('users')
                ->cascadeOnDelete();
            $table->enum('tipo', ['bug', 'mejora', 'consulta'])->default('consulta');
            $table->string('asunto', 200);
            $table->text('mensaje');
            $table->string('ruta', 255)->nullable();
            $table->enum('estado', ['abierto', 'en_proceso', 'resuelto'])->default('abierto');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('soporte_tickets');
    }
};
