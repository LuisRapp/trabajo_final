<?php

namespace App\Http\Livewire;

use App\Models\DecisionClima;
use App\Models\NotificacionSistema;
use App\Services\NotificacionService;
use App\Services\ProcesoMantenimientoService;
use Carbon\Carbon;
use Illuminate\Support\Facades\Auth;
use Livewire\Component;

class SugerenciasMantenimiento extends Component
{
    public $notificacionId;

    public $notificacion;

    public $maquinarias = [];

    public $diaApto;

    public function mount($notificacionId)
    {
        $this->notificacionId = $notificacionId;

        $this->notificacion = NotificacionSistema::with('lote')
            ->where('id', $notificacionId)
            ->where('user_id', Auth::id())
            ->firstOrFail();

        NotificacionService::marcarComoLeida($this->notificacion);

        $this->cargarSugerencias();
    }

    /**
     * Carga la lista de candidatas desde la decision climatica del dia del
     * lote. Es una foto del ultimo analisis; la creacion re-valida la orden
     * abierta para no duplicar.
     */
    private function cargarSugerencias(): void
    {
        $this->maquinarias = [];
        $this->diaApto = null;

        if (! $this->notificacion->lote_id) {
            return;
        }

        $decision = DecisionClima::query()
            ->where('id_lote', $this->notificacion->lote_id)
            ->whereDate('fecha', now()->toDateString())
            ->latest('id_decision')
            ->first();

        if (! $decision) {
            return;
        }

        $payload = $decision->payload ?? [];
        $this->maquinarias = $payload['datos_calculados']['maquinarias_mantenimiento'] ?? [];
        $this->diaApto = $this->primerDiaApto($payload['pronostico'] ?? $payload['dias_detalle'] ?? []);
    }

    public function crearOrden(int $maquinariaId): void
    {
        $this->authorize('crear-mantenimientos');

        $resultado = app(ProcesoMantenimientoService::class)->crearOrdenSugerida($maquinariaId, $this->diaApto);

        if (! empty($resultado['generada'])) {
            $fecha = Carbon::parse($resultado['programacion']['fecha_programada'])->format('d/m/Y');
            session()->flash('message', "Orden de mantenimiento creada para el {$fecha}.");

            $this->maquinarias = array_values(array_filter(
                $this->maquinarias,
                fn (array $maquina): bool => (int) $maquina['id_maquinaria'] !== $maquinariaId
            ));

            if ($this->maquinarias === []) {
                NotificacionService::marcarComoAccionada($this->notificacion);
            }

            return;
        }

        $mensaje = match ($resultado['motivo'] ?? 'error_desconocido') {
            'orden_abierta' => 'Esa máquina ya tiene una orden de mantenimiento abierta.',
            'sin_tipo_preventivo' => 'No hay un tipo de mantenimiento preventivo en el catálogo.',
            default => 'No se pudo crear la orden de mantenimiento.',
        };

        session()->flash('error', $mensaje);
    }

    private function primerDiaApto(array $dias): ?string
    {
        foreach ($dias as $dia) {
            if (empty($dia['apto_mantenimiento'])) {
                continue;
            }

            $fecha = $dia['fecha'] ?? null;

            if ($fecha instanceof Carbon) {
                return $fecha->toDateString();
            }

            if ($fecha) {
                return Carbon::parse((string) $fecha)->toDateString();
            }
        }

        return null;
    }

    public function render()
    {
        return view('livewire.sugerencias-mantenimiento');
    }
}
