<?php

namespace App\Services;

use App\Models\Insumo;
use App\Models\LoteInventario;
use App\Models\MovimientoStock;
use App\Models\OrdenCompra;
use Illuminate\Support\Facades\DB;

class InventarioService
{
    /**
     * Registra una salida de stock para un insumo, calculando el costo FIFO.
     *
     * Usa la función PostgreSQL calcular_costo_fifo() cuando está disponible;
     * si no, cae al cálculo FIFO manual (SQLite/testing).
     *
     * @param  int  $idInsumo  Identificador del insumo del cual extraer stock
     * @param  float  $cantidad  Cantidad a extraer (debe ser > 0)
     * @param  string  $motivo  Motivo de la extracción (p. ej. "Parte Diario #5 - Producción")
     * @param  string|null  $fecha  Fecha del movimiento (formato Y-m-d). Por defecto hoy
     * @param  int|null  $parteDiarioId  Identificador opcional del parte diario asociado
     * @return array{movimientos: \Illuminate\Database\Eloquent\Collection, costo_total: float, lotes_consumidos: array}
     *
     * @throws \Exception Si el stock es insuficiente o ocurre un error de base de datos
     *
     * @warning Este método corre dentro de una transacción. Si falla, todos los cambios se revierten.
     */
    public static function registrarSalida($idInsumo, $cantidad, $motivo, $fecha = null, $parteDiarioId = null)
    {
        // Invariante del sistema: el stock nunca puede quedar negativo. Se valida
        // aca, en el servicio, para que ningun camino (parte diario, ajuste manual,
        // importacion) pueda saltearlo.
        if ((float) $cantidad <= 0) {
            throw new \DomainException('La cantidad a consumir debe ser mayor a 0.');
        }

        $disponible = (float) self::stockDisponible($idInsumo);

        if ((float) $cantidad > $disponible) {
            throw new \DomainException(
                'Stock insuficiente: hay '.number_format($disponible, 2, ',', '.').
                ' disponibles y se intentó consumir '.number_format((float) $cantidad, 2, ',', '.').'.'
            );
        }

        DB::beginTransaction();

        try {
            $fecha = $fecha ?? now()->format('Y-m-d');

            if (DB::connection()->getDriverName() === 'pgsql') {
                $resultado = DB::selectOne(
                    'SELECT * FROM calcular_costo_fifo(?, ?)',
                    [$idInsumo, $cantidad]
                );

                $costoTotal = $resultado->v_costo_total;
                $lotesConsumidos = json_decode($resultado->v_lotes_consumidos, true);
            } else {
                $lotesConsumidos = self::calcularCostoFifoManual($idInsumo, $cantidad);
                $costoTotal = collect($lotesConsumidos)->sum('costo_parcial');

                // Actualizar lotes en SQLite (la función PostgreSQL lo hace automáticamente)
                foreach ($lotesConsumidos as $loteConsumido) {
                    $lote = LoteInventario::find($loteConsumido['id_lote_inventario']);
                    if ($lote) {
                        self::consumirLote($lote, $loteConsumido['cantidad_consumida']);
                    }
                }
            }

            $movimientos = [];
            foreach ($lotesConsumidos as $lote) {
                $movimiento = MovimientoStock::create([
                    'id_insumo' => $idInsumo,
                    'tipo' => 'salida',
                    'cantidad' => $lote['cantidad_consumida'],
                    'fecha' => $fecha,
                    'motivo' => $motivo,
                    'precio_unitario' => $lote['precio_unitario'],
                    'id_lote_inventario' => $lote['id_lote_inventario'],
                    'costo_total_movimiento' => $lote['costo_parcial'],
                    'id_parte_diario' => $parteDiarioId,
                ]);

                $movimientos[] = $movimiento;
            }

            DB::commit();

            return [
                'movimientos' => $movimientos,
                'costo_total' => $costoTotal,
                'lotes_consumidos' => $lotesConsumidos,
            ];

        } catch (\Exception $e) {
            DB::rollBack();
            throw $e;
        }
    }

