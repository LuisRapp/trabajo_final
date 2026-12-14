<?php

use App\Models\Lote;
use App\Services\ClimaApiService;
use Illuminate\Support\Facades\Http;

it('devuelve el pronostico cuando la API responde', function () {
    Http::fake([
        '*open-meteo.com*' => Http::response(['daily' => ['time' => ['2026-12-14']]], 200),
    ]);

    $lote = Lote::factory()->create(['latitud' => -27.0, 'longitud' => -55.0]);

    $resultado = (new ClimaApiService)->obtenerPronosticoCompleto($lote);

    expect($resultado['daily']['time'][0])->toBe('2026-12-14');
});

it('devuelve null si la API responde con error', function () {
    Http::fake([
        '*open-meteo.com*' => Http::response('boom', 500),
    ]);

    $lote = Lote::factory()->create(['latitud' => -27.0, 'longitud' => -55.0]);

    expect((new ClimaApiService)->obtenerPronosticoCompleto($lote))->toBeNull();
});

it('devuelve null si la conexion lanza una excepcion', function () {
    Http::fake([
        '*open-meteo.com*' => fn () => throw new \Exception('timeout'),
    ]);

    $lote = Lote::factory()->create(['latitud' => -27.0, 'longitud' => -55.0]);

    expect((new ClimaApiService)->obtenerPronosticoCompleto($lote))->toBeNull();
});

it('devuelve el historico cuando la API responde', function () {
    Http::fake([
        '*open-meteo.com*' => Http::response(['daily' => ['time' => ['2026-01-01']]], 200),
    ]);

    $lote = Lote::factory()->create(['latitud' => -27.0, 'longitud' => -55.0]);

    $resultado = (new ClimaApiService)->obtenerHistoricoCompleto($lote, '2026-01-01', '2026-01-07');

    expect($resultado['daily']['time'][0])->toBe('2026-01-01');
});

it('devuelve null si el historico falla', function () {
    Http::fake([
        '*open-meteo.com*' => Http::response('boom', 503),
    ]);

    $lote = Lote::factory()->create(['latitud' => -27.0, 'longitud' => -55.0]);

    expect((new ClimaApiService)->obtenerHistoricoCompleto($lote, '2026-01-01', '2026-01-07'))->toBeNull();
});
