<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // El precio se conoce cuando llega la mercadería, no al pedirla: la
        // orden solo lleva cantidades.
        Schema::table('orden_compra_items', function (Blueprint $table) {
            $table->dropColumn('precio_estimado');
        });
    }

    public function down(): void
    {
        Schema::table('orden_compra_items', function (Blueprint $table) {
            $table->decimal('precio_estimado', 12, 2)->nullable()->after('cantidad_pedida');
        });
    }
};
