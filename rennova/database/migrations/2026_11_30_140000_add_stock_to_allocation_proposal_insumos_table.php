<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('allocation_proposal_insumos', function (Blueprint $table) {
            // Stock al momento de generar la propuesta: la orden solo compra lo
            // que falta y avisa qué se puede retirar.
            $table->decimal('stock_disponible', 12, 2)->nullable()->after('cantidad_semana_1');
            $table->decimal('cantidad_a_comprar', 12, 2)->nullable()->after('stock_disponible');
        });
    }

    public function down(): void
    {
        Schema::table('allocation_proposal_insumos', function (Blueprint $table) {
            $table->dropColumn(['stock_disponible', 'cantidad_a_comprar']);
        });
    }
};
