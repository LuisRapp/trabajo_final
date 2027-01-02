<?php

namespace App\Http\Livewire;

use App\Http\Livewire\Traits\MensajesErrorUsuario;
use App\Models\Insumo;
use App\Models\LoteInventario;
use App\Models\Proveedor;
use App\Services\InventarioService;
use Livewire\Component;
use Livewire\WithPagination;

class GestionStock extends Component
{
    use MensajesErrorUsuario;
    use WithPagination;

    protected $paginationTheme = 'tailwind';

    // Propiedades de formulario
    public $id_insumo;

    public $id_proveedor;

    public $cantidad;

    public $precio_unitario;

    public $numero_factura;

    public $tipo_movimiento = 'compra';

    public $observaciones;

    public $fecha_compra;

    /**
     * Orden de compra a la que se imputa la entrada (opcional).
     */
    public $id_orden_compra = '';

    /**
     * Texto del buscador para agregar insumos a la entrada.
     */
    public $busquedaInsumo = '';

    /**
     * Texto del buscador de órdenes de compra.
     */
    public $busquedaOrden = '';

    /**
     * Lineas de la entrada: una compra puede traer varios insumos.
     *
     * @var array<int, array{id_insumo: mixed, cantidad: mixed, precio_unitario: mixed}>
     */
    public $lineas = [];

    // Propiedades de UI
    public $mostrarModal = false;

    public $modoEdicion = false;

    public $loteSeleccionado = null;

    public $mensajePanel = null;

    // Filtros
    public $filtro_insumo = '';

    public $filtro_proveedor = '';

    public $busquedaFiltroInsumo = '';

    public $busquedaFiltroProveedor = '';

    public $busquedaFiltroOrden = '';

    public $filtro_fecha_inicio = '';

    public $filtro_fecha_fin = '';

    public $filtro_tipo = '';

    public $filtro_estado = 'disponibles'; // disponibles, agotados, todos

    public $filtro_orden = ''; // '' todas | 'sin' sin orden | id de orden

    /**
     * Pestaña activa: lotes de inventario u órdenes de compra.
     */
    public $tab = 'lotes';

    protected $rules = [
        'id_insumo' => 'required|exists:insumos,id_insumo',
        'id_proveedor' => 'nullable|exists:proveedores,id_proveedor',
        'cantidad' => 'required|numeric|min:0.01',
        'precio_unitario' => 'nullable|numeric|min:0',
        'numero_factura' => 'nullable|string|max:100',
        'tipo_movimiento' => 'required|in:compra,ajuste_entrada,ajuste_salida,devolucion',
        'observaciones' => 'nullable|string|max:500',
        'fecha_compra' => 'required|date',
    ];

    /**
     * Reglas segun el tipo: las salidas son de un insumo, las entradas pueden
     * traer varias lineas.
     *
     * @return array<string, mixed>
     */
    private function reglasMovimiento(): array
    {
        $comunes = [
            'id_proveedor' => 'nullable|exists:proveedores,id_proveedor',
            'numero_factura' => 'nullable|string|max:100',
            'tipo_movimiento' => 'required|in:compra,ajuste_entrada,ajuste_salida,devolucion',
            'observaciones' => 'nullable|string|max:500',
            'fecha_compra' => 'required|date',
        ];

        if (in_array($this->tipo_movimiento, ['ajuste_salida', 'devolucion'], true)) {
            return $comunes + [
                'id_insumo' => 'required|exists:insumos,id_insumo',
                'cantidad' => 'required|numeric|min:0.01',
            ];
        }

        return $comunes + [
            'id_orden_compra' => 'nullable|exists:ordenes_compra,id',
            'lineas' => 'required|array|min:1',
            'lineas.*.id_insumo' => 'required|distinct|exists:insumos,id_insumo',
            'lineas.*.cantidad' => 'required|numeric|min:0.01',
            'lineas.*.precio_unitario' => 'required|numeric|min:0.01',
        ];
    }

    /**
     * Normaliza el texto de busqueda: sin mayusculas ni acentos.
     */
    private function normalizarBusqueda(?string $texto): string
    {
        return mb_strtolower(\Illuminate\Support\Str::ascii((string) $texto));
    }

    /**
     * Agrega un insumo a la entrada desde el buscador.
     */
    public function agregarInsumo(int $idInsumo): void
    {
        $yaEsta = collect($this->lineas)->contains(fn ($linea) => (int) ($linea['id_insumo'] ?? 0) === $idInsumo);
        if ($yaEsta) {
            $this->busquedaInsumo = '';

            return;
        }

        $this->lineas[] = [
            'id_insumo' => (string) $idInsumo,
            'cantidad' => '',
            'precio_unitario' => '',
        ];
        $this->busquedaInsumo = '';
    }

