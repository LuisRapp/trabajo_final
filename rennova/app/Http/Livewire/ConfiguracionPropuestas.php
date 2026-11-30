<?php

namespace App\Http\Livewire;

use App\Http\Livewire\Traits\MensajesErrorUsuario;
use App\Models\Usuario;
use App\Services\PropuestasConfiguracionService;
use Livewire\Component;

class ConfiguracionPropuestas extends Component
{
    use MensajesErrorUsuario;

    public $objetivo_dias = 30;

    /**
     * Hora a la que corre la regeneración automática de propuestas.
     */
    public $hora_regeneracion = '02:00';

    /**
     * Plantillas de cuadrilla por tipo de tarea.
     *
     * @var array<string, array<string, mixed>>
     */
    public $plantillas = [];

    /**
     * Usuarios que reciben la orden de compra de una propuesta.
     *
     * @var array<int|string>
     */
    public $destinatarios = [];

    public $usuarios;

    /**
     * Tipos de tarea disponibles, con su etiqueta.
     *
     * @return array<string, string>
     */
    public function getTiposTareaProperty(): array
    {
        $tipos = [];
        foreach (\App\Enums\TaskType::cases() as $caso) {
            $tipos[$caso->value] = $caso->label();
        }

        return $tipos;
    }

    /**
     * Capacidades que puede aportar una maquina.
     *
     * @return array<int, \App\Enums\CapacidadCuadrilla>
     */
    public function getCapacidadesMaquinaProperty(): array
    {
        return array_values(array_filter(
            \App\Enums\CapacidadCuadrilla::cases(),
            fn ($caso) => $caso->admiteMaquina()
        ));
    }

    public function mount(): void
    {
        $this->usuarios = Usuario::orderBy('nombre')->get();
        $this->cargar();
    }

    public function cargar(): void
    {
        $servicio = app(PropuestasConfiguracionService::class);

        foreach ($servicio->valores() as $clave => $valor) {
            $this->{$clave} = $valor;
        }

        $this->plantillas = $servicio->plantillas();
        $this->destinatarios = array_map('strval', $servicio->destinatariosOrdenCompra());
    }

    protected function rules(): array
    {
        return [
            'objetivo_dias' => 'required|integer|min:1|max:365',
            'hora_regeneracion' => 'required|date_format:H:i',
            'plantillas' => 'required|array|min:1',
            'plantillas.*.dias_por_ha' => 'required|numeric|min:0.01',
            'plantillas.*.lineas' => 'required|array|min:1',
            'plantillas.*.lineas.*.capacidad' => 'required|in:'.implode(',', \App\Enums\CapacidadCuadrilla::valuesCuadrilla()),
            'plantillas.*.lineas.*.cantidad' => 'required|integer|min:1|max:20',
            'plantillas.*.lineas.*.provision' => 'required|in:maquina,persona',
            'plantillas.*.lineas.*.respaldo.capacidad' => 'nullable|in:corte_manual,apoyo',
            'plantillas.*.lineas.*.respaldo.cantidad' => 'nullable|integer|min:1|max:20',
            'plantillas.*.lineas.*.respaldo.provision' => 'nullable|in:maquina,persona',
            'destinatarios' => 'array',
            'destinatarios.*' => 'exists:usuarios,id',
        ];
    }

    protected $messages = [
        'objetivo_dias.required' => 'Los días objetivo son obligatorios.',
        'objetivo_dias.integer' => 'Los días objetivo tienen que ser un número entero.',
        'objetivo_dias.min' => 'Tiene que ser al menos 1 día.',
        'objetivo_dias.max' => 'Un año es el máximo razonable.',
        'hora_regeneracion.required' => 'La hora de regeneración es obligatoria.',
        'hora_regeneracion.date_format' => 'La hora tiene que tener el formato HH:MM.',
        'plantillas.*.dias_por_ha.required' => 'Cada tarea necesita su rendimiento.',
        'plantillas.*.dias_por_ha.min' => 'El rendimiento tiene que ser mayor a 0.',
        'plantillas.*.lineas.required' => 'Cada tarea necesita al menos una línea.',
        'plantillas.*.lineas.*.capacidad.in' => 'Elegí una capacidad válida en la línea.',
        'plantillas.*.lineas.*.provision.in' => 'Elegí si la línea se cubre con máquina o con persona.',
        'plantillas.*.lineas.*.cantidad.min' => 'La cantidad tiene que ser al menos 1.',
        'plantillas.*.lineas.*.cantidad.max' => 'Más de 20 unidades por cuadrilla no es razonable.',
    ];