    /**
     * Registra una entrada de stock creando un nuevo lote de inventario.
     *
     * @param  int  $idInsumo  Identificador del insumo al cual agregar stock
     * @param  float  $cantidad  Cantidad ingresada
     * @param  float  $precioUnitario  Precio unitario para el cálculo de costo
     * @param  array  $metadata  Metadatos opcionales: id_proveedor, numero_factura, tipo_movimiento, observaciones, motivo
     * @param  string|null  $fecha  Fecha del movimiento (formato Y-m-d). Por defecto hoy
     * @return array{movimiento: \App\Models\MovimientoStock, lote: \App\Models\LoteInventario}
     *
     * @throws \Exception Si ocurre un error de base de datos
     */
    public static function registrarEntrada($idInsumo, $cantidad, $precioUnitario, $metadata = [], $fecha = null)
    {
        $idOrdenCompra = $metadata['id_orden_compra'] ?? null;

        if ($idOrdenCompra !== null) {
            $orden = OrdenCompra::find($idOrdenCompra);

            if (! $orden) {
                throw new \RuntimeException('La orden de compra no existe.');
            }

            if ($orden->estaCerrada()) {
                throw new \RuntimeException('La orden '.$orden->numero.' está cerrada: reabrila o registrá el ingreso sin orden.');
            }

            if ((float) $precioUnitario <= 0) {
                throw new \RuntimeException('El precio es obligatorio para un ingreso con orden de compra.');
            }
        }

        DB::beginTransaction();

        try {
            $fecha = $fecha ?? now()->format('Y-m-d');

            $lote = LoteInventario::create([
                'id_insumo' => $idInsumo,
                'id_proveedor' => $metadata['id_proveedor'] ?? null,
                'cantidad_inicial' => $cantidad,
                'cantidad_disponible' => $cantidad,
                'precio_unitario' => $precioUnitario,
                'costo_total' => $cantidad * $precioUnitario,
                'fecha_compra' => $fecha,
                'numero_factura' => $metadata['numero_factura'] ?? null,
                'tipo_movimiento' => $metadata['tipo_movimiento'] ?? 'compra',
                'observaciones' => $metadata['observaciones'] ?? null,
                'agotado' => false,
            ]);

            $movimiento = MovimientoStock::create([
                'id_insumo' => $idInsumo,
                'tipo' => 'entrada',
                'cantidad' => $cantidad,
                'fecha' => $fecha,
                'motivo' => $metadata['motivo'] ?? 'Compra - Factura '.($metadata['numero_factura'] ?? 'S/N'),
                'precio_unitario' => $precioUnitario,
                'id_lote_inventario' => $lote->id_lote_inventario,
                'costo_total_movimiento' => $cantidad * $precioUnitario,
                // Nulo = compra sin orden (urgente o sin aviso). Queda visible para auditar.
                'id_orden_compra' => $idOrdenCompra,
            ]);

            DB::commit();

            return [
                'movimiento' => $movimiento,
                'lote' => $lote,
            ];

        } catch (\Exception $e) {
            DB::rollBack();
            throw $e;
        }
    }

    /**
     * Registra varios ingresos en una sola operacion.
     *
     * Un movimiento de stock es de un insumo: una compra con varios insumos son
     * varios movimientos. Se hacen en una transaccion para que no quede media
     * recepcion cargada si una linea falla.
     *
     * @param  array<int, array{id_insumo: int|string, cantidad: float|string, precio_unitario: float|string}>  $lineas
     * @param  array  $metadata  Metadatos comunes: id_proveedor, numero_factura, tipo_movimiento, observaciones, motivo, id_orden_compra
     * @return array<int, array{movimiento: MovimientoStock, lote: LoteInventario}>
     */
    public static function registrarEntradaMultiple(array $lineas, array $metadata = [], ?string $fecha = null): array
    {
        return DB::transaction(function () use ($lineas, $metadata, $fecha) {
            $resultados = [];

            foreach ($lineas as $linea) {
                $resultados[] = self::registrarEntrada(
                    (int) $linea['id_insumo'],
                    (float) $linea['cantidad'],
                    (float) $linea['precio_unitario'],
                    $metadata,
                    $fecha
                );
            }

            return $resultados;
        });
    }

