<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('invitaciones', function (Blueprint $table) {
            $table->id();
            $table->foreignId('workspace_id')->constrained('workspaces')->cascadeOnDelete();
            // null = invitación al workspace completo; con ID = solo a esa solicitud
            $table->foreignId('solicitud_id')->nullable()->constrained('solicitudes')->cascadeOnDelete();
            $table->string('email')->index();
            $table->string('rol', 30)->default('revisor'); // admin, miembro | gestor, revisor
            $table->string('token_hash', 64)->unique(); // hash('sha256', $tokenPlano)
            $table->foreignId('invitado_por')->constrained('users')->cascadeOnDelete();
            $table->timestamp('expira_en');
            $table->timestamp('aceptada_en')->nullable();
            $table->timestamps();

            $table->index(['workspace_id', 'email']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('invitaciones');
    }
};
