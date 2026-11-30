<?php

use App\Http\Livewire\ConfiguracionPropuestas;
use App\Services\PropuestasConfiguracionService;
use Livewire\Livewire;

beforeEach(function () {
    PropuestasConfiguracionService::limpiarCache();
});

afterEach(function () {
    PropuestasConfiguracionService::limpiarCache();
});

test('usuario autenticado con permiso puede renderizar', function () {
    Livewire::actingAs(usuarioConPermisos(['configurar-propuestas']))
        ->test(ConfiguracionPropuestas::class)
        ->assertStatus(200);
});

test('sin permiso no puede guardar los parametros', function () {
    Livewire::actingAs(usuarioConPermisos([]))
        ->test(ConfiguracionPropuestas::class)
        ->set('objetivo_dias', 15)
        ->call('guardar')
        ->assertForbidden();
});

test('puede guardar los dias objetivo y el motor los usa', function () {
    Livewire::actingAs(usuarioConPermisos(['configurar-propuestas']))
        ->test(ConfiguracionPropuestas::class)
        ->set('objetivo_dias', 15)
        ->call('guardar')
        ->assertHasNoErrors();

    PropuestasConfiguracionService::limpiarCache();

    expect((int) app(PropuestasConfiguracionService::class)->valor('objetivo_dias'))->toBe(15);
});

test('guarda la hora de regeneracion de propuestas', function () {
    Livewire::actingAs(usuarioConPermisos(['configurar-propuestas']))
        ->test(ConfiguracionPropuestas::class)
        ->set('hora_regeneracion', '03:15')
        ->call('guardar')
        ->assertHasNoErrors();

    PropuestasConfiguracionService::limpiarCache();

    expect((string) app(PropuestasConfiguracionService::class)->valor('hora_regeneracion'))->toBe('03:15');
});

test('valida el formato de la hora de regeneracion', function () {
    Livewire::actingAs(usuarioConPermisos(['configurar-propuestas']))
        ->test(ConfiguracionPropuestas::class)
        ->set('hora_regeneracion', '25:99')
        ->call('guardar')
        ->assertHasErrors(['hora_regeneracion']);
});

test('valida los rangos de los parametros', function () {
    Livewire::actingAs(usuarioConPermisos(['configurar-propuestas']))
        ->test(ConfiguracionPropuestas::class)
        ->set('objetivo_dias', 0)
        ->call('guardar')
        ->assertHasErrors(['objetivo_dias']);
});

test('restaurar vuelve a los valores por defecto', function () {
    app(PropuestasConfiguracionService::class)->guardar(['objetivo_dias' => 9]);
    PropuestasConfiguracionService::limpiarCache();

    Livewire::actingAs(usuarioConPermisos(['configurar-propuestas']))
        ->test(ConfiguracionPropuestas::class)
        ->call('restaurar')
        ->assertHasNoErrors();

    PropuestasConfiguracionService::limpiarCache();

    expect((int) app(PropuestasConfiguracionService::class)->valor('objetivo_dias'))
        ->toBe((int) config('propuestas.objetivo_dias'));
});

test('guarda las plantillas de cuadrilla y el planificador las usa', function () {
    Livewire::actingAs(usuarioConPermisos(['configurar-propuestas']))
        ->test(ConfiguracionPropuestas::class)
        ->set('plantillas.tala_rasa.dias_por_ha', 8)
        ->set('plantillas.tala_rasa.lineas', [
            ['capacidad' => 'extraccion', 'cantidad' => 2, 'provision' => 'maquina', 'respaldo' => ['capacidad' => '']],
            ['capacidad' => 'apoyo', 'cantidad' => 1, 'provision' => 'persona'],
        ])
        ->call('guardar')
        ->assertHasNoErrors();

    PropuestasConfiguracionService::limpiarCache();

    $plan = app(\App\Services\AsignacionCuadrillaService::class)
        ->planificar(\App\Enums\TaskType::TALA_RASA, 10);

    expect($plan['dias_por_ha'])->toBe(8.0)
        ->and($plan['cuadrillas'])->toBe(1)
        ->and((float) $plan['duracion_dias'])->toBe(80.0)
        ->and($plan['maquinas_dia'])->toBe(2)
        ->and($plan['personas_dia'])->toBe(3);
});

test('agrega y quita lineas de la plantilla', function () {
    $componente = Livewire::actingAs(usuarioConPermisos(['configurar-propuestas']))
        ->test(ConfiguracionPropuestas::class);

    $antes = count($componente->get('plantillas')['limpieza']['lineas']);

    $componente->call('agregarLinea', 'limpieza');
    expect(count($componente->get('plantillas')['limpieza']['lineas']))->toBe($antes + 1);

    $componente->call('quitarLinea', 'limpieza', 0);
    expect(count($componente->get('plantillas')['limpieza']['lineas']))->toBe($antes);
});

