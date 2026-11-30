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
            'objetivo_dias' => 'required|integer|min:1|max:365',
            'destinatarios' => 'array',
            'destinatarios.*' => 'exists:usuarios,id',
        ];
    }

    protected $messages = [
        'objetivo_dias.required' => 'Los días objetivo son obligatorios.',
        'objetivo_dias.integer' => 'Los días objetivo tienen que ser un número entero.',
        'objetivo_dias.min' => 'Tiene que ser al menos 1 día.',
        'objetivo_dias.max' => 'Un año es el máximo razonable.',
    ];

    public function guardar(): void
    {
        $this->authorize('configurar-propuestas');
        $this->validate();

        try {
            $servicio = app(PropuestasConfiguracionService::class);
            $servicio->guardar($this->valoresFormulario());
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
     * @return array<string, mixed>
     */
    private function valoresFormulario(): array
    {
        return [
            'objetivo_dias' => $this->objetivo_dias,
        ];
    }

    public function render()
    {
        return view('livewire.configuracion-propuestas');
    }
}