    /**
     * Elige la orden desde el buscador y precarga sus pendientes.
     */
    public function seleccionarOrden(int $idOrden): void
    {
        $this->id_orden_compra = (string) $idOrden;
        $this->busquedaOrden = '';
        $this->updatedIdOrdenCompra();
    }

    public function quitarOrden(): void
    {
        $this->id_orden_compra = '';
        $this->lineas = [];
        $this->busquedaInsumo = '';
        $this->busquedaOrden = '';
        $this->busquedaOrden = '';
        $this->mensajePanel = null;
    }

    public function quitarLinea(int $indice): void
    {
        if (count($this->lineas) <= 1) {
            return;
        }

        array_splice($this->lineas, $indice, 1);
    }

    /**
     * Al elegir una orden se precargan sus pendientes con el precio estimado.
     */
    public function updatedIdOrdenCompra(): void
    {
        $this->mensajePanel = null;

        $orden = $this->id_orden_compra
            ? \App\Models\OrdenCompra::with(['items', 'movimientos'])->find($this->id_orden_compra)
            : null;

        if (! $orden) {
            $this->lineas = [];
            $this->busquedaInsumo = '';

            return;
        }

        $this->id_proveedor = $orden->id_proveedor ?: '';

        $lineas = [];
        foreach ($orden->items as $item) {
            $pendiente = max(0.0, (float) $item->cantidad_pedida - $item->cantidadRecibida($orden->movimientos));
            if ($pendiente <= 0) {
                continue;
            }

            $lineas[] = [
                'id_insumo' => (string) $item->id_insumo,
                'cantidad' => $pendiente,
                'precio_unitario' => '',
            ];
        }

        $this->lineas = $lineas;
        $this->busquedaInsumo = '';
    }

    protected $messages = [
        'id_insumo.required' => 'Debe seleccionar un insumo',
        'cantidad.required' => 'La cantidad es obligatoria',
        'cantidad.min' => 'La cantidad debe ser mayor a 0',
        'precio_unitario.required' => 'El precio unitario es obligatorio',
        'precio_unitario.min' => 'El precio debe ser mayor a 0',
        'fecha_compra.required' => 'La fecha de compra es obligatoria',
        'tipo_movimiento.in' => 'Tipo de movimiento inválido',
        'id_orden_compra.exists' => 'La orden de compra no existe.',
        'lineas.required' => 'Cargá al menos un insumo.',
        'lineas.*.id_insumo.required' => 'Elegí el insumo de cada línea.',
        'lineas.*.id_insumo.distinct' => 'Hay un insumo repetido en las líneas.',
        'lineas.*.id_insumo.exists' => 'El insumo de una línea no existe.',
        'lineas.*.cantidad.required' => 'La cantidad es obligatoria en cada línea.',
        'lineas.*.cantidad.min' => 'La cantidad de cada línea debe ser mayor a 0.',
        'lineas.*.precio_unitario.required' => 'El precio es obligatorio en cada línea.',
        'lineas.*.precio_unitario.min' => 'El precio de cada línea debe ser mayor a 0.',
    ];

    public function mount()
    {
        $this->fecha_compra = now()->format('Y-m-d');
        $this->filtro_fecha_inicio = now()->subMonths(1)->format('Y-m-d');
        $this->filtro_fecha_fin = now()->format('Y-m-d');
    }

    public function getInsumosProperty()
    {
        return Insumo::orderBy('nombre')->get();
    }

    public function getProveedoresProperty()
    {
        return Proveedor::orderBy('razon_social')->get();
    }

    /**
     * Últimas órdenes de compra, para el filtro.
     */
    public function getOrdenesProperty()
    {
        return \App\Models\OrdenCompra::query()
            ->orderByDesc('id')
            ->limit(50)
            ->get(['id', 'numero']);
    }

    /**
     * Resultados del buscador de insumos de los filtros.
     *
     * @return array<int, array{value: string, label: string, detalle: string}>
     */
    public function getResultadosFiltroInsumosProperty(): array
    {
        return $this->buscarInsumosPorTexto($this->busquedaFiltroInsumo);
    }

