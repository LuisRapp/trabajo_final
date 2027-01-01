<?php

use App\Models\Empleado;
use App\Models\Lote;
use App\Models\Maquinaria;
use App\Models\RolLaboral;
use App\Models\TipoMantenimiento;
use App\Models\TipoMaquinaria;
use App\Services\ClimaDecisionService;
use App\Services\ProcesoMantenimientoService;
use Illuminate\Support\Facades\Log;

test('asignar preventivo en día no productivo asigna al encargado de la cuadrilla', function () {
    $tipoPreventivo = TipoMantenimiento::factory()->preventivo()->create();

    $tipoMaquinaria = TipoMaquinaria::factory()->create([
        'nombre' => 'Skidder forestal',
        'categoria' => 'extraccion',
    ]);

    $maquinaria = Maquinaria::factory()->create([
        'id_tipo_maquinaria' => $tipoMaquinaria->id_tipo_maquinaria,
        'estado' => 'disponible',
    ]);

    $lote = Lote::factory()->activo()->create();
    $lote->maquinarias()->attach($maquinaria->id_maquinaria);

    $rol = RolLaboral::factory()->create([
        'nombre' => 'Operario de extracción',
        'comportamiento' => 'extraccion',
    ]);

    $encargado = Empleado::factory()->create([
        'id_rol_laboral' => $rol->id_rol_laboral,
    ]);

    $lote->empleados()->attach($encargado->id_empleado, ['es_encargado' => true]);

    $diaLluvia = now()->addDay()->startOfDay();
    while ($diaLluvia->isWeekend()) {
        $diaLluvia->addDay();
    }

    $this->mock(ClimaDecisionService::class, function ($mock) use ($diaLluvia) {
        $mock->shouldReceive('analizarYRecomendar')
            ->once()
            ->andReturn([
                'success' => true,
                'dias_detalle' => [
                    [
                        'fecha' => $diaLluvia,
                        'precipitacion_mm' => 15,
                        'estado' => 'INACTIVO',
                        'razon' => 'Lluvia diurna activa',
                    ],
                ],
            ]);
    });

    $resultado = app(ProcesoMantenimientoService::class)
        ->crearOrdenPreventiva($maquinaria, $tipoPreventivo);

    expect($resultado['generada'])->toBeTrue();
    expect($resultado['programacion']['fuente'])->toBe('clima');
    expect($resultado['programacion']['motivo'])->toBe('lluvia_detectada');

    $mantenimiento = $resultado['mantenimiento'];
    $pivot = $mantenimiento->empleados()->wherePivot('rol_origen', 'encargado')->sole();

    expect($pivot->id_empleado)->toBe($encargado->id_empleado);
    expect($pivot->pivot->rol_origen)->toBe('encargado');
    expect($mantenimiento->empleados()->count())->toBe(1);
});

test('sin encargado no asigna nadie y registra warning', function () {
    $tipoPreventivo = TipoMantenimiento::factory()->preventivo()->create();

    $tipoMaquinaria = TipoMaquinaria::factory()->create([
        'nombre' => 'Skidder forestal',
        'categoria' => 'extraccion',
    ]);

    $maquinaria = Maquinaria::factory()->create([
        'id_tipo_maquinaria' => $tipoMaquinaria->id_tipo_maquinaria,
        'estado' => 'disponible',
    ]);

    $lote = Lote::factory()->activo()->create();
    $lote->maquinarias()->attach($maquinaria->id_maquinaria);
    // Sin encargado designado en el lote.

    $diaLluvia = now()->addDay()->startOfDay();
    while ($diaLluvia->isWeekend()) {
        $diaLluvia->addDay();
    }

    $this->mock(ClimaDecisionService::class, function ($mock) use ($diaLluvia) {
        $mock->shouldReceive('analizarYRecomendar')
            ->once()
            ->andReturn([
                'success' => true,
                'dias_detalle' => [
                    [
                        'fecha' => $diaLluvia,
                        'precipitacion_mm' => 15,
                        'estado' => 'INACTIVO',
                        'razon' => 'Lluvia diurna activa',
                    ],
                ],
            ]);
    });

    Log::spy();

    $resultado = app(ProcesoMantenimientoService::class)
        ->crearOrdenPreventiva($maquinaria, $tipoPreventivo);

    expect($resultado['generada'])->toBeTrue();
    expect($resultado['mantenimiento']->empleados()->count())->toBe(0);

    Log::shouldHaveReceived('warning')
        ->withArgs(function (string $message, array $context) use ($maquinaria) {
            return str_contains($message, 'encargado de cuadrilla')
                && $context['id_maquinaria'] === $maquinaria->id_maquinaria
                && $context['motivo'] === 'sin_encargado_en_lote';
        });
});
