<?php

use App\Http\Livewire\Proveedores;
use App\Models\Proveedor;
use Livewire\Livewire;

test('invitado es redirigido al login', function () {
    $this->get('/proveedores')
        ->assertRedirect('/login');
});

test('usuario autenticado puede renderizar componente', function () {
    $user = usuarioConPermisos(['crear-proveedores', 'editar-proveedores', 'eliminar-proveedores']);

    Livewire::actingAs($user)
        ->test(Proveedores::class)
        ->assertStatus(200);
});

test('puede crear un proveedor', function () {
    $user = usuarioConPermisos(['crear-proveedores', 'editar-proveedores', 'eliminar-proveedores']);

    Livewire::actingAs($user)
        ->test(Proveedores::class)
        ->set('razon_social', 'Proveedor Test')
        ->set('cuit', '30112233445')
        ->set('direccion', 'Calle Falsa 123')
        ->set('telefono', '11-1234-5678')
        ->set('email', 'test@proveedor.com')
        ->call('guardar')
        ->assertHasNoErrors();

    expect(Proveedor::where('cuit', '30112233445')->exists())->toBeTrue();
});

test('puede editar un proveedor manteniendo el cuit', function () {
    $user = usuarioConPermisos(['crear-proveedores', 'editar-proveedores', 'eliminar-proveedores']);
    $proveedor = Proveedor::factory()->create(['razon_social' => 'Viejo Nombre']);

    Livewire::actingAs($user)
        ->test(Proveedores::class)
        ->call('editar', $proveedor->id_proveedor)
        ->set('razon_social', 'Nuevo Nombre')
        ->set('cuit', $proveedor->cuit)
        ->set('direccion', $proveedor->direccion)
        ->set('telefono', $proveedor->telefono)
        ->set('email', $proveedor->email)
        ->call('guardar')
        ->assertHasNoErrors();

    expect($proveedor->fresh()->razon_social)->toBe('Nuevo Nombre');
});

test('puede eliminar un proveedor', function () {
    $user = usuarioConPermisos(['crear-proveedores', 'editar-proveedores', 'eliminar-proveedores']);
    $proveedor = Proveedor::factory()->create();

    Livewire::actingAs($user)
        ->test(Proveedores::class)
        ->call('eliminar', $proveedor->id_proveedor)
        ->assertHasNoErrors();

    expect($proveedor->fresh()->trashed())->toBeTrue();
});

test('el panel de alta arranca vacio aunque antes se haya editado un registro', function () {
    $user = usuarioConPermisos(['crear-proveedores', 'editar-proveedores']);
    $proveedor = Proveedor::factory()->create(['razon_social' => 'Proveedor Viejo', 'cuit' => '30111222333']);

    Livewire::actingAs($user)
        ->test(Proveedores::class)
        ->call('editar', $proveedor->id_proveedor)
        ->assertSet('tab_activo', 'nuevo')
        ->assertSet('razon_social', 'Proveedor Viejo')
        ->call('nuevo')
        ->assertSet('tab_activo', 'nuevo')
        ->assertSet('proveedor_id', null)
        ->assertSet('razon_social', null)
        ->assertSet('cuit', null);
});

test('cerrar el panel vuelve al listado y limpia el formulario', function () {
    $user = usuarioConPermisos(['crear-proveedores', 'editar-proveedores']);

    Livewire::actingAs($user)
        ->test(Proveedores::class)
        ->call('nuevo')
        ->set('razon_social', 'Borrador descartado')
        ->call('cerrarPanel')
        ->assertSet('tab_activo', 'listado')
        ->assertSet('razon_social', null)
        ->assertHasNoErrors();
});

test('el panel sigue abierto si la validacion falla', function () {
    $user = usuarioConPermisos(['crear-proveedores', 'editar-proveedores']);

    Livewire::actingAs($user)
        ->test(Proveedores::class)
        ->call('nuevo')
        ->set('razon_social', '')
        ->call('guardar')
        ->assertHasErrors(['razon_social'])
        ->assertSet('tab_activo', 'nuevo');
});
