<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('allocation_proposal_employees', function (Blueprint $table) {
            // Kg de las cargas en las que participo el empleado por dia trabajado.
            // Es el criterio de orden del ranking; score sigue siendo dias.
            $table->decimal('rendimiento_tn_dia', 12, 2)->nullable()->after('score');
        });

        Schema::table('allocation_proposal_maquinarias', function (Blueprint $table) {
            $table->decimal('rendimiento_tn_dia', 12, 2)->nullable()->after('score');
        });
    }

    public function down(): void
    {
        Schema::table('allocation_proposal_employees', function (Blueprint $table) {
            $table->dropColumn('rendimiento_tn_dia');
        });

        Schema::table('allocation_proposal_maquinarias', function (Blueprint $table) {
            $table->dropColumn('rendimiento_tn_dia');
        });
    }
};