test('guarda aunque el formulario mande respaldos vacios y plantillas sin tocar', function () {
    // Es lo que manda el form real: cada linea con su select de respaldo vacio.
    $componente = Livewire::actingAs(usuarioConPermisos(['configurar-propuestas']))
        ->test(ConfiguracionPropuestas::class);

    $plantillas = $componente->get('plantillas');
    foreach ($plantillas as $tipo => $p) {
        foreach ($p['lineas'] as $i => $linea) {
            $plantillas[$tipo]['lineas'][$i]['respaldo'] = ['capacidad' => ''];
        }
    }

    $componente
        ->set('plantillas', $plantillas)
        ->set('objetivo_dias', 45)
        ->call('guardar')
        ->assertHasNoErrors();

    PropuestasConfiguracionService::limpiarCache();

    expect((int) app(PropuestasConfiguracionService::class)->valor('objetivo_dias'))->toBe(45)
        ->and(app(PropuestasConfiguracionService::class)->plantillas())->toHaveKeys(['tala_rasa', 'raleo', 'poda', 'limpieza']);
});

test('completa las plantillas que el formulario no manda', function () {
    Livewire::actingAs(usuarioConPermisos(['configurar-propuestas']))
        ->test(ConfiguracionPropuestas::class)
        ->set('plantillas', ['tala_rasa' => ['dias_por_ha' => 4, 'lineas' => [
            ['capacidad' => 'extraccion', 'cantidad' => 1, 'provision' => 'maquina'],
        ]]])
        ->call('guardar')
        ->assertHasNoErrors();

    PropuestasConfiguracionService::limpiarCache();

    expect((float) app(PropuestasConfiguracionService::class)->plantillas()['tala_rasa']['dias_por_ha'])->toBe(4.0)
        ->and(app(PropuestasConfiguracionService::class)->plantillas())->toHaveKeys(['raleo', 'poda', 'limpieza']);
});

test('rechaza una plantilla invalida', function () {
    Livewire::actingAs(usuarioConPermisos(['configurar-propuestas']))
        ->test(ConfiguracionPropuestas::class)
        ->set('plantillas.tala_rasa.lineas', [
            ['capacidad' => 'inventada', 'cantidad' => 0, 'provision' => 'maquina'],
        ])
        ->call('guardar')
        ->assertHasErrors([
            'plantillas.tala_rasa.lineas.0.capacidad',
            'plantillas.tala_rasa.lineas.0.cantidad',
        ]);
});

test('restaurar devuelve las plantillas de fabrica', function () {
    Livewire::actingAs(usuarioConPermisos(['configurar-propuestas']))
        ->test(ConfiguracionPropuestas::class)
        ->set('plantillas.tala_rasa.dias_por_ha', 99)
        ->call('guardar')
        ->assertHasNoErrors()
        ->call('restaurar');

    PropuestasConfiguracionService::limpiarCache();

    expect((float) app(PropuestasConfiguracionService::class)->plantillas()['tala_rasa']['dias_por_ha'])
        ->toBe((float) config('propuestas.plantillas.tala_rasa.dias_por_ha'));
});

test('guarda los usuarios destinatarios de la orden de compra', function () {
    $primero = \App\Models\Usuario::factory()->create(['email' => 'capataz@rennova.com']);
    $segundo = \App\Models\Usuario::factory()->create(['email' => 'admin@rennova.com']);

    Livewire::actingAs(usuarioConPermisos(['configurar-propuestas']))
        ->test(ConfiguracionPropuestas::class)
        ->set('destinatarios', [(string) $primero->id, (string) $segundo->id])
        ->call('guardar')
        ->assertHasNoErrors();

    PropuestasConfiguracionService::limpiarCache();

    expect(app(PropuestasConfiguracionService::class)->destinatariosOrdenCompra())
        ->toBe([$primero->id, $segundo->id]);
});

test('sin configuracion no se usa el email del empleado de la propuesta', function () {
    // Los emails de los empleados son personales: la orden es de la empresa.
    config(['mail.purchase_order_emails' => [], 'mail.admin_email' => null]);

    $lote = \App\Models\Lote::factory()->create();
    $propuesta = \App\Models\PropuestaAsignacion::factory()->for($lote, 'lote')->create();
    $empleado = \App\Models\Empleado::factory()->create(['email' => 'empleado@rennova.com']);

    \App\Models\PropuestaAsignacionEmpleado::factory()->create([
        'id_allocation_proposal' => $propuesta->id_allocation_proposal,
        'id_empleado' => $empleado->id_empleado,
        'selected' => true,
    ]);

    $propuesta->load('proposedEmployees.empleado');

    expect(\App\Services\PropuestaAsignacionService::resolverDestinatariosOrdenCompra($propuesta))->toBe([]);
});

test('la orden de compra usa los usuarios configurados', function () {
    $destinatario = \App\Models\Usuario::factory()->create(['email' => 'compras@rennova.com']);

    app(PropuestasConfiguracionService::class)->guardarDestinatariosOrdenCompra([$destinatario->id]);
    PropuestasConfiguracionService::limpiarCache();

    $lote = \App\Models\Lote::factory()->create();
    $propuesta = \App\Models\PropuestaAsignacion::factory()->for($lote, 'lote')->create();

    expect(\App\Services\PropuestaAsignacionService::resolverDestinatariosOrdenCompra($propuesta))
        ->toBe(['compras@rennova.com']);
});
