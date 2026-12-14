<?php

use App\Models\Carga;
use App\Models\Cliente;
use App\Models\Venta;
use App\Services\VentaService;

it('registra la venta, marca la carga facturada y guarda el precio en el pivot', function () {
    $cliente = Cliente::factory()->create();
    $carga = Carga::factory()->create([
        'id_cliente' => $cliente->id_cliente,
        'estado' => 'pendiente',
        'peso_neto' => 10000,
    ]);

    $venta = VentaService::registrarVenta($cliente->id_cliente, [[
        'id_carga' => $carga->id_carga,
        'precio_unitario' => 100,
        'peso_toneladas' => 10,
        'subtotal' => 1000,
    ]], 1000, 'Venta directa');

    expect($carga->fresh()->estado)->toBe('facturada');

    $this->assertDatabaseHas('venta_cargas', [
        'id_venta' => $venta->id_recibo,
        'id_carga' => $carga->id_carga,
        'precio_unitario' => 100,
        'peso_toneladas' => 10,
        'subtotal' => 1000,
    ]);
});

it('dar de baja revierte las cargas a pendiente y hace baja logica de la venta', function () {
    $cliente = Cliente::factory()->create();
    $carga = Carga::factory()->create([
        'id_cliente' => $cliente->id_cliente,
        'estado' => 'pendiente',
    ]);

    $venta = VentaService::registrarVenta($cliente->id_cliente, [[
        'id_carga' => $carga->id_carga,
        'precio_unitario' => 50,
        'peso_toneladas' => 5,
        'subtotal' => 250,
    ]], 250, 'A dar de baja');

    VentaService::darDeBaja($venta->id_recibo);

    expect($carga->fresh()->estado)->toBe('pendiente');
    expect(Venta::find($venta->id_recibo))->toBeNull();
    expect(Venta::withTrashed()->find($venta->id_recibo)->trashed())->toBeTrue();
});
