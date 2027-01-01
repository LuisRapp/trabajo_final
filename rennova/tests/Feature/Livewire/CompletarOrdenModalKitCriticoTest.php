<?php

use App\Http\Livewire\CompletarOrdenModal;
use App\Models\Insumo;
use App\Models\KitMantenimientoPreventivo;
use App\Models\Mantenimiento;
use App\Models\Maquinaria;
use App\Models\TipoMantenimiento;
use Livewire\Livewire;

/**
 * Orden preventiva en curso con un kit de un insumo (obligatorio u opcional).
 */
function ordenPreventivaConKitDeUnInsumo(bool $obligatorio): array
{
    $tipo = TipoMantenimiento::factory()->preventivo()->create();
    $maquinaria = Maquinaria::factory()->create();
    $mantenimiento = Mantenimiento::factory()->enCurso()->create([
        'id_maquinaria' => $maquinaria->id_maquinaria,
        'id_tipo_mantenimiento' => $tipo->id_tipo_mantenimiento,
        'fecha_inicio' => now()->subDay()->toDateString(),
    ]);
    $insumo = Insumo::factory()->create();
    KitMantenimientoPreventivo::factory()->paraMaquinaria($maquinaria)->create([
        'id_insumo' => $insumo->id_insumo,
        'cantidad_requerida' => 3,
        'es_obligatorio' => $obligatorio,
    ]);

    return [$mantenimiento, $insumo];
}

test('eliminarInsumo no quita una linea critica del kit', function () {
    [$mantenimiento] = ordenPreventivaConKitDeUnInsumo(true);

    $component = Livewire::actingAs(usuarioConPermisos(['completar-mantenimiento']))
        ->test(CompletarOrdenModal::class)
        ->dispatch('abrirCompletarOrden', $mantenimiento->id_mantenimiento);

    expect($component->get('insumos_usados'))->toHaveCount(1);

    $component->call('eliminarInsumo', 0)
        ->assertHasErrors(['general']);

    expect($component->get('insumos_usados'))->toHaveCount(1);
});

test('eliminarInsumo quita una linea opcional del kit', function () {
    [$mantenimiento] = ordenPreventivaConKitDeUnInsumo(false);

    $component = Livewire::actingAs(usuarioConPermisos(['completar-mantenimiento']))
        ->test(CompletarOrdenModal::class)
        ->dispatch('abrirCompletarOrden', $mantenimiento->id_mantenimiento);

    $component->call('eliminarInsumo', 0)->assertHasNoErrors();

    expect($component->get('insumos_usados'))->toHaveCount(0);
});

test('el modal marca las lineas criticas del kit como obligatorias', function () {
    [$mantenimiento] = ordenPreventivaConKitDeUnInsumo(true);

    Livewire::actingAs(usuarioConPermisos(['completar-mantenimiento']))
        ->test(CompletarOrdenModal::class)
        ->dispatch('abrirCompletarOrden', $mantenimiento->id_mantenimiento)
        ->assertSee('Obligatorio');
});