    /**
     * Obtiene el stock total disponible de un insumo.
     *
     * Usa la función PostgreSQL obtener_stock_disponible() cuando está disponible.
     *
     * @param  int  $idInsumo  Identificador del insumo a consultar
     * @return float Cantidad de stock disponible
     */
    /**
     * Consulta de lotes con los mismos filtros que usa la pantalla de stock.
     * La comparten el listado y la exportacion.
     *
     * @param  array{insumo?: int|null, proveedor?: int|null, tipo?: string|null, estado?: string|null, desde?: string|null, hasta?: string|null}  $filtros
     */
    public static function consultaLotesFiltrados(array $filtros = [])
    {
        $query = \App\Models\LoteInventario::with(['insumo', 'proveedor']);

        // Número de orden de compra del ingreso que creó el lote (si tiene).
        $query->addSelect([
            'orden_numero' => DB::table('movimiento_stocks as ms')
                ->join('ordenes_compra as oc', 'oc.id', '=', 'ms.id_orden_compra')
                ->whereColumn('ms.id_lote_inventario', 'lotes_inventario.id_lote_inventario')
                ->where('ms.tipo', 'entrada')
                ->whereNull('ms.deleted_at')
                ->select('oc.numero')
                ->limit(1),
        ]);

        $estado = $filtros['estado'] ?? 'disponibles';

        if ($estado === 'disponibles') {
            $query->disponibles();
        } elseif ($estado === 'agotados') {
            $query->agotados();
        }

        if (! empty($filtros['insumo'])) {
            $query->where('id_insumo', $filtros['insumo']);
        }

        if (! empty($filtros['proveedor'])) {
            $query->where('id_proveedor', $filtros['proveedor']);
        }

        if (! empty($filtros['tipo'])) {
            $query->where('tipo_movimiento', $filtros['tipo']);
        }

        if (! empty($filtros['desde']) && ! empty($filtros['hasta'])) {
            $query->entreFechas($filtros['desde'], $filtros['hasta']);
        }

        // Filtro por orden de compra: 'sin' = ingresos sin orden (compra urgente).
        if (! empty($filtros['orden'])) {
            $orden = $filtros['orden'];

            $query->whereExists(function ($sub) use ($orden) {
                $sub->select(DB::raw(1))
                    ->from('movimiento_stocks as ms')
                    ->whereColumn('ms.id_lote_inventario', 'lotes_inventario.id_lote_inventario')
                    ->where('ms.tipo', 'entrada')
                    ->whereNull('ms.deleted_at')
                    ->when($orden === 'sin', fn ($q) => $q->whereNull('ms.id_orden_compra'))
                    ->when($orden !== 'sin', fn ($q) => $q->where('ms.id_orden_compra', (int) $orden));
            });
        }

        return $query->ordenFifo();
    }

    public static function stockDisponible($idInsumo)
    {
        // Usar función PostgreSQL si está disponible, sino calcular con Eloquent
        if (DB::connection()->getDriverName() === 'pgsql') {
            $resultado = DB::selectOne(
                'SELECT obtener_stock_disponible(?) as stock',
                [$idInsumo]
            );

            return $resultado->stock ?? 0;
        }

        return self::stockTotalDisponible($idInsumo);
    }

