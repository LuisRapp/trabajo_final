<?php

use App\Models\Insumo;
use App\Models\Lote;
use App\Models\Mantenimiento;
use App\Models\Maquinaria;
use App\Models\NotificacionSistema;
use App\Models\PropuestaCompraMantenimiento;
use App\Models\PropuestaCompraMantenimientoInsumo;
use App\Models\TipoMantenimiento;
use App\Models\Usuario;
use App\Services\ClimaDecisionService;
use App\Services\ProcesoMantenimientoService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Log;

beforeEach(function () {
    TipoMantenimiento::factory()->preventivo()->create();
});

test('check-umbrales genera orden y notificacion interna al superarse el umbral', function () {
    $usuario = Usuario::factory()->create();
    DB::table('configuracion_notificaciones_mantenimiento')->insert([
        'user_id' => $usuario->id,
        'tipo_notificacion' => 'umbral',
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $maquinaria = Maquinaria::factory()->create([
        'estado' => 'disponible',
        'umbral_toneladas' => 1000,
        'toneladas_acumuladas' => 1500,
    ]);

    $this->artisan('mantenimiento:check-umbrales')->assertExitCode(0);

    $orden = Mantenimiento::query()
        ->where('id_maquinaria', $maquinaria->id_maquinaria)
        ->first();

    expect($orden)->not->toBeNull()
        ->and($orden->estado)->toBe('programado');

    expect(
        NotificacionSistema::query()
            ->where('user_id', $usuario->id)
            ->where('tipo', 'umbral_alcanzado')
            ->count()
    )->toBe(1);
});

test('check-umbrales registra el contexto de la orden cuando falla la notificacion interna', function () {
    $usuario = Usuario::factory()->create();
    DB::table('configuracion_notificaciones_mantenimiento')->insert([
        'user_id' => $usuario->id,
        'tipo_notificacion' => 'umbral',
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $maquinaria = Maquinaria::factory()->create([
        'estado' => 'disponible',
        'umbral_toneladas' => 1000,
        'toneladas_acumuladas' => 1500,
    ]);

    Log::spy();
    Event::listen('eloquent.creating: '.NotificacionSistema::class, function () {
        throw new RuntimeException('fallo simulado de notificacion');
    });

    $this->artisan('mantenimiento:check-umbrales')->assertExitCode(0);

    $orden = Mantenimiento::query()
        ->where('id_maquinaria', $maquinaria->id_maquinaria)
        ->first();

    expect($orden)->not->toBeNull()
        ->and($orden->estado)->toBe('programado')
        ->and(
            NotificacionSistema::query()->where('tipo', 'umbral_alcanzado')->count()
        )->toBe(0);

    Log::shouldHaveReceived('error')
        ->withArgs(function (string $mensaje, array $contexto = []) use ($orden, $maquinaria) {
            return ($contexto['id_mantenimiento'] ?? null) === $orden->id_mantenimiento
                && ($contexto['id_maquinaria'] ?? null) === $maquinaria->id_maquinaria
                && str_contains((string) ($contexto['error'] ?? ''), 'fallo simulado');
        })
        ->once();
});

test('check-umbrales no genera orden cuando ya existe una orden abierta', function () {
    $maquinaria = Maquinaria::factory()->create([
        'estado' => 'disponible',
        'umbral_toneladas' => 1000,
        'toneladas_acumuladas' => 1500,
    ]);

    Mantenimiento::factory()->programado()->create([
        'id_maquinaria' => $maquinaria->id_maquinaria,
    ]);

    $this->artisan('mantenimiento:check-umbrales')->assertExitCode(0);

    expect(
        Mantenimiento::query()
            ->where('id_maquinaria', $maquinaria->id_maquinaria)
            ->count()
    )->toBe(1);
});

test('check-umbrales no genera orden cuando la maquinaria tiene una orden vencida', function () {
    $maquinaria = Maquinaria::factory()->create([
        'estado' => 'disponible',
        'umbral_toneladas' => 1000,
        'toneladas_acumuladas' => 1500,
    ]);

    Mantenimiento::factory()->vencido()->create([
        'id_maquinaria' => $maquinaria->id_maquinaria,
    ]);

    $this->artisan('mantenimiento:check-umbrales')->assertExitCode(0);

    expect(
        Mantenimiento::query()
            ->where('id_maquinaria', $maquinaria->id_maquinaria)
            ->count()
    )->toBe(1);
});

test('check-umbrales no genera orden por debajo del umbral', function () {
    $maquinaria = Maquinaria::factory()->create([
        'estado' => 'disponible',
        'umbral_toneladas' => 1000,
        'toneladas_acumuladas' => 400,
    ]);

    $this->artisan('mantenimiento:check-umbrales')->assertExitCode(0);

    expect(
        Mantenimiento::query()
            ->where('id_maquinaria', $maquinaria->id_maquinaria)
            ->count()
    )->toBe(0);
});

test('los items de las propuestas de compra usan baja logica', function () {
    $maquinaria = Maquinaria::factory()->create(['estado' => 'disponible']);
    $mantenimiento = Mantenimiento::factory()->programado()->create([
        'id_maquinaria' => $maquinaria->id_maquinaria,
    ]);
    $insumo = Insumo::factory()->create();

    $proposal = PropuestaCompraMantenimiento::create([
        'id_mantenimiento' => $mantenimiento->id_mantenimiento,
        'id_maquinaria' => $maquinaria->id_maquinaria,
        'status' => 'pending',
    ]);

    $item = PropuestaCompraMantenimientoInsumo::create([
        'id_propuesta_compra_mantenimiento' => $proposal->id_propuesta_compra_mantenimiento,
        'id_insumo' => $insumo->id_insumo,
        'cantidad_requerida' => 10,
        'stock_disponible' => 2,
        'faltante' => 8,
    ]);

    $item->delete();

    expect(PropuestaCompraMantenimientoInsumo::query()->count())->toBe(0)
        ->and(PropuestaCompraMantenimientoInsumo::withTrashed()->count())->toBe(1);
});

test('check-umbrales programa la orden por clima cuando hay lluvia en la ventana', function () {
    $usuario = Usuario::factory()->create();
    DB::table('configuracion_notificaciones_mantenimiento')->insert([
        'user_id' => $usuario->id,
        'tipo_notificacion' => 'umbral',
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $maquinaria = Maquinaria::factory()->create([
        'estado' => 'disponible',
        'umbral_toneladas' => 1000,
        'toneladas_acumuladas' => 1500,
    ]);

    $lote = Lote::factory()->activo()->create([
        'latitud' => -26.5,
        'longitud' => -54.5,
    ]);

    $lote->maquinarias()->attach($maquinaria->id_maquinaria);

    // Dia de lluvia garantizado como dia laboral (no fin de semana).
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

    $this->artisan('mantenimiento:check-umbrales')->assertExitCode(0);

    $orden = Mantenimiento::query()
        ->where('id_maquinaria', $maquinaria->id_maquinaria)
        ->first();

    expect($orden)->not->toBeNull()
        ->and($orden->estado)->toBe('programado');

    expect(\Carbon\Carbon::parse($orden->fecha_programada)->toDateString())->toBe($diaLluvia->toDateString());
});

test('check-umbrales falla cuando no hay tipo preventivo en el catalogo', function () {
    TipoMantenimiento::query()->forceDelete();

    Maquinaria::factory()->create([
        'estado' => 'disponible',
        'umbral_toneladas' => 1000,
        'toneladas_acumuladas' => 1500,
    ]);

    $this->artisan('mantenimiento:check-umbrales')
        ->expectsOutputToContain('No hay un tipo de mantenimiento preventivo')
        ->assertExitCode(1);

    expect(Mantenimiento::query()->count())->toBe(0);
});

test('renombrar el tipo preventivo no detiene el proceso automatico', function () {
    TipoMantenimiento::query()->firstOrFail()->update(['nombre' => 'Service 500 hs']);

    $maquinaria = Maquinaria::factory()->create([
        'estado' => 'disponible',
        'umbral_toneladas' => 1000,
        'toneladas_acumuladas' => 1500,
    ]);

    $this->artisan('mantenimiento:check-umbrales')->assertExitCode(0);

    expect(
        Mantenimiento::query()->where('id_maquinaria', $maquinaria->id_maquinaria)->exists()
    )->toBeTrue();
});

test('no genera orden si el ultimo cierre del mismo dia ya tiene el odometro actual', function () {
    $maquinaria = Maquinaria::factory()->create([
        'estado' => 'disponible',
        'umbral_toneladas' => 600,
        'toneladas_acumuladas' => 5000,
    ]);

    // Dos cierres el mismo dia: el segundo es el que vale (snapshot 5000).
    Mantenimiento::factory()->completado()->create([
        'id_maquinaria' => $maquinaria->id_maquinaria,
        'fecha_fin' => '2026-11-27',
        'toneladas_snapshot' => 3000,
    ]);
    Mantenimiento::factory()->completado()->create([
        'id_maquinaria' => $maquinaria->id_maquinaria,
        'fecha_fin' => '2026-11-27',
        'toneladas_snapshot' => 5000,
    ]);

    $this->artisan('mantenimiento:check-umbrales')->assertExitCode(0);

    expect(
        Mantenimiento::query()
            ->where('id_maquinaria', $maquinaria->id_maquinaria)
            ->where('estado', 'programado')
            ->count()
    )->toBe(0);
});

test('crearOrdenSugerida crea la orden preventiva en el dia apto', function () {
    $maquinaria = Maquinaria::factory()->create([
        'estado' => 'asignada',
        'umbral_toneladas' => 1000,
        'toneladas_acumuladas' => 950,
    ]);

    $resultado = app(ProcesoMantenimientoService::class)
        ->crearOrdenSugerida($maquinaria->id_maquinaria, '2026-12-23');

    expect($resultado['generada'])->toBeTrue()
        ->and($resultado['programacion']['fecha_programada']->toDateString())->toBe('2026-12-23')
        ->and($resultado['mantenimiento']->estado)->toBe('programado');
});

test('crearOrdenSugerida no duplica cuando ya hay una orden abierta', function () {
    $maquinaria = Maquinaria::factory()->create([
        'estado' => 'asignada',
        'umbral_toneladas' => 1000,
        'toneladas_acumuladas' => 950,
    ]);
    Mantenimiento::factory()->programado()->create(['id_maquinaria' => $maquinaria->id_maquinaria]);

    $resultado = app(ProcesoMantenimientoService::class)
        ->crearOrdenSugerida($maquinaria->id_maquinaria, '2026-12-23');

    expect($resultado['generada'])->toBeFalse()
        ->and($resultado['motivo'])->toBe('orden_abierta');
});

test('crearOrdenSugerida rechaza la maquinaria con orden vencida', function () {
    $maquinaria = Maquinaria::factory()->create([
        'estado' => 'asignada',
        'umbral_toneladas' => 1000,
        'toneladas_acumuladas' => 950,
    ]);
    Mantenimiento::factory()->vencido()->create(['id_maquinaria' => $maquinaria->id_maquinaria]);

    $resultado = app(ProcesoMantenimientoService::class)
        ->crearOrdenSugerida($maquinaria->id_maquinaria, '2026-12-23');

    expect($resultado['generada'])->toBeFalse()
        ->and($resultado['motivo'])->toBe('orden_abierta');
});

test('check-umbrales devuelve failure si una maquinaria falla y sigue con el resto', function () {
    $fallida = Maquinaria::factory()->create([
        'estado' => 'disponible',
        'umbral_toneladas' => 1000,
        'toneladas_acumuladas' => 1500,
    ]);
    $exitosa = Maquinaria::factory()->create([
        'estado' => 'disponible',
        'umbral_toneladas' => 1000,
        'toneladas_acumuladas' => 1500,
    ]);

    Event::listen('eloquent.creating: '.Mantenimiento::class, function ($modelo) use ($fallida) {
        if ((int) $modelo->id_maquinaria === (int) $fallida->id_maquinaria) {
            throw new RuntimeException('fallo simulado por maquinaria');
        }
    });

    $this->artisan('mantenimiento:check-umbrales')->assertExitCode(1);

    expect(Mantenimiento::query()->where('id_maquinaria', $exitosa->id_maquinaria)->exists())->toBeTrue()
        ->and(Mantenimiento::query()->where('id_maquinaria', $fallida->id_maquinaria)->exists())->toBeFalse();
});