    /**
     * @return array<int, array{value: string, label: string}>
     */
    public function getResultadosFiltroProveedoresProperty(): array
    {
        $texto = trim((string) $this->busquedaFiltroProveedor);

        if (mb_strlen($texto) < 2) {
            return [];
        }

        $normalizado = $this->normalizarBusqueda($texto);

        return Proveedor::query()
            ->orderBy('razon_social')
            ->get(['id_proveedor', 'razon_social'])
            ->filter(fn (Proveedor $proveedor) => str_contains($this->normalizarBusqueda($proveedor->razon_social), $normalizado))
            ->take(8)
            ->map(fn (Proveedor $proveedor) => [
                'value' => (string) $proveedor->id_proveedor,
                'label' => $proveedor->razon_social,
            ])
            ->values()
            ->all();
    }

    /**
     * @return array<int, array{value: string, label: string, detalle: string}>
     */
    public function getResultadosFiltroOrdenesProperty(): array
    {
        return $this->buscarOrdenesPorTexto(trim((string) $this->busquedaFiltroOrden), soloConMovimientos: true)
            ->map(fn (\App\Models\OrdenCompra $orden) => [
                'value' => (string) $orden->id,
                'label' => $orden->numero,
                'detalle' => $orden->proveedor->razon_social ?? 'sin proveedor',
            ])
            ->all();
    }

    public function getEtiquetaFiltroInsumoProperty(): string
    {
        return $this->filtro_insumo
            ? (string) ($this->insumos->firstWhere('id_insumo', (int) $this->filtro_insumo)?->nombre ?? '')
            : '';
    }

    public function getEtiquetaFiltroProveedorProperty(): string
    {
        return $this->filtro_proveedor
            ? (string) ($this->proveedores->firstWhere('id_proveedor', (int) $this->filtro_proveedor)?->razon_social ?? '')
            : '';
    }

    public function getEtiquetaFiltroOrdenProperty(): string
    {
        if ($this->filtro_orden === 'sin') {
            return 'Sin orden de compra';
        }

        if (! $this->filtro_orden) {
            return '';
        }

        return (string) (\App\Models\OrdenCompra::query()->whereKey((int) $this->filtro_orden)->value('numero') ?? '');
    }

    /**
     * Insumos que coinciden por nombre (ignora mayúsculas y acentos).
     *
     * @param  \Illuminate\Support\Collection<int, Insumo>|null  $catalogo
     * @return array<int, array{value: string, label: string, detalle: string}>
     */
    private function buscarInsumosPorTexto(?string $texto, $catalogo = null): array
    {
        $texto = trim((string) $texto);

        if (mb_strlen($texto) < 2) {
            return [];
        }

        $normalizado = $this->normalizarBusqueda($texto);

        return ($catalogo ?? $this->insumos)
            ->filter(fn (Insumo $insumo) => str_contains($this->normalizarBusqueda($insumo->nombre), $normalizado))
            ->take(8)
            ->map(fn (Insumo $insumo) => [
                'value' => (string) $insumo->id_insumo,
                'label' => $insumo->nombre,
                'detalle' => 'stock: '.number_format((float) ($insumo->stock ?? 0), 2, ',', '.'),
            ])
            ->values()
            ->all();
    }

    /**
     * Órdenes que coinciden por número o proveedor, buscadas en la base
     * (no se cargan todas: el catálogo crece con los años).
     *
     * @return \Illuminate\Support\Collection<int, \App\Models\OrdenCompra>
     */
    private function buscarOrdenesPorTexto(string $texto, bool $soloConMovimientos = false, bool $soloAbiertas = false)
    {
        if (mb_strlen($texto) < 2) {
            return collect();
        }

        $consulta = \App\Models\OrdenCompra::query()
            ->with('proveedor')
            ->where(function ($query) use ($texto) {
                $query->whereLike('numero', '%'.$texto.'%', caseSensitive: false)
                    ->orWhereHas('proveedor', fn ($proveedor) => $proveedor->whereLike('razon_social', '%'.$texto.'%', caseSensitive: false));
            })
            ->orderByDesc('id');

        if ($soloConMovimientos) {
            $consulta->whereHas('movimientos');
        }

        if ($soloAbiertas) {
            $consulta->whereNull('fecha_cierre')->with(['items', 'movimientos']);

            return $consulta->limit(20)
                ->get()
                ->reject(fn (\App\Models\OrdenCompra $orden) => $orden->estaCerrada())
                ->take(8)
                ->values();
        }

        return $consulta->limit(8)->get()->values();
    }