    public function agregarLinea(string $tipoTarea): void
    {
        $this->plantillas[$tipoTarea]['lineas'][] = [
            'capacidad' => \App\Enums\CapacidadCuadrilla::APOYO->value,
            'cantidad' => 1,
            'provision' => 'persona',
        ];
    }

    public function quitarLinea(string $tipoTarea, int $indice): void
    {
        if (! isset($this->plantillas[$tipoTarea]['lineas'][$indice])) {
            return;
        }

        array_splice($this->plantillas[$tipoTarea]['lineas'], $indice, 1);
    }

    public function guardar(): void
    {
        $this->authorize('configurar-propuestas');

        // Se limpia y completa ANTES de validar: el formulario manda selects
        // vacíos ("Sin respaldo") y plantillas que nunca se tocaron, y eso no
        // debe bloquear el guardado.
        $this->plantillas = $this->normalizarPlantillas($this->plantillas ?? []);
        $this->validate();

        try {
            $servicio = app(PropuestasConfiguracionService::class);
            $servicio->guardar($this->valoresFormulario());
            $servicio->guardarPlantillas($this->plantillas);
            $servicio->guardarDestinatariosOrdenCompra($this->destinatarios ?? []);
            $this->cargar();
            session()->flash('message', 'Parámetros de propuestas guardados correctamente.');
        } catch (\Throwable $e) {
            session()->flash('error', $this->mensajeErrorUsuario($e, 'guardar los parámetros de propuestas'));
        }
    }

    public function restaurar(): void
    {
        $this->authorize('configurar-propuestas');

        try {
            app(PropuestasConfiguracionService::class)->restaurar();
            $this->cargar();
            session()->flash('message', 'Parámetros restaurados a los valores por defecto.');
        } catch (\Throwable $e) {
            session()->flash('error', $this->mensajeErrorUsuario($e, 'restaurar los parámetros de propuestas'));
        }
    }

    /**
     * Deja las plantillas en la forma que consume el planificador: solo las
     * claves conocidas y la línea de respaldo únicamente si tiene capacidad.
     *
     * @param  array<string, mixed>  $plantillas
     * @return array<string, array<string, mixed>>
     */
    private function normalizarPlantillas(array $plantillas): array
    {
        $normalizadas = [];

        // Toda tarea de la pantalla tiene que viajar completa, aunque el
        // formulario no la haya incluido.
        foreach (array_keys($this->tiposTarea) as $tipo) {
            if (! isset($plantillas[$tipo]) || ! is_array($plantillas[$tipo])) {
                $plantillas[$tipo] = config('propuestas.plantillas.'.$tipo, []);
            }
        }

        foreach ($plantillas as $tipo => $plantilla) {
            $lineas = [];

            foreach ((array) ($plantilla['lineas'] ?? []) as $linea) {
                $item = [
                    'capacidad' => (string) ($linea['capacidad'] ?? ''),
                    'cantidad' => (int) ($linea['cantidad'] ?? 1),
                    'provision' => (string) ($linea['provision'] ?? 'persona'),
                ];

                $respaldo = $linea['respaldo'] ?? null;
                if (is_array($respaldo) && ! empty($respaldo['capacidad'])) {
                    // El respaldo solo ofrece capacidades sin maquina.
                    $item['respaldo'] = [
                        'capacidad' => (string) $respaldo['capacidad'],
                        'cantidad' => (int) ($respaldo['cantidad'] ?? 1),
                        'provision' => 'persona',
                    ];
                }

                $lineas[] = $item;
            }

            $normalizadas[(string) $tipo] = [
                'dias_por_ha' => (float) ($plantilla['dias_por_ha'] ?? 5),
                'lineas' => $lineas,
            ];
        }

        return $normalizadas;
    }

    /**
     * @return array<string, mixed>
     */
    private function valoresFormulario(): array
    {
        return [
            'objetivo_dias' => $this->objetivo_dias,
            'hora_regeneracion' => $this->hora_regeneracion,
        ];
    }

    public function render()
    {
        return view('livewire.configuracion-propuestas');
    }
}
