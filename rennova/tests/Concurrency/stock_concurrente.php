<?php

/**
 * Prueba de concurrencia real sobre PostgreSQL.
 *
 * Cinco procesos consumen a la vez el mismo insumo (stock 10, salidas de 3).
 * Solo 3 salidas pueden completarse y el stock final nunca puede ser negativo.
 * Requiere la extension pcntl y una base PostgreSQL descartable.
 */

use App\Models\Insumo;
use App\Models\LoteInventario;
use App\Models\UnidadMedida;
use App\Services\InventarioService;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;

require __DIR__.'/../../vendor/autoload.php';

$app = require __DIR__.'/../../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

if (! function_exists('pcntl_fork')) {
    fwrite(STDERR, "pcntl no esta disponible.\n");
    exit(2);
}

Artisan::call('migrate:fresh', ['--force' => true]);

$unidad = UnidadMedida::create(['nombre' => 'Litro', 'abreviatura' => 'L']);

$insumo = Insumo::create([
    'nombre' => 'Insumo concurrencia',
    'descripcion' => 'Prueba de concurrencia',
    'id_unidad_medida' => $unidad->id_unidad_medida,
]);

LoteInventario::create([
    'id_insumo' => $insumo->id_insumo,
    'cantidad_inicial' => 10,
    'cantidad_disponible' => 10,
    'precio_unitario' => 100,
    'costo_total' => 1000,
    'fecha_compra' => now()->toDateString(),
    'agotado' => false,
]);

$procesos = [];

for ($i = 0; $i < 5; $i++) {
    $pid = pcntl_fork();

    if ($pid === -1) {
        fwrite(STDERR, "No se pudo crear el proceso {$i}.\n");
        exit(2);
    }

    if ($pid === 0) {
        // El proceso hijo hereda la conexion del padre: hay que reabrirla.
        DB::purge();
        DB::reconnect();

        try {
            InventarioService::registrarSalida($insumo->id_insumo, 3, 'Prueba de concurrencia');
            exit(0);
        } catch (\Throwable $e) {
            exit(1);
        }
    }

    $procesos[] = $pid;
}

$exitosos = 0;
foreach ($procesos as $pid) {
    pcntl_waitpid($pid, $estado);
    if (pcntl_wexitstatus($estado) === 0) {
        $exitosos++;
    }
}

$stock = (float) InventarioService::stockDisponible($insumo->id_insumo);

echo "salidas exitosas: {$exitosos} de 5\n";
echo 'stock final: '.number_format($stock, 2, ',', '.')."\n";

if ($stock < 0) {
    echo "FALLO: el stock quedo negativo (overselling).\n";
    exit(1);
}

if ($exitosos > 3) {
    echo "FALLO: se aceptaron mas salidas que las que el stock permite.\n";
    exit(1);
}

echo "OK: el invariante de stock se respeto bajo concurrencia.\n";
exit(0);