    public function render()
    {
        $lotes = $this->obtenerLotes();
        $estadisticas = $this->calcularEstadisticas();

        // Para recibir solo sirven las órdenes que siguen abiertas.
        $ordenesAbiertas = $this->ordenes
            ->reject(fn (\App\Models\OrdenCompra $orden) => $orden->estaCerrada())
            ->values();

        // Si se eligió una orden, las líneas solo pueden usar sus insumos.
        $insumosOrden = null;
        if ($this->id_orden_compra) {
            $insumosOrden = \App\Models\OrdenCompra::with('items.insumo')
                ->find($this->id_orden_compra)
                ?->items
                ->pluck('insumo')
                ->filter()
                ->unique('id_insumo')
                ->values();
        }

        // Buscador de órdenes del modal: solo las abiertas, buscadas en la base.
        $resultadosOrdenes = collect();
        if (mb_strlen(trim($this->busquedaOrden)) >= 2) {
            $resultadosOrdenes = $this->buscarOrdenesPorTexto(trim($this->busquedaOrden), soloAbiertas: true)
                ->map(fn (\App\Models\OrdenCompra $orden) => [
                    'value' => (string) $orden->id,
                    'label' => $orden->numero,
                    'detalle' => $orden->proveedor->razon_social ?? 'sin proveedor',
                ]);
        }

        $ordenSeleccionadaEntrada = $this->id_orden_compra
            ? $ordenesAbiertas->firstWhere('id', (int) $this->id_orden_compra)
                ?? \App\Models\OrdenCompra::with('proveedor')->find($this->id_orden_compra)
            : null;

        // Buscador de insumos del modal: catálogo acotado a la orden si hay una.
        $resultadosInsumos = collect($this->buscarInsumosPorTexto($this->busquedaInsumo, $insumosOrden));

        return view('livewire.gestion-stock', [
            'lotes' => $lotes,
            'insumos' => $this->insumos,
            'insumosPorId' => $this->insumos->keyBy('id_insumo'),
            'resultadosInsumos' => $resultadosInsumos,
            'resultadosOrdenes' => $resultadosOrdenes,
            'ordenSeleccionadaEntrada' => $ordenSeleccionadaEntrada,
            'proveedores' => $this->proveedores,
            'ordenesCompra' => $this->ordenes,
            'ordenesAbiertas' => $ordenesAbiertas,
            'insumosOrden' => $insumosOrden,
            'estadisticas' => $estadisticas,
        ]);
    }

    private function obtenerLotes()
    {
        return InventarioService::consultaLotesFiltrados($this->filtrosStock())->paginate(20);
    }

    /**
     * @return array{insumo: ?string, proveedor: ?string, tipo: ?string, estado: string, desde: ?string, hasta: ?string}
     */
    private function filtrosStock(): array
    {
        return [
            'insumo' => $this->filtro_insumo ?: null,
            'proveedor' => $this->filtro_proveedor ?: null,
            'tipo' => $this->filtro_tipo ?: null,
            'estado' => $this->filtro_estado,
            'orden' => $this->filtro_orden ?: null,
            'desde' => $this->filtro_fecha_inicio ?: null,
            'hasta' => $this->filtro_fecha_fin ?: null,
        ];
    }

    private function calcularEstadisticas()
    {
        $query = LoteInventario::disponibles();

        if ($this->filtro_insumo) {
            $query->where('id_insumo', $this->filtro_insumo);
        }

        $lotes = $query->get();

        return [
            'total_lotes' => $lotes->count(),
            'stock_total' => $lotes->sum('cantidad_disponible'),
            'valor_inventario' => $lotes->sum(function ($lote) {
                return $lote->cantidad_disponible * $lote->precio_unitario;
            }),
            'lotes_proximos_agotar' => $lotes->filter(fn ($l) => InventarioService::estaProximoAgotar($l))->count(),
        ];
    }

    public function abrirModal()
    {
        $this->resetearFormulario();
        $this->mensajePanel = null;
        $this->mostrarModal = true;
        $this->modoEdicion = false;
    }

    public function cerrarModal()
    {
        $this->mostrarModal = false;
        $this->mensajePanel = null;
        $this->resetearFormulario();
        $this->resetValidation();
    }

    private function resetearFormulario()
    {
        $this->id_insumo = '';
        $this->id_proveedor = '';
        $this->id_orden_compra = '';
        $this->cantidad = '';
        $this->precio_unitario = '';
        $this->lineas = [];
        $this->busquedaInsumo = '';
        $this->busquedaOrden = '';
        $this->numero_factura = '';
        $this->tipo_movimiento = 'compra';
        $this->observaciones = '';
        $this->fecha_compra = now()->format('Y-m-d');
        $this->loteSeleccionado = null;
    }

