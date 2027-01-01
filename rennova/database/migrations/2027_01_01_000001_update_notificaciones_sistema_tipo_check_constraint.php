<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        if (DB::connection()->getDriverName() !== 'pgsql') {
            return;
        }

        DB::statement('ALTER TABLE notificaciones_sistema DROP CONSTRAINT IF EXISTS notificaciones_sistema_tipo_check');
        DB::statement("ALTER TABLE notificaciones_sistema ADD CONSTRAINT notificaciones_sistema_tipo_check CHECK (tipo IN ('umbral_alcanzado','stock_insuficiente','recordatorio_programado','mantenimiento_vencido','mantenimiento_sugerido','clima_decision'))");
    }

    public function down(): void
    {
        if (DB::connection()->getDriverName() !== 'pgsql') {
            return;
        }

        DB::statement('ALTER TABLE notificaciones_sistema DROP CONSTRAINT IF EXISTS notificaciones_sistema_tipo_check');
        DB::statement("ALTER TABLE notificaciones_sistema ADD CONSTRAINT notificaciones_sistema_tipo_check CHECK (tipo IN ('umbral_alcanzado','stock_insuficiente','recordatorio_programado','mantenimiento_vencido'))");
    }
};