    /**
     * Obtiene el precio promedio ponderado de un insumo sobre todos los lotes disponibles.
     *
     * Usa la función PostgreSQL obtener_precio_promedio() cuando está disponible.
     *
     * @param  int  $idInsumo  Identificador del insumo a calcular
     * @return float Precio promedio ponderado (0 si no hay stock)
     */
    public static function precioPromedio($idInsumo)
    {
        // Usar función PostgreSQL si está disponible, sino calcular con Eloquent
        if (DB::connection()->getDriverName() === 'pgsql') {
            $resultado = DB::selectOne(
                'SELECT obtener_precio_promedio(?) as precio',
                [$idInsumo]
            );

            return (float) ($resultado->precio ?? 0);
        }

        return self::calcularPrecioPromedio($idInsumo);
    }

    private static function calcularPrecioPromedio($idInsumo)
    {
        $lotes = LoteInventario::porInsumo($idInsumo)
            ->disponibles()
            ->get();

        $totalCantidad = $lotes->sum('cantidad_disponible');
        $totalValor = $lotes->sum(function ($lote) {
            return $lote->cantidad_disponible * $lote->precio_unitario;
        });

        return $totalCantidad > 0 ? $totalValor / $totalCantidad : 0;
    }

    /**
     * Consume a specific amount from an inventory lot.
     *
     * Marks the lot as exhausted if remaining quantity reaches zero.
     *
     * @param  \App\Models\LoteInventario  $lote  The inventory lot to consume from
     * @param  float  $cantidad  Amount to consume
     * @return bool Whether the lot was saved successfully
     *
     * @throws \Exception If the requested amount exceeds available quantity
     */
    public static function consumirLote(LoteInventario $lote, $cantidad)
    {
        if ($cantidad > $lote->cantidad_disponible) {
            throw new \Exception(
                "No se puede consumir {$cantidad} unidades del lote {$lote->id_lote_inventario}. ".
                "Disponible: {$lote->cantidad_disponible}"
            );
        }

        $lote->cantidad_disponible -= $cantidad;

        if ($lote->cantidad_disponible <= 0) {
            $lote->cantidad_disponible = 0;
            $lote->agotado = true;
        }

        return $lote->save();
    }

    /**
     * Calcula el consumo FIFO manual para SQLite/testing.
     *
     * Valida el stock total disponible antes de consumir: en PostgreSQL lo hace
     * calcular_costo_fifo(), pero la ruta manual no puede confirmar una salida
     * parcial sin error.
     *
     * @param  int  $idInsumo  Identificador del insumo
     * @param  float  $cantidad  Cantidad solicitada
     * @return array<int, array{id_lote_inventario: int, cantidad_consumida: float, precio_unitario: float, costo_parcial: float}>
     *
     * @throws \Exception Si el stock disponible no alcanza para la cantidad solicitada
     */
    private static function calcularCostoFifoManual($idInsumo, $cantidad)
    {
        $lotes = LoteInventario::porInsumo($idInsumo)
            ->disponibles()
            ->orderBy('fecha_compra')
            ->get();

        $disponible = (float) $lotes->sum('cantidad_disponible');

        if ((float) $cantidad > $disponible + 0.000001) {
            throw new \Exception(
                "Stock insuficiente para el insumo {$idInsumo}. ".
                "Solicitado: {$cantidad}. Disponible: {$disponible}"
            );
        }

        $cantidadRestante = $cantidad;
        $lotesConsumidos = [];

        foreach ($lotes as $lote) {
            if ($cantidadRestante <= 0) {
                break;
            }

            $cantidadConsumida = min($cantidadRestante, $lote->cantidad_disponible);
            $costoParcial = $cantidadConsumida * $lote->precio_unitario;

            $lotesConsumidos[] = [
                'id_lote_inventario' => $lote->id_lote_inventario,
                'cantidad_consumida' => $cantidadConsumida,
                'precio_unitario' => $lote->precio_unitario,
                'costo_parcial' => $costoParcial,
            ];

            $cantidadRestante -= $cantidadConsumida;
        }

        return $lotesConsumidos;
    }

