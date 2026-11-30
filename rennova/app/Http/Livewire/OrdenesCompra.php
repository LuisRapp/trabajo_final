<?php

namespace App\Http\Livewire;

use App\Http\Livewire\Traits\MensajesErrorUsuario;
use App\Models\OrdenCompra;
use App\Services\OrdenCompraService;
use Livewire\Component;

/**
 * Órdenes de compra: documento que respalda la compra de insumos.
 *
 * Desde acá se registran las recepciones (que entran al stock imputadas a la
 * orden) y se cierra la orden cuando no se espera más mercadería.
 */
class OrdenesCompra extends Component
{
    use MensajesErrorUsuario;

    public $ordenSeleccionada;

    public $guardando = false;

    /**
     * Filtro por estado (vacío = todas).
     */
    public $estado = '';

    public function mount(?int $ordenId = null): void
    {
        if ($ordenId) {
            $this->seleccionar($ordenId);
        }
    }

    public function seleccionar($id): void
    {
        $this->ordenSeleccionada = OrdenCompra::query()
            ->with(['items.insumo.unidadMedida', 'movimientos', 'proveedor'])
            ->find((int) $id);

    }

    public function volver(): void
    {
        $this->reset(['ordenSeleccionada']);
    }

    public function cerrar(): void
    {
        $this->authorize('gestionar-ordenes-compra');

        if (! $this->ordenSeleccionada) {
            return;
        }

        try {
            app(OrdenCompraService::class)->cerrar($this->ordenSeleccionada);
            $this->seleccionar($this->ordenSeleccionada->id);
            session()->flash('message', 'Orden cerrada.');
        } catch (\Throwable $e) {
            session()->flash('error', $this->mensajeErrorUsuario($e, 'cerrar la orden'));
        }
    }

    public function reabrir(): void
    {
        $this->authorize('gestionar-ordenes-compra');

        if (! $this->ordenSeleccionada) {
            return;
        }

        try {
            app(OrdenCompraService::class)->reabrir($this->ordenSeleccionada);
            $this->seleccionar($this->ordenSeleccionada->id);
            session()->flash('message', 'Orden reabierta.');
        } catch (\Throwable $e) {
            session()->flash('error', $this->mensajeErrorUsuario($e, 'reabrir la orden'));
        }
    }

    public function render()
    {
        // El estado es derivado (no es columna), así que el filtro se aplica en
        // PHP sobre las órdenes con sus relaciones cargadas.
        // shortcut: se traen las últimas 500 para filtrar; si el volumen crece,
        // llevar el estado a una columna mantenida o a una vista SQL.
        $ordenes = OrdenCompra::query()
            ->with(['items', 'movimientos', 'proveedor'])
            ->orderByDesc('id')
            ->limit(500)
            ->get();

        if ($this->estado !== '') {
            $ordenes = $ordenes
                ->filter(fn (OrdenCompra $orden) => $orden->estado === $this->estado)
                ->values();
        }

        return view('livewire.ordenes-compra', [
            'ordenes' => $ordenes,
        ]);
    }
}
