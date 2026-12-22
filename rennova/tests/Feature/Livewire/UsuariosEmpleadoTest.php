<?php

use App\Http\Livewire\Usuarios;
use App\Models\Empleado;
use App\Models\Usuario;
use Livewire\Livewire;
use Spatie\Permission\Models\Permission;

beforeEach(function () {
    Permission::firstOrCreate(['name' => 'gestionar-usuarios', 'guard_name' => 'web']);
    Permission::firstOrCreate(['name' => 'crear-usuarios', 'guard_name' => 'web']);
    Permission::firstOrCreate(['name' => 'editar-usuarios', 'guard_name' => 'web']);
});

test('crear usuario vinculando un empleado', function () {
    $user = usuarioConPermisos(['gestionar-usuarios', 'crear-usuarios', 'editar-usuarios', 'eliminar-usuarios']);
    $empleado = Empleado::factory()->create();

    Livewire::actingAs($user)
        ->test(Usuarios::class)
        ->set('nombre', 'Juan')
        ->set('apellido', 'Pérez')
        ->set('email', 'juan.perez@example.com')
        ->set('password', 'password')
        ->set('password_confirmation', 'password')
        ->set('telefono', '123456789')
        ->set('activo', true)
        ->set('id_empleado', $empleado->id_empleado)
        ->call('guardar')
        ->assertHasNoErrors();

    expect(Usuario::where('email', 'juan.perez@example.com')->exists())->toBeTrue()
        ->and(Usuario::where('email', 'juan.perez@example.com')->first()->id_empleado)->toBe($empleado->id_empleado);
});

test('crear usuario sin empleado vinculado permite id_empleado nulo', function () {
    $user = usuarioConPermisos(['gestionar-usuarios', 'crear-usuarios', 'editar-usuarios', 'eliminar-usuarios']);

    Livewire::actingAs($user)
        ->test(Usuarios::class)
        ->set('nombre', 'Juan')
        ->set('apellido', 'Pérez')
        ->set('email', 'juan.perez@example.com')
        ->set('password', 'password')
        ->set('password_confirmation', 'password')
        ->set('telefono', '123456789')
        ->set('activo', true)
        ->set('id_empleado', null)
        ->call('guardar')
        ->assertHasNoErrors();

    expect(Usuario::where('email', 'juan.perez@example.com')->exists())->toBeTrue()
        ->and(Usuario::where('email', 'juan.perez@example.com')->first()->id_empleado)->toBeNull();
});

test('no se puede vincular un empleado ya usado por otro usuario', function () {
    $admin = usuarioConPermisos(['gestionar-usuarios', 'crear-usuarios', 'editar-usuarios', 'eliminar-usuarios']);
    $empleado = Empleado::factory()->create();
    Usuario::factory()->create(['email' => 'otro@example.com', 'id_empleado' => $empleado->id_empleado]);

    Livewire::actingAs($admin)
        ->test(Usuarios::class)
        ->set('nombre', 'Juan')
        ->set('apellido', 'Pérez')
        ->set('email', 'juan.perez@example.com')
        ->set('password', 'password')
        ->set('password_confirmation', 'password')
        ->set('telefono', '123456789')
        ->set('activo', true)
        ->set('id_empleado', $empleado->id_empleado)
        ->call('guardar')
        ->assertHasErrors(['id_empleado']);

    expect(Usuario::where('email', 'juan.perez@example.com')->exists())->toBeFalse();
});
