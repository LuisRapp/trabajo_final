<?php

use App\Models\RolLaboral;
use App\Models\TipoMaquinaria;
use Database\Seeders\CatalogoCuadrillaSeeder;

test('crea los roles base con su capacidad', function () {
    $this->seed(CatalogoCuadrillaSeeder::class);

    expect(RolLaboral::where('nombre', 'Motosierrista')->value('comportamiento'))->toBe('corte_manual')
        ->and(RolLaboral::where('nombre', 'Operario de carga')->value('comportamiento'))->toBe('carga')
        ->and(RolLaboral::where('nombre', 'Peón general')->value('comportamiento'))->toBe('apoyo');
});

test('categoriza los tipos de maquinaria existentes por su nombre', function () {
    $skidder = TipoMaquinaria::factory()->create(['nombre' => 'Skidder forestal']);
    $grua = TipoMaquinaria::factory()->create(['nombre' => 'Grúa forestal']);
    $procesadora = TipoMaquinaria::factory()->create(['nombre' => 'Procesadora']);
    $camion = TipoMaquinaria::factory()->create(['nombre' => 'Camión tolva']);
    $skkider = TipoMaquinaria::factory()->create(['nombre' => 'Skkider']);
    $pala = TipoMaquinaria::factory()->create(['nombre' => 'Pala frontal']);

    $this->seed(CatalogoCuadrillaSeeder::class);

    expect($skidder->fresh()->categoria)->toBe('extraccion')
        ->and($grua->fresh()->categoria)->toBe('carga')
        ->and($procesadora->fresh()->categoria)->toBe('corte_mecanico')
        ->and($camion->fresh()->categoria)->toBe('transporte')
        ->and($skkider->fresh()->categoria)->toBe('extraccion')
        ->and($pala->fresh()->categoria)->toBe('carga');
});

test('no pisa una capacidad ya declarada a mano', function () {
    $tipo = TipoMaquinaria::factory()->create([
        'nombre' => 'Tractor común',
        'categoria' => 'carga',
    ]);

    $this->seed(CatalogoCuadrillaSeeder::class);

    expect($tipo->fresh()->categoria)->toBe('carga');
});

test('completa la capacidad de un rol existente sin pisar la declarada', function () {
    $existente = RolLaboral::factory()->create(['nombre' => 'Motosierrista', 'comportamiento' => null]);
    $declarado = RolLaboral::factory()->create(['nombre' => 'Operario de carga', 'comportamiento' => 'apoyo']);

    $this->seed(CatalogoCuadrillaSeeder::class);

    expect($existente->fresh()->comportamiento)->toBe('corte_manual')
        ->and($declarado->fresh()->comportamiento)->toBe('apoyo');
});

test('un rol desconocido queda como otra y no se asume peon', function () {
    $raro = RolLaboral::factory()->create(['nombre' => 'Administrativo', 'comportamiento' => null]);

    $this->seed(CatalogoCuadrillaSeeder::class);

    expect($raro->fresh()->comportamiento)->toBe('otra');
});

test('es idempotente', function () {
    $this->seed(CatalogoCuadrillaSeeder::class);
    $roles = RolLaboral::count();
    $this->seed(CatalogoCuadrillaSeeder::class);

    expect(RolLaboral::count())->toBe($roles);
});
