<?php

use App\Http\Livewire\Adelantos;
use App\Http\Livewire\Cargas;
use App\Http\Livewire\Choferes;
use App\Http\Livewire\Clientes;
use App\Http\Livewire\Empleados;
use App\Http\Livewire\HistoricoCostosMaquinarias;
use App\Http\Livewire\HistoricoRolesLaborales;
use App\Http\Livewire\Insumos;
use App\Http\Livewire\Lotes;
use App\Http\Livewire\Mantenimientos;
use App\Http\Livewire\Maquinarias;
use App\Http\Livewire\PartesDiarios;
use App\Http\Livewire\Proveedores;
use App\Http\Livewire\Recibos;
use App\Http\Livewire\TipoMantenimiento;
use App\Http\Livewire\TiposMaquinaria;
use App\Http\Livewire\Usuarios;
use Illuminate\Support\Facades\File;
use Livewire\Livewire;

dataset('pantallas_con_panel', [
    'clientes' => [Clientes::class, ['ver-clientes', 'crear-clientes', 'editar-clientes'], 'Nuevo cliente'],
    'proveedores' => [Proveedores::class, ['ver-proveedores', 'crear-proveedores', 'editar-proveedores'], 'Nuevo proveedor'],
    'insumos' => [Insumos::class, ['ver-insumos', 'crear-insumos', 'editar-insumos'], 'Nuevo insumo'],
    'empleados' => [Empleados::class, ['ver-empleados', 'crear-empleados', 'editar-empleados'], 'Nuevo empleado'],
    'choferes' => [Choferes::class, ['ver-choferes', 'crear-choferes', 'editar-choferes'], 'Nuevo chofer'],
    'usuarios' => [Usuarios::class, ['ver-usuarios', 'crear-usuarios', 'editar-usuarios'], 'Nuevo usuario'],
    'maquinarias' => [Maquinarias::class, ['ver-maquinarias', 'crear-maquinarias', 'editar-maquinarias'], 'Nueva maquinaria'],
    'adelantos' => [Adelantos::class, ['ver-adelantos', 'crear-adelantos', 'editar-adelantos'], 'Nuevo adelanto'],
    'recibos' => [Recibos::class, ['ver-recibos', 'crear-recibos', 'editar-recibos'], 'Nuevo recibo'],
]);

dataset('pantallas_con_pestanas', [
    'historico-roles' => [HistoricoRolesLaborales::class, ['ver-historico-roles-laborales', 'crear-historico-roles-laborales', 'editar-historico-roles-laborales'], 'Nuevo Histórico', 'Listado de Históricos'],
    'lotes' => [Lotes::class, ['ver-lotes', 'crear-lotes', 'editar-lotes'], 'Nuevo Lote', 'Listado de Lotes'],
    'partes-diarios' => [PartesDiarios::class, ['ver-partes-diarios', 'crear-partes-diarios', 'editar-partes-diarios'], 'Nuevo Parte Diario', 'Listado de Partes Diarios'],
    'cargas' => [Cargas::class, ['ver-cargas', 'crear-cargas', 'editar-cargas'], 'Nueva Carga', 'Listado de Cargas'],
    'historico-costos' => [HistoricoCostosMaquinarias::class, ['ver-historico-costos-maquinarias', 'crear-historico-costos-maquinarias', 'editar-historico-costos-maquinarias'], 'Nuevo Historico', 'Listado de Historicos'],
    'mantenimientos' => [Mantenimientos::class, ['ver-mantenimientos', 'crear-mantenimientos', 'editar-mantenimientos'], 'Nuevo Mantenimiento', 'Listado de Mantenimientos'],
    'tipo-mantenimiento' => [TipoMantenimiento::class, ['ver-tipos-mantenimiento', 'crear-tipos-mantenimiento', 'editar-tipos-mantenimiento'], 'Nuevo Tipo', 'Listado de Tipos'],
    'tipos-maquinaria' => [TiposMaquinaria::class, ['ver-tipos-maquinaria', 'crear-tipos-maquinaria', 'editar-tipos-maquinaria'], 'Nuevo Tipo', 'Listado de Tipos'],
]);

test('cada pantalla migrada abre el alta en un panel lateral y no usa pestanas', function (string $componente, array $permisos, string $botonAlta) {
    $usuario = usuarioConPermisos($permisos);

    $componente = Livewire::actingAs($usuario)->test($componente);

    $componente->assertSee($botonAlta)
        ->assertDontSeeHtml('role="tablist"')
        ->call('nuevo')
        ->assertSet('tab_activo', 'nuevo')
        ->assertSeeHtml('role="dialog"');

    $componente->call('cerrarPanel')
        ->assertSet('tab_activo', 'listado')
        ->assertDontSeeHtml('role="dialog"');
})->with('pantallas_con_panel');

test('cada pantalla pendiente sigue mostrando sus dos pestanas', function (string $componente, array $permisos, string $tabAlta, string $tabListado) {
    $usuario = usuarioConPermisos($permisos);

    Livewire::actingAs($usuario)
        ->test($componente)
        ->assertSee($tabAlta)
        ->assertSee($tabListado);
})->with('pantallas_con_pestanas');

test('sin permiso de alta no se muestra ni el boton ni el panel', function () {
    $usuario = usuarioConPermisos(['ver-empleados']);

    Livewire::actingAs($usuario)
        ->test(Empleados::class)
        ->assertDontSee('Nuevo empleado')
        ->assertDontSeeHtml('role="dialog"');
});

test('ninguna vista arma las pestanas a mano', function () {
    $infractores = collect(File::allFiles(resource_path('views')))
        ->reject(fn ($archivo): bool => str_ends_with($archivo->getPathname(), 'components/tab-nav.blade.php'))
        ->filter(fn ($archivo): bool => str_contains(File::get($archivo->getPathname()), 'role="tablist"'))
        ->map(fn ($archivo): string => $archivo->getRelativePathname())
        ->values();

    expect($infractores)->toBeEmpty(
        'Estas vistas todavia dibujan las pestanas a mano en vez de usar <x-tab-nav>: '.$infractores->implode(', ')
    );
});
