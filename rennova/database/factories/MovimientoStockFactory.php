<?php

namespace Database\Factories;

use App\Models\Insumo;
use App\Models\MovimientoStock;
use Illuminate\Database\Eloquent\Factories\Factory;

class MovimientoStockFactory extends Factory
{
    protected $model = MovimientoStock::class;

    // shortcut: costo_total_movimiento se calcula con la cantidad y el precio
    // generados; si un test sobrescribe cantidad o precio_unitario, debe
    // recalcularlo porque PostgreSQL valida chk_costo_calculado.
    public function definition(): array
    {
        $cantidad = $this->faker->randomFloat(2, 1, 100);
        $precio = $this->faker->randomFloat(2, 10, 500);

        return [
            'id_insumo' => Insumo::factory(),
            'tipo' => $this->faker->randomElement(['entrada', 'salida']),
            'cantidad' => $cantidad,
            'fecha' => $this->faker->dateTimeBetween('-1 month', 'now')->format('Y-m-d'),
            'motivo' => $this->faker->randomElement(['Compra', 'Ajuste', 'Devolución', 'Mantenimiento']),
            'precio_unitario' => $precio,
            'costo_total_movimiento' => round($cantidad * $precio, 2),
        ];
    }

    public function entrada(): static
    {
        return $this->state(fn (array $attributes) => [
            'tipo' => 'entrada',
            'costo_total_movimiento' => $attributes['cantidad'] * $attributes['precio_unitario'],
        ]);
    }

    public function salida(): static
    {
        return $this->state(fn (array $attributes) => [
            'tipo' => 'salida',
            'costo_total_movimiento' => $attributes['cantidad'] * $attributes['precio_unitario'],
        ]);
    }
}
