<?php

namespace App\Notifications;

use App\Models\OrdenCompra;
use App\Models\PropuestaAsignacion;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class OrdenCompraPropuestaNotification extends Notification
{
    use Queueable;

    public function __construct(
        private readonly PropuestaAsignacion $proposal,
        private readonly ?OrdenCompra $orden = null
    ) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $p = $this->proposal;

        $subject = 'Orden de compra - Propuesta #'.$p->id_allocation_proposal
            .' (Lote #'.$p->id_lote.' - '.(string) ($p->tipo_tarea ?? '-').')';

        $message = (new MailMessage)
            ->subject($subject)
            ->greeting('Orden de Compra (Propuesta Automática)')
            ->line('Se generó una orden de compra estimada a partir de una propuesta confirmada en el sistema.')
            ->line('')
            ->line('**Propuesta #'.$p->id_allocation_proposal.'**')
            ->line('• Lote: #'.$p->id_lote)
            ->line('• Tarea: '.(string) ($p->tipo_tarea ?? '-'))
            ->line('• Especie: '.(string) ($p->especie ?? '-'))
            ->line('• Superficie: '.(string) ($p->superficie_ha ?? '-').' ha');

        if ($this->orden !== null) {
            $message
                ->line('• Orden de compra: **'.$this->orden->numero.'**')
                ->line('• Los importes son estimados: el costo real queda al registrar el ingreso de stock.');
        }

        $message->line('');

        $empleados = $p->proposedEmployees
            ?->where('selected', true)
            ->map(fn ($r) => trim((string) (($r->empleado->apellido ?? '').' '.($r->empleado->nombre ?? ''))))
            ->filter()
            ->values()
            ->all() ?? [];

        if (! empty($empleados)) {
            $message->line('**Personal seleccionado**: '.implode(', ', $empleados));
        }

        $maqs = $p->proposedMaquinarias
            ?->where('selected', true)
            ->map(fn ($r) => (string) ($r->maquinaria->modelo ?? ''))
            ->filter()
            ->values()
            ->all() ?? [];

        if (! empty($maqs)) {
            $message->line('**Maquinarias seleccionadas**: '.implode(', ', $maqs));
        }

        $message->line('');

        $insumos = $p->proposedInsumos
            ?->where('selected', true)
            ->values() ?? collect();

        if ($insumos->isEmpty()) {
            $message->line('No hay insumos seleccionados.');
        } else {
            $message->line('**Insumos para la primera semana (7 días de trabajo)**:');

            $total = 0.0;
            $hasTotal = false;

            foreach ($insumos as $row) {
                $nombre = (string) ($row->insumo->nombre ?? 'Insumo');
                $unidad = (string) ($row->insumo->unidadMedida->nombre ?? '');

                $necesita = $row->cantidad_semana_1;
                $stock = $row->stock_disponible !== null ? (float) $row->stock_disponible : 0.0;
                $aComprar = $row->cantidad_a_comprar;
                $costo = $row->costo_estimado_semana_1;

                $line = '• '.$nombre;
                if ($necesita === null) {
                    $line .= ': (sin consumo histórico, no se puede estimar)';

                    $message->line($line);

                    continue;
                }

                $medida = $unidad !== '' ? ' '.$unidad : '';
                $line .= ': necesita '.(string) $necesita.$medida;

                if ($aComprar !== null && (float) $aComprar <= 0) {
                    $line .= ' | en stock: '.$stock.$medida.' -> retirar, no comprar';
                } else {
                    $line .= ' | en stock: '.$stock.$medida;
                    $line .= ' | a comprar: '.($aComprar !== null ? (string) $aComprar.$medida : 'N/A');
                }

                if ($costo !== null) {
                    $line .= ' | costo: $'.(string) $costo;
                    $total += (float) $costo;
                    $hasTotal = true;
                }

                $message->line($line);
            }

            if ($hasTotal) {
                $message->line('');
                $message->line('**Total estimado semana 1**: $'.number_format($total, 2, ',', '.'));
            }
        }

        return $message
            ->line('')
            ->action('Ver propuesta', url('/propuestas-asignacion'))
            ->line('Este mail es una estimación basada en histórico y precios registrados.');
    }
}
