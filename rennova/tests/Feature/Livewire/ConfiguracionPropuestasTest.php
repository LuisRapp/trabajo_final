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