    public function guardar()
    {
        $this->authorize('crear-gestion-stock');

        $esSalida = in_array($this->tipo_movimiento, ['ajuste_salida', 'devolucion'], true);

        $this->validate($this->reglasMovimiento(), $this->messages);

        try {
            if ($esSalida) {
                $resultado = \App\Services\InventarioService::registrarSalida(
                    $this->id_insumo,
                    $this->cantidad,
                    $this->generarMotivo(),
                    $this->fecha_compra
                );

                $cantidad = collect($resultado['movimientos'])->sum('cantidad');
                $etiqueta = $this->tipo_movimiento === 'devolucion' ? 'Devolución registrada' : 'Salida registrada';
                session()->flash('message', $etiqueta.': se descontaron '.number_format((float) $cantidad, 2, ',', '.').'.');
                session()->flash('alert-type', 'success');

                $this->cerrarModal();
                $this->resetPage();

                return;
            }

            // Si la entrada va contra una orden, cada linea tiene que ser un
            // insumo de esa orden.
            if ($this->id_orden_compra) {
                $orden = \App\Models\OrdenCompra::with('items')->find($this->id_orden_compra);

                if (! $orden) {
                    throw new \DomainException('La orden de compra no existe.');
                }

                if ($orden->estaCerrada()) {
                    throw new \DomainException('La orden '.$orden->numero.' está cerrada: reabrila o registrá el ingreso sin orden.');
                }

                $permitidos = $orden->items->pluck('id_insumo')->map(fn ($v) => (int) $v)->all();

                foreach ($this->lineas as $indice => $linea) {
                    if (! in_array((int) $linea['id_insumo'], $permitidos, true)) {
                        throw new \DomainException('La línea '.($indice + 1).' tiene un insumo que no pertenece a la orden '.$orden->numero.'.');
                    }
                }
            }

            $metadata = [
                'id_proveedor' => $this->id_proveedor ?: null,
                'numero_factura' => $this->numero_factura,
                'tipo_movimiento' => $this->tipo_movimiento,
                'observaciones' => $this->observaciones,
                'motivo' => $this->generarMotivo(),
                'id_orden_compra' => $this->id_orden_compra ?: null,
            ];

            $resultados = InventarioService::registrarEntradaMultiple(
                array_map(fn ($linea) => [
                    'id_insumo' => $linea['id_insumo'],
                    'cantidad' => $linea['cantidad'],
                    'precio_unitario' => $linea['precio_unitario'],
                ], $this->lineas),
                $metadata,
                $this->fecha_compra
            );

            $cantidadTotal = collect($resultados)->sum(fn ($r) => (float) $r['movimiento']->cantidad);
            session()->flash('message', count($resultados).' insumo(s) ingresados, '.number_format($cantidadTotal, 2, ',', '.').' en total.');
            session()->flash('alert-type', 'success');

            $this->cerrarModal();
            $this->resetPage();

        } catch (\Exception $e) {
            \Log::error('Error al guardar lote: '.$e->getMessage());
            \Log::error($e->getTraceAsString());
            $this->mensajePanel = $e instanceof \DomainException
                ? $e->getMessage()
                : $this->mensajeErrorUsuario($e, 'registrar el lote de inventario');
        }
    }

    private function generarMotivo()
    {
        $motivos = [
            'compra' => 'Compra',
            'ajuste_entrada' => 'Ajuste de Entrada',
            'devolucion' => 'Devolución a proveedor',
            'ajuste_salida' => 'Ajuste de Salida',
        ];

        $motivo = $motivos[$this->tipo_movimiento] ?? 'Entrada';

        if ($this->numero_factura) {
            $motivo .= ' - Factura '.$this->numero_factura;
        }

        return $motivo;
    }

    public function verDetalle($idLote)
    {
        $this->loteSeleccionado = LoteInventario::with(['insumo', 'proveedor', 'movimientos'])
            ->findOrFail($idLote);
    }

    public function cerrarDetalle()
    {
        $this->loteSeleccionado = null;
    }

    public function limpiarFiltros()
    {
        $this->filtro_insumo = '';
        $this->filtro_proveedor = '';
        $this->filtro_tipo = '';
        $this->filtro_estado = 'disponibles';
        $this->filtro_orden = '';
        $this->filtro_fecha_inicio = now()->subMonths(1)->format('Y-m-d');
        $this->filtro_fecha_fin = now()->format('Y-m-d');
        $this->resetPage();
    }

    public function exportarReporte()
    {
        $this->authorize('ver-gestion-stock');

        return $this->redirect(route('reportes.stock', array_filter($this->filtrosStock(), fn ($valor) => $valor !== null && $valor !== '')));
    }

    public function updatingFiltroInsumo()
    {
        $this->resetPage();
    }

    public function updatingFiltroProveedor()
    {
        $this->resetPage();
    }

    public function updatingFiltroEstado()
    {
        $this->resetPage();
    }

    public function updatingFiltroTipo()
    {
        $this->resetPage();
    }
}
