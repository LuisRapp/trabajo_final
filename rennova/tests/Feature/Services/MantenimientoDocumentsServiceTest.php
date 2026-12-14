<?php

use App\Models\Mantenimiento;
use App\Services\MantenimientoDocumentsService;
use Illuminate\Support\Facades\Storage;

it('genera y guarda el pdf de la orden de mantenimiento', function () {
    Storage::fake('local');

    $mantenimiento = Mantenimiento::factory()->create();

    $resultado = (new MantenimientoDocumentsService)->generateMaintenanceOrderPdf($mantenimiento);

    expect($resultado['filename'])->toEndWith('.pdf');
    expect($resultado['path'])->toContain('private/mantenimientos/'.$mantenimiento->id_mantenimiento);
    Storage::disk('local')->assertExists($resultado['path']);
});
