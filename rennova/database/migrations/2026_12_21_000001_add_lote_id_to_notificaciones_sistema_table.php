<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('notificaciones_sistema', function (Blueprint $table) {
            $table->unsignedBigInteger('lote_id')->nullable()->after('mantenimiento_id');
            $table->foreign('lote_id')->references('id_lote')->on('lotes')->nullOnDelete();
            $table->index('lote_id');
        });
    }

    public function down(): void
    {
        Schema::table('notificaciones_sistema', function (Blueprint $table) {
            $table->dropForeign(['lote_id']);
            $table->dropIndex(['lote_id']);
            $table->dropColumn('lote_id');
        });
    }
};
