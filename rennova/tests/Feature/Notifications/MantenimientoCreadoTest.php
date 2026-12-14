<?php

use App\Models\Mantenimiento;
use App\Notifications\MantenimientoCreado;

it('se envia por mail y arma el asunto de la orden', function () {
    $mantenimiento = Mantenimiento::factory()->create();
    $notificacion = new MantenimientoCreado($mantenimiento);

    expect($notificacion->via(new stdClass))->toBe(['mail']);

    $mail = $notificacion->toMail(new stdClass);

    expect($mail->subject)->toBe('Nueva Orden de Mantenimiento Generada');
    expect($mail->introLines)->toContain("Orden #: {$mantenimiento->id_mantenimiento}");
});

it('incluye los insumos faltantes en el cuerpo', function () {
    $mantenimiento = Mantenimiento::factory()->create();
    $notificacion = new MantenimientoCreado($mantenimiento, [
        ['insumo' => 'Filtro de aire', 'faltante' => 2, 'disponible' => 1],
    ]);

    $mail = $notificacion->toMail(new stdClass);
    $cuerpo = implode("\n", $mail->introLines);

    expect($cuerpo)->toContain('Insumos faltantes detectados');
    expect($cuerpo)->toContain('Filtro de aire');
});

it('expone el id del mantenimiento en el array', function () {
    $mantenimiento = Mantenimiento::factory()->create();
    $notificacion = new MantenimientoCreado($mantenimiento);

    expect($notificacion->toArray(new stdClass))
        ->toBe(['mantenimiento_id' => $mantenimiento->id_mantenimiento]);
});
