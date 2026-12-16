<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('solicitudes', function (Blueprint $table) {
            $table->enum('tipo', ['proyecto', 'servicio'])
                ->default('proyecto')
                ->after('workspace_id');

            $table->string('cliente_nombre', 255)->nullable()->change();
            $table->string('cliente_email', 255)->nullable()->change();
        });
    }

    public function down(): void
    {
        Schema::table('solicitudes', function (Blueprint $table) {
            $table->dropColumn('tipo');
            $table->string('cliente_nombre', 255)->nullable(false)->change();
            $table->string('cliente_email', 255)->nullable(false)->change();
        });
    }
};
