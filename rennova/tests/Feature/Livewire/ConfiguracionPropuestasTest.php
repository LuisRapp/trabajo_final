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
        ->set('equipo_sugerido', 5)
        ->call('guardar')
        ->assertForbidden();
});

test('puede guardar los parametros y el motor los usa', function () {
    Livewire::actingAs(usuarioConPermisos(['configurar-propuestas']))
        ->test(ConfiguracionPropuestas::class)
        ->set('equipo_sugerido', 6)
        ->set('maquinarias_sugeridas', 3)
        ->set('personas_por_ha', 4.5)
        ->set('maquinarias_por_ha', 2)
        ->set('dias_por_ha', 1.5)
        ->call('guardar')
        ->assertHasNoErrors();

    PropuestasConfiguracionService::limpiarCache();
    $servicio = app(PropuestasConfiguracionService::class);

    expect((int) $servicio->valor('equipo_sugerido'))->toBe(6)
        ->and((int) $servicio->valor('maquinarias_sugeridas'))->toBe(3)
        ->and((float) $servicio->valor('personas_por_ha'))->toBe(4.5)
        ->and((float) $servicio->valor('maquinarias_por_ha'))->toBe(2.0)
        ->and((float) $servicio->valor('dias_por_ha'))->toBe(1.5);
});

test('valida los rangos de los parametros', function () {
    Livewire::actingAs(usuarioConPermisos(['configurar-propuestas']))
        ->test(ConfiguracionPropuestas::class)
        ->set('equipo_sugerido', 0)
        ->set('dias_por_ha', 0)
        ->call('guardar')
        ->assertHasErrors(['equipo_sugerido', 'dias_por_ha']);
});

test('restaurar vuelve a los valores por defecto', function () {
    app(PropuestasConfiguracionService::class)->guardar(['equipo_sugerido' => 9]);
    PropuestasConfiguracionService::limpiarCache();

    Livewire::actingAs(usuarioConPermisos(['configurar-propuestas']))
        ->test(ConfiguracionPropuestas::class)
        ->call('restaurar')
        ->assertHasNoErrors();

    PropuestasConfiguracionService::limpiarCache();

    expect((int) app(PropuestasConfiguracionService::class)->valor('equipo_sugerido'))
        ->toBe((int) config('propuestas.equipo_sugerido'));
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

test('la orden de compra usa los usuarios configurados', function () {
    $destinatario = \App\Models\Usuario::factory()->create(['email' => 'compras@rennova.com']);

    app(PropuestasConfiguracionService::class)->guardarDestinatariosOrdenCompra([$destinatario->id]);
    PropuestasConfiguracionService::limpiarCache();

    $lote = \App\Models\Lote::factory()->create();
    $propuesta = \App\Models\PropuestaAsignacion::factory()->for($lote, 'lote')->create();

    expect(\App\Services\PropuestaAsignacionService::resolverDestinatariosOrdenCompra($propuesta))
        ->toBe(['compras@rennova.com']);
});
