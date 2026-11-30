<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Capacidad de la maquina dentro de la cuadrilla (carga, extraccion,
        // corte, transporte). Nullable: los tipos viejos siguen resolviendose
        // por nombre hasta que se categoricen.
        Schema::table('tipo_maquinarias', function (Blueprint $table) {
            $table->string('categoria', 30)->nullable()->after('nombre');
        });

        // Misma capacidad para el rol laboral: un operario de carga cubre la
        // carga igual que una grua. El parte diario usa esa correspondencia.
        Schema::table('roles_laborales', function (Blueprint $table) {
            $table->string('comportamiento', 30)->nullable()->after('nombre');
        });
    }

    public function down(): void
    {
        Schema::table('tipo_maquinarias', function (Blueprint $table) {
            $table->dropColumn('categoria');
        });

        Schema::table('roles_laborales', function (Blueprint $table) {
            $table->dropColumn('comportamiento');
        });
    }
};
