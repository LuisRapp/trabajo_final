<?php

use Database\Seeders\RolesAndPermissionsSeeder;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

it('agrega a una base existente los permisos de un modulo nuevo', function () {
    $this->seed(RolesAndPermissionsSeeder::class);

    // Simula una base sembrada antes de que existiera el modulo.
    Permission::where('name', 'crear-historico-roles-laborales')->delete();

    expect(Permission::where('name', 'crear-historico-roles-laborales')->exists())->toBeFalse();

    $this->seed(RolesAndPermissionsSeeder::class);

    expect(Permission::where('name', 'crear-historico-roles-laborales')->exists())->toBeTrue()
        ->and(Role::where('name', 'Administrador')->first()->hasPermissionTo('crear-historico-roles-laborales'))->toBeTrue();
});

it('no pisa los ajustes manuales de un rol que no es Administrador', function () {
    $this->seed(RolesAndPermissionsSeeder::class);

    $supervisor = Role::where('name', 'Supervisor')->first();
    $supervisor->givePermissionTo('eliminar-cargas');

    $this->seed(RolesAndPermissionsSeeder::class);

    expect($supervisor->fresh()->hasPermissionTo('eliminar-cargas'))->toBeTrue();
});
