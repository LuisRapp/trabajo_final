<?php

use App\Models\Insumo;
use App\Models\Proveedor;
use App\Models\UnidadMedida;
use App\Services\InsumoService;
use Illuminate\Validation\ValidationException;

it('crea el insumo cuando tiene proveedor y unidad', function () {
    $unidad = UnidadMedida::factory()->create();
    $proveedor = Proveedor::factory()->create();

    $insumo = (new InsumoService)->crearOActualizar(null, [
        'nombre' => 'Aceite hidraulico',
        'descripcion' => 'Para la procesadora',
        'id_unidad_medida' => $unidad->id_unidad_medida,
        'id_proveedor' => $proveedor->id_proveedor,
    ]);

    expect($insumo->id_proveedor)->toBe($proveedor->id_proveedor);
});

it('exige proveedor: un insumo sin proveedor no se guarda', function () {
    $unidad = UnidadMedida::factory()->create();

    (new InsumoService)->crearOActualizar(null, [
        'nombre' => 'Aceite hidraulico',
        'id_unidad_medida' => $unidad->id_unidad_medida,
        'id_proveedor' => null,
    ]);
})->throws(ValidationException::class);

it('eliminar hace baja logica del insumo', function () {
    $insumo = Insumo::factory()->create();

    (new InsumoService)->eliminar($insumo->id_insumo);

    expect(Insumo::find($insumo->id_insumo))->toBeNull();
    expect(Insumo::withTrashed()->find($insumo->id_insumo)->trashed())->toBeTrue();
});
