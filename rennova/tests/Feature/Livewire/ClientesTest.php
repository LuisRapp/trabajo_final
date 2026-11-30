<?php

use App\Http\Livewire\Clientes;
use App\Models\Cliente;
use Livewire\Livewire;

test('invitado es redirigido al login', function () {
    $this->get('/clientes')
        ->assertRedirect('/login');
});

test('usuario autenticado puede renderizar componente', function () {
    $user = usuarioConPermisos(['crear-clientes', 'editar-clientes', 'eliminar-clientes']);

    Livewire::actingAs($user)
        ->test(Clientes::class)
        ->assertStatus(200);
});

test('puede crear un cliente', function () {
    $user = usuarioConPermisos(['crear-clientes', 'editar-clientes', 'eliminar-clientes']);

    Livewire::actingAs($user)
        ->test(Clientes::class)
        ->set('razon_social', 'Acme SRL')
        ->set('cuit', '30112233445')
        ->set('direccion', 'Av. Siempre Viva 123')
        ->set('contacto', 'Juan Pérez')
        ->call('guardar')
        ->assertHasNoErrors();

    expect(Cliente::where('cuit', '30112233445')->exists())->toBeTrue();
});

test('puede editar un cliente manteniendo el cuit', function () {
    $user = usuarioConPermisos(['crear-clientes', 'editar-clientes', 'eliminar-clientes']);
    $cliente = Cliente::factory()->create(['razon_social' => 'Viejo Nombre']);

    Livewire::actingAs($user)
        ->test(Clientes::class)
        ->call('editar', $cliente->id_cliente)
        ->set('razon_social', 'Nuevo Nombre')
        ->set('cuit', $cliente->cuit)
        ->set('direccion', $cliente->direccion)
        ->set('contacto', $cliente->contacto)
        ->call('guardar')
        ->assertHasNoErrors();

    expect($cliente->fresh()->razon_social)->toBe('Nuevo Nombre');
});

test('puede eliminar un cliente', function () {
    $user = usuarioConPermisos(['crear-clientes', 'editar-clientes', 'eliminar-clientes']);
    $cliente = Cliente::factory()->create();

    Livewire::actingAs($user)
        ->test(Clientes::class)
        ->call('eliminar', $cliente->id_cliente)
        ->assertHasNoErrors();

    expect($cliente->fresh()->trashed())->toBeTrue();
});

test('el panel de alta arranca vacio aunque antes se haya editado un registro', function () {
    $user = usuarioConPermisos(['crear-clientes', 'editar-clientes']);
    $cliente = Cliente::factory()->create(['razon_social' => 'Cliente Viejo', 'cuit' => '30111222333']);

    Livewire::actingAs($user)
        ->test(Clientes::class)
        ->call('editar', $cliente->id_cliente)
        ->assertSet('tab_activo', 'nuevo')
        ->assertSet('razon_social', 'Cliente Viejo')
        ->call('nuevo')
        ->assertSet('tab_activo', 'nuevo')
        ->assertSet('cliente_id', null)
        ->assertSet('razon_social', null)
        ->assertSet('cuit', null);
});

test('cerrar el panel vuelve al listado y limpia el formulario', function () {
    $user = usuarioConPermisos(['crear-clientes', 'editar-clientes']);

    Livewire::actingAs($user)
        ->test(Clientes::class)
        ->call('nuevo')
        ->set('razon_social', 'Borrador descartado')
        ->call('cerrarPanel')
        ->assertSet('tab_activo', 'listado')
        ->assertSet('razon_social', null)
        ->assertHasNoErrors();
});

test('el panel sigue abierto si la validacion falla', function () {
    $user = usuarioConPermisos(['crear-clientes', 'editar-clientes']);

    Livewire::actingAs($user)
        ->test(Clientes::class)
        ->call('nuevo')
        ->set('razon_social', '')
        ->call('guardar')
        ->assertHasErrors(['razon_social'])
        ->assertSet('tab_activo', 'nuevo');
});
