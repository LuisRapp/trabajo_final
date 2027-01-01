<?php

use App\Models\Lote;
use App\Models\Mantenimiento;
use App\Models\Maquinaria;
use App\Models\NotificacionSistema;
use App\Models\Usuario;
use App\Services\ClimaConfiguracionService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;

beforeEach(function () {
    ClimaConfiguracionService::limpiarCache();
});

/**
 * Pronostico con 2 dias de lluvia moderada (6 mm) no fin de semana: aptos.
 * Sin produccion historica -> la estrategia es SIN_HISTORIAL pero igual
 * se calcula la lista de maquinarias de mantenimiento.
 */
function pronosticoDosDiasAptos(): array
{
    return [
        'daily' => [
            'time' => [
                '2026-11-22', '2026-11-23', '2026-11-24', '2026-11-25',
                '2026-11-26', '2026-11-27', '2026-11-28', '2026-11-29',
            ],
            'precipitation_sum' => [0, 6, 6, 0, 0, 0, 0, 0],
            'cloudcover_mean' => [0, 70, 70, 0, 0, 0, 0, 0],
            'wind_speed_10m_max' => [0, 5, 5, 0, 0, 0, 0, 0],
            'et0_fao_evapotranspiration' => [0, 1, 1, 0, 0, 0, 0, 0],
        ],
        'hourly' => ['time' => [], 'precipitation' => []],
    ];
}

function loteConMaquinaAlUmbral(): array
{
    $lote = Lote::factory()->create([
        'estado' => 'activo',
        'latitud' => -27.5,
        'longitud' => -55.8,
    ]);

    $maquina = Maquinaria::factory()->create([
        'estado' => 'asignada',
        'umbral_toneladas' => 1000,
        'toneladas_acumuladas' => 950,
    ]);
    $lote->maquinarias()->attach($maquina->id_maquinaria);

    return [$lote, $maquina];
}

function usuarioConAvisoUmbral(): void
{
    $usuario = Usuario::factory()->create();
    DB::table('configuracion_notificaciones_mantenimiento')->insert([
        'user_id' => $usuario->id,
        'tipo_notificacion' => 'umbral',
        'created_at' => now(),
        'updated_at' => now(),
    ]);
}

test('clima:decisiones avisa mantenimiento sugerido cuando hay 2 dias no operativos aptos', function () {
    [$lote] = loteConMaquinaAlUmbral();
    usuarioConAvisoUmbral();

    Http::fake([
        'api.open-meteo.com/*' => Http::response(pronosticoDosDiasAptos(), 200),
    ]);

    $this->artisan('clima:decisiones')->assertExitCode(0);

    expect(
        NotificacionSistema::where('lote_id', $lote->id_lote)
            ->where('tipo', 'mantenimiento_sugerido')
            ->count()
    )->toBe(1);
});

test('clima:decisiones no duplica el aviso de mantenimiento sugerido', function () {
    [$lote] = loteConMaquinaAlUmbral();
    usuarioConAvisoUmbral();

    Http::fake([
        'api.open-meteo.com/*' => Http::response(pronosticoDosDiasAptos(), 200),
    ]);

    $this->artisan('clima:decisiones')->assertExitCode(0);
    $this->artisan('clima:decisiones')->assertExitCode(0);

    expect(
        NotificacionSistema::where('lote_id', $lote->id_lote)
            ->where('tipo', 'mantenimiento_sugerido')
            ->where('accionada', false)
            ->count()
    )->toBe(1);
});

test('clima:decisiones no sugiere mantenimiento para una maquina con orden vencida', function () {
    [$lote, $maquina] = loteConMaquinaAlUmbral();
    usuarioConAvisoUmbral();
    Mantenimiento::factory()->vencido()->create(['id_maquinaria' => $maquina->id_maquinaria]);

    Http::fake([
        'api.open-meteo.com/*' => Http::response(pronosticoDosDiasAptos(), 200),
    ]);

    $this->artisan('clima:decisiones')->assertExitCode(0);

    expect(
        NotificacionSistema::where('lote_id', $lote->id_lote)
            ->where('tipo', 'mantenimiento_sugerido')
            ->count()
    )->toBe(0);
});
