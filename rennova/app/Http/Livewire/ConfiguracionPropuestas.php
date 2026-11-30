<?php

namespace App\Http\Livewire;

use App\Http\Livewire\Traits\MensajesErrorUsuario;
use App\Models\Usuario;
use App\Services\PropuestasConfiguracionService;
use Livewire\Component;

class ConfiguracionPropuestas extends Component
{
    use MensajesErrorUsuario;

    public $equipo_sugerido = 3;

    public $maquinarias_sugeridas = 2;

    public $personas_por_ha = 5;

    public $maquinarias_por_ha = 5;

    public $dias_por_ha = 5;

    /**
     * Usuarios que reciben la orden de compra de una propuesta.
     *
     * @var array<int|string>
     */
    public $destinatarios = [];

    public $usuarios;

    public function mount(): void
    {
        $this->usuarios = Usuario::orderBy('name')->get();
        $this->cargar();
    }

    public function cargar(): void
    {
        $servicio = app(PropuestasConfiguracionService::class);

        foreach ($servicio->valores() as $clave => $valor) {
            $this->{$clave} = $valor;
        }

        $this->destinatarios = array_map('strval', $servicio->destinatariosOrdenCompra());
    }

    protected function rules(): array
    {
        return [
            'equipo_sugerido' => 'required|integer|min:1|max:100',
            'maquinarias_sugeridas' => 'required|integer|min:0|max:30',
            'personas_por_ha' => 'required|numeric|min:0',
            'maquinarias_por_ha' => 'required|numeric|min:0',
            'dias_por_ha' => 'required|numeric|min:0.01',
            'destinatarios' => 'array',
            'destinatarios.*' => 'exists:usuarios,id',
        ];
    }

    protected $messages = [
        '*.required' => 'Este parámetro es obligatorio.',
        'equipo_sugerido.integer' => 'El equipo se expresa en personas (número entero).',
        'equipo_sugerido.min' => 'El equipo sugerido tiene que ser al menos 1 persona.',
        'maquinarias_sugeridas.integer' => 'Las máquinas se expresan en unidades (número entero).',
        'maquinarias_sugeridas.min' => 'Puede ser 0: hay tareas que se hacen a mano.',
        '*.numeric' => 'Tiene que ser un número.',
        '*.min' => 'No puede ser negativo.',
        'dias_por_ha.min' => 'La duración por hectárea tiene que ser mayor a 0.',
    ];

    public function guardar(): void
    {
        $this->authorize('configurar-propuestas');
        $this->validate();

        try {
            app(PropuestasConfiguracionService::class)->guardar($this->valoresFormulario());
            app(PropuestasConfiguracionService::class)->guardarDestinatariosOrdenCompra($this->destinatarios ?? []);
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
     * @return array<string, mixed>
     */
    private function valoresFormulario(): array
    {
        return [
            'equipo_sugerido' => $this->equipo_sugerido,
            'maquinarias_sugeridas' => $this->maquinarias_sugeridas,
            'personas_por_ha' => $this->personas_por_ha,
            'maquinarias_por_ha' => $this->maquinarias_por_ha,
            'dias_por_ha' => $this->dias_por_ha,
        ];
    }

    public function render()
    {
        return view('livewire.configuracion-propuestas');
    }
}
