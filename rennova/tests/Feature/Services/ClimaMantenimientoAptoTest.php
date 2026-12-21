<?php

use App\Services\ClimaAnalisisService;
use App\Services\ClimaConfiguracionService;

beforeEach(function () {
    ClimaConfiguracionService::limpiarCache();
});

/**
 * @param  array<int, array{0: string, 1: float}>  $horas  [hora ISO, mm]
 */
function pronosticoLluviaConCodigo(float $mmDiario, ?int $weatherCode, array $horas): array
{
    $daily = [
        'time' => ['2026-11-27'],
        'precipitation_sum' => [$mmDiario],
        'cloudcover_mean' => [70],
        'wind_speed_10m_max' => [5],
        'et0_fao_evapotranspiration' => [1],
    ];

    if ($weatherCode !== null) {
        $daily['weather_code'] = [$weatherCode];
    }

    return [
        'daily' => $daily,
        'hourly' => [
            'time' => array_map(fn ($h) => $h[0], $horas),
            'precipitation' => array_map(fn ($h) => $h[1], $horas),
        ],
    ];
}

it('marca apto un dia de lluvia moderada sin tormenta', function () {
    $analisis = app(ClimaAnalisisService::class)->mapearDiasInactivos(
        pronosticoLluviaConCodigo(8, 61, [
            ['2026-11-27T14:00', 6],
        ]),
        false,
        null,
        0
    );

    expect($analisis['dias_detalle'][0]['estado'])->toBe('INACTIVO')
        ->and($analisis['dias_detalle'][0]['apto_mantenimiento'])->toBeTrue()
        ->and($analisis['total_dias_aptos_mantenimiento'])->toBe(1);
});

it('no marca apto un dia de lluvia demasiado fuerte', function () {
    $analisis = app(ClimaAnalisisService::class)->mapearDiasInactivos(
        pronosticoLluviaConCodigo(30, 63, [
            ['2026-11-27T14:00', 30],
        ]),
        false,
        null,
        0
    );

    expect($analisis['dias_detalle'][0]['estado'])->toBe('INACTIVO')
        ->and($analisis['dias_detalle'][0]['apto_mantenimiento'])->toBeFalse();
});

it('no marca apto un dia con pronostico de tormenta aunque llueva poco', function () {
    $analisis = app(ClimaAnalisisService::class)->mapearDiasInactivos(
        pronosticoLluviaConCodigo(8, 95, [
            ['2026-11-27T14:00', 6],
        ]),
        false,
        null,
        0
    );

    expect($analisis['dias_detalle'][0]['estado'])->toBe('INACTIVO')
        ->and($analisis['dias_detalle'][0]['apto_mantenimiento'])->toBeFalse();
});

it('marca apto un dia de barro por saturacion', function () {
    // Domingo (auxiliar) llueve de noche -> lunes queda barro, apto.
    $pronostico = [
        'daily' => [
            'time' => ['2026-11-29', '2026-11-30'],
            'precipitation_sum' => [30, 0],
            'cloudcover_mean' => [50, 85],
            'wind_speed_10m_max' => [5, 5],
            'et0_fao_evapotranspiration' => [1, 1],
        ],
        'hourly' => [
            'time' => ['2026-11-29T20:00', '2026-11-29T21:00', '2026-11-29T22:00', '2026-11-30T10:00'],
            'precipitation' => [10, 10, 10, 0],
        ],
    ];

    $analisis = app(ClimaAnalisisService::class)->mapearDiasInactivos($pronostico, false, null, 1);

    expect($analisis['dias_detalle'][0]['estado'])->toBe('INACTIVO')
        ->and($analisis['dias_detalle'][0]['razon'])->toBe('Saturación alta + nubosidad + poco viento')
        ->and($analisis['dias_detalle'][0]['apto_mantenimiento'])->toBeTrue();
});
