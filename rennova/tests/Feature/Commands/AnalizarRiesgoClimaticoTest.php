<?php

use App\Models\Lote;
use App\Services\ClimaAnalisisService;
use Illuminate\Support\Facades\Http;

it('avisa cuando no hay lotes con coordenadas', function () {
    Lote::factory()->create(['estado' => 'inactivo']);

    $this->artisan('clima:analizar')
        ->expectsOutputToContain('No hay lotes activos')
        ->assertSuccessful();
});

it('genera una alerta cuando la lluvia supera el umbral', function () {
    Http::fake([
        '*open-meteo.com*' => Http::response([
            'daily' => [
                'time' => ['2026-12-15', '2026-12-16'],
                'precipitation_sum' => [15.0, 2.0],
            ],
        ], 200),
    ]);

    $this->mock(ClimaAnalisisService::class, function ($mock) {
        $mock->shouldReceive('calcularCostoEstructuralDiario')->andReturn(1000.0);
    });

    Lote::factory()->create(['estado' => 'activo', 'latitud' => -27.0, 'longitud' => -55.0]);

    $this->artisan('clima:analizar --dias=2')
        ->expectsOutputToContain('Alertas generadas')
        ->assertSuccessful();
});

it('informa cuando no hay riesgo de lluvia', function () {
    Http::fake([
        '*open-meteo.com*' => Http::response([
            'daily' => [
                'time' => ['2026-12-15'],
                'precipitation_sum' => [1.0],
            ],
        ], 200),
    ]);

    Lote::factory()->create(['estado' => 'activo', 'latitud' => -27.0, 'longitud' => -55.0]);

    $this->artisan('clima:analizar --dias=1')
        ->expectsOutputToContain('Sin riesgo de lluvia')
        ->assertSuccessful();
});

it('informa el error cuando la API falla', function () {
    Http::fake([
        '*open-meteo.com*' => Http::response('boom', 500),
    ]);

    Lote::factory()->create(['estado' => 'activo', 'latitud' => -27.0, 'longitud' => -55.0]);

    $this->artisan('clima:analizar --dias=1')
        ->expectsOutputToContain('Error al obtener pronóstico')
        ->assertSuccessful();
});