    /**
     * Obtiene el stock total disponible en todos los lotes no agotados de un insumo.
     *
     * @param  int  $idInsumo  Identificador del insumo
     * @return float Suma de cantidad_disponible de todos los lotes disponibles
     */
    public static function stockTotalDisponible($idInsumo)
    {
        return LoteInventario::porInsumo($idInsumo)
            ->disponibles()
            ->sum('cantidad_disponible');
    }

    /**
     * Calcula el valor total del inventario de un insumo.
     *
     * @param  int  $idInsumo  Identificador del insumo
     * @return float Suma de (cantidad_disponible * precio_unitario) de todos los lotes disponibles
     */
    public static function valorInventario($idInsumo)
    {
        $lotes = LoteInventario::porInsumo($idInsumo)
            ->disponibles()
            ->get();

        return $lotes->sum(function ($lote) {
            return $lote->cantidad_disponible * $lote->precio_unitario;
        });
    }

    /**
     * Obtiene los lotes próximos a agotarse (menos del 20% restante).
     *
     * @param  int|null  $idInsumo  Identificador de insumo opcional para filtrar
     * @return \Illuminate\Support\Collection Colección de LoteInventario próximos a agotarse
     */
    public static function proximosAgotar($idInsumo = null)
    {
        $query = LoteInventario::disponibles();

        if ($idInsumo) {
            $query->porInsumo($idInsumo);
        }

        return $query->get()->filter(function ($lote) {
            return self::estaProximoAgotar($lote);
        });
    }

    /**
     * Verifica si un lote está próximo a agotarse (menos del 20% disponible)
     */
    public static function estaProximoAgotar(LoteInventario $lote): bool
    {
        if ($lote->cantidad_inicial <= 0) {
            return false;
        }

        $porcentajeDisponible = ($lote->cantidad_disponible / $lote->cantidad_inicial) * 100;

        return $porcentajeDisponible < 20 && ! $lote->agotado;
    }

    /**
     * Retorna query builder de Insumo con stock y precio promedio precalculados.
     * Reemplaza el scope Insumo::conStockYPrecio() para centralizar lógica en Servicios.
     */
    public static function queryInsumosConStockYPrecio()
    {
        return Insumo::query()->addSelect([
            'insumos.*',
            'stock' => LoteInventario::selectRaw('COALESCE(SUM(cantidad_disponible), 0)')
                ->whereColumn('lotes_inventario.id_insumo', 'insumos.id_insumo')
                ->where('agotado', false),
            'precio_promedio' => LoteInventario::selectRaw('
                CASE 
                    WHEN SUM(cantidad_disponible) > 0 THEN 
                        SUM(cantidad_disponible * precio_unitario) / SUM(cantidad_disponible)
                    ELSE 0 
                END
            ')
                ->whereColumn('lotes_inventario.id_insumo', 'insumos.id_insumo')
                ->where('agotado', false),
        ]);
    }

    /**
     * Cuenta insumos cuyo stock está por debajo del umbral crítico.
     *
     * Utiliza la función PostgreSQL obtener_stock_disponible() cuando está disponible,
     * delegando el cálculo a la base de datos para evitar cargar modelos en memoria.
     * En otros motores (SQLite/testing) itera sobre IDs con el servicio como fallback.
     *
     * @param  int  $umbral  Umbral de stock crítico (default 10)
     * @return int Cantidad de insumos críticos
     */
    public static function contarInsumosCriticos(int $umbral = 10): int
    {
        if (DB::connection()->getDriverName() === 'pgsql') {
            $resultado = DB::selectOne(
                'SELECT COUNT(*) as total FROM insumos WHERE obtener_stock_disponible(insumos.id_insumo) < ?',
                [$umbral]
            );

            return $resultado->total ?? 0;
        }

        // Fallback para SQLite/testing: itera IDs sin cargar modelos completos
        $ids = Insumo::pluck('id_insumo');
        $count = 0;
        foreach ($ids as $id) {
            if (self::stockDisponible($id) < $umbral) {
                $count++;
            }
        }

        return $count;
    }
}
